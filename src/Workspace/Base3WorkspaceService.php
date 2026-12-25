<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/


namespace Base3\MissionBay\Workspace;

use Base3\MissionBay\Api\IWorkspaceHttpTransport;
use Base3\MissionBay\Api\IWorkspaceService;
use Base3\MissionBay\Api\IWorkspaceStorage;
use Base3\MissionBay\Dto\SandboxReference;
use Base3\MissionBay\Dto\WorkspaceReference;
use Base3\MissionBay\Dto\WorkspaceHttpResponse;
use Base3\MissionBay\Exception\WorkspaceApiException;
use InvalidArgumentException;

/**
 * Discoverable AgentSandbox HTTP v1 driver. Service configuration belongs to MissionBay.
 */
final class Base3WorkspaceService implements IWorkspaceService {

	private const REQUIRED_CAPABILITIES = [
		'sandbox.personal', 'workspace.persistence',
		'files.binary', 'files.streaming', 'files.list', 'files.mutate', 'files.name_search',
		'transfers.resumable', 'execution.async', 'execution.cancel', 'execution.logs',
		'execution.stdin', 'artifacts.immutable', 'skills.read', 'skills.archive', 'skills.install', 'usage.read'
	];

	private string $baseUrl = '';
	private string $token = '';
	private string $serviceId = '';
	private int $timeout = 60;
	private int $connectTimeout = 10;
	private int $maxTransferBytes = 2147483648;

	public function __construct(private readonly IWorkspaceHttpTransport $transport) {}

	public static function getName(): string {
		return 'base3workspaceservice';
	}

	public function setOptions(array $options): void {
		$url = rtrim((string)($options['base_url'] ?? ''), '/');
		$parsed = parse_url($url);
		$token = (string)($options['auth_secret'] ?? '');
		$id = (string)($options['workspace_service_id'] ?? '');
		if ($parsed === false || ($parsed['scheme'] ?? '') !== 'https' || empty($parsed['host'])
			|| isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['query']) || isset($parsed['fragment'])
			|| preg_match('/[\x00-\x20]/', $url) || !preg_match('/^[a-z0-9._-]+$/D', $id)
			|| ($options['auth_type'] ?? '') !== 'bearer' || strcasecmp((string)($options['auth_header_name'] ?? ''), 'Authorization') !== 0 || ($options['connection_type'] ?? '') !== 'http' || ($options['model'] ?? '') !== 'agentsandbox-v1' || $token === '' || preg_match('/[\x00-\x20\x7f]/', $token)) {
			throw new InvalidArgumentException('Workspace connection requires HTTPS, Bearer authentication and a configured service ID.');
		}
		$timeout = $this->positiveOption($options, 'timeout_seconds', 60, 3600);
		$connectTimeout = $this->positiveOption($options, 'connect_timeout_seconds', 10, 300);
		$maxBytes = $this->positiveOption($options, 'max_transfer_bytes', 2147483648, PHP_INT_MAX);
		$this->baseUrl = $url;
		$this->token = $token;
		$this->serviceId = $id;
		$this->timeout = $timeout;
		$this->connectTimeout = $connectTimeout;
		$this->maxTransferBytes = $maxBytes;
	}

	private function positiveOption(array $options, string $key, int $default, int $max): int {
		$value = $options[$key] ?? $default;
		if ((!is_int($value) && !is_string($value)) || filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]) === false) {
			throw new InvalidArgumentException('Invalid workspace service limit.');
		}
		return (int)$value;
	}

	public function getInfo(): array {
		$response = $this->exchange(null, 'GET', '/v1/info', [], null, [], [200]);
		$data = $this->decode($response);
		$id = $data['provider_instance_id'] ?? null;
		if (!is_string($id) || ($response->headers['x-provider-instance-id'] ?? '') !== $id
			|| ($data['api_version'] ?? '') !== '1.0' || !is_array($data['capabilities'] ?? null)
			|| !array_is_list($data['capabilities']) || count(array_filter($data['capabilities'], 'is_string')) !== count($data['capabilities'])
			|| array_diff(self::REQUIRED_CAPABILITIES, $data['capabilities']) !== []
			|| !is_array($data['limits'] ?? null)) {
			throw new WorkspaceApiException(200, 'incompatible_workspace_provider');
		}
		SandboxReference::assertUuid($id);
		return $data;
	}

	public function getUsage(string $instanceId, ?SandboxReference $sandbox = null): array {
		if ($sandbox !== null && $sandbox->providerInstanceId !== $instanceId) {
			throw new InvalidArgumentException('Workspace provider does not match sandbox.');
		}
		return $this->json($instanceId, 'GET', $sandbox === null ? '/v1/usage' : $this->sandboxPath($sandbox) . '/usage');
	}

	public function listEnvironments(string $instanceId, ?string $cursor = null, int $limit = 50): array {
		return $this->page($instanceId, '/v1/environments', $cursor, $limit);
	}

	public function getEnvironment(string $instanceId, string $id, string $version): array {
		if ($id === '' || $version === '') {
			throw new InvalidArgumentException('Missing runtime identity.');
		}
		return $this->json($instanceId, 'GET', '/v1/environments/' . rawurlencode($id), ['version' => $version]);
	}

	public function listSandboxes(string $instanceId, ?string $cursor = null, int $limit = 50): array {
		return $this->page($instanceId, '/v1/sandboxes', $cursor, $limit);
	}

	public function createSandbox(string $instanceId, string $ownerReference, string $idempotencyKey): array {
		if ($ownerReference === '' || strlen($ownerReference) > 256 || !preg_match('//u', $ownerReference)) {
			throw new InvalidArgumentException('Invalid opaque sandbox owner reference.');
		}
		$data = $this->json($instanceId, 'POST', '/v1/sandboxes', [], ['owner_reference' => $ownerReference], $this->idem($idempotencyKey), [200, 201]);
		if (($data['owner_reference'] ?? null) !== $ownerReference || ($data['status'] ?? null) !== 'ready'
			|| ($data['provider_instance_id'] ?? null) !== $instanceId || !is_string($data['id'] ?? null)) {
			throw new WorkspaceApiException(0, 'invalid_sandbox_response');
		}
		SandboxReference::assertUuid($data['id']);
		return $data;
	}

	public function getSandbox(SandboxReference $sandbox): array {
		$data = $this->json($sandbox->providerInstanceId, 'GET', $this->sandboxPath($sandbox));
		if (($data['id'] ?? null) !== $sandbox->sandboxId || ($data['provider_instance_id'] ?? null) !== $sandbox->providerInstanceId) {
			throw new WorkspaceApiException(0, 'invalid_sandbox_response');
		}
		return $data;
	}

	public function deleteSandbox(SandboxReference $sandbox, string $idempotencyKey): array {
		return $this->sandboxEntity($sandbox, $this->json($sandbox->providerInstanceId, 'DELETE', $this->sandboxPath($sandbox), [], null, $this->idem($idempotencyKey), [202]));
	}

	public function getOperation(SandboxReference $sandbox, string $operationId): array {
		return $this->sandboxEntity($sandbox, $this->json($sandbox->providerInstanceId, 'GET', $this->sandboxPath($sandbox) . '/operations/' . WorkspaceProtocol::id($operationId)), $operationId);
	}

	public function listWorkspaces(SandboxReference $sandbox, ?string $cursor = null, int $limit = 50): array {
		$page = $this->page($sandbox->providerInstanceId, $this->sandboxPath($sandbox) . '/workspaces', $cursor, $limit);
		foreach ($page['items'] as $item) {
			$this->sandboxEntity($sandbox, $item);
		}
		return $page;
	}

	public function createWorkspace(SandboxReference $sandbox, array $request, string $idempotencyKey): array {
		$data = $this->sandboxEntity($sandbox, $this->json($sandbox->providerInstanceId, 'POST', $this->sandboxPath($sandbox) . '/workspaces', [], $request, $this->idem($idempotencyKey), [201]));
		if (($data['provider_instance_id'] ?? null) !== $sandbox->providerInstanceId || ($data['status'] ?? null) !== 'ready') {
			throw new WorkspaceApiException(0, 'invalid_workspace_response');
		}
		return $data;
	}

	public function getWorkspace(WorkspaceReference $workspace): array {
		$data = $this->sandboxEntity($workspace->sandbox, $this->workspaceJson($workspace, 'GET', ''), $workspace->workspaceId);
		if (($data['provider_instance_id'] ?? null) !== $workspace->sandbox->providerInstanceId) {
			throw new WorkspaceApiException(0, 'provider_instance_mismatch');
		}
		return $data;
	}

	public function updateWorkspace(WorkspaceReference $workspace, array $patch, string $etag): array {
		return $this->sandboxEntity($workspace->sandbox, $this->workspaceJson($workspace, 'PATCH', '', [], $patch, ['If-Match' => WorkspaceProtocol::etag($etag)]), $workspace->workspaceId);
	}

	public function deleteWorkspace(WorkspaceReference $workspace): array {
		return $this->workspaceEntity($workspace, $this->workspaceJson($workspace, 'DELETE', '', [], null, [], [202]));
	}

	public function openStorage(WorkspaceReference $workspace): IWorkspaceStorage {
		$data = $this->getWorkspace($workspace);
		if (($data['status'] ?? '') !== 'ready') {
			throw new WorkspaceApiException(409, 'workspace_unavailable');
		}
		return new WorkspaceStorage($this, $workspace);
	}

	public function createUpload(WorkspaceReference $workspace, array $request, string $idempotencyKey): array {
		WorkspaceProtocol::file((string)($request['path'] ?? ''));
		return $this->workspaceEntity($workspace, $this->workspaceJson($workspace, 'POST', '/uploads', [], $request, $this->idem($idempotencyKey), [201]));
	}

	public function headUpload(WorkspaceReference $workspace, string $id): array {
		$response = $this->exchange($workspace->sandbox->providerInstanceId, 'HEAD', $this->workspacePath($workspace) . '/uploads/' . WorkspaceProtocol::id($id), [], null, [], [200]);
		return $this->uploadHeaders($response);
	}

	public function appendUpload(WorkspaceReference $workspace, string $id, int $offset, mixed $source, int $length): array {
		if ($offset < 0) {
			throw new InvalidArgumentException('Invalid upload offset.');
		}
		$response = $this->exchange($workspace->sandbox->providerInstanceId, 'PATCH', $this->workspacePath($workspace) . '/uploads/' . WorkspaceProtocol::id($id), [], null,
			['Content-Type' => 'application/offset+octet-stream', 'Upload-Offset' => (string)$offset], [204], $source, $length);
		return $this->uploadHeaders($response);
	}

	public function commitUpload(WorkspaceReference $workspace, string $id, string $idempotencyKey): array {
		return $this->workspaceJson($workspace, 'POST', '/uploads/' . WorkspaceProtocol::id($id) . '/commit', [], null, $this->idem($idempotencyKey), [200, 201]);
	}

	public function abortUpload(WorkspaceReference $workspace, string $id): void {
		$this->workspaceJson($workspace, 'DELETE', '/uploads/' . WorkspaceProtocol::id($id), [], null, [], [204]);
	}

	private function uploadHeaders(WorkspaceHttpResponse $response): array {
		$offset = $this->numericHeader($response, 'upload-offset');
		$length = $this->numericHeader($response, 'upload-length');
		if ($offset > $length || empty($response->headers['upload-expires'])) {
			throw new WorkspaceApiException($response->status, 'invalid_upload_headers');
		}
		return ['offset_bytes' => $offset, 'length_bytes' => $length, 'expires_at' => $response->headers['upload-expires']];
	}

	public function startExecution(WorkspaceReference $workspace, array $request, string $idempotencyKey): array {
		return $this->executionEntity($workspace, $this->workspaceJson($workspace, 'POST', '/executions', [], $request, $this->idem($idempotencyKey), [202]));
	}

	public function listExecutions(WorkspaceReference $workspace, ?string $cursor = null, int $limit = 50, ?string $status = null): array {
		$query = WorkspaceProtocol::page($cursor, $limit);
		if ($status !== null) {
			$query['status'] = $status;
		}
		$page = WorkspaceProtocol::checkPage($this->workspaceJson($workspace, 'GET', '/executions', $query));
		foreach ($page['items'] as $item) {
			$this->executionEntity($workspace, $item);
		}
		return $page;
	}

	public function getExecution(WorkspaceReference $workspace, string $id, ?int $timeoutMilliseconds = null): array {
		if ($timeoutMilliseconds !== null && $timeoutMilliseconds < 1) {
			throw new InvalidArgumentException('Invalid execution status request timeout.');
		}
		return $this->executionEntity($workspace, $this->workspaceJson($workspace, 'GET', '/executions/' . WorkspaceProtocol::id($id), timeoutMilliseconds: $timeoutMilliseconds), $id);
	}

	public function readOutput(WorkspaceReference $workspace, string $id, string $stream, int $offset, int $limit): array {
		if (!in_array($stream, ['stdout', 'stderr'], true) || $offset < 0 || $limit < 1 || $limit > 65536) {
			throw new InvalidArgumentException('Invalid execution output range.');
		}
		$response = $this->exchange($workspace->sandbox->providerInstanceId, 'GET', $this->workspacePath($workspace) . '/executions/' . WorkspaceProtocol::id($id) . '/output',
			['stream' => $stream, 'offset' => $offset, 'limit' => $limit], null, ['Accept' => 'application/octet-stream'], [200], null, null, null, 1048576);
		$next = $this->numericHeader($response, 'x-next-offset');
		if (strlen($response->body) > $limit || $next !== $offset + strlen($response->body) || $this->contentType($response) !== 'application/octet-stream') {
			throw new WorkspaceApiException(200, 'invalid_output_chunk');
		}
		return ['data' => $response->body, 'next_offset' => $next, 'complete' => $this->booleanHeader($response, 'x-stream-complete'), 'truncated' => $this->booleanHeader($response, 'x-output-truncated')];
	}

	public function sendInput(WorkspaceReference $workspace, string $id, int $sequence, string $bytes): array {
		if ($sequence < 0 || strlen($bytes) > 65536) {
			throw new InvalidArgumentException('Invalid execution input.');
		}
		$source = fopen('php://temp/maxmemory:65536', 'w+b');
		if ($source === false) {
			throw new WorkspaceApiException(0, 'stream_open_failed');
		}
		try {
			if (fwrite($source, $bytes) !== strlen($bytes) || !rewind($source)) {
				throw new WorkspaceApiException(0, 'stream_write_failed');
			}
			$result = $this->decode($this->exchange($workspace->sandbox->providerInstanceId, 'POST', $this->workspacePath($workspace) . '/executions/' . WorkspaceProtocol::id($id) . '/input',
				['sequence' => $sequence], null, ['Content-Type' => 'application/octet-stream'], [200], $source, strlen($bytes)));
			if (($result['execution_id'] ?? null) !== $id || ($result['sequence'] ?? null) !== $sequence || ($result['accepted_bytes'] ?? null) !== strlen($bytes)) {
				throw new WorkspaceApiException(0, 'invalid_input_receipt');
			}
			return $result;
		} finally {
			fclose($source);
		}
	}

	public function closeInput(WorkspaceReference $workspace, string $id): void {
		$this->workspaceJson($workspace, 'POST', '/executions/' . WorkspaceProtocol::id($id) . '/input/close', [], null, [], [204]);
	}

	public function cancelExecution(WorkspaceReference $workspace, string $id): array {
		return $this->executionEntity($workspace, $this->workspaceJson($workspace, 'DELETE', '/executions/' . WorkspaceProtocol::id($id), [], null, [], [200, 202]), $id);
	}

	public function publishArtifact(WorkspaceReference $workspace, array $request, string $idempotencyKey): array {
		$path = WorkspaceProtocol::file((string)($request['path'] ?? ''));
		if (!str_starts_with($path, 'output/')) {
			throw new InvalidArgumentException('Artifact must be in output.');
		}
		return $this->workspaceEntity($workspace, $this->workspaceJson($workspace, 'POST', '/artifacts', [], $request, $this->idem($idempotencyKey), [201]));
	}

	public function listArtifacts(WorkspaceReference $workspace, ?string $cursor = null, int $limit = 50): array {
		$page = WorkspaceProtocol::checkPage($this->workspaceJson($workspace, 'GET', '/artifacts', WorkspaceProtocol::page($cursor, $limit)));
		foreach ($page['items'] as $item) {
			$this->workspaceEntity($workspace, $item);
		}
		return $page;
	}

	public function getArtifact(WorkspaceReference $workspace, string $id): array {
		return $this->workspaceEntity($workspace, $this->workspaceJson($workspace, 'GET', '/artifacts/' . WorkspaceProtocol::id($id)), $id);
	}

	public function downloadArtifact(WorkspaceReference $workspace, string $id, mixed $target, ?string $range = null, ?string $etag = null): array {
		return $this->download($workspace->sandbox->providerInstanceId, $this->workspacePath($workspace) . '/artifacts/' . WorkspaceProtocol::id($id) . '/content', [], $target, $range, $etag);
	}

	public function deleteArtifact(WorkspaceReference $workspace, string $id): void {
		$this->workspaceJson($workspace, 'DELETE', '/artifacts/' . WorkspaceProtocol::id($id), [], null, [], [204]);
	}

	public function listSkills(SandboxReference $sandbox, ?string $release = null, ?string $cursor = null, int $limit = 50): array {
		$query = WorkspaceProtocol::page($cursor, $limit);
		if ($release !== null) {
			$query['release'] = $release;
		}
		$page = WorkspaceProtocol::checkPage($this->json($sandbox->providerInstanceId, 'GET', $this->sandboxPath($sandbox) . '/skills', $query));
		foreach ($page['items'] as $item) {
			if (!is_array($item) || !is_string($item['name'] ?? null) || !is_string($item['release'] ?? null)
				|| ($release !== null && $item['release'] !== $release)) {
				throw new WorkspaceApiException(0, 'invalid_skill_response');
			}
			WorkspaceProtocol::skill($item['name']);
		}
		return $page;
	}

	public function getSkill(SandboxReference $sandbox, string $name, string $release): array {
		$data = $this->json($sandbox->providerInstanceId, 'GET', $this->skillPath($sandbox, $name), ['release' => $release]);
		if (($data['name'] ?? null) !== $name || ($data['release'] ?? null) !== $release || !is_string($data['instructions'] ?? null)) {
			throw new WorkspaceApiException(0, 'invalid_skill_response');
		}
		return $data;
	}

	public function readSkillFile(SandboxReference $sandbox, string $name, string $release, string $path, mixed $target, ?string $range = null): array {
		return $this->download($sandbox->providerInstanceId, $this->skillPath($sandbox, $name) . '/files',
			['release' => $release, 'path' => WorkspaceProtocol::path($path, false, false)], $target, $range);
	}

	public function exportSkill(SandboxReference $sandbox, string $name, string $release, mixed $target): array {
		return $this->download($sandbox->providerInstanceId, $this->skillPath($sandbox, $name) . '/archive', ['release' => $release], $target);
	}

	public function installSkill(SandboxReference $sandbox, mixed $source, int $length, string $catalogEtag, string $idempotencyKey): array {
		return $this->decode($this->exchange($sandbox->providerInstanceId, 'POST', $this->sandboxPath($sandbox) . '/skills/installations', [], null,
			$this->idem($idempotencyKey) + ['If-Match' => WorkspaceProtocol::etag($catalogEtag), 'Content-Type' => 'application/zip'], [201], $source, $length));
	}

	public function installSkillArtifact(WorkspaceReference $workspace, string $artifactId, string $sha256, string $catalogEtag, string $idempotencyKey): array {
		if (!preg_match('/^[0-9a-f]{64}$/D', $sha256)) {
			throw new InvalidArgumentException('Invalid skill artifact digest.');
		}
		return $this->json($workspace->sandbox->providerInstanceId, 'POST', $this->sandboxPath($workspace->sandbox) . '/skills/installations', [],
			['workspace_id' => $workspace->workspaceId, 'artifact_id' => WorkspaceProtocol::id($artifactId), 'sha256' => $sha256],
			$this->idem($idempotencyKey) + ['If-Match' => WorkspaceProtocol::etag($catalogEtag)], [201]);
	}

	public function removeSkill(SandboxReference $sandbox, string $name, string $catalogEtag): array {
		return $this->json($sandbox->providerInstanceId, 'DELETE', $this->skillPath($sandbox, $name), [], null, ['If-Match' => WorkspaceProtocol::etag($catalogEtag)]);
	}

	public function createDataExport(SandboxReference $sandbox, string $idempotencyKey): array {
		return $this->sandboxEntity($sandbox, $this->json($sandbox->providerInstanceId, 'POST', $this->sandboxPath($sandbox) . '/exports', [], null, $this->idem($idempotencyKey), [202]));
	}

	public function listDataExports(SandboxReference $sandbox, ?string $cursor = null, int $limit = 50): array {
		$page = $this->page($sandbox->providerInstanceId, $this->sandboxPath($sandbox) . '/exports', $cursor, $limit);
		foreach ($page['items'] as $item) {
			$this->sandboxEntity($sandbox, $item);
		}
		return $page;
	}

	public function getDataExport(SandboxReference $sandbox, string $id): array {
		return $this->sandboxEntity($sandbox, $this->json($sandbox->providerInstanceId, 'GET', $this->sandboxPath($sandbox) . '/exports/' . WorkspaceProtocol::id($id)), $id);
	}

	public function downloadDataExport(SandboxReference $sandbox, string $id, mixed $target, ?string $range = null, ?string $etag = null): array {
		return $this->download($sandbox->providerInstanceId, $this->sandboxPath($sandbox) . '/exports/' . WorkspaceProtocol::id($id) . '/content', [], $target, $range, $etag);
	}

	public function deleteDataExport(SandboxReference $sandbox, string $id): void {
		$this->json($sandbox->providerInstanceId, 'DELETE', $this->sandboxPath($sandbox) . '/exports/' . WorkspaceProtocol::id($id), [], null, [], [204]);
	}

	/**
	 * Internal file-storage delegation; not exposed through IWorkspaceService or agent schemas.
	 */
	public function workspaceJson(WorkspaceReference $workspace, string $method, string $suffix, array $query = [], ?array $body = null, array $headers = [], array $statuses = [200], ?int $timeoutMilliseconds = null): array {
		return $this->json($workspace->sandbox->providerInstanceId, $method, $this->workspacePath($workspace) . $suffix, $query, $body, $headers, $statuses, $timeoutMilliseconds);
	}

	/**
	 * Internal storage binary download, with no alternate transport.
	 */
	public function workspaceDownload(WorkspaceReference $workspace, string $path, mixed $target, ?string $range, ?string $etag): array {
		return $this->download($workspace->sandbox->providerInstanceId, $this->workspacePath($workspace) . '/files/content',
			['path' => WorkspaceProtocol::file($path)], $target, $range, $etag);
	}

	/**
	 * Internal storage binary upload.
	 */
	public function workspaceUpload(WorkspaceReference $workspace, string $path, mixed $source, int $length, ?string $etag): array {
		$headers = $etag === null ? ['If-None-Match' => '*'] : ['If-Match' => WorkspaceProtocol::etag($etag)];
		return $this->decode($this->exchange($workspace->sandbox->providerInstanceId, 'PUT', $this->workspacePath($workspace) . '/files/content',
			['path' => WorkspaceProtocol::file($path)], null, $headers + ['Content-Type' => 'application/octet-stream'], [200, 201], $source, $length));
	}

	private function sandboxPath(SandboxReference $sandbox): string {
		if ($sandbox->serviceId !== $this->serviceId) {
			throw new InvalidArgumentException('Configured workspace service does not match sandbox.');
		}
		return '/v1/sandboxes/' . $sandbox->sandboxId;
	}

	private function workspacePath(WorkspaceReference $workspace): string {
		return $this->sandboxPath($workspace->sandbox) . '/workspaces/' . $workspace->workspaceId;
	}

	private function skillPath(SandboxReference $sandbox, string $name): string {
		return $this->sandboxPath($sandbox) . '/skills/' . WorkspaceProtocol::skill($name);
	}

	private function idem(string $key): array {
		return ['Idempotency-Key' => WorkspaceProtocol::id($key)];
	}

	private function page(string $instance, string $path, ?string $cursor, int $limit): array {
		return WorkspaceProtocol::checkPage($this->json($instance, 'GET', $path, WorkspaceProtocol::page($cursor, $limit)));
	}

	private function sandboxEntity(SandboxReference $sandbox, array $data, ?string $expectedId = null): array {
		if (($data['sandbox_id'] ?? null) !== $sandbox->sandboxId || !is_string($data['id'] ?? null)
			|| ($expectedId !== null && $data['id'] !== $expectedId)) {
			throw new WorkspaceApiException(0, 'invalid_sandbox_entity');
		}
		SandboxReference::assertUuid($data['id']);
		return $data;
	}

	private function workspaceEntity(WorkspaceReference $workspace, array $data, ?string $expectedId = null): array {
		if (($data['workspace_id'] ?? null) !== $workspace->workspaceId) {
			throw new WorkspaceApiException(0, 'invalid_workspace_entity');
		}
		return $this->sandboxEntity($workspace->sandbox, $data, $expectedId);
	}

	private function executionEntity(WorkspaceReference $workspace, array $data, ?string $expectedId = null): array {
		if (($data['workspace_id'] ?? null) !== $workspace->workspaceId || ($data['sandbox_id'] ?? null) !== $workspace->sandbox->sandboxId
			|| !is_string($data['execution_id'] ?? null) || ($expectedId !== null && $data['execution_id'] !== $expectedId)
			|| !in_array($data['status'] ?? null, ['queued','running','cancelling','completed','failed','cancelled','timed_out','lost'], true)) {
			throw new WorkspaceApiException(0, 'invalid_execution_response');
		}
		SandboxReference::assertUuid($data['execution_id']);
		return $data;
	}

	private function json(string $instance, string $method, string $path, array $query = [], ?array $body = null, array $headers = [], array $statuses = [200], ?int $timeoutMilliseconds = null): array {
		return $this->decode($this->exchange($instance, $method, $path, $query, $body, $headers, $statuses, timeoutMilliseconds: $timeoutMilliseconds));
	}

	private function download(string $instance, string $path, array $query, mixed $target, ?string $range = null, ?string $etag = null): array {
		if (!is_resource($target)) {
			throw new InvalidArgumentException('Invalid download stream.');
		}
		$cap = $this->maxTransferBytes;
		if ($range !== null && preg_match('/^bytes=([0-9]+)-([0-9]+)$/D', $range, $match)) {
			$from = (int)$match[1];
			$to = (int)$match[2];
			if ($to < $from || $to - $from >= PHP_INT_MAX) {
				throw new InvalidArgumentException('Invalid download range.');
			}
			$cap = min($cap, $to - $from + 1);
		}
		$response = $this->exchange($instance, 'GET', $path, $query, null, WorkspaceProtocol::range($range, $etag) + ['Accept' => 'application/octet-stream, application/zip'],
			$range === null ? [200] : [206], null, null, $target, $cap);
		$actualEtag = $response->headers['etag'] ?? null;
		if ($etag !== null && $actualEtag !== $etag) {
			throw new WorkspaceApiException(0, 'revision_conflict');
		}
		if ($range !== null) {
			$contentRange = $response->headers['content-range'] ?? '';
			if (!preg_match('/^bytes ([0-9]+)-([0-9]+)\/([0-9]+)$/D', $contentRange, $parts)
				|| (int)$parts[2] < (int)$parts[1] || (int)$parts[2] >= (int)$parts[3]
				|| (int)$parts[2] - (int)$parts[1] + 1 !== $response->bytes
				|| (isset($from, $to) && ((int)$parts[1] !== $from || (int)$parts[2] !== min($to, (int)$parts[3] - 1)))) {
				throw new WorkspaceApiException(0, 'invalid_content_range');
			}
		}
		return ['bytes' => $response->bytes, 'etag' => $actualEtag, 'status' => $response->status];
	}

	private function exchange(?string $instance, string $method, string $path, array $query, ?array $body, array $headers, array $statuses,
		mixed $source = null, ?int $length = null, mixed $target = null, ?int $maxBody = null, ?int $timeoutMilliseconds = null): WorkspaceHttpResponse {
		if ($this->baseUrl === '' || $this->token === '') {
			throw new WorkspaceApiException(0, 'workspace_not_configured');
		}
		if ($source !== null && (!is_resource($source) || $length === null || $length < 0 || $length > $this->maxTransferBytes)) {
			throw new InvalidArgumentException('Invalid or oversized workspace upload stream.');
		}
		if ($instance !== null) {
			SandboxReference::assertUuid($instance);
			$headers['X-Provider-Instance-ID'] = $instance;
		}
		$headers['Authorization'] = 'Bearer ' . $this->token;
		$headers['Accept'] ??= 'application/json, application/problem+json';
		$wireBody = null;
		if ($body !== null) {
			$headers['Content-Type'] = 'application/json';
			$wireBody = json_encode((object)$body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
			if (strlen($wireBody) > 4194304) {
				throw new InvalidArgumentException('Workspace request metadata exceeds limit.');
			}
		}
		$url = $this->baseUrl . $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
		$response = $this->transport->request($url, $headers, $method, $wireBody, $source, $length, $target, $statuses,
			$maxBody ?? ($target === null ? 4194304 : $this->maxTransferBytes), $this->timeout, $this->connectTimeout, $timeoutMilliseconds);
		if (!in_array($response->status, $statuses, true)) {
			$problem = json_decode($response->body, true);
			$code = is_array($problem) ? ($problem['code'] ?? null) : ($response->headers['x-error-code'] ?? null);
			if (!is_string($code) || !preg_match('/^[a-z][a-z0-9_]{0,80}$/D', $code)) {
				$code = 'unexpected_http_status';
			}
			throw new WorkspaceApiException($response->status, $code, is_array($problem) && ($problem['retryable'] ?? false) === true);
		}
		if ($instance !== null && ($response->headers['x-provider-instance-id'] ?? null) !== $instance) {
			throw new WorkspaceApiException($response->status, 'provider_instance_mismatch');
		}
		return $response;
	}

	private function decode(WorkspaceHttpResponse $response): array {
		if ($response->status === 204) {
			if ($response->body !== '') {
				throw new WorkspaceApiException(204, 'invalid_empty_response');
			}
			return [];
		}
		$value = json_decode($response->body, true);
		if ($this->contentType($response) !== 'application/json' || !is_array($value)
			|| !str_starts_with(ltrim($response->body), '{')) {
			throw new WorkspaceApiException($response->status, 'invalid_json_response');
		}
		return $value;
	}

	private function contentType(WorkspaceHttpResponse $response): string {
		return strtolower(trim(explode(';', $response->headers['content-type'] ?? '')[0]));
	}

	private function numericHeader(WorkspaceHttpResponse $response, string $name): int {
		$value = $response->headers[$name] ?? '';
		if (!ctype_digit($value) || (string)(int)$value !== $value) {
			throw new WorkspaceApiException($response->status, 'invalid_numeric_header');
		}
		return (int)$value;
	}

	private function booleanHeader(WorkspaceHttpResponse $response, string $name): bool {
		$value = $response->headers[$name] ?? '';
		if (!in_array($value, ['true', 'false'], true)) {
			throw new WorkspaceApiException($response->status, 'invalid_boolean_header');
		}
		return $value === 'true';
	}
}

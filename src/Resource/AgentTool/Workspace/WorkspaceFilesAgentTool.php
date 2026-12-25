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


namespace Base3\MissionBay\Resource\AgentTool\Workspace;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Api\IAgentConversationWorkspaceService;
use Base3\CoreFoundation\Api\IOutputSchemaProvider;
use Base3\MissionBay\Api\IWorkspaceStorage;
use Base3\MissionBay\Workspace\WorkspaceProtocol;
use InvalidArgumentException;
use RuntimeException;

/**
 * File and artifact operations confined to the existing workspace. Input is read-only to agents.
 */
final class WorkspaceFilesAgentTool extends AbstractWorkspaceAgentTool implements IOutputSchemaProvider {

	public static function getName(): string {
		return 'workspacefilesagenttool';
	}

	public function getToolDefinitions(): array {
		$path = ['type' => 'string', 'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_path')];
		$text = ['type' => 'string', 'maxLength' => 65536];
		$etag = ['type' => 'string', 'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_etag')];
		$page = ['cursor' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]];
		return [
			$this->definition('workspace_list', ['path' => $path] + $page, ['path'], volatileResult: true),
			$this->definition('workspace_stat', ['path' => $path], ['path'], volatileResult: true),
			$this->definition('workspace_read',
				['path' => $path, 'offset' => ['type' => 'integer', 'minimum' => 0], 'length' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 32768]], ['path'], volatileResult: true),
			$this->definition('workspace_search', ['path' => $path, 'query' => ['type' => 'string'], 'kind' => ['type' => 'string', 'enum' => ['name','content']]] + $page, ['path','query','kind'], volatileResult: true),
			$this->definition('workspace_write', ['path' => $path, 'content' => $text, 'expected_etag' => $etag], ['path','content'], true),
			$this->definition('workspace_mkdir', ['path' => $path], ['path'], true),
			$this->definition('workspace_copy',
				['source' => $path, 'target' => $path, 'source_etag' => $etag, 'target_etag' => $etag], ['source','target','source_etag'], true),
			$this->definition('workspace_move',
				['source' => $path, 'target' => $path, 'source_etag' => $etag, 'target_etag' => $etag], ['source','target','source_etag'], true, true),
			$this->definition('workspace_delete',
				['path' => $path, 'expected_etag' => $etag, 'recursive' => ['type' => 'boolean']], ['path','expected_etag'], true, true),
			$this->definition('workspace_publish',
				['path' => $path, 'expected_etag' => $etag, 'label' => ['type' => 'string', 'maxLength' => 120]], ['path','expected_etag'], true),
			$this->definition('workspace_artifacts', $page, [], volatileResult: true)
		];
	}

	/**
	 * Describe the existing file operation results, including the nullable
	 * stat result and legacy directory type returned by IWorkspaceStorage.
	 * Program and ordinary tool calls use these same contracts.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function getOutputSchemas(): array {
		$string = ['type' => 'string'];
		$nullableString = ['type' => ['string', 'null']];
		$count = ['type' => 'integer', 'minimum' => 0];
		$boolean = ['type' => 'boolean'];
		$object = static fn(array $properties, array $required): array => [
			'type' => 'object', 'properties' => $properties, 'required' => $required
		];
		$page = static fn(array $item): array => $object([
			'items' => ['type' => 'array', 'items' => $item],
			'next_cursor' => $nullableString, 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200]
		], ['items', 'next_cursor', 'limit']);
		$file = $object([
			'path' => $string, 'name' => $string, 'type' => ['type' => 'string', 'enum' => ['file', 'directory']],
			'size_bytes' => ['type' => ['integer', 'null'], 'minimum' => 0],
			'modified_at' => $string, 'etag' => $string,
			'media_type' => $nullableString, 'sha256' => $nullableString,
			'readable' => $boolean, 'writable' => $boolean
		], ['path', 'name', 'type', 'size_bytes', 'modified_at', 'etag']);
		$stat = $file;
		$stat['properties']['type']['enum'] = ['file', 'dir'];
		$stat['properties']['size'] = $count;
		$stat['properties']['modified'] = $string;
		$stat['required'] = [...$stat['required'], 'size', 'modified'];
		$artifactProperties = [
			'id' => $string, 'workspace_id' => $string, 'sandbox_id' => $string,
			'source_path' => $string, 'filename' => $string, 'label' => $nullableString,
			'media_type' => $string, 'size_bytes' => $count, 'sha256' => $string, 'etag' => $string,
			'created_at' => $string, 'expires_at' => $string, 'execution_id' => $nullableString
		];
		$artifact = $object($artifactProperties + [
			'download_url' => $string
		], array_keys($artifactProperties));
		$read = [
			'path' => $string, 'etag' => $string, 'next_offset' => $count, 'complete' => $boolean,
			'encoding' => ['type' => 'string', 'enum' => ['utf-8', 'base64']], 'data' => $string
		];
		$search = $object([
			'path' => $string, 'line' => ['type' => ['integer', 'null'], 'minimum' => 1], 'excerpt' => $nullableString
		], ['path', 'line', 'excerpt']);
		return [
			'workspace_list' => $page($file),
			'workspace_stat' => $object(['file' => ['anyOf' => [$stat, ['type' => 'null']]]], ['file']),
			'workspace_read' => $object($read, array_keys($read)),
			'workspace_search' => $page($search),
			'workspace_write' => $file,
			'workspace_mkdir' => $object(['created' => $boolean], ['created']),
			'workspace_copy' => $file,
			'workspace_move' => $file,
			'workspace_delete' => $object(['deleted' => $boolean, 'path' => $string], ['deleted', 'path']),
			'workspace_publish' => $artifact,
			'workspace_artifacts' => $page($artifact)
		];
	}

	public function callTool(string $name, array $arguments, IAgentContext $context): mixed {
		$permission = match ($name) {
			'workspace_list','workspace_stat','workspace_read','workspace_search','workspace_artifacts' => 'read',
			'workspace_write','workspace_mkdir','workspace_copy','workspace_move','workspace_delete' => 'write',
			'workspace_publish' => 'publish',
			default => throw new InvalidArgumentException('Unknown workspace file tool.')
		};
		$allowed = match ($name) {
			'workspace_list' => ['path','cursor','limit'],
			'workspace_stat','workspace_mkdir' => ['path'],
			'workspace_read' => ['path','offset','length'],
			'workspace_search' => ['path','query','kind','cursor','limit'],
			'workspace_write' => ['path','content','expected_etag'],
			'workspace_copy','workspace_move' => ['source','target','source_etag','target_etag'],
			'workspace_delete' => ['path','expected_etag','recursive'],
			'workspace_publish' => ['path','expected_etag','label'],
			'workspace_artifacts' => ['cursor','limit']
		};
		$this->assertArguments($arguments, $allowed);
		[$service, $workspace] = $this->access($context, $permission);
		if ($name === 'workspace_publish') {
			$path = $this->writable($this->string($arguments, 'path'));
			if (!str_starts_with($path, 'output/')) {
				throw new InvalidArgumentException('Only output files may be published.');
			}
			$request = ['path' => $path, 'expected_etag' => WorkspaceProtocol::etag($this->string($arguments, 'expected_etag'))];
			if (array_key_exists('label', $arguments)) {
				$request['label'] = $this->string($arguments, 'label', 120, true);
			}
			return $this->artifactResult($service->publishArtifact($workspace, $request, WorkspaceProtocol::uuid()), $context);
		}
		if ($name === 'workspace_artifacts') {
			$page = $service->listArtifacts($workspace, $this->optionalString($arguments, 'cursor'), $this->integer($arguments, 'limit', 25, 1, 100));
			$page['items'] = array_map(fn(array $artifact): array => $this->artifactResult($artifact, $context), $page['items']);
			return $page;
		}
		$storage = $service->openStorage($workspace);
		if ($name === 'workspace_copy' || $name === 'workspace_move') {
			$source = WorkspaceProtocol::file($this->string($arguments, 'source'));
			if ($name === 'workspace_move') {
				$this->writable($source);
			}
			return $storage->transferFile($source, $this->writable($this->string($arguments, 'target')),
				$this->string($arguments, 'source_etag'), $this->optionalString($arguments, 'target_etag'), $name === 'workspace_move');
		}
		$path = $this->string($arguments, 'path', 4096, true);
		return match ($name) {
			'workspace_list' => $storage->listPage($path, $this->optionalString($arguments, 'cursor'), $this->integer($arguments, 'limit', 25, 1, 100)),
			'workspace_stat' => ['file' => $storage->stat($path)],
			'workspace_read' => $this->read($storage, $path, $this->integer($arguments, 'offset', 0, 0, PHP_INT_MAX), $this->integer($arguments, 'length', 16384, 1, 32768)),
			'workspace_search' => $storage->search($path, $this->string($arguments, 'query', 1024), $this->string($arguments, 'kind'), $this->optionalString($arguments, 'cursor'),
				$this->integer($arguments, 'limit', 25, 1, 100)),
			'workspace_write' => $this->write($storage, $this->writable($path), $this->string($arguments, 'content', 65536, true), $this->optionalString($arguments, 'expected_etag')),
			'workspace_mkdir' => ['created' => $storage->mkdir($this->writable($path))],
			'workspace_delete' => $this->delete($storage, $this->writable($path), $arguments),
			default => throw new InvalidArgumentException('Unknown workspace file tool.')
		};
	}

	/**
	 * Only the trusted host may produce an end-user download address.
	 */
	private function artifactResult(array $artifact, IAgentContext $context): array {
		unset($artifact['download_url']);
		$link = $context->getVar(IAgentConversationWorkspaceService::ARTIFACT_DOWNLOAD_LINK_CONTEXT_KEY);
		if ($link instanceof \Closure) {
			$artifact['download_url'] = $link(
				WorkspaceProtocol::id($artifact['id']),
				WorkspaceProtocol::etag($artifact['etag'])
			);
		}
		return $artifact;
	}

	private function writable(string $path): string {
		WorkspaceProtocol::file($path);
		if (!str_starts_with($path, 'work/') && !str_starts_with($path, 'output/')) {
			throw new InvalidArgumentException('Agent writes are restricted to work/ and output/.');
		}
		return $path;
	}

	private function read(IWorkspaceStorage $storage, string $path, int $offset, int $length): array {
		$info = $storage->stat(WorkspaceProtocol::file($path));
		if ($info === null || $info['type'] !== 'file' || $offset > $info['size_bytes']) {
			throw new RuntimeException('Workspace file or range unavailable.');
		}
		$length = min($length, $info['size_bytes'] - $offset);
		if ($length === 0) {
			return ['path' => $path, 'etag' => $info['etag'], 'next_offset' => $offset, 'complete' => true] + $this->textResult('');
		}
		$stream = fopen('php://temp/maxmemory:32768', 'w+b');
		if ($stream === false) {
			throw new RuntimeException('Cannot open workspace text stream.');
		}
		try {
			$meta = $storage->readToStream($path, $stream, $offset, $length, $info['etag']);
			if ($meta['bytes'] !== $length || !rewind($stream)) {
				throw new RuntimeException('Incomplete workspace text range.');
			}
			$bytes = stream_get_contents($stream, $length);
			if ($bytes === false || strlen($bytes) !== $length) {
				throw new RuntimeException('Incomplete workspace text range.');
			}
			return ['path' => $path, 'etag' => $info['etag'], 'next_offset' => $offset + $length, 'complete' => $offset + $length === $info['size_bytes']] + $this->textResult($bytes);
		} finally {
			fclose($stream);
		}
	}

	private function write(IWorkspaceStorage $storage, string $path, string $content, ?string $etag): array {
		$stream = fopen('php://temp/maxmemory:65536', 'w+b');
		if ($stream === false) {
			throw new RuntimeException('Cannot open workspace text stream.');
		}
		try {
			if (fwrite($stream, $content) !== strlen($content) || !rewind($stream)) {
				throw new RuntimeException('Cannot write workspace text stream.');
			}
			return $storage->writeFromStream($path, $stream, strlen($content), $etag);
		} finally {
			fclose($stream);
		}
	}

	private function delete(IWorkspaceStorage $storage, string $path, array $args): array {
		$recursive = $args['recursive'] ?? false;
		if (!is_bool($recursive)) {
			throw new InvalidArgumentException('Invalid recursive flag.');
		}
		$storage->deleteWithRevision($path, $this->string($args, 'expected_etag'), $recursive);
		return ['deleted' => true, 'path' => $path];
	}
}

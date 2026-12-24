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

namespace Base3\MissionBay\Service;

use Base3\AssistantFoundation\Api\IAgentConversationMemory;
use Base3\MissionBay\Dto\WorkspaceBinding;
use Base3\AssistantFoundation\Api\IAgentConversationRuntimeService;
use Base3\AssistantFoundation\Dto\AgentConversation;
use Base3\AssistantFoundation\Dto\AgentConversationRequest;
use Base3\AssistantFoundation\Dto\AgentConversationState;
use Base3\AssistantFoundation\Dto\AgentSuspensionScope;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Orchestrator\AgentActionFingerprint;
use Base3\MissionBay\Api\IAgentComponentPresetMaterializer;
use Base3\MissionBay\Profile\AgentMemoryProfileResolver;

/**
 * MissionBay runtime access to the one configured conversation memory.
 */
final class AgentConversationService implements IAgentConversationRuntimeService, \Base3\AssistantFoundation\Api\IAgentConversationWorkspaceService {

	private const ASSISTANT_NODE_ID = 'assistant';

	public function __construct(
		private readonly AgentMemoryProfileResolver $memoryProfileResolver,
		private readonly IAgentComponentPresetMaterializer $presetMaterializer,
		private readonly IStateStore $stateStore,
		private readonly AgentActionFingerprint $fingerprint,
		private readonly ConversationWorkspaceLifecycle $workspaceLifecycle
	) {}

	public static function getName(): string {
		return 'missionbayagentconversationservice';
	}

	public static function getRuntimeId(): string {
		return 'missionbay';
	}

	/**
	 * Resolve only existing, explicitly authorized conversations, never an implicit active chat.
	 */
	public function bindWorkspace(AgentConversationRequest $request, string $conversationId, bool $create = true): WorkspaceBinding {
		$serviceId = $request->getAgentConfiguration()['workspace_service'] ?? '';
		if (!is_string($serviceId) || $serviceId === '' || $conversationId === '') {
			throw new \RuntimeException('Conversation workspace is not configured.');
		}
		$channel = (string)($request->getContext()['conversation_channel_id'] ?? '');
		$expiresAt = null;
		if (trim((string)($request->getAgentConfiguration()['memory_profile'] ?? '')) === '') {
			$this->requireSessionScope($request, $conversationId);
			$expiresAt = $request->getContext()['host_conversation_expires_at'];
			$exists = static fn(): bool => true;
		} else {
			[$memory] = $this->resolveMemory($request);
			$exists = fn(): bool => $memory->getConversation($conversationId) instanceof AgentConversation;
		}
		return $this->workspaceLifecycle->bindConversation($channel, $conversationId, $serviceId, $exists, $create, $expiresAt);
	}

	/**
	 * Invoked by the existing scheduled runner execution path, after policy and lock checks.
	 */
	public function bindScheduledWorkspace(AgentConversationRequest $request): WorkspaceBinding {
		$context = $request->getContext();
		$id = $context['scheduled_agent_id'] ?? '';
		$serviceId = $request->getAgentConfiguration()['workspace_service'] ?? '';
		if (!is_string($id) || $id === '' || !is_string($serviceId) || $serviceId === ''
			|| ($context['conversation_channel_id'] ?? '') !== 'scheduled-agent:' . $id
			|| ($context['conversation_id'] ?? '') !== 'scheduled-run:' . $id
			|| ($context['agent_suspension_subject'] ?? '') !== 'scheduled-agent:' . $id) {
			throw new \RuntimeException('Verified scheduled agent identity required.');
		}
		return $this->workspaceLifecycle->bindScheduledAgent($id, $serviceId);
	}

	private function requireSessionScope(AgentConversationRequest $request, string $conversationId): void {
		$scope = $request->getContext()['host_conversation_scope'] ?? null;
		if (!$scope instanceof \Base3\AssistantFoundation\Dto\AgentConversationScope
			|| $scope->getOwnerType() !== $scope::OWNER_SESSION
			|| $scope->getChannelId() !== ($request->getContext()['conversation_channel_id'] ?? '')
			|| $scope->getConversationId() !== $conversationId || $conversationId === ''
			|| !is_int($request->getContext()['host_conversation_expires_at'] ?? null)
			|| $request->getContext()['host_conversation_expires_at'] <= time()) {
			throw new \RuntimeException('Verified host conversation identity required.');
		}
	}

	public function workspaceAction(AgentConversationRequest $request, string $conversationId, string $action, array $arguments = [], mixed $stream = null): array {
		if ($action === 'release') {
			if (trim((string)($request->getAgentConfiguration()['memory_profile'] ?? '')) !== '') {
				throw new \RuntimeException('Session workspace release unavailable.');
			}
			$this->requireSessionScope($request, $conversationId);
			$this->workspaceLifecycle->deleteConversation((string)$request->getContext()['conversation_channel_id'], $conversationId, true, static function(): void {});
			return ['released' => true];
		}
		$area = $arguments['area'] ?? 'output';
		if (!in_array($area, ['input', 'output'], true)
			|| ($area === 'input' && !in_array($action, ['list', 'download', 'delete'], true))
			|| ($action === 'delete' && $area !== 'input')) {
			throw new \InvalidArgumentException('Invalid conversation workspace area.');
		}
		$permission = match ($action) {
			'list', 'download' => 'read',
			'upload', 'delete' => 'write',
			'install', 'install_artifact' => 'install',
			default => throw new \InvalidArgumentException('Unsupported conversation workspace action.')
		};
		$binding = $this->bindWorkspace(
			$request,
			$conversationId,
			!in_array($action, ['download', 'delete'], true)
		);
		$provider = $this->workspaceLifecycle->access($binding, $permission);
		$workspace = $binding->workspace;
		$protocol = \Base3\MissionBay\Workspace\WorkspaceProtocol::class;
		if ($area === 'input') {
			$storage = $provider->openStorage($workspace);
			if ($action === 'list') {
				$page = $storage->listPage('input', $arguments['cursor'] ?? null, 50, true);
				$items = [];
				foreach ($page['items'] as $item) {
					if (!str_starts_with($item['path'], 'input/')) {
						throw new \RuntimeException('Unexpected input file path.');
					}
					if ($item['type'] === 'file') {
						$items[] = [
							'path' => $item['path'],
							'filename' => substr($item['path'], strlen('input/')),
							'size_bytes' => $item['size_bytes'],
							'etag' => $item['etag']
						];
					}
				}
				return ['items' => $items, 'next_cursor' => $page['next_cursor'], 'limit' => $page['limit']];
			}
			$path = $protocol::file($arguments['path'] ?? '');
			$etag = $protocol::etag($arguments['etag'] ?? '');
			if (!str_starts_with($path, 'input/')) {
				throw new \InvalidArgumentException('Invalid input file path.');
			}
			if ($action === 'delete') {
				// The storage owner atomically checks the exact listed ETag and regular file type.
				$storage->deleteWithRevision($path, $etag);
				return ['deleted' => true, 'path' => $path];
			}
			if (!is_resource($stream)) {
				throw new \InvalidArgumentException('Invalid input file download.');
			}
			$file = $storage->stat($path);
			if ($file === null || $file['type'] !== 'file' || !hash_equals($file['etag'], $etag)) {
				throw new \RuntimeException('Input file revision changed.');
			}
			$transfer = $storage->readToStream($path, $stream, null, null, $etag);
			if ($transfer['bytes'] !== $file['size_bytes'] || $transfer['etag'] !== $etag) {
				throw new \RuntimeException('Input file transfer mismatch.');
			}
			return ['name' => basename($path), 'size_bytes' => $transfer['bytes']];
		}
		if ($action === 'list') {
			$page = $provider->listArtifacts($workspace, $arguments['cursor'] ?? null, 50);
			$sandbox = $provider->getSandbox($workspace->sandbox);
			$page['catalog_etag'] = $sandbox['catalog_etag'];
			// Only the information required by the host UI is returned.
			$page['items'] = array_map(static fn(array $item): array => array_intersect_key($item, array_flip(['id','source_path','filename','size_bytes','sha256','etag','expires_at','label'])), $page['items']);
			return $page;
		}
		if ($action === 'upload' || $action === 'install') {
			$length = $arguments['length'] ?? null;
			if (!is_resource($stream) || !is_int($length) || $length < 0) {
				throw new \InvalidArgumentException('Invalid workspace file stream.');
			}
			if ($action === 'install') {
				$provider->installSkill($workspace->sandbox, $stream, $length, $protocol::etag($arguments['catalog_etag']), $protocol::uuid());
				return ['installed' => true];
			}
			$name = $arguments['name'] ?? '';
			if (!is_string($name) || str_contains($name, '/')) {
				throw new \InvalidArgumentException('Invalid input file name.');
			}
			$path = $protocol::file('input/' . $name);
			$file = $provider->openStorage($workspace)->writeFromStream($path, $stream, $length);
			return array_intersect_key($file, array_flip(['path','name','size_bytes','etag']));
		}
		$id = $protocol::id($arguments['artifact_id'] ?? '');
		$artifact = $provider->getArtifact($workspace, $id);
		if ($action === 'install_artifact') {
			if (!hash_equals((string)$artifact['sha256'], (string)($arguments['sha256'] ?? ''))) {
				throw new \RuntimeException('Artifact revision changed.');
			}
			$provider->installSkillArtifact($workspace, $id, $artifact['sha256'], $protocol::etag($arguments['catalog_etag']), $protocol::uuid());
			return ['installed' => true];
		}
		if (!is_resource($stream) || !hash_equals((string)$artifact['etag'], (string)($arguments['etag'] ?? ''))) {
			throw new \RuntimeException('Artifact revision changed.');
		}
		$transfer = $provider->downloadArtifact($workspace, $id, $stream, null, $artifact['etag']);
		if ($transfer['bytes'] !== $artifact['size_bytes']) {
			throw new \RuntimeException('Artifact length mismatch.');
		}
		return ['name' => $artifact['filename'], 'size_bytes' => $transfer['bytes']];
	}

	public function getState(AgentConversationRequest $request, string $conversationId = ''): AgentConversationState {
		[$memory, $nodeId, $warnings] = $this->resolveMemory($request);
		return $this->buildState($memory, $nodeId, $warnings, $conversationId);
	}

	public function createConversation(
		AgentConversationRequest $request,
		?string $conversationId = null,
		string $title = '',
		string $titleSource = AgentConversation::TITLE_SOURCE_TEMPORARY,
		string $openingMessage = ''
	): AgentConversationState {
		[$memory, $nodeId, $warnings] = $this->resolveMemory($request);
		$conversation = $memory->createConversation(
			$conversationId,
			$title,
			$titleSource,
			$openingMessage
		);

		return $this->buildState($memory, $nodeId, $warnings, $conversation->getId());
	}

	public function activateConversation(AgentConversationRequest $request, string $conversationId): AgentConversationState {
		[$memory, $nodeId, $warnings] = $this->resolveMemory($request);
		$memory->activateConversation($conversationId);

		return $this->buildState($memory, $nodeId, $warnings, $conversationId, false);
	}

	public function renameConversation(
		AgentConversationRequest $request,
		string $conversationId,
		string $title,
		string $titleSource = AgentConversation::TITLE_SOURCE_MANUAL
	): AgentConversationState {
		[$memory, $nodeId, $warnings] = $this->resolveMemory($request);
		$memory->renameConversation($conversationId, $title, $titleSource);

		return $this->buildState($memory, $nodeId, $warnings, $conversationId);
	}

	public function deleteConversation(AgentConversationRequest $request, string $conversationId): AgentConversationState {
		[$memory, $nodeId, $warnings] = $this->resolveMemory($request);
		// Consent is tied to the same trusted conversation scope, and must be
		// withdrawn when the conversation itself is removed.
		$vars = $request->getContext();
		$scope = AgentSuspensionScope::forConversation(
			trim((string)($vars['conversation_channel_id'] ?? '')),
			$conversationId,
			trim((string)($vars['agent_suspension_subject'] ?? ''))
		);
		$prefix = $this->fingerprint->conversationApprovalPrefix($scope);
		if ($prefix !== '') {
			foreach ($this->stateStore->listKeys($prefix) as $key) {
				$this->stateStore->delete($key);
			}
		}
		if ($memory->getConversation($conversationId) instanceof AgentConversation) {
			$this->workspaceLifecycle->deleteConversation(
				trim((string)($vars['conversation_channel_id'] ?? '')),
				$conversationId,
				($request->getAgentConfiguration()['workspace_service'] ?? '') !== '',
				fn() => $memory->deleteConversation($conversationId)
			);
		} else {
			$memory->deleteConversation($conversationId);
		}

		return $this->buildState($memory, $nodeId, $warnings);
	}

	public function appendMessage(
		AgentConversationRequest $request,
		string $conversationId,
		array $message
	): AgentConversationState {
		[$memory, $nodeId, $warnings] = $this->resolveMemory($request);
		$conversationId = trim($conversationId);
		if ($conversationId === '') {
			throw new \InvalidArgumentException('Conversation id is required when appending a message.');
		}

		$memory->activateConversation($conversationId);
		$memory->appendNodeHistory($nodeId, $this->normalizeMessage($message));

		return $this->buildState($memory, $nodeId, $warnings, $conversationId, false);
	}

	public function touchConversation(AgentConversationRequest $request, string $conversationId): AgentConversationState {
		[$memory, $nodeId, $warnings] = $this->resolveMemory($request);
		$memory->touchConversation($conversationId);

		return $this->buildState($memory, $nodeId, $warnings, $conversationId, false);
	}

	/**
	 * @return array{0:IAgentConversationMemory,1:string,2:array<int,string>}
	 */
	private function resolveMemory(AgentConversationRequest $request): array {
		$configuration = $request->getAgentConfiguration();
		$profileId = $this->normalizeTechnicalId((string)($configuration['memory_profile'] ?? ''));
		if ($profileId === '') {
			throw new \RuntimeException('Agent conversation access requires a configured memory_profile.');
		}

		$components = $this->memoryProfileResolver->resolveComponents($profileId);
		if (count($components) !== 1) {
			throw new \RuntimeException('Agent conversation access requires exactly one conversation memory.');
		}

		$presetId = trim((string)($components[0]['preset'] ?? ''));
		if ($presetId === '') {
			throw new \RuntimeException('Memory profile contains no usable conversation-memory preset.');
		}

		$contextVars = $request->getContext();
		unset($contextVars['conversation_id']);
		$channelId = trim((string)($contextVars['conversation_channel_id'] ?? ''));
		if ($channelId === '') {
			throw new \RuntimeException('Agent conversation access requires context variable conversation_channel_id.');
		}
		$contextVars['source'] = 'agent-conversation-service';

		$context = $this->presetMaterializer->createContext($contextVars);
		$materialization = $this->presetMaterializer->materialize($presetId, $context);
		$memory = $materialization->getMemory();
		if (!$memory instanceof IAgentConversationMemory) {
			throw new \RuntimeException('Configured memory profile did not materialize an IAgentConversationMemory.');
		}

		$nodeId = $request->getNodeId();
		if ($nodeId === '') {
			$nodeId = self::ASSISTANT_NODE_ID;
		}

		return [$memory, $nodeId, $materialization->getWarnings()];
	}

	/**
	 * @param array<int,string> $warnings
	 */
	private function buildState(
		IAgentConversationMemory $memory,
		string $nodeId,
		array $warnings,
		string $conversationId = '',
		bool $activate = true
	): AgentConversationState {
		$conversationId = trim($conversationId);
		$active = null;

		if ($conversationId !== '') {
			$active = $activate
				? $memory->activateConversation($conversationId)
				: $memory->getConversation($conversationId);
			if (!$active instanceof AgentConversation) {
				throw new \RuntimeException('Conversation not found: ' . $conversationId);
			}
		}
		else {
			$active = $memory->getActiveConversation();
			if ($active instanceof AgentConversation) {
				$active = $memory->activateConversation($active->getId());
			}
		}

		$messages = $active instanceof AgentConversation
			? $memory->loadNodeHistory($nodeId)
			: [];

		return new AgentConversationState(
			$memory->listConversations(),
			$active,
			$messages,
			$nodeId,
			array_values(array_unique($warnings))
		);
	}

	/**
	 * @param array<string,mixed> $message @return array<string,mixed>
	 */
	private function normalizeMessage(array $message): array {
		$id = trim((string)($message['id'] ?? ''));
		$role = strtolower(trim((string)($message['role'] ?? '')));
		$content = trim((string)($message['content'] ?? ''));
		if ($id === '' || preg_match('/^[A-Za-z0-9._:-]+$/', $id) !== 1) {
			throw new \InvalidArgumentException('Conversation message requires a valid id.');
		}
		if (!in_array($role, ['user', 'assistant'], true)) {
			throw new \InvalidArgumentException('Conversation message contains an invalid role.');
		}
		if ($content === '') {
			throw new \InvalidArgumentException('Conversation message content must not be empty.');
		}

		return [
			'id' => $id,
			'role' => $role,
			'content' => $content,
			'timestamp' => trim((string)($message['timestamp'] ?? '')),
			'feedback' => $message['feedback'] ?? null
		];
	}

	private function normalizeTechnicalId(string $value): string {
		$value = strtolower(trim($value));
		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}
}

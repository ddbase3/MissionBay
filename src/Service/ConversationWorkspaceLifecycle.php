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

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IWorkspaceService;
use Base3\MissionBay\Dto\SandboxReference;
use Base3\MissionBay\Dto\WorkspaceBinding;
use Base3\MissionBay\Dto\WorkspaceReference;
use Base3\MissionBay\Feature\ConversationWorkspaceFeature;
use Base3\MissionBay\Workspace\WorkspaceProtocol;
use RuntimeException;

/**
 * Host-owned mapping to the existing workspace provider. No technical credential is persisted here.
 */
final class ConversationWorkspaceLifecycle {

	public function __construct(
		private readonly ConfiguredServiceRuntimeResolver $resolver,
		private readonly IAuthorizationService $authorization,
		private readonly IUsermanager $users,
		private readonly IConfiguration $configuration,
		private readonly IStateStore $state
	) {}

	private function authorize(string $ownerId): void {
		$user = $this->users->getUser();
		if ($ownerId === '' || $user === null || (!is_string($user->id) && !is_int($user->id))
			|| (string)$user->id !== $ownerId || !$this->authorization->decide($this->question('access'))->isAllowed()) {
			throw new RuntimeException('Workspace operation denied.');
		}
	}

	/**
	 * Runtime state only: no conversation data, memory configuration or user content is copied.
	 */
	private function stateKey(string $ownerId, string $channel, string $conversationId): string {
		if ($ownerId === '' || $channel === '' || $conversationId === '') {
			throw new RuntimeException('Workspace requires an explicit conversation scope.');
		}
		return 'missionbay.workspace.' . hash('sha256', json_encode([$this->hostNamespace(), $this->authorization->getDefaultAuthority(), 'user', $ownerId, $channel, $conversationId], JSON_THROW_ON_ERROR));
	}

	private function hostNamespace(): string {
		$base = $this->configuration->get('base');
		$url = is_array($base) ? ($base['url'] ?? '') : '';
		if (!is_string($url) || $url === '') {
			throw new RuntimeException('Workspace ownership requires the configured canonical base URL.');
		}
		return $url;
	}

	private function actor(): string {
		$user = $this->users->getUser();
		return $user !== null && (is_string($user->id) || is_int($user->id)) ? (string)$user->id : '';
	}

	/**
	 * Use the existing atomic StateStore lock primitive. No expiring lease can
	 * allow a second request to take over an in-flight allocation. A crashed
	 * request requires operator reconciliation before removing its lock.
	 */
	private function locked(string $key, callable $operation): mixed {
		$lock = $key . '.lock';
		$token = WorkspaceProtocol::uuid();
		if (!$this->state->setIfNotExists($lock, $token)) {
			throw new RuntimeException('Conversation workspace action is already running.');
		}
		$this->state->flush();
		if ($this->state->get($lock) !== $token) {
			throw new RuntimeException('Workspace requires persistent atomic runtime state.');
		}
		try {
			return $operation();
		} finally {
			$this->state->delete($lock);
			$this->state->flush();
		}
	}

	/**
	 * @param callable():bool $exists The existing memory service's scoped existence check.
	 * @throws \Throwable Denial, missing conversation, concurrent mutation or provider failure.
	 */
	public function bindConversation(string $channel, string $conversationId, string $serviceId, callable $exists, bool $create, ?int $expiresAt = null): WorkspaceBinding {
		$ownerId = $this->actor();
		$this->authorize($ownerId);
		$key = $this->stateKey($ownerId, $channel, $conversationId);
		return $this->bindScope($key, $ownerId, 'user:' . $ownerId, $serviceId, $exists, $create, $expiresAt);
	}

	/**
	 * Scheduled runner and its approved resume use the same job-owned workspace, never a user's files.
	 */
	public function bindScheduledAgent(string $agentId, string $serviceId): WorkspaceBinding {
		if (!preg_match('/^[a-z0-9._-]+$/D', $agentId)) throw new RuntimeException('Invalid scheduled agent identity.');
		$actor = $this->actor();
		$this->authorize($actor);
		$key = 'missionbay.workspace.' . hash('sha256', json_encode([$this->hostNamespace(), $this->authorization->getDefaultAuthority(), 'scheduled-agent', $agentId], JSON_THROW_ON_ERROR));
		return $this->bindScope($key, $actor, 'scheduled-agent:' . $agentId, $serviceId, static fn(): bool => true, true, null, true);
	}

	private function bindScope(string $key, string $actor, string $owner, string $serviceId, callable $exists, bool $create, ?int $expiresAt = null, bool $renewOnUse = false): WorkspaceBinding {
		return $this->locked($key, function() use ($key, $exists, $actor, $owner, $serviceId, $create, $expiresAt, $renewOnUse): WorkspaceBinding {
			if (!$exists()) throw new RuntimeException('Conversation not found.');
			$record = $this->state->get($key);
			if ($record === null) {
				if (!$create) throw new RuntimeException('Conversation has no allocated workspace.');
				$record = $this->prepare($serviceId, $actor, $owner, $key, $expiresAt);
				$this->persist($key, $record);
			}
			if (!is_array($record) || (!$create && !isset($record['workspace']))) {
				throw new RuntimeException('Conversation workspace allocation is not complete.');
			}
			$complete = $this->provision($record, $serviceId, $actor, $renewOnUse);
			if ($complete !== $record) $this->persist($key, $complete);
			return $this->binding($complete, $actor);
		});
	}

	private function persist(string $key, array $record): void {
		$this->state->set($key, $record);
		$this->state->flush();
		if ($this->state->get($key) !== $record) throw new RuntimeException('Workspace allocation state was not persisted.');
	}

	/**
	 * Serialize remote cleanup with the existing conversation deletion. Memory
	 * without a workspace and anonymous memory do not require a provider.
	 */
	public function deleteConversation(string $channel, string $conversationId, bool $enabled, callable $delete): void {
		$owner = $this->actor();
		if ($owner === '' || $channel === '' || $conversationId === '') {
			$delete();
			return;
		}
		$base = $this->configuration->get('base');
		if (!$enabled && (!is_array($base) || empty($base['url']))) {
			$delete();
			return;
		}
		$key = $this->stateKey($owner, $channel, $conversationId);
		if (!$enabled && !$this->state->has($key) && !$this->state->has($key . '.lock')) {
			$delete();
			return;
		}
		$this->locked($key, function() use ($key, $delete, $owner): void {
			$record = $this->state->get($key);
			if ($record !== null) {
				if (!is_array($record)) throw new RuntimeException('Invalid workspace allocation record.');
				$this->authorize($owner);
				$this->erase($record);
			}
			$delete();
			$this->state->delete($key);
			$this->state->flush();
		});
	}

	private function question(string $operation): AuthorizationRequest {
		return new AuthorizationRequest(
			$this->authorization->getDefaultAuthority(),
			Permission::for('feature', ConversationWorkspaceFeature::getName()),
			parameters: ['operation' => $operation]
		);
	}

	private function provider(string $serviceId): IWorkspaceService {
		$service = $this->resolver->resolve('service-workspace', $serviceId, 'workspace', 'workspace_service', IWorkspaceService::class);
		if (!$service instanceof IWorkspaceService) {
			throw new RuntimeException('Workspace provider unavailable.');
		}
		return $service;
	}

	public function access(WorkspaceBinding $binding, string $operation): IWorkspaceService {
		$binding->requireAllowed($operation, $this->authorization);
		return $this->provider($binding->workspace->sandbox->serviceId);
	}

	private function prepare(string $serviceId, string $ownerId, string $ownerReference, string $conversationKey, ?int $expiresAt): array {
		$this->authorize($ownerId);
		$info = $this->provider($serviceId)->getInfo();
		$namespace = $this->hostNamespace();
		$retention = $info['idempotency_retention_seconds'] ?? null;
		if (!is_int($retention) || $retention < 120) {
			throw new RuntimeException('Workspace provider does not advertise sufficient idempotency retention.');
		}
		$record = [
			'service' => $serviceId,
			'instance' => $info['provider_instance_id'],
			'owner' => hash('sha256', json_encode([$namespace, $this->authorization->getDefaultAuthority(), $ownerReference], JSON_THROW_ON_ERROR)),
			'conversation' => hash('sha256', $conversationKey),
			'sandbox_key' => WorkspaceProtocol::uuid(),
			'workspace_key' => WorkspaceProtocol::uuid(),
			'retry_until' => time() + $retention - 60
		];
		if ($expiresAt !== null) {
			$ttl = $expiresAt - time();
			if ($ttl <= 0) throw new RuntimeException('Session workspace lifetime has ended.');
			$maximum = $info['limits']['max_workspace_ttl_seconds'] ?? $ttl;
			if (!is_int($maximum) || $maximum <= 0) throw new RuntimeException('Invalid workspace lifetime limit.');
			$record['ttl_seconds'] = min($ttl, $maximum);
			$record['retry_until'] = min($record['retry_until'], $expiresAt);
		}
		return $record;
	}

	private function provision(array $record, string $serviceId, string $ownerId, bool $renewOnUse): array {
		$this->authorize($ownerId);
		if (($record['service'] ?? null) !== $serviceId) {
			throw new RuntimeException('Workspace provider changed; existing conversation must retain its provider.');
		}
		$provider = $this->provider($serviceId);
		if (isset($record['workspace'])) {
			$workspace = $this->reference($record);
			$info = $provider->getWorkspace($workspace);
			if (($info['status'] ?? null) !== 'ready') {
				throw new RuntimeException('Conversation workspace is not ready.');
			}
			if ($renewOnUse) {
				$ttl = $record['renewal_ttl_seconds'] ?? null;
				$expiration = strtotime((string)($info['expires_at'] ?? ''));
				$maximum = $info['effective_limits']['max_workspace_ttl_seconds'] ?? null;
				if (!is_int($ttl) || $ttl <= 0 || $expiration === false || $expiration <= time() || !is_int($maximum) || $maximum <= 0) {
					throw new RuntimeException('Scheduled workspace has no valid remaining lifetime.');
				}
				$ttl = min($ttl, $maximum);
				if ($expiration - time() <= max(1, min(86400, intdiv($ttl, 10)))) {
					$renewed = $provider->updateWorkspace($workspace, ['ttl_seconds' => $ttl], WorkspaceProtocol::etag($info['etag']));
					if (($renewed['status'] ?? '') !== 'ready' || strtotime((string)($renewed['expires_at'] ?? '')) <= $expiration) {
						throw new RuntimeException('Workspace lifetime renewal was not confirmed.');
					}
				}
			}
			return $record;
		}
		if (!is_int($record['retry_until'] ?? null) || time() >= $record['retry_until']) {
			throw new RuntimeException('Workspace allocation can no longer be replayed safely; operator reconciliation required.');
		}
		$sandbox = $provider->createSandbox($record['instance'], $record['owner'], $record['sandbox_key']);
		$ref = new SandboxReference($serviceId, $record['instance'], $sandbox['id']);
		$request = ['client_reference' => $record['conversation']];
		if (isset($record['ttl_seconds'])) $request['ttl_seconds'] = $record['ttl_seconds'];
		$workspace = $provider->createWorkspace($ref, $request, $record['workspace_key']);
		$record['sandbox'] = $ref->sandboxId;
		$record['workspace'] = $workspace['id'];
		if ($renewOnUse) {
			$created = strtotime((string)($workspace['created_at'] ?? ''));
			$expiration = strtotime((string)($workspace['expires_at'] ?? ''));
			if ($created === false || $expiration === false || $expiration <= $created) {
				throw new RuntimeException('Provider did not return a valid scheduled workspace lifetime.');
			}
			$record['renewal_ttl_seconds'] = $expiration - $created;
		}
		$this->reference($record);
		return $record;
	}

	private function binding(array $record, string $ownerId): WorkspaceBinding {
		$this->authorize($ownerId);
		$requests = [];
		foreach (['read', 'write', 'execute', 'publish', 'skills', 'install'] as $operation) {
			$requests[$operation] = $this->question($operation);
		}
		return new WorkspaceBinding($this->reference($record), $requests, $this->users, $ownerId);
	}

	private function reference(array $record): WorkspaceReference {
		return new WorkspaceReference(
			new SandboxReference($record['service'], $record['instance'], $record['sandbox']),
			$record['workspace']
		);
	}

	private function erase(array $record): void {
		if (!isset($record['workspace'])) {
			throw new RuntimeException('Unresolved workspace allocation must be reconciled before conversation deletion.');
		}
		$workspace = $this->reference($record);
		$provider = $this->provider($workspace->sandbox->serviceId);
		$operation = $provider->deleteWorkspace($workspace);
		$deadline = microtime(true) + 10;
		do {
			if (($operation['status'] ?? null) === 'completed') {
				return;
			}
			if (!in_array($operation['status'] ?? null, ['queued', 'running'], true)) {
				throw new RuntimeException('Workspace cleanup failed.');
			}
			usleep(200000);
			$operation = $provider->getOperation($workspace->sandbox, $operation['id']);
		} while (microtime(true) < $deadline);
		throw new RuntimeException('Workspace cleanup is still pending; retry conversation deletion.');
	}
}

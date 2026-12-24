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

namespace Base3\MissionBay\Resource\Extractor\EmbeddingQueue;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\MissionBay\Api\IAgentContentExtractor;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Dto\AgentContentItem;
use Base3\MissionBay\Resource\AbstractAgentResource;
use Base3\AssistantFoundation\Api\IEmbeddingContentProvider;
use Base3\AssistantFoundation\Dto\ContentUnitDto;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;

final class EmbeddingQueueExtractorAgentResource extends AbstractAgentResource implements IAgentContentExtractor {

	private const DEFAULT_CLAIM_LIMIT = 5;
	private const LOCK_MINUTES = 10;
	private const MAX_ATTEMPTS = 5;

	/**
	 * canonical delete/replace key
	 */
	private const META_CONTENT_UUID = 'content_uuid';

	/**
	 * explicit filterable content type (indexed top-level as payload.type)
	 */
	private const META_TYPE = 'type';

	private int $claimLimit = self::DEFAULT_CLAIM_LIMIT;
	private string $collectionKey = '';
	private string $orchestratorId = '';
	private string $claimToken = '';

	public function __construct(
		private readonly IDatabase $db,
		private readonly IAgentConfigValueResolver $resolver,
		private readonly IClassMap $classMap,
		private readonly IEmbeddingFlowDefinitionFactory $flowDefinitionFactory,
		private readonly IEmbeddingOrchestratorConfigRepository $orchestrators,
		private readonly IStateStore $state,
		?string $id = null
	) {
		parent::__construct($id);
	}

	public static function getName(): string {
		return 'embeddingqueueextractoragentresource';
	}

	public function getDescription(): string {
		return 'Claims embedding jobs from base3_embedding_job and returns AgentContentItem work units.';
	}

	public function setConfig(array $config): void {
		parent::setConfig($config);

		$value = $this->resolver->resolveValue($config['claim_limit'] ?? self::DEFAULT_CLAIM_LIMIT);
		$limit = (int)$value;

		if ($limit <= 0) {
			$limit = self::DEFAULT_CLAIM_LIMIT;
		}

		$this->claimLimit = $limit;

		$collectionKey = trim((string)$this->resolver->resolveValue($config['collection_key'] ?? ''));
		if($collectionKey === '') {
			throw new \InvalidArgumentException('collection_key is required for the embedding queue extractor.');
		}

		$orchestratorId = (string)$this->resolver->resolveValue($config['orchestrator_id'] ?? '');
		if (!preg_match('/^[a-z0-9._-]{1,190}$/D', $orchestratorId)) {
			throw new \InvalidArgumentException('orchestrator_id is required for the embedding queue extractor.');
		}
		$this->orchestratorId = $orchestratorId;
		$this->collectionKey = $collectionKey;
		$this->claimToken = '';
	}

	public function extract(IAgentContext $context): array {
		$this->db->connect();
		if (!$this->db->connected()) {
			return [];
		}

		if ($this->orchestratorId === '' || $this->collectionKey === '') {
			throw new \RuntimeException('The embedding queue extractor has no explicit scope.');
		}
		$config = $this->orchestrators->getConfig($this->orchestratorId);
		if (($config['collection_key'] ?? '') !== $this->collectionKey || !($config['enabled'] ?? false)) {
			throw new \RuntimeException('Embedding queue scope does not match an enabled orchestrator.');
		}
		if (!is_array($config['filters'] ?? null)) throw new \RuntimeException('Embedding filter configuration not migrated.');
		$selection = EmbeddingFilterEvaluator::selectionHash($config);
		$prefix = 'missionbay.embedding.enqueue.' . $this->orchestratorId . '.';
		if ((string)$this->state->get($prefix . 'scan_selection', '') !== $selection) return [];
		$scanToken = null;
		if ((string)$this->state->get($prefix . 'completed_selection', '') !== $selection) {
			// Before a changed selection has completed, only upserts already
			// reconciled by its current scan can be claimed. Old jobs and deletes
			// wait for the existing authoritative reconciliation, not the worker.
			$scanToken = (string)$this->state->get($prefix . 'scan_started_at', '');
			if (!preg_match('/^[a-f0-9]{32}$/D', $scanToken)) return [];
		}
		$source = $this->flowDefinitionFactory->resolveSourceForCollection($this->collectionKey);
		$providers = $this->getProvidersByKind($source);
		$this->claimToken = bin2hex(random_bytes(16));
		$ids = $this->claimJobIds($this->claimLimit, $scanToken);
		if (!$ids) {
			return [];
		}

		$jobs = $this->loadClaimedJobs($ids);
		if (!$jobs) {
			return [];
		}

		$out = [];

		foreach ($jobs as $job) {
			$jobType = strtolower((string)($job['job_type'] ?? ''));
			if ($jobType !== 'upsert' && $jobType !== 'delete') {
				$this->failFromJobRow($job, "Extractor: unsupported job_type '{$jobType}'", false);
				continue;
			}

			$jobId = (int)($job['job_id'] ?? 0);
			$kind = trim((string)($job['source_kind'] ?? ''));

			// content_id/content_uuid is validated in buildItemFromJob(); here we only enforce minimal invariants
			if ($jobId <= 0 || $kind === '') {
				$this->failFromJobRow($job, 'Extractor: missing job_id/source_kind', false);
				continue;
			}

			try {
				$item = $this->buildItemFromJob($job, $providers, $source);
			} catch (\Throwable $e) {
				$this->failFromJobRow($job, 'Extractor: source payload failed: ' . $e->getMessage(), true);
				continue;
			}
			if ($item === null) {
				$this->failFromJobRow($job, 'Extractor: missing provider/payload', true);
				continue;
			}

			$out[] = $item;
		}

		return $out;
	}

	public function ack(AgentContentItem $item, array $result = []): void {
		$this->db->connect();
		if (!$this->db->connected()) {
			return;
		}

		$jobId = (int)$item->id;
		if ($jobId <= 0) {
			return;
		}

		if ($item->collectionKey !== $this->collectionKey) {
			throw new \InvalidArgumentException('Embedding acknowledgement collection does not match the active claim.');
		}
		$uuidHex = $item->isDelete() ? strtoupper(trim((string)($item->metadata[self::META_CONTENT_UUID] ?? ''))) : '';
		if ($item->isDelete()) {
			$this->claimCondition();
			if (!$this->isHex32($uuidHex)) throw new \InvalidArgumentException('Invalid content UUID in delete acknowledgement.');
			$this->markDeleteDone($jobId, $uuidHex);
		} else {
			$this->markDone($jobId);
		}
	}

	public function fail(AgentContentItem $item, string $errorMessage, bool $retryHint = true): void {
		$this->db->connect();
		if (!$this->db->connected()) {
			return;
		}

		$jobId = (int)$item->id;
		if ($jobId <= 0) {
			return;
		}

		if ($item->collectionKey !== $this->collectionKey) {
			throw new \InvalidArgumentException('Embedding failure collection does not match the active claim.');
		}
		$attempts = $this->loadAttempts($jobId);
		$this->markFailed($jobId, $attempts, $errorMessage, $retryHint);
	}

	// ---------------------------------------------------------
	// Claiming
	// ---------------------------------------------------------

	/**
	 * Claims only work admitted by the current inventory selection. A partial
	 * scan may release current upserts, but not unverified old jobs or deletes.
	 * Use the same predicate for selection and the atomic claim update.
	 * @param int $limit Maximum jobs to claim.
	 * @param string|null $scanToken Existing active scan token, or null after reconciliation.
	 * @return list<int> Candidate job IDs; loadClaimedJobs verifies the actual claim.
	 */
	private function claimJobIds(int $limit, ?string $scanToken): array {
		$joins = "LEFT JOIN base3_embedding_job r
			ON r.orchestrator_id = j.orchestrator_id AND r.source_kind = j.source_kind
			AND r.source_int_id = j.source_int_id AND r.job_type = 'refresh' AND r.state = 'pending'";
		$condition = "j.orchestrator_id = '" . $this->esc($this->orchestratorId) . "'
			AND j.state = 'pending'
			AND j.job_type IN ('upsert','delete')
			AND (j.locked_until IS NULL OR j.locked_until < NOW())
			AND r.job_id IS NULL";
		if ($scanToken !== null) {
			$joins .= " INNER JOIN base3_embedding_seen s
				ON s.orchestrator_id = j.orchestrator_id AND s.content_id = j.content_id
				AND s.source_kind = j.source_kind";
			$condition .= " AND j.job_type = 'upsert'
				AND s.inventory_scan_token = '" . $this->esc($scanToken) . "'
				AND s.missing_since IS NULL AND s.deleted_at IS NULL
				AND s.last_seen_version = j.source_version
				AND COALESCE(s.last_seen_version_token, '') = j.source_version_token";
		}
		$rows = $this->queryAll(
			"SELECT j.job_id FROM base3_embedding_job j $joins
			 WHERE $condition
			 ORDER BY j.priority DESC, j.job_id ASC LIMIT " . $limit
		);
		if (!$rows) return [];
		$ids = array_map(static fn($r): int => (int)$r['job_id'], $rows);
		$this->exec(
			"UPDATE base3_embedding_job j $joins
			 SET j.state = 'running',
				 j.locked_until = DATE_ADD(NOW(), INTERVAL " . self::LOCK_MINUTES . " MINUTE),
				 j.attempts = j.attempts + 1,
				 j.claim_token = '" . $this->esc($this->claimToken) . "', j.claimed_at = NOW(),
				 j.updated_at = NOW()
			 WHERE $condition
			   AND j.job_id IN (" . implode(',', $ids) . ")"
		);
		return $ids;
	}

	private function loadClaimedJobs(array $ids): array {
		return $this->queryAll(
			"SELECT
					job_id,
					job_type,
					attempts,
					HEX(content_id) AS content_id_hex,
					source_kind,
					source_locator,
					container_obj_id,
					source_int_id,
					source_version,
					source_version_token
			 FROM base3_embedding_job
			 WHERE job_id IN (" . implode(',', array_map('intval', $ids)) . ")
			   AND orchestrator_id = '" . $this->esc($this->orchestratorId) . "'
			   AND claim_token = '" . $this->esc($this->claimToken) . "'
			   AND state = 'running'"
		);
	}

	// ---------------------------------------------------------
	// Item building
	// ---------------------------------------------------------

	private function buildItemFromJob(array $job, array $providersByKind, IEmbeddingSourceDefinition $source): ?AgentContentItem {
		$jobId = (int)$job['job_id'];
		$jobType = strtolower((string)$job['job_type']);

		$cidHex = strtoupper((string)($job['content_id_hex'] ?? ''));
		$kind = trim((string)($job['source_kind'] ?? ''));
		$locator = trim((string)($job['source_locator'] ?? ''));

		if (!$this->isHex32($cidHex) || $kind === '') {
			return null;
		}

		$contentUuidHex = $cidHex;

		$containerObjId = isset($job['container_obj_id']) ? (int)$job['container_obj_id'] : null;
		if ($containerObjId !== null && $containerObjId <= 0) {
			$containerObjId = null;
		}

		$sourceIntId = isset($job['source_int_id']) ? (int)$job['source_int_id'] : null;
		if ($sourceIntId !== null && $sourceIntId <= 0) {
			$sourceIntId = null;
		}

		$version = trim((string)($job['source_version'] ?? ''));
		$token = trim((string)($job['source_version_token'] ?? '')) ?: null;

		$hash = hash(
			'sha256',
			$this->collectionKey . ':' . $contentUuidHex . ':' . ($version ?: '-') . ':' . ($token ?: '-')
		);

		$meta = [
			self::META_CONTENT_UUID => $contentUuidHex,
			'source_kind' => $kind,
			'source_locator' => $locator ?: null,
			'container_obj_id' => $containerObjId,
			'source_int_id' => $sourceIntId,
			'source_version' => $version ?: null,
			'source_version_token' => $token,
			self::META_TYPE => $kind,
		];

		if ($jobType === 'delete') {
			return new AgentContentItem(
				action: 'delete',
				collectionKey: $this->collectionKey,
				id: (string)$jobId,
				hash: $hash,
				contentType: 'application/x-embedding-job-delete',
				content: '',
				isBinary: false,
				size: 0,
				metadata: $meta
			);
		}

		$provider = $providersByKind[$kind] ?? null;
		if (!$provider) {
			return null;
		}

		$contentPayload = $provider->fetchContent($locator, $containerObjId, $sourceIntId);
		if (!$contentPayload) {
			return null;
		}

		// Enforce indexed title contract
		$title = $contentPayload['title'] ?? null;
		if (is_string($title) && trim($title) !== '') {
			$meta['title'] = trim($title);
		}

		$unit = new ContentUnitDto(
			$source->getSourceSystem(), $kind, $locator, $containerObjId, $sourceIntId,
			is_string($title) ? $title : null, null, $version ?: null, $token
		);
		$payload = $source->getIndexingPayload($provider, $unit, $contentUuidHex, $contentPayload);
		// The queue owns the canonical identity and job metadata. Source metadata cannot replace it.
		$meta += $payload['metadata'];
		$content = $payload['content'];

		$json = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		return new AgentContentItem(
			action: 'upsert',
			collectionKey: $this->collectionKey,
			id: (string)$jobId,
			hash: $hash,
			contentType: $payload['content_type'],
			content: $content,
			isBinary: false,
			size: is_string($json) ? strlen($json) : 0,
			metadata: $meta
		);
	}

	// ---------------------------------------------------------
	// Helpers / state
	// ---------------------------------------------------------

	private function isHex32(string $hex): bool {
		return strlen($hex) === 32 && ctype_xdigit($hex);
	}

	/**
	 * The scope and token are both required, including for acknowledgements.
	 */
	private function claimCondition(string $alias = ''): string {
		if ($this->orchestratorId === '' || $this->claimToken === '') {
			throw new \RuntimeException('No embedding queue claim is active.');
		}
		$prefix = $alias === '' ? '' : $alias . '.';
		return $prefix . "orchestrator_id = '" . $this->esc($this->orchestratorId) . "'"
			. " AND " . $prefix . "claim_token = '" . $this->esc($this->claimToken) . "'"
			. " AND " . $prefix . "state = 'running'";
	}

	private function loadAttempts(int $jobId): int {
		$row = $this->queryOne("SELECT attempts FROM base3_embedding_job WHERE job_id = {$jobId} AND " . $this->claimCondition() . " LIMIT 1");
		return (int)($row['attempts'] ?? 0);
	}

	private function markDone(int $jobId): void {
		$this->exec(
			"UPDATE base3_embedding_job
			 SET state = 'done', locked_until = NULL, claim_token = NULL, updated_at = NOW(), error_message = NULL
			 WHERE job_id = {$jobId} AND job_type = 'upsert' AND " . $this->claimCondition()
		);
	}

	private function markFailed(int $jobId, int $attempts, string $msg, bool $retryHint): void {
		$msg = mb_substr($msg, 0, 4000);
		$final = (!$retryHint) || ($attempts >= self::MAX_ATTEMPTS);

		$this->exec(
			"UPDATE base3_embedding_job
			 SET state = '" . ($final ? 'error' : 'pending') . "',
				 locked_until = NULL, claim_token = NULL,
				 updated_at = NOW(),
				 error_message = '" . $this->esc($msg) . "'
			 WHERE job_id = {$jobId} AND " . $this->claimCondition()
		);
	}

	/**
	 * A delete acknowledgement and its inventory marker change atomically.
	 */
	private function markDeleteDone(int $jobId, string $uuidHex): void {
		$this->exec(
			"UPDATE base3_embedding_job j
			 LEFT JOIN base3_embedding_seen s
			   ON s.orchestrator_id = j.orchestrator_id AND s.content_id = j.content_id
			   AND s.missing_since IS NOT NULL
			 SET j.state = 'done', j.locked_until = NULL, j.claim_token = NULL,
			     j.updated_at = NOW(), j.error_message = NULL,
			     s.deleted_at = NOW(), s.delete_job_id = j.job_id
			 WHERE j.job_id = {$jobId} AND j.job_type = 'delete'
			   AND j.content_id = UNHEX('" . $this->esc($uuidHex) . "') AND " . $this->claimCondition('j')
		);
	}

	private function failFromJobRow(array $job, string $msg, bool $retryHint): void {
		$this->markFailed((int)$job['job_id'], (int)($job['attempts'] ?? 0), $msg, $retryHint);
	}

	/**
	 * @return array<string,IEmbeddingContentProvider>
	 */
	private function getProvidersByKind(IEmbeddingSourceDefinition $source): array {
		$out = [];
		foreach ($this->classMap->getInstancesByInterface(IEmbeddingContentProvider::class) as $provider) {
			if (!$provider instanceof IEmbeddingContentProvider) {
				throw new \RuntimeException('Invalid embedding content provider.');
			}
			if ($provider->getSourceSystem() !== $source->getSourceSystem()) continue;
			$kind = $provider->getSourceKind();
			if ($kind === '' || isset($out[$kind])) {
				throw new \RuntimeException('Duplicate or empty embedding source kind: ' . $kind);
			}
			$out[$kind] = $provider;
		}
		return array_filter($out, static fn(IEmbeddingContentProvider $provider): bool => (bool)$provider->isActive());
	}

	private function exec(string $sql): void {
		$this->db->nonQuery($sql);
		if ($this->db->isError()) throw new \RuntimeException('Embedding queue update failed: ' . $this->db->errorMessage());
	}

	private function queryAll(string $sql): array {
		$rows = $this->db->multiQuery($sql);
		if ($this->db->isError()) throw new \RuntimeException('Embedding queue read failed: ' . $this->db->errorMessage());
		return $rows;
	}

	private function queryOne(string $sql): ?array {
		$row = $this->db->singleQuery($sql);
		if ($this->db->isError()) throw new \RuntimeException('Embedding queue read failed: ' . $this->db->errorMessage());
		return $row;
	}

	private function esc(string $value): string {
		return (string)$this->db->escape($value);
	}
}

<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/

namespace Base3\MissionBay\Service;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\AssistantFoundation\Api\IEmbeddingContentProvider;
use Base3\AssistantFoundation\Dto\ContentCursorDto;
use Base3\AssistantFoundation\Dto\ContentUnitDto;
use Base3\AssistantFoundation\Dto\EmbeddingSourceReference;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Api\IEmbeddingInventoryRunner;

/** Owns the existing queue/inventory reconciliation for all embedding sources. */
final class EmbeddingInventoryRunner implements IEmbeddingInventoryRunner {

	private const MIN_INTERVAL_SECONDS = 900;

	private const CHANGED_BATCH = 5000;
	private const DELETE_BATCH = 2000;

	private const DEFAULT_LAST_RUN_AT = '1970-01-01 00:00:00';
	private const STATE_REQUESTED = 'requested_scan';
	private const STATE_COMPLETED_REQUEST = 'completed_scan_request';
	private const STATE_SCAN_STARTED = 'scan_started_at';
	private const STATE_SCAN_REQUEST = 'scan_request';
	private const STATE_SELECTION = 'scan_selection';

	public function __construct(
		private readonly IDatabase $db,
		private readonly IStateStore $state,
		private readonly IEmbeddingOrchestratorConfigRepository $orchestrators,
		private readonly EmbeddingFilterEvaluator $filterEvaluator,
		private readonly IClassMap $classMap
	) {}

	public function run(string $orchestratorId, IEmbeddingSourceDefinition $source): string {
		$providers = $this->getProviders($source);
		if ($providers === []) return 'Embedding source providers unavailable';
		$config = $this->orchestrators->getConfig($orchestratorId);
		if (!$config['enabled']) return 'Skip (orchestrator disabled)';
		if (empty($config['embedding_preset']) || empty($config['vector_store_preset']) || empty($config['collection_key'])) return 'Embedding orchestrator not configured';
		if (!is_array($config['filters'] ?? null)) return 'Embedding filter configuration not migrated';
		try {
			$filters = $this->filterEvaluator->compile($config['filters'], $source->getSourceSystem());
		} catch (\Throwable $e) {
			return 'Embedding filter configuration invalid: ' . $e->getMessage();
		}
		$selectionHash = $this->selectionHash($config);
		$selectionChanged = (string)$this->state->get($this->stateKeyGlobal($orchestratorId, self::STATE_SELECTION), '') !== $selectionHash;
		$requested = (string)$this->state->get($this->stateKeyGlobal($orchestratorId, self::STATE_REQUESTED), '');
		$completedRequest = (string)$this->state->get($this->stateKeyGlobal($orchestratorId, self::STATE_COMPLETED_REQUEST), '');
		$scanStarted = (string)$this->state->get($this->stateKeyGlobal($orchestratorId, self::STATE_SCAN_STARTED), '');
		$active = $scanStarted !== '' && !$selectionChanged;
		$lastRunAt = (string)$this->state->get($this->stateKeyGlobal($orchestratorId, 'last_run_at'), self::DEFAULT_LAST_RUN_AT);

		if (!$active && !$selectionChanged && $requested === $completedRequest && !$this->shouldRun($lastRunAt)) {
			return 'Skip';
		}

		if (!$active) {
			if ($selectionChanged) $this->stateDelete($this->stateKeyGlobal($orchestratorId, 'completed_selection'));
			$scanStarted = bin2hex(random_bytes(16));
			// Never publish a new scan marker with cursors belonging to the previous scan.
			$this->stateDelete($this->stateKeyGlobal($orchestratorId, self::STATE_SCAN_STARTED));
			foreach ($providers as $provider) {
				$this->stateDelete($this->stateKeyProvider($orchestratorId, $provider, 'cursor'));
				$this->stateDelete($this->stateKeyProvider($orchestratorId, $provider, 'scan_done'));
			}
			$this->state->set($this->stateKeyGlobal($orchestratorId, self::STATE_SCAN_REQUEST), $requested);
			$this->state->set($this->stateKeyGlobal($orchestratorId, self::STATE_SELECTION), $selectionHash);
			$this->state->set($this->stateKeyGlobal($orchestratorId, self::STATE_SCAN_STARTED), $scanStarted);
		}

		$changed = 0;
		$deleted = 0;
		$errors = [];
		$complete = true;


		foreach ($providers as $provider) {
			if ((string)$this->state->get($this->stateKeyProvider($orchestratorId, $provider, 'scan_done'), '') === '1') continue;

			$phase = 'selection';
			try {
				if ($selectionHash !== $this->selectionHash($this->orchestrators->getConfig($orchestratorId))) return 'Embedding filter selection changed; restart inventory';
				$included = $this->filterEvaluator->acceptsSourceKind($provider->getSourceKind(), $filters);
				$finished = true;
				if ($included) {
					if (!$provider->isActive()) {
						// An unavailable provider is not an empty inventory.
						$complete = false;
						continue;
					}
					$phase = 'scan';
					[$numChanged, $finished] = $this->processProviderChanged($orchestratorId, $source, $provider, self::CHANGED_BATCH, $scanStarted, $filters);
					$changed += $numChanged;
					if ($selectionHash !== $this->selectionHash($this->orchestrators->getConfig($orchestratorId))) return 'Embedding filter selection changed; restart inventory';
					$phase = 'missing sources';
					$deleted += $this->processProviderDeletes($orchestratorId, $provider, self::DELETE_BATCH);
				}

				if ($finished) {
					$phase = 'sweep';
					[$numDeleted, $sweepFinished] = $this->sweepUnseen($orchestratorId, $provider->getSourceSystem(), $provider->getSourceKind(), $scanStarted, self::DELETE_BATCH);
					$deleted += $numDeleted;
					if ($sweepFinished) {
						$phase = 'scan completion';
						$this->state->set($this->stateKeyProvider($orchestratorId, $provider, 'scan_done'), '1');
					} else {
						$complete = false;
					}
				} else {
					$complete = false;
				}
			} catch (\Throwable $e) {
				$complete = false;
				// The MasterWorker records the returned status in its existing log.
				// Keep the provider and failure phase with the exception, not just a counter.
				$message = str_replace(["\r", "\n", "\t", "\0"], ' ', $e->getMessage());
				if (preg_match('/^.{0,500}/us', $message, $matches) === 1) {
					$message = $matches[0] . ($matches[0] !== $message ? '...' : '');
				} else {
					$message = 'Exception message is not valid UTF-8.';
				}
				$errors[] = $provider::getName() . ' [' . $phase . ']: ' . $e::class . ': ' . $message;
			}
		}

		if ($selectionHash !== $this->selectionHash($this->orchestrators->getConfig($orchestratorId))) return 'Embedding filter selection changed; restart inventory';
		if ($complete) {
			$this->state->set($this->stateKeyGlobal($orchestratorId, 'completed_selection'), $selectionHash);
			$this->state->set($this->stateKeyGlobal($orchestratorId, 'last_run_at'), $this->now());
			$this->state->set($this->stateKeyGlobal($orchestratorId, self::STATE_COMPLETED_REQUEST),
				(string)$this->state->get($this->stateKeyGlobal($orchestratorId, self::STATE_SCAN_REQUEST), ''));
			$this->stateDelete($this->stateKeyGlobal($orchestratorId, self::STATE_SCAN_REQUEST));
			$this->stateDelete($this->stateKeyGlobal($orchestratorId, self::STATE_SCAN_STARTED));
			foreach ($providers as $provider) {
				$this->stateDelete($this->stateKeyProvider($orchestratorId, $provider, 'scan_done'));
			}
		}

		return 'inventory ' . ($complete ? 'complete' : 'continuing')
			. " - changed:$changed deleted:$deleted providers:" . count($providers)
			. ' errors:' . count($errors) . ' selection_changed:' . (int)$selectionChanged
			. ($errors === [] ? '' : ' | ' . implode(' | ', $errors));
	}

	private function selectionHash(array $config): string {
		return EmbeddingFilterEvaluator::selectionHash($config);
	}

	/** @return IEmbeddingContentProvider[] */
	private function getProviders(IEmbeddingSourceDefinition $source): array {
		$providers = [];
		foreach ($this->classMap->getInstancesByInterface(IEmbeddingContentProvider::class) as $provider) {
			if (!$provider instanceof IEmbeddingContentProvider) {
				throw new \RuntimeException('Invalid embedding inventory provider.');
			}
			if ($provider->getSourceSystem() !== $source->getSourceSystem()) continue;
			$kind = $provider->getSourceKind();
			if ($kind === '' || isset($providers[$kind])) throw new \RuntimeException('Duplicate or empty embedding source kind: ' . $kind);
			$providers[$kind] = $provider;
		}
		return array_values($providers);
	}

	/* ================= Changed ================= */

	/** @return array{int,bool} Number of enqueued upserts and whether the source inventory ended. */
	private function processProviderChanged(string $orchestratorId, IEmbeddingSourceDefinition $source, IEmbeddingContentProvider $provider, int $limit, string $scanToken, array $filters): array {
		$cursor = $this->loadCursor($orchestratorId, $provider);
		$batch = $provider->fetchChanged($cursor, $limit);
		$units = $batch->units;
		$finished = count($units) < $limit;
		if (!$finished && $batch->nextCursor->toString() === $cursor->toString()) {
			throw new \RuntimeException('Content provider did not advance its full-batch cursor.');
		}

		$kind = $provider->getSourceKind();

		$unitByHex = [];
		foreach ($units as $u) {
			if (!$u instanceof ContentUnitDto || $u->sourceSystem !== $provider->getSourceSystem()
				|| $u->sourceKind !== $kind || $u->sourceLocator === '') {
				throw new \RuntimeException('Invalid embedding inventory unit.');
			}
			$hex = $this->contentIdHex($u->sourceSystem, $kind, $u->sourceLocator);
			$unitByHex[$hex] = $u;
		}

		$seenMap = $this->loadSeenMap($orchestratorId, array_keys($unitByHex));
		$changed = 0;

		foreach ($unitByHex as $cidHex => $u) {
			if (!$source->isInventoryUnitIndexable($provider, $u)) continue;

			if (!$this->filterEvaluator->matches(new EmbeddingSourceReference(
				$u->sourceSystem, $kind, $u->sourceLocator,
				$u->containerObjId !== null ? (string)$u->containerObjId : null,
				$u->sourceIntId !== null ? (string)$u->sourceIntId : null
			), $filters)) continue;

			$content = $provider->fetchContent($u->sourceLocator, $u->containerObjId, $u->sourceIntId);
			if ($content === []) {
				continue;
			}

			$version = $this->normalizeVersion($u->contentUpdatedAt);
			$token = $this->stateFingerprint($source, $provider, $u, $content);
			$seen = $seenMap[$cidHex] ?? null;

			if ($seen !== null
				&& (string)($seen['last_seen_version'] ?? '') === $version
				&& (string)($seen['last_seen_version_token'] ?? '') === $token
				&& empty($seen['missing_since'])
				&& empty($seen['deleted_at'])) {
				$this->touchSeen($orchestratorId, $cidHex, $scanToken);
				continue;
			}

			$sourceIntId = $u->sourceIntId !== null && $u->sourceIntId > 0 ? $u->sourceIntId : null;
			$this->db->beginTransaction();
			try {
				$this->insertUpsertJob(
					$orchestratorId,
					$cidHex, $kind, $u->sourceLocator, $u->containerObjId, $sourceIntId, $version, $token
				);
				$this->supersedePendingUpserts($orchestratorId, $cidHex, $kind, $token, $version);
				$this->supersedePendingDeletes($orchestratorId, $cidHex, $kind);
				$this->upsertSeenFromUnit($orchestratorId, $cidHex, $kind, $u, $version, $token, $scanToken);
				$this->db->commit();
			} catch (\Throwable $e) {
				$this->db->rollback();
				throw $e;
			}
			$changed++;
		}

		$this->saveCursor($orchestratorId, $provider, $batch->nextCursor);
		return [$changed, $finished];
	}

	/**
	 * Fingerprints the actual indexed source, not just its modification time.
	 * File bytes are streamed, with native metadata supplied by the source.
	 */
	private function stateFingerprint(IEmbeddingSourceDefinition $source, IEmbeddingContentProvider $provider, ContentUnitDto $unit, array $content): string {
		$nativeValues = $source->getInventoryFingerprintValues($provider, $unit);
		if (!array_is_list($nativeValues)) throw new \RuntimeException('Invalid embedding source fingerprint values.');

		$fileChecksum = null;
		$filePath = $content['meta']['file_path'] ?? null;
		if ($unit->contentVersionToken === null
			&& is_string($filePath) && $filePath !== '' && is_file($filePath) && is_readable($filePath)) {
			$fileChecksum = hash_file('sha256', $filePath);
			if ($fileChecksum === false) {
				throw new \RuntimeException('Unable to fingerprint indexed source file.');
			}
		}

		return hash('sha256', serialize([
			$unit->title,
			$unit->description,
			$unit->contentVersionToken,
			$content,
			$fileChecksum,
			...$nativeValues
		]));
	}

	private function touchSeen(string $orchestratorId, string $cidHex, string $scanToken): void {
		$this->exec("UPDATE base3_embedding_seen
			SET last_seen_at = NOW(), inventory_scan_token = '" . $this->esc($scanToken) . "'
			WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
			  AND content_id = UNHEX('" . $this->esc($cidHex) . "')");
	}

	/** @return array{int,bool} Deletes and whether the sweep has reached its end. */
	private function sweepUnseen(string $orchestratorId, string $sourceSystem, string $kind, string $scanStarted, int $limit): array {
		$rows = $this->queryAll(
			"SELECT HEX(content_id) cid, source_locator, container_obj_id, source_int_id, last_seen_version
			 FROM base3_embedding_seen
			 WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
			   AND source_system = '" . $this->esc($sourceSystem) . "'
			   AND source_kind = '" . $this->esc($kind) . "'
			   AND inventory_scan_token <> '" . $this->esc($scanStarted) . "'
			   AND missing_since IS NULL AND deleted_at IS NULL
			 ORDER BY content_id ASC LIMIT " . (int)$limit
		);

		$deleted = 0;
		foreach ($rows as $r) {
			$cid = strtoupper((string)$r['cid']);
			$containerId = isset($r['container_obj_id']) ? (int)$r['container_obj_id'] : null;
			$sourceIntId = isset($r['source_int_id']) ? (int)$r['source_int_id'] : null;
			$this->db->beginTransaction();
			try {
				$this->insertDeleteJob(
					$orchestratorId,
					$cid, $kind, (string)$r['source_locator'],
					$containerId, $sourceIntId, (string)$r['last_seen_version']
				);
				$this->supersedePendingUpserts($orchestratorId, $cid, $kind);
				$this->markMissing($orchestratorId, $cid);
				$this->db->commit();
			} catch (\Throwable $e) {
				$this->db->rollback();
				throw $e;
			}
			$deleted++;
		}
		return [$deleted, count($rows) < $limit];
	}

	private function loadSeenMap(string $orchestratorId, array $hexIds): array {
		if ($hexIds === []) return [];
		$chunks = array_chunk($hexIds, 800);
		$map = [];

		foreach ($chunks as $chunk) {
			$in = $this->buildUnhexInList($chunk);

			$rows = $this->queryAll(
				"SELECT
						HEX(content_id) cid,
						last_seen_version,
						last_seen_version_token,
						missing_since,
						deleted_at
				 FROM base3_embedding_seen
				 WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
				   AND content_id IN ($in)"
			);

			foreach ($rows as $r) {
				$cid = strtoupper((string)($r['cid'] ?? ''));
				if ($cid !== '' && strlen($cid) === 32) {
					$map[$cid] = $r;
				}
			}
		}

		return $map;
	}

	/* ================= Deletes ================= */

	private function processProviderDeletes(string $orchestratorId, IEmbeddingContentProvider $provider, int $limit): int {
		$missingIds = $provider->fetchMissingSourceIntIds($orchestratorId, $limit);
		if (!$missingIds) {
			return 0;
		}

		$kind = $provider->getSourceKind();

		$ids = [];
		foreach ($missingIds as $id) {
			$id = (int)$id;
			if ($id > 0) {
				$ids[$id] = true;
			}
		}

		if (!$ids) {
			return 0;
		}

		$rows = $this->queryAll(
			"SELECT
					HEX(content_id) cid,
					source_locator,
					container_obj_id,
					source_int_id,
					last_seen_version
			 FROM base3_embedding_seen
			 WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
			   AND source_system = '" . $this->esc($provider->getSourceSystem()) . "'
			   AND source_kind = '" . $this->esc($kind) . "'
			   AND source_int_id IN (" . implode(',', array_map('intval', array_keys($ids))) . ")
			   AND missing_since IS NULL
			   AND deleted_at IS NULL
			 LIMIT " . (int)$limit
		);

		$cnt = 0;

		foreach ($rows as $r) {
			$cid = strtoupper((string)($r['cid'] ?? ''));
			if ($cid === '' || strlen($cid) !== 32) {
				continue;
			}

			$containerObjId = isset($r['container_obj_id']) ? (int)$r['container_obj_id'] : null;
			if ($containerObjId !== null && $containerObjId <= 0) {
				$containerObjId = null;
			}

			$sourceIntId = isset($r['source_int_id']) ? (int)$r['source_int_id'] : null;
			if ($sourceIntId !== null && $sourceIntId <= 0) {
				$sourceIntId = null;
			}

			$this->db->beginTransaction();
			try {
				$this->insertDeleteJob(
					$orchestratorId,
					$cid,
					$kind,
					(string)($r['source_locator'] ?? ''),
					$containerObjId,
					$sourceIntId,
					(string)($r['last_seen_version'] ?? '')
				);
				$this->supersedePendingUpserts($orchestratorId, $cid, $kind);
				$this->markMissing($orchestratorId, $cid);
				$this->db->commit();
			} catch (\Throwable $e) {
				$this->db->rollback();
				throw $e;
			}

			$cnt++;
		}

		return $cnt;
	}

	/* ================= Seen / Jobs ================= */

	private function supersedePendingUpserts(string $orchestratorId, string $cidHex, string $kind, ?string $keepToken = null, ?string $keepVersion = null): void {
		$this->exec(
			"UPDATE base3_embedding_job
			 SET state='superseded', updated_at=NOW()
			 WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
			   AND content_id = UNHEX('" . $this->esc($cidHex) . "')
			   AND source_kind = '" . $this->esc($kind) . "'
			   AND job_type='upsert'
			   AND state IN ('pending', 'error')" . ($keepToken !== null
				? " AND (source_version_token <> '" . $this->esc($keepToken) . "' OR source_version <> '" . $this->esc((string)$keepVersion) . "')"
				: '')
		);
	}

	private function supersedePendingDeletes(string $orchestratorId, string $cidHex, string $kind): void {
		$this->exec(
			"UPDATE base3_embedding_job
			 SET state='superseded', updated_at=NOW()
			 WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
			   AND content_id = UNHEX('" . $this->esc($cidHex) . "')
			   AND source_kind = '" . $this->esc($kind) . "'
			   AND job_type='delete'
			   AND state IN ('pending', 'error')"
		);
	}

	private function upsertSeenFromUnit(string $orchestratorId, string $cidHex, string $kind, ContentUnitDto $u, string $version, ?string $token, string $scanToken): void {
		$this->exec(
			"INSERT INTO base3_embedding_seen
					(orchestrator_id, content_id, source_system, source_kind, source_locator, container_obj_id, source_int_id,
					 last_seen_version, last_seen_version_token, last_seen_at, inventory_scan_token, missing_since, delete_job_id, deleted_at)
			 VALUES
					('" . $this->esc($orchestratorId) . "', UNHEX('" . $this->esc($cidHex) . "'),
					 '" . $this->esc($u->sourceSystem) . "',
					 '" . $this->esc($kind) . "',
					 '" . $this->esc($u->sourceLocator) . "',
					 " . ($u->containerObjId !== null ? (int)$u->containerObjId : "NULL") . ",
					 " . ($u->sourceIntId !== null ? (int)$u->sourceIntId : "NULL") . ",
					 '" . $this->esc($version) . "',
					 " . ($token !== null ? "'" . $this->esc($token) . "'" : "NULL") . ",
					 NOW(),
					 '" . $this->esc($scanToken) . "',
					 NULL,
					 NULL,
					 NULL)
			 ON DUPLICATE KEY UPDATE
					 source_system = VALUES(source_system),
					 source_kind = VALUES(source_kind),
					 source_locator = VALUES(source_locator),
					 container_obj_id = VALUES(container_obj_id),
					 source_int_id = VALUES(source_int_id),
					 last_seen_version = VALUES(last_seen_version),
					 last_seen_version_token = VALUES(last_seen_version_token),
					 last_seen_at = NOW(),
					 inventory_scan_token = VALUES(inventory_scan_token),
					 missing_since = NULL,
					 delete_job_id = NULL,
					 deleted_at = NULL"
		);
	}

	private function insertUpsertJob(
		string $orchestratorId,
		string $cidHex,
		string $kind,
		string $locator,
		?int $containerObjId,
		?int $sourceIntId,
		string $version,
		?string $token
	): void {
		$this->exec(
			"INSERT INTO base3_embedding_job
					(orchestrator_id, content_id, source_kind, source_locator, container_obj_id, source_int_id,
					 source_version, source_version_token,
					 job_type, state, priority, attempts, locked_until, claim_token, claimed_at,
					 created_at, updated_at, error_message)
			 VALUES
					('" . $this->esc($orchestratorId) . "', UNHEX('" . $this->esc($cidHex) . "'),
					 '" . $this->esc($kind) . "',
					 '" . $this->esc($locator) . "',
					 " . ($containerObjId !== null ? (int)$containerObjId : "NULL") . ",
					 " . ($sourceIntId !== null ? (int)$sourceIntId : "NULL") . ",
					 '" . $this->esc($version) . "',
					 " . ($token !== null ? "'" . $this->esc($token) . "'" : "NULL") . ",
					 'upsert','pending',1,0,NULL,NULL,NULL,
					 NOW(),NOW(),NULL)
			 ON DUPLICATE KEY UPDATE
				attempts = IF(state = 'running', attempts, 0),
				locked_until = IF(state = 'running', locked_until, NULL),
				claim_token = IF(state = 'running', claim_token, NULL),
				claimed_at = IF(state = 'running', claimed_at, NULL),
				state = IF(state = 'running', state, 'pending'),
				updated_at = NOW(), error_message = NULL"
		);
	}

	private function insertDeleteJob(
		string $orchestratorId,
		string $cidHex,
		string $kind,
		string $locator,
		?int $containerObjId,
		?int $sourceIntId,
		string $version
	): void {
		if (trim($version) === '') {
			$version = $this->now();
		}

		$this->exec(
			"INSERT INTO base3_embedding_job
					(orchestrator_id, content_id, source_kind, source_locator, container_obj_id, source_int_id,
					 source_version, source_version_token,
					 job_type, state, priority, attempts, locked_until, claim_token, claimed_at,
					 created_at, updated_at, error_message)
			 VALUES
					('" . $this->esc($orchestratorId) . "', UNHEX('" . $this->esc($cidHex) . "'),
					 '" . $this->esc($kind) . "',
					 '" . $this->esc($locator) . "',
					 " . ($containerObjId !== null ? (int)$containerObjId : "NULL") . ",
					 " . ($sourceIntId !== null ? (int)$sourceIntId : "NULL") . ",
					 '" . $this->esc($version) . "', '',
					 'delete','pending',1,0,NULL,NULL,NULL,
					 NOW(),NOW(),NULL)
			 ON DUPLICATE KEY UPDATE
				attempts = IF(state = 'running', attempts, 0),
				locked_until = IF(state = 'running', locked_until, NULL),
				claim_token = IF(state = 'running', claim_token, NULL),
				claimed_at = IF(state = 'running', claimed_at, NULL),
				state = IF(state = 'running', state, 'pending'),
				updated_at = NOW(), error_message = NULL"
		);
	}

	private function markMissing(string $orchestratorId, string $cidHex): void {
		$this->exec(
			"UPDATE base3_embedding_seen
			 SET missing_since = NOW()
			 WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
			   AND content_id = UNHEX('" . $this->esc($cidHex) . "')
			   AND missing_since IS NULL"
		);
	}

	/* ================= Cursor / State ================= */

	private function loadCursor(string $orchestratorId, IEmbeddingContentProvider $provider): ContentCursorDto {
		$raw = (string)$this->state->get($this->stateKeyProvider($orchestratorId, $provider, 'cursor'), '');
		return ContentCursorDto::fromString($raw);
	}

	private function saveCursor(string $orchestratorId, IEmbeddingContentProvider $provider, ContentCursorDto $cursor): void {
		$this->state->set($this->stateKeyProvider($orchestratorId, $provider, 'cursor'), $cursor->toString());
	}

	private function stateKeyGlobal(string $orchestratorId, string $s): string {
		return 'missionbay.embedding.enqueue.' . $orchestratorId . '.' . $s;
	}

	private function stateKeyProvider(string $orchestratorId, IEmbeddingContentProvider $p, string $s): string {
		return 'missionbay.embedding.enqueue.' . $orchestratorId . '.provider.' . $p::getName() . '.' . $p->getSourceSystem() . '.' . $p->getSourceKind() . '.' . $s;
	}

	private function shouldRun(string $raw): bool {
		$ts = strtotime($raw);
		return $ts === false || (time() - $ts) >= self::MIN_INTERVAL_SECONDS;
	}

	private function now(): string {
		return date('Y-m-d H:i:s');
	}

	private function stateDelete(string $key): void {
		$this->state->delete($key);
	}

	/* ================= Helpers ================= */

	private function normalizeVersion(?string $raw): string {
		$raw = trim((string)$raw);
		return $raw !== '' ? $raw : self::DEFAULT_LAST_RUN_AT;
	}

	private function contentIdHex(string $sourceSystem, string $sourceKind, string $sourceLocator): string {
		$base = $sourceSystem . '|' . $sourceKind . '|' . $sourceLocator;
		return strtoupper(md5($base));
	}

	private function buildUnhexInList(array $hexIds): string {
		$parts = [];
		foreach ($hexIds as $hex) {
			$hex = strtoupper(trim((string)$hex));
			if ($hex !== '' && strlen($hex) === 32 && ctype_xdigit($hex)) {
				$parts[] = "UNHEX('" . $this->esc($hex) . "')";
			}
		}

		return $parts ? implode(',', $parts) : "UNHEX('00000000000000000000000000000000')";
	}

	private function exec(string $sql): void {
		$this->db->nonQuery($sql);
		if ($this->db->isError()) {
			throw new \RuntimeException('Embedding queue database operation failed: ' . $this->db->errorMessage());
		}
	}

	private function queryAll(string $sql): array {
		$rows = $this->db->multiQuery($sql);
		if ($this->db->isError()) {
			throw new \RuntimeException('Embedding inventory database query failed: ' . $this->db->errorMessage());
		}
		return $rows ?: [];
	}

	private function esc(string $v): string {
		return (string)$this->db->escape($v);
	}
}

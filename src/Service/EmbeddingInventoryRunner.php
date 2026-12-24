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

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\AssistantFoundation\Api\IEmbeddingContentProvider;
use Base3\AssistantFoundation\Api\IEmbeddingContentLookup;
use Base3\AssistantFoundation\Api\IEmbeddingSelectionAwareContentProvider;
use Base3\AssistantFoundation\Dto\ContentCursorDto;
use Base3\AssistantFoundation\Dto\ContentUnitDto;
use Base3\AssistantFoundation\Dto\EmbeddingSourceReference;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Api\IEmbeddingInventoryRunner;

/**
 * Owns the existing queue/inventory reconciliation for all embedding sources.
 */
final class EmbeddingInventoryRunner implements IEmbeddingInventoryRunner {

	private const MIN_INTERVAL_SECONDS = 900;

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

	/**
	 * {@inheritDoc}
	 */
	public function requestRefresh(string $orchestratorId, string $sourceSystem, string $sourceKind, array $sourceIntIds): void {
		if (!preg_match('/^[a-z0-9._-]{1,190}$/D', $orchestratorId)
			|| !preg_match('/^[a-z0-9._-]{1,32}$/D', $sourceSystem)
			|| !preg_match('/^[a-z0-9._-]{1,32}$/D', $sourceKind)) throw new \InvalidArgumentException('Invalid embedding refresh scope.');
		foreach ($sourceIntIds as $id) {
			if (!is_int($id) || $id <= 0 || $id > 2147483647) throw new \InvalidArgumentException('Invalid native embedding source ID.');
		}
		if ($sourceIntIds === []) return;
		$this->db->connect();
		if (!$this->db->connected()) throw new \RuntimeException('Embedding queue database not connected.');
		$eventToken = bin2hex(random_bytes(16));
		foreach (array_chunk(array_values(array_unique($sourceIntIds)), 200) as $ids) {
			$values = [];
			foreach ($ids as $id) {
				$cid = $this->refreshIdHex($sourceSystem, $sourceKind, $id);
				$values[] = "('" . $this->esc($orchestratorId) . "', UNHEX('$cid'), '" . $this->esc($sourceKind) . "', $id, '"
					. self::DEFAULT_LAST_RUN_AT . "', '$eventToken', 'refresh', 'pending', 1, 0, NOW(), NOW())";
			}
			$this->exec("INSERT INTO base3_embedding_job
				(orchestrator_id, content_id, source_kind, source_int_id, source_version, source_version_token,
				 job_type, state, priority, attempts, created_at, updated_at) VALUES " . implode(', ', $values));
		}
	}

	private function refreshIdHex(string $sourceSystem, string $kind, int $id): string {
		// This is a request identity, never the content UUID used by vectors.
		return strtoupper(md5('refresh|' . $sourceSystem . '|' . $kind . '|' . $id));
	}

	public function run(string $orchestratorId, IEmbeddingSourceDefinition $source): string {
		$limit = $source->getInventoryBatchSize();
		if ($limit <= 0) throw new \InvalidArgumentException('Invalid inventory batch size.');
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

		$scanDue = $active || $selectionChanged || $requested !== $completedRequest || $this->shouldRun($lastRunAt);
		if (!$active && $scanDue) {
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
		$refreshCount = 0;
		$scannedCount = 0;
		$remaining = [];
		foreach ($providers as $provider) {
			$remaining[$provider->getSourceKind()] = $limit;
			if (!$provider instanceof IEmbeddingContentLookup) continue;
			$refreshLimit = $scanDue ? intdiv($limit, 2) : $limit;
			if ($refreshLimit === 0) continue;
			[$processed, $upserts, $deletes, $refreshErrors] = $this->processRefreshRequests(
				$orchestratorId, $source, $provider, $refreshLimit, $scanDue ? $scanStarted : '', $filters, $selectionHash
			);
			$refreshCount += $processed;
			$changed += $upserts;
			$deleted += $deletes;
			$errors = array_merge($errors, $refreshErrors);
			$remaining[$provider->getSourceKind()] -= $processed;
		}
		if (!$scanDue) {
			if ($selectionHash !== $this->selectionHash($this->orchestrators->getConfig($orchestratorId))) return 'Embedding filter selection changed; restart inventory';
			return $refreshCount === 0 && $errors === [] ? 'Skip' : 'refresh - processed:' . $refreshCount
				. " changed:$changed deleted:$deleted errors:" . count($errors) . ($errors === [] ? '' : ' | ' . implode(' | ', $errors));
		}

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
					[$numChanged, $finished, $scanned] = $this->processProviderChanged($orchestratorId, $source, $provider, $remaining[$provider->getSourceKind()], $scanStarted, $filters);
					$changed += $numChanged;
					$scannedCount += $scanned;
					$remaining[$provider->getSourceKind()] -= $scanned;
					if ($selectionHash !== $this->selectionHash($this->orchestrators->getConfig($orchestratorId))) return 'Embedding filter selection changed; restart inventory';
					$phase = 'missing sources';
					$deleted += $this->processProviderDeletes($orchestratorId, $provider, self::DELETE_BATCH);
				}

				if ($finished) {
					$phase = 'sweep';
					$sweepLimit = $included && $provider instanceof IEmbeddingContentLookup ? $remaining[$provider->getSourceKind()] : self::DELETE_BATCH;
					[$numDeleted, $sweepFinished, $sweepChanged] = $this->sweepUnseen($orchestratorId, $source, $provider, $scanStarted, $sweepLimit, $filters, $included);
					$deleted += $numDeleted;
					$changed += $sweepChanged;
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
			. ' errors:' . count($errors) . ' selection_changed:' . (int)$selectionChanged . ' scanned:' . $scannedCount
			. ($refreshCount > 0 ? ' refreshed:' . $refreshCount : '')
			. ($errors === [] ? '' : ' | ' . implode(' | ', $errors));
	}

	private function selectionHash(array $config): string {
		return EmbeddingFilterEvaluator::selectionHash($config);
	}

	/**
	 * @return IEmbeddingContentProvider[]
	 */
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

	/**
	 * @return array{int,bool,int} Enqueued upserts, end of enumeration and source units read.
	 */
	private function processProviderChanged(string $orchestratorId, IEmbeddingSourceDefinition $source, IEmbeddingContentProvider $provider, int $limit, string $scanToken, array $filters): array {
		$cursor = $this->loadCursor($orchestratorId, $provider);
		$batch = $provider instanceof IEmbeddingSelectionAwareContentProvider
			? $provider->fetchChanged($cursor, $limit, $filters)
			: $provider->fetchChanged($cursor, $limit);
		$units = $batch->units;
		if (count($units) > $limit) throw new \RuntimeException('Content provider exceeded inventory batch size.');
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
			$content = $this->eligibleContent($source, $provider, $u, $filters);
			if ($content === []) continue;
			$changed += $this->reconcileUnit($orchestratorId, $source, $provider, $u, $cidHex, $content, $seenMap[$cidHex] ?? null, $scanToken);
		}

		$this->saveCursor($orchestratorId, $provider, $batch->nextCursor);
		return [$changed, $finished, count($units)];
	}

	private function eligibleContent(IEmbeddingSourceDefinition $source, IEmbeddingContentProvider $provider, ContentUnitDto $unit, array $filters): array {
		if (!$source->isInventoryUnitIndexable($provider, $unit)) return [];
		if (!$this->filterEvaluator->matches(new EmbeddingSourceReference(
			$unit->sourceSystem, $unit->sourceKind, $unit->sourceLocator,
			$unit->containerObjId !== null ? (string)$unit->containerObjId : null,
			$unit->sourceIntId !== null ? (string)$unit->sourceIntId : null
		), $filters)) return [];
		return $provider->fetchContent($unit->sourceLocator, $unit->containerObjId, $unit->sourceIntId);
	}

	/**
	 * Returns one only when a new upsert was enqueued.
	 */
	private function reconcileUnit(string $orchestratorId, IEmbeddingSourceDefinition $source, IEmbeddingContentProvider $provider,
		ContentUnitDto $u, string $cidHex, array $content, ?array $seen, string $scanToken): int {
		$kind = $provider->getSourceKind();
		$version = $this->normalizeVersion($u->contentUpdatedAt);
		$token = $this->stateFingerprint($source, $provider, $u, $content);

		if ($seen !== null
			&& (string)($seen['last_seen_version'] ?? '') === $version
			&& (string)($seen['last_seen_version_token'] ?? '') === $token
			&& empty($seen['missing_since'])
			&& empty($seen['deleted_at'])) {
			$this->touchSeen($orchestratorId, $cidHex, $scanToken);
			return 0;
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
		return 1;
	}

	/**
	 * @return array{int,int,int,list<string>} Selected requests, upserts, deletes and errors.
	 */
	private function processRefreshRequests(string $orchestratorId, IEmbeddingSourceDefinition $source, IEmbeddingContentLookup $provider,
		int $limit, string $scanToken, array $filters, string $selectionHash): array {
		$kind = $provider->getSourceKind();
		$scope = "orchestrator_id = '" . $this->esc($orchestratorId) . "' AND job_type = 'refresh' AND state = 'pending'";
		$rows = $this->queryAll("SELECT job_id, HEX(content_id) cid, source_int_id FROM base3_embedding_job
			WHERE $scope AND source_kind = '" . $this->esc($kind) . "' ORDER BY attempts ASC, job_id ASC LIMIT " . $limit);
		$groups = [];
		$errors = [];
		$changed = 0;
		$deleted = 0;
		foreach ($rows as $row) {
			$id = (int)($row['source_int_id'] ?? 0);
			$jobId = (int)($row['job_id'] ?? 0);
			if ($id <= 0 || $jobId <= 0 || strtoupper((string)($row['cid'] ?? '')) !== $this->refreshIdHex($source->getSourceSystem(), $kind, $id)) {
				throw new \RuntimeException('Invalid embedding refresh request identity.');
			}
			$groups[$id][] = $jobId;
		}
		foreach ($groups as $id => $jobIds) {
			if ($selectionHash !== $this->selectionHash($this->orchestrators->getConfig($orchestratorId))) break;
			$condition = $scope . ' AND job_id IN (' . implode(',', $jobIds) . ')';
			try {
				if (!$provider->isActive()) throw new \RuntimeException('Embedding source unavailable.');
				[$upserts, $deletes] = $this->reconcileSourceId($orchestratorId, $source, $provider, $id, $scanToken, $filters);
				$changed += $upserts;
				$deleted += $deletes;
				if ($selectionHash !== $this->selectionHash($this->orchestrators->getConfig($orchestratorId))) break;
				// The snapshot's request IDs alone are removed. A later event has
				// a distinct row even when its native ID is the same.
				$this->exec('DELETE FROM base3_embedding_job WHERE ' . $condition);
			} catch (\Throwable $e) {
				// Keep the request durable, rotate failed requests behind untouched work.
				$this->exec("UPDATE base3_embedding_job SET attempts = attempts + 1, updated_at = NOW(),
					error_message = '" . $this->esc('refresh_failed: ' . $e::class) . "' WHERE " . $condition);
				$errors[] = $provider::getName() . ' [refresh]: ' . $e::class;
			}
		}
		return [count($rows), $changed, $deleted, $errors];
	}

	/**
	 * @return array{int,int} Upserts and deletes for the authoritative current native ID.
	 */
	private function reconcileSourceId(string $orchestratorId, IEmbeddingSourceDefinition $source, IEmbeddingContentLookup $provider,
		int $id, string $scanToken, array $filters): array {
		$kind = $provider->getSourceKind();
		$unit = $provider->fetchUnitBySourceIntId($id);
		$currentCid = null;
		$changed = 0;
		if ($unit !== null) {
			if ($unit->sourceSystem !== $provider->getSourceSystem() || $unit->sourceKind !== $kind
				|| $unit->sourceIntId !== $id || $unit->sourceLocator === '') throw new \RuntimeException('Invalid embedding lookup unit.');
			$content = $this->filterEvaluator->acceptsSourceKind($kind, $filters) ? $this->eligibleContent($source, $provider, $unit, $filters) : [];
			if ($content !== []) {
				$currentCid = $this->contentIdHex($unit->sourceSystem, $kind, $unit->sourceLocator);
				$seen = $this->loadSeenMap($orchestratorId, [$currentCid]);
				$changed = $this->reconcileUnit($orchestratorId, $source, $provider, $unit, $currentCid, $content, $seen[$currentCid] ?? null, $scanToken);
			}
		}
		// Definite absence/exclusion, or a formerly used locator for a reused ID.
		$deleted = 0;
		foreach ($this->loadSeenBySourceIds($orchestratorId, $provider, [$id], null) as $row) {
			if (strtoupper((string)$row['cid']) === $currentCid) continue;
			$this->reconcileDelete($orchestratorId, $kind, $row);
			$deleted++;
		}
		return [$changed, $deleted];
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

	/**
	 * @return array{int,bool,int} Deletes, sweep completion and newly enqueued upserts.
	 */
	private function sweepUnseen(string $orchestratorId, IEmbeddingSourceDefinition $source, IEmbeddingContentProvider $provider,
		string $scanStarted, int $limit, array $filters, bool $included): array {
		if ($limit <= 0) return [0, false, 0];
		$sourceSystem = $provider->getSourceSystem();
		$kind = $provider->getSourceKind();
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
		$changed = 0;
		foreach ($rows as $r) {
			// A source can change behind an ID-ordered scan cursor. Re-read
			// current eligibility before removing an unseen lookup-capable unit.
			if ($included && $provider instanceof IEmbeddingContentLookup && (int)($r['source_int_id'] ?? 0) > 0) {
				if (!$provider->isActive()) throw new \RuntimeException('Embedding source unavailable during sweep.');
				[$upserts, $removed] = $this->reconcileSourceId($orchestratorId, $source, $provider, (int)$r['source_int_id'], $scanStarted, $filters);
				$deleted += $removed;
				$changed += $upserts;
				continue;
			}
			$this->reconcileDelete($orchestratorId, $kind, $r);
			$deleted++;
		}
		return [$deleted, count($rows) < $limit, $changed];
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

		$cnt = 0;
		foreach ($this->loadSeenBySourceIds($orchestratorId, $provider, array_keys($ids), $limit) as $row) {
			$this->reconcileDelete($orchestratorId, $kind, $row);
			$cnt++;
		}
		return $cnt;
	}

	private function loadSeenBySourceIds(string $orchestratorId, IEmbeddingContentProvider $provider, array $ids, ?int $limit): array {
		return $this->queryAll(
			"SELECT
					HEX(content_id) cid,
					source_locator,
					container_obj_id,
					source_int_id,
					last_seen_version
			 FROM base3_embedding_seen
			 WHERE orchestrator_id = '" . $this->esc($orchestratorId) . "'
			   AND source_system = '" . $this->esc($provider->getSourceSystem()) . "'
			   AND source_kind = '" . $this->esc($provider->getSourceKind()) . "'
			   AND source_int_id IN (" . implode(',', array_map('intval', $ids)) . ")
			   AND missing_since IS NULL
			   AND deleted_at IS NULL
			 " . ($limit === null ? "" : " LIMIT " . $limit)
		);

	}

	private function reconcileDelete(string $orchestratorId, string $kind, array $row): void {
		$cid = strtoupper((string)($row['cid'] ?? ''));
		if (strlen($cid) !== 32 || !ctype_xdigit($cid)) throw new \RuntimeException('Invalid embedding inventory content ID.');
		$container = isset($row['container_obj_id']) && (int)$row['container_obj_id'] > 0 ? (int)$row['container_obj_id'] : null;
		$id = isset($row['source_int_id']) && (int)$row['source_int_id'] > 0 ? (int)$row['source_int_id'] : null;
		$this->db->beginTransaction();
		try {
			$this->insertDeleteJob($orchestratorId, $cid, $kind, (string)$row['source_locator'], $container, $id, (string)$row['last_seen_version']);
			$this->supersedePendingUpserts($orchestratorId, $cid, $kind);
			$this->markMissing($orchestratorId, $cid);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollback();
			throw $e;
		}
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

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
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;

/**
 * Read-only monitoring of the existing scoped inventory and queue.
 */
final class EmbeddingOrchestratorStatusService {

	public function __construct(
		private readonly IDatabase $db,
		private readonly IStateStore $state,
		private readonly IEmbeddingOrchestratorConfigRepository $orchestrators
	) {}

	/**
	 * Returns one aggregate inventory bar for each configured scope, including empty inventories.
	 * Unfinished deletes outside the current inventory remain in the total.
	 * @param array<string,array> $configs Authoritative orchestrator records.
	 * @return array<string,array{total:int,buckets:array<string,int>,inventory_pending:bool,inventory_in_progress:bool,inventory_last_completed_at:string}>
	 * @throws \RuntimeException Database query failed; no empty-success result is manufactured.
	 */
	public function getProgress(array $configs): array {
		if ($configs === []) return [];
		$this->db->connect();
		$scopes = implode(', ', array_map(fn($id): string => $this->quote((string)$id), array_keys($configs)));
		$rows = $this->query("
			WITH latest_job AS (
				SELECT
					j.orchestrator_id, j.content_id,
					j.state,
					j.job_type,
					ROW_NUMBER() OVER (
						PARTITION BY j.orchestrator_id, j.content_id
						ORDER BY j.updated_at DESC, j.job_id DESC
					) AS rn
				FROM base3_embedding_job j
				WHERE j.orchestrator_id IN ($scopes) AND j.state <> 'superseded' AND j.job_type IN ('upsert','delete')
			),

			/* Universe A: seen rows (normal progress while content exists) */
			classified_seen AS (
				SELECT
					s.orchestrator_id,
					CASE
						WHEN s.missing_since IS NOT NULL THEN
							CASE
								WHEN lj.state = 'running' THEN 'running'
								WHEN lj.state = 'error' THEN 'error'
								ELSE 'pending_delete'
							END
						ELSE
							CASE
								WHEN lj.state IS NULL THEN 'done'
								WHEN lj.state = 'pending' THEN 'pending_upsert'
								WHEN lj.state = 'running' THEN 'running'
								WHEN lj.state = 'error' THEN 'error'
								WHEN lj.state = 'done' THEN 'done'
								ELSE 'pending_upsert'
							END
					END AS bucket,
					COUNT(*) AS cnt
				FROM base3_embedding_seen s
				LEFT JOIN latest_job lj
					ON lj.orchestrator_id = s.orchestrator_id AND lj.content_id = s.content_id AND lj.rn = 1
				WHERE s.orchestrator_id IN ($scopes)
				  AND s.deleted_at IS NULL
				GROUP BY s.orchestrator_id, bucket
			),

			/* Universe B: delete jobs that are still in-flight.
			   IMPORTANT: we do NOT count delete done here.
			   Completed deletes are no longer counted when the corresponding inventory row is gone. */
			classified_delete_jobs_inflight AS (
				SELECT
					j.orchestrator_id,
					CASE
						WHEN j.state = 'pending' THEN 'pending_delete'
						WHEN j.state = 'running' THEN 'running'
						WHEN j.state = 'error' THEN 'error'
						ELSE NULL
					END AS bucket,
					COUNT(*) AS cnt
				FROM base3_embedding_job j
				WHERE j.orchestrator_id IN ($scopes) AND j.job_type = 'delete'
				  AND j.state <> 'superseded'
				  AND j.state <> 'done'
				  AND NOT EXISTS (SELECT 1 FROM base3_embedding_seen s
				    WHERE s.orchestrator_id=j.orchestrator_id AND s.content_id=j.content_id AND s.deleted_at IS NULL)
				GROUP BY j.orchestrator_id, bucket
			),

			merged AS (
				SELECT orchestrator_id, bucket, cnt FROM classified_seen
				UNION ALL
				SELECT orchestrator_id, bucket, cnt FROM classified_delete_jobs_inflight WHERE bucket IS NOT NULL
				UNION ALL
				SELECT DISTINCT orchestrator_id, 'refresh_pending' AS bucket, 1 AS cnt
				FROM base3_embedding_job WHERE orchestrator_id IN ($scopes) AND job_type = 'refresh' AND state = 'pending'
			)

			SELECT
				orchestrator_id,
				bucket,
				SUM(cnt) AS cnt
			FROM merged
			GROUP BY orchestrator_id, bucket
		");
		$result = [];
		foreach ($configs as $id => $config) {
			$selection = EmbeddingFilterEvaluator::selectionHash($config);
			$prefix = 'missionbay.embedding.enqueue.' . $id . '.';
			$scanSelection = (string)$this->state->get($prefix . 'scan_selection', '');
			$scanStarted = (string)$this->state->get($prefix . 'scan_started_at', '');
			$lastCompleted = (string)$this->state->get($prefix . 'last_run_at', '');
			$result[$id] = [
				'total' => 0,
				'buckets' => array_fill_keys(['done', 'error', 'running', 'pending_upsert', 'pending_delete'], 0),
				'inventory_in_progress' => is_array($config['filters'] ?? null) && $scanSelection === $selection && $scanStarted !== '',
				'inventory_last_completed_at' => $lastCompleted,
				'inventory_pending' => !is_array($config['filters'] ?? null)
					|| (string)$this->state->get($prefix . 'completed_selection', '') !== $selection
					|| $scanSelection !== $selection
					|| $scanStarted !== ''
					|| (string)$this->state->get($prefix . 'requested_scan', '') !== (string)$this->state->get($prefix . 'completed_scan_request', '')
			];
		}
		foreach ($rows as $row) {
			$id = (string)$row['orchestrator_id'];
			$bucket = (string)$row['bucket'];
			if ($bucket === 'refresh_pending' && isset($result[$id])) {
				$result[$id]['inventory_pending'] = true;
				continue;
			}
			if (!isset($result[$id]['buckets'][$bucket])) continue;
			$count = (int)$row['cnt'];
			if ($count <= 0) continue;
			$result[$id]['buckets'][$bucket] += $count;
			$result[$id]['total'] += $count;
		}
		return $result;
	}

	/**
	 * Loads the existing queue statistics and at most ten recent jobs for a configured scope.
	 * @param string $id Exact orchestrator ID, not a source type or collection name.
	 * @return array Read-only bounded monitoring projection; error messages are truncated to 200 characters.
	 * @throws \InvalidArgumentException Unknown orchestrator.
	 * @throws \RuntimeException Database query failed.
	 */
	public function getQueue(string $id): array {
		if (!array_key_exists($id, $this->orchestrators->getConfigs())) throw new \InvalidArgumentException('Unknown embedding orchestrator.');
		$this->db->connect();
		$scope = $this->quote($id);
		$rows = $this->query("
			SELECT
				COALESCE(SUM(state='pending'), 0) AS pending_total,
				COALESCE(SUM(state='pending' AND job_type='upsert'), 0) AS pending_upsert,
				COALESCE(SUM(state='pending' AND job_type='delete'), 0) AS pending_delete,
				COALESCE(SUM(state='pending' AND job_type='refresh'), 0) AS pending_refresh,
				COALESCE(SUM(state='pending' AND priority >= 2), 0) AS pending_high_prio,
				COALESCE(TIMESTAMPDIFF(SECOND, MIN(CASE WHEN state='pending' THEN created_at END), NOW()), 0) AS oldest_pending_age,
				COALESCE(SUM(state='running'), 0) AS running_total,
				COALESCE(SUM(state='running' AND locked_until > NOW()), 0) AS locked_active,
				COALESCE(SUM(state='running' AND locked_until <= NOW()), 0) AS locked_expired,
				COALESCE(SUM(claimed_at >= NOW() - INTERVAL 15 MINUTE), 0) AS claimed_15m,
				COALESCE(ROUND(AVG(CASE WHEN state='running' THEN attempts END), 2), 0) AS avg_attempts_running,
				COALESCE(TIMESTAMPDIFF(SECOND, MIN(CASE WHEN state='running' THEN claimed_at END), NOW()), 0) AS oldest_running_age,
				COALESCE(SUM(state='done' AND updated_at >= NOW() - INTERVAL 15 MINUTE), 0) AS done_15m,
				COALESCE(SUM(state='done' AND updated_at >= NOW() - INTERVAL 24 HOUR), 0) AS done_24h,
				COALESCE(SUM(created_at >= NOW() - INTERVAL 15 MINUTE), 0) AS created_15m,
				COALESCE(SUM(state='superseded' AND updated_at >= NOW() - INTERVAL 24 HOUR), 0) AS superseded_24h,
				COALESCE(SUM(state='error'), 0) AS error_total,
				COALESCE(SUM(state='error' AND updated_at >= NOW() - INTERVAL 24 HOUR), 0) AS error_24h,
				COALESCE(SUM(state='pending' AND attempts > 0), 0) AS pending_retries,
				COALESCE(MAX(CASE WHEN state='error' THEN attempts END), 0) AS error_max_attempts
			FROM base3_embedding_job
			WHERE orchestrator_id=$scope
		");
		$jobs = $rows[0] ?? throw new \RuntimeException('Missing embedding queue aggregate.');
		foreach ($jobs as $key => $value) $jobs[$key] = $key === 'avg_attempts_running' ? (float)$value : (int)$value;
		$lastError = $this->query("
			SELECT updated_at, SUBSTRING(IFNULL(error_message, ''), 1, 200) AS error_message
			FROM base3_embedding_job WHERE orchestrator_id=$scope AND state='error'
			ORDER BY updated_at DESC, job_id DESC LIMIT 1
		")[0] ?? [];
		$jobs['last_error_at'] = $lastError['updated_at'] ?? null;
		$jobs['last_error_message'] = $lastError['error_message'] ?? null;
		$seen = $this->query("
			SELECT COUNT(*) AS missing_total, COALESCE(SUM(delete_job_id IS NOT NULL), 0) AS missing_with_delete_job
			FROM base3_embedding_seen WHERE orchestrator_id=$scope AND missing_since IS NOT NULL AND deleted_at IS NULL
		")[0] ?? throw new \RuntimeException('Missing embedding inventory aggregate.');
		$recent = $this->query("
			SELECT job_id, state, job_type, attempts, priority, source_kind, CASE WHEN job_type = 'refresh' THEN CAST(source_int_id AS CHAR) ELSE source_locator END AS source_locator, updated_at,
				SUBSTRING(IFNULL(error_message, ''), 1, 200) AS error_message
			FROM base3_embedding_job WHERE orchestrator_id=$scope
			ORDER BY updated_at DESC, job_id DESC LIMIT 10
		");
		foreach ($recent as &$job) {
			foreach (['job_id', 'attempts', 'priority'] as $key) $job[$key] = (int)$job[$key];
		}
		unset($job);
		return [
			'jobs' => $jobs,
			'seen' => array_map('intval', $seen),
			'recent_jobs' => $recent,
			'badges' => [
				'backlog' => $jobs['pending_total'] >= 2000 ? 'jam' : ($jobs['pending_total'] >= 500 || $jobs['created_15m'] > $jobs['done_15m'] ? 'backlog' : 'ok'),
				'running' => $jobs['locked_expired'] > 0 ? 'stuck' : ($jobs['running_total'] > 0 ? 'active' : 'ok'),
				'throughput' => $jobs['created_15m'] > 0 && $jobs['done_15m'] === 0 ? 'slow' : 'ok',
				'errors' => $jobs['error_24h'] >= 50 || $jobs['error_total'] >= 200 ? 'alarm' : ($jobs['error_24h'] >= 10 ? 'errors' : 'ok')
			]
		];
	}

	private function quote(string $id): string {
		if (!preg_match('/^[a-z0-9._-]{1,190}$/D', $id)) throw new \InvalidArgumentException('Invalid orchestrator id.');
		return "'" . $this->db->escape($id) . "'";
	}

	private function query(string $sql): array {
		$rows = $this->db->multiQuery($sql);
		if ($this->db->isError()) throw new \RuntimeException('Embedding monitoring query failed: ' . $this->db->errorMessage());
		return $rows;
	}
}

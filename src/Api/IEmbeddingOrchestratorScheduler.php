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

namespace Base3\MissionBay\Api;

/**
 * Schedules the existing scoped embedding runners without creating workers.
 */
interface IEmbeddingOrchestratorScheduler {

	/**
	 * Selects the next enabled record in lexical ID order, including after removal
	 * of the previous record. Persists the cursor before doing any source work.
	 * @param string $jobName Existing generic worker job ID.
	 * @return string|null Exact stored orchestrator ID, or null if none enabled.
	 * @throws \Throwable On configuration or state failure; no runner is started.
	 * @sideEffect Advances the job's rotation cursor. Caller holds the MasterWorker lock.
	 */
	public function next(string $jobName): ?string;

	/**
	 * Resolves the selected enabled orchestrator's source. A duplicate collection
	 * assignment is unsafe even if the other orchestrator is disabled.
	 * @param string $id Exact stored orchestrator ID.
	 * @return IEmbeddingSourceDefinition The compatible source.
	 * @throws \RuntimeException Missing, disabled, incomplete or conflicting record.
	 * @sideEffect Reads settings and source definitions; never claims queue rows.
	 */
	public function resolveSource(string $id): IEmbeddingSourceDefinition;

	/**
	 * Marks every configured inventory of a native source as needing a scan.
	 * Disabled records also receive a marker for their next activation.
	 * @param string $sourceSystem Exact native source-system ID.
	 * @return void
	 * @throws \Throwable On settings or state storage failure.
	 * @sideEffect Updates existing request markers; does not persist event payloads.
	 */
	public function requestInventoryForSource(string $sourceSystem): void;

	/**
	 * Requests reconciliation of native IDs in every matching orchestrator.
	 * Enabled scopes receive refresh requests in the shared queue; disabled
	 * scopes retain the existing scan marker for their next activation.
	 * @param string $sourceSystem Exact source-system ID.
	 * @param string $sourceKind Exact provider source kind.
	 * @param list<int> $sourceIntIds Positive native source IDs, not content IDs.
	 * @return void
	 * @throws \Throwable On invalid identity or request persistence failure.
	 * @sideEffect Persists identity-only requests; no source reads or embedding.
	 */
	public function requestRefreshForSource(string $sourceSystem, string $sourceKind, array $sourceIntIds): void;
}

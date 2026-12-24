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
 * The authoritative inventory cycle; scheduling remains with the existing worker.
 */
interface IEmbeddingInventoryRunner {

	/**
	 * Reconciles one bounded inventory step, using the existing scoped queue,
	 * scan tokens and cursors. Never treats an unavailable source as empty.
	 * @param string $orchestratorId Exact stored orchestrator ID.
	 * @param IEmbeddingSourceDefinition $source Native source of this inventory.
	 * @return string Worker status including skipped, incomplete or failed scans.
	 * @throws \Throwable On unexpected setup or persistence failures.
	 * @sideEffect Writes queue entries, inventory rows and scan state. The caller
	 * must hold the existing worker lock and supply a connected database.
	 */
	public function run(string $orchestratorId, IEmbeddingSourceDefinition $source): string;

	/**
	 * Persists refresh requests in the existing scoped queue. Each event has a
	 * distinct request token; consuming a selected request cannot consume a
	 * concurrent later request. The worker alone reconciles inventory rows.
	 * @param string $orchestratorId Exact configured scope.
	 * @param string $sourceSystem Exact native source-system ID.
	 * @param string $sourceKind Exact provider kind.
	 * @param list<int> $sourceIntIds Positive native source IDs.
	 * @return void
	 * @throws \Throwable Invalid identity or database failure.
	 * @sideEffect Connects to the existing DB and inserts identity-only requests.
	 */
	public function requestRefresh(string $orchestratorId, string $sourceSystem, string $sourceKind, array $sourceIntIds): void;
}

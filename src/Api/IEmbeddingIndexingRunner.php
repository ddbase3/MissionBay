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
 * Executes one bounded batch of the existing embedding flow, not a scheduler.
 */
interface IEmbeddingIndexingRunner {

	/**
	 * Runs one indexing batch for the specified source and orchestrator.
	 * The queue extractor admits upserts already reconciled by the current
	 * selection during an unfinished scan; unreconciled jobs and deletes wait
	 * until selection reconciliation is complete.
	 * @param string $orchestratorId Exact stored orchestrator ID.
	 * @param string $sourceSystem Exact source-system ID.
	 * @return string Worker status, including an empty batch or a failure.
	 * @sideEffect May claim and acknowledge queue jobs, read source content,
	 * send it to the configured embedding service and update the vector index.
	 * Uses the existing flow and queue lifecycle; does not create jobs or
	 * schedule other orchestrators. Caller provides the existing worker lock.
	 */
	public function run(string $orchestratorId, string $sourceSystem): string;
}

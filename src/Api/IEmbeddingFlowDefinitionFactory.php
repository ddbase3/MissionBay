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
 * Composes the existing indexing node with one source and configured presets.
 */
interface IEmbeddingFlowDefinitionFactory {

	/**
	 * Resolves the unique installed source compatible with the collection's
	 * configured schema. No default source or global host override is used.
	 * @param string $collectionKey Exact logical collection key.
	 * @return IEmbeddingSourceDefinition Source compatible with the collection.
	 * @throws \RuntimeException Missing or ambiguous source definition.
	 * @throws \InvalidArgumentException Unknown or incomplete collection mapping.
	 * @sideEffect Reads configuration and discovers source definitions only.
	 */
	public function resolveSourceForCollection(string $collectionKey): IEmbeddingSourceDefinition;

	/**
	 * Builds a complete declarative indexing flow for one explicit scope.
	 * @param string $orchestratorId Stored orchestrator ID.
	 * @param string $sourceSystem Source-system ID of the inventory being processed.
	 * @param array<string,mixed> $config Current orchestrator composition. Use the same read for inventory checks and flow construction.
	 * @return array<string,mixed> Flow containing one aiindexingnode, its source resources and the expanded component presets.
	 * @throws \RuntimeException Missing or incompatible source, collection or presets; expansion failures.
	 * @throws \InvalidArgumentException Invalid orchestrator ID.
	 * @sideEffect Reads configuration and discovered components; no queue claims, content writes or flow execution.
	 */
	public function create(string $orchestratorId, string $sourceSystem, array $config): array;
}

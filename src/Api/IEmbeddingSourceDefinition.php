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

namespace Base3\MissionBay\Api;

use Base3\CoreFoundation\Api\IBase;
use Base3\AssistantFoundation\Api\IEmbeddingContentProvider;
use Base3\AssistantFoundation\Dto\ContentUnitDto;

/**
 * Source-owned part of the existing embedding flow. MissionBay owns preset
 * expansion, node construction and execution; a source supplies only its
 * extractor, parser and chunker declarations plus source inventory semantics.
 * Discovered through ClassMap.
 */
interface IEmbeddingSourceDefinition extends IBase {

	/**
	 * @return string Stable source-system ID, shared with inventory and criteria.
	 * @sideEffect None.
	 */
	public function getSourceSystem(): string;

	/**
	 * @return string Technical collection-definition name required by this source.
	 * @sideEffect None.
	 */
	public function getCollectionDefinitionName(): string;

	/**
	 * Provides the source-specific resources of the indexing flow. The keys
	 * are the indexing node's dock names, each value a resource declaration.
	 * Resource IDs must be distinct, not logger or a generated preset ID.
	 * The extractor must be explicitly scoped to the given orchestrator and
	 * collection. Declarations must not contain provider secrets.
	 * @param string $orchestratorId Exact stored orchestrator ID.
	 * @param string $collectionKey Exact logical target collection key.
	 * @return array{extractor:array<string,mixed>,parser:array<string,mixed>,chunker:array<string,mixed>}
	 * @throws \InvalidArgumentException Invalid source or scope configuration.
	 * @sideEffect None; does not claim jobs or read source content.
	 */
	public function getIndexingResources(string $orchestratorId, string $collectionKey): array;


	/**
	 * Checks native eligibility independently of administrator-configured filters.
	 * A false result must mean definite exclusion, not a failed source lookup.
	 * @param IEmbeddingContentProvider $provider The unit's owning provider.
	 * @param ContentUnitDto $unit The current enumerated unit.
	 * @return bool Whether the source permits this unit to be indexed.
	 * @throws \Throwable On failed eligibility lookup.
	 * @sideEffect Reads native source state only.
	 */
	public function isInventoryUnitIndexable(IEmbeddingContentProvider $provider, ContentUnitDto $unit): bool;

	/**
	 * Returns a deterministic ordered list of source-specific fingerprint values,
	 * including any access or location metadata affecting the indexed payload.
	 * Preserve canonical order and existing encodings across upgrades.
	 * @param IEmbeddingContentProvider $provider The unit's owning provider.
	 * @param ContentUnitDto $unit The current enumerated unit.
	 * @return list<mixed> Source-specific values appended to the common fingerprint.
	 * @throws \Throwable On source metadata or authorization lookup failure.
	 * @sideEffect Reads source metadata only; does not grant access.
	 */
	public function getInventoryFingerprintValues(IEmbeddingContentProvider $provider, ContentUnitDto $unit): array;
}

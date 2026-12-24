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

use Base3\CoreFoundation\Api\IBase;
use Base3\AssistantFoundation\Api\IEmbeddingContentProvider;
use Base3\AssistantFoundation\Dto\ContentUnitDto;

/**
 * Source-owned part of the existing embedding flow. MissionBay owns preset
 * expansion, node construction and execution; a source supplies only its
 * parser and chunker declarations, batch size and source-specific payload and inventory semantics.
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
	 * Maximum number of inventory units read in one worker invocation per provider.
	 * @return int Positive bounded inventory page size.
	 * @sideEffect None.
	 */
	public function getInventoryBatchSize(): int;

	/**
	 * Provides native parser/chunker declarations and the bounded queue batch size.
	 * MissionBay creates the common extractor itself. Resource IDs must be distinct,
	 * not extractor, logger or a generated preset ID. No provider secrets.
	 * @param string $orchestratorId Exact stored orchestrator ID.
	 * @param string $collectionKey Exact logical target collection key.
	 * @return array{claim_limit:int,parsers:list<array<string,mixed>>,chunker:array<string,mixed>}
	 * @throws \InvalidArgumentException Invalid source or scope configuration.
	 * @sideEffect None; does not claim jobs or read source content.
	 */
	public function getIndexingResources(string $orchestratorId, string $collectionKey): array;

	/**
	 * Materializes the native parser input and source-owned index metadata.
	 * The payload is for the same unit and version claimed by the shared queue.
	 * Common identity, title, source kind and version metadata are owned by the extractor
	 * and cannot be overridden. Do not return queue control fields in metadata.
	 * Preserve native permission information; a read
	 * failure must throw, never be translated into broader access.
	 * @param IEmbeddingContentProvider $provider Owning provider for this source/kind.
	 * @param ContentUnitDto $unit The claimed source identity and version.
	 * @param string $contentUuid Canonical uppercase 32-digit queue content UUID.
	 * @param array<string,mixed> $contentPayload Non-empty current provider payload.
	 * @return array{content_type:string,content:array<string,mixed>,metadata:array<string,mixed>}
	 * @throws \Throwable On source resolution, permission or payload failure.
	 * @sideEffect Read-only native metadata access; no queue or vector writes.
	 */
	public function getIndexingPayload(IEmbeddingContentProvider $provider, ContentUnitDto $unit, string $contentUuid, array $contentPayload): array;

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

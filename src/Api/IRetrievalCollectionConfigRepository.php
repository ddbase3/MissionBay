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
 * Owns the logical identity, physical target and provider/schema references of
 * a retrieval collection. Configuration changes never create or remove vectors.
 */
interface IRetrievalCollectionConfigRepository {

	/**
	 * Lists stored mappings, including incomplete legacy records for repair.
	 * Empty references indicate incomplete configuration, not defaults.
	 *
	 * @return array<string,array{backend_collection:string,embedding_service:string,vector_store_service:string,definition:string}>
	 */
	public function getCollections(): array;

	/**
	 * Tests whether a normalized logical key is stored (not backend existence).
	 * @param string $collectionKey Logical collection key.
	 * @return bool Whether the mapping exists.
	 */
	public function hasCollection(string $collectionKey): bool;

	/**
	 * Returns the complete mapping, without loading credentials or a backend.
	 * @param string $collectionKey Logical collection key.
	 * @return array{backend_collection:string,embedding_service:string,vector_store_service:string,definition:string}
	 * @throws \InvalidArgumentException Unknown or incomplete mapping.
	 */
	public function getCollection(string $collectionKey): array;

	/**
	 * Resolves the stored physical name; no backend access is performed.
	 * @param string $collectionKey Logical collection key.
	 * @return string Physical backend collection name.
	 * @throws \InvalidArgumentException Unknown or incomplete mapping.
	 */
	public function getBackendCollectionName(string $collectionKey): string;

	/**
	 * Reads the positive dimension directly from the selected embedding service.
	 * No model invocation, inferred dimension or separate collection value.
	 * @param string $collectionKey Logical collection key.
	 * @return int Configured embedding dimension.
	 * @throws \RuntimeException Missing or disabled provider configuration.
	 * @throws \InvalidArgumentException Missing mapping or invalid dimension.
	 */
	public function getDimensions(string $collectionKey): int;

	/**
	 * Stores a mapping with explicit, existing provider and schema references.
	 * A physical collection name may only be assigned once per connection.
	 * @param string $collectionKey Logical collection key.
	 * @param string $backendCollection Physical backend collection name.
	 * @param string $embeddingService Configured embedding service id.
	 * @param string $vectorStoreService Configured vector-store service id.
	 * @param string $definition Discoverable collection definition name.
	 * @return void Persists the configuration only.
	 * @throws \InvalidArgumentException Invalid or conflicting mapping.
	 * @throws \RuntimeException Invalid provider configuration.
	 */
	public function saveCollection(string $collectionKey, string $backendCollection, string $embeddingService, string $vectorStoreService, string $definition): void;

	/**
	 * Removes only the logical configuration, not physical backend data.
	 * @param string $collectionKey Logical collection key.
	 * @return void
	 */
	public function removeCollection(string $collectionKey): void;
}

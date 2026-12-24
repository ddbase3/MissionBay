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
 * Stores embedding-orchestrator compositions by explicit, stable record ID.
 * Storage does not schedule or execute an orchestrator. Each target collection
 * has at most one owner, including disabled records.
 */
interface IEmbeddingOrchestratorConfigRepository {

	/**
	 * Lists all stored compositions, indexed by their exact record IDs.
	 * @return array<string,array{embedding_preset:string,vector_store_preset:string,collection_key:string,filters:?array,enabled:bool,label:string}>
	 * @throws \InvalidArgumentException Invalid stored ID.
	 */
	public function getConfigs(): array;

	/**
	 * Reads only the requested record, without persisting anything. A null filters value denotes an unmigrated record. A missing
	 * record returns empty references for configuration, never another record.
	 * Stored legacy records without enabled are enabled.
	 * @param string $id Canonical lowercase orchestrator ID.
	 * @return array{embedding_preset:string,vector_store_preset:string,collection_key:string,filters:?array,enabled:bool,label:string}
	 * @throws \InvalidArgumentException Invalid ID.
	 */
	public function getConfig(string $id): array;

	/**
	 * Persists a complete composition under the given ID. This does not start
	 * workers, alter queue state or change any other composition.
	 * @param string $id Canonical lowercase orchestrator ID.
	 * @param string $embeddingPreset Embedding component preset ID.
	 * @param string $vectorStorePreset Vector-store component preset ID.
	 * @param string $collectionKey Logical retrieval collection key.
	 * @param array $filters Validated criterion configurations; empty means full inventory.
	 * @param bool|null $enabled Explicit activation; null preserves the existing value (true for a new record).
	 * @param string|null $label Display label; null preserves the stored label. Empty displays the ID.
	 * @return void
	 * @throws \InvalidArgumentException Invalid ID, missing required reference, occupied collection or change of an existing target.
	 */
	public function saveConfig(string $id, string $embeddingPreset, string $vectorStorePreset, string $collectionKey, array $filters, ?bool $enabled = null, ?string $label = null): void;
}

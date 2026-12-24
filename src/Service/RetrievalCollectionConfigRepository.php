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

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Api\IRetrievalCollectionConfigRepository;
use Base3\MissionBay\Api\IRetrievalCollectionSchema;

final class RetrievalCollectionConfigRepository implements IRetrievalCollectionConfigRepository {

	private const GROUP = 'retrieval-collection';

	public function __construct(
		private readonly ISettingsStore $settingsStore,
		private readonly ConfiguredServiceRuntimeResolver $runtimeResolver,
		private readonly IClassMap $classMap
	) {}

	public function getCollections(): array {
		$result = [];
		foreach($this->settingsStore->getGroup(self::GROUP) as $key => $settings) {
			if(!is_string($key) || !is_array($settings)) {
				continue;
			}
			$key = $this->normalizeKey($key);
			$backend = trim((string)($settings['backend_collection'] ?? ''));
			if($key === '' || $backend === '') {
				continue;
			}
			$result[$key] = [
				'backend_collection' => $backend,
				'embedding_service' => trim((string)($settings['embedding_service'] ?? '')),
				'vector_store_service' => trim((string)($settings['vector_store_service'] ?? '')),
				'definition' => trim((string)($settings['definition'] ?? ''))
			];
		}
		ksort($result, SORT_NATURAL | SORT_FLAG_CASE);
		return $result;
	}

	public function hasCollection(string $collectionKey): bool {
		return isset($this->getCollections()[$this->normalizeKey($collectionKey)]);
	}

	public function getCollection(string $collectionKey): array {
		$key = $this->normalizeKey($collectionKey);
		$record = $this->getCollections()[$key] ?? null;
		if($record === null || in_array('', $record, true)) {
			throw new \InvalidArgumentException('Unknown or incomplete retrieval collection: ' . $key);
		}
		return $record;
	}

	public function getBackendCollectionName(string $collectionKey): string {
		return $this->getCollection($collectionKey)['backend_collection'];
	}

	public function getDimensions(string $collectionKey): int {
		return $this->dimensions($this->getCollection($collectionKey)['embedding_service']);
	}

	public function saveCollection(string $collectionKey, string $backendCollection, string $embeddingService, string $vectorStoreService, string $definition): void {
		$collectionKey = $this->normalizeKey($collectionKey);
		$backendCollection = trim($backendCollection);
		$embeddingService = trim($embeddingService);
		$vectorStoreService = trim($vectorStoreService);
		$definition = trim($definition);
		if($collectionKey === '' || $backendCollection === '') {
			throw new \InvalidArgumentException('Collection key and backend name must not be empty.');
		}
		if(!preg_match('/^[a-z0-9._-]+$/D', $embeddingService) || !preg_match('/^[a-z0-9._-]+$/D', $vectorStoreService)) {
			throw new \InvalidArgumentException('Invalid provider service id.');
		}
		$this->dimensions($embeddingService);
		$store = $this->runtimeResolver->loadServiceConfig('service-vectorstore', $vectorStoreService, 'vectorstore');
		$this->runtimeResolver->loadConnectionConfig($store->getConnectionId());
		if($this->classMap->getClassByInterfaceName(IRetrievalCollectionSchema::class, $definition) === null) {
			throw new \InvalidArgumentException('Unknown collection definition: ' . $definition);
		}
		foreach($this->getCollections() as $existingKey => $existing) {
			if($existingKey === $collectionKey || $existing['backend_collection'] !== $backendCollection) {
				continue;
			}
			if($existing['vector_store_service'] === '') {
				throw new \InvalidArgumentException('Complete existing mapping before assigning the same physical name: ' . $existingKey);
			}
			$other = $this->runtimeResolver->loadServiceConfig('service-vectorstore', $existing['vector_store_service'], 'vectorstore');
			if($store->getConnectionId() === $other->getConnectionId()) {
				throw new \InvalidArgumentException('Backend collection is already assigned to key: ' . $existingKey);
			}
		}
		$this->settingsStore->set(self::GROUP, $collectionKey, [
			'backend_collection' => $backendCollection,
			'embedding_service' => $embeddingService,
			'vector_store_service' => $vectorStoreService,
			'definition' => $definition
		]);
		$this->settingsStore->save();
	}

	public function removeCollection(string $collectionKey): void {
		$collectionKey = $this->normalizeKey($collectionKey);
		if($collectionKey === '') {
			return;
		}
		$this->settingsStore->remove(self::GROUP, $collectionKey);
		$this->settingsStore->save();
	}

	private function dimensions(string $embeddingService): int {
		$service = $this->runtimeResolver->loadServiceConfig('service-embedding', $embeddingService, 'embedding');
		$value = filter_var($service->getOptions()['dimensions'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
		if($value === false) {
			throw new \InvalidArgumentException('Embedding service requires a positive configured dimension: ' . $embeddingService);
		}
		return $value;
	}

	private function normalizeKey(string $value): string {
		$value = strtolower(trim($value));
		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}
}

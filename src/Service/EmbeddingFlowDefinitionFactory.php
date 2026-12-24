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

use Base3\AssistantFoundation\Api\IAiEmbeddingModel;
use Base3\AssistantFoundation\Api\IRetrievalCollectionDefinition;
use Base3\AssistantFoundation\Api\IRetrievalIndex;
use Base3\MissionBay\Api\IAgentComponentPresetCatalog;
use Base3\MissionBay\Api\IAgentComponentPresetFlowExpander;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Api\IRetrievalCollectionConfigRepository;
use Base3\MissionBay\Resource\Extractor\EmbeddingQueue\EmbeddingQueueExtractorAgentResource;

/**
 * Builds the common indexing flow from one discovered source and configured presets.
 */
final class EmbeddingFlowDefinitionFactory implements IEmbeddingFlowDefinitionFactory {

	public function __construct(
		private readonly IClassMap $classMap,
		private readonly IAgentComponentPresetCatalog $presetCatalog,
		private readonly IAgentComponentPresetFlowExpander $presetFlowExpander,
		private readonly IRetrievalCollectionDefinition $collectionDefinition,
		private readonly IRetrievalCollectionConfigRepository $collectionRepository
	) {}

	public function create(string $orchestratorId, string $sourceSystem, array $config): array {
		if (!preg_match('/^[a-z0-9._-]{1,190}$/D', $orchestratorId)) {
			throw new \InvalidArgumentException('A valid orchestrator id is required.');
		}
		$embeddingPreset = trim((string)($config['embedding_preset'] ?? ''));
		$vectorStorePreset = trim((string)($config['vector_store_preset'] ?? ''));
		$collectionKey = trim((string)($config['collection_key'] ?? ''));

		if($embeddingPreset === '' || $vectorStorePreset === '' || $collectionKey === '') {
			throw new \RuntimeException('Embedding orchestrator is not configured.');
		}
		if(!$this->presetCatalog->presetImplements($embeddingPreset, IAiEmbeddingModel::class)) {
			throw new \RuntimeException('Configured embedding preset does not expose IAiEmbeddingModel: ' . $embeddingPreset);
		}
		if(!$this->presetCatalog->presetImplements($vectorStorePreset, IRetrievalIndex::class)) {
			throw new \RuntimeException('Configured vector-store preset does not expose IRetrievalIndex: ' . $vectorStorePreset);
		}
		if(!in_array($collectionKey, $this->collectionDefinition->getCollectionKeys(), true)) {
			throw new \RuntimeException('Configured collection key is not available: ' . $collectionKey);
		}

		$source = $this->resolveSource($sourceSystem);
		if ($this->collectionRepository->getCollection($collectionKey)['definition'] !== $source->getCollectionDefinitionName()) {
			throw new \RuntimeException('Incompatible collection definition for embedding source ' . $sourceSystem . ': ' . $collectionKey);
		}

		$sourceResources = $source->getIndexingResources($orchestratorId, $collectionKey);
		$claimLimit = $sourceResources['claim_limit'] ?? null;
		if (!is_int($claimLimit) || $claimLimit <= 0 || array_key_exists('extractor', $sourceResources)) {
			throw new \RuntimeException('Invalid queue batch declaration for source ' . $sourceSystem);
		}
		$sourceDocks = ['extractor' => ['extractor']];
		$resources = [[
			'id' => 'extractor',
			'type' => EmbeddingQueueExtractorAgentResource::getName(),
			'config' => [
				'claim_limit' => ['mode' => 'fixed', 'value' => $claimLimit],
				'orchestrator_id' => ['mode' => 'fixed', 'value' => $orchestratorId],
				'collection_key' => ['mode' => 'fixed', 'value' => $collectionKey]
			]
		]];
		$usedIds = ['logger' => true, 'extractor' => true];
		$parsers = $sourceResources['parsers'] ?? null;
		if (!is_array($parsers) || !array_is_list($parsers) || $parsers === [] || count($parsers) > 99) {
			throw new \RuntimeException('Invalid indexing parser declarations for source ' . $sourceSystem);
		}
		foreach (['parser' => $parsers, 'chunker' => [$sourceResources['chunker'] ?? []]] as $role => $declarations) {
			$sourceDocks[$role] = [];
			foreach ($declarations as $resource) {
				if (!is_array($resource)) throw new \RuntimeException('Invalid indexing resource for source ' . $sourceSystem . ': ' . $role);
				$id = (string)($resource['id'] ?? '');
				if ($id === '' || empty($resource['type']) || isset($usedIds[$id]) || str_starts_with($id, 'preset_')) {
					throw new \RuntimeException('Invalid indexing resource for source ' . $sourceSystem . ': ' . $role);
				}
				$usedIds[$id] = true;
				$sourceDocks[$role][] = $id;
				$resources[] = $resource;
			}
		}
		$resources[] = [
			'id' => 'logger',
			'type' => 'loggerresource',
			'config' => ['scope' => ['mode' => 'fixed', 'value' => 'embedding']]
		];
		$flow = [
			'nodes' => [],
			'resources' => $resources,
			'connections' => []
		];

		$expanded = $this->presetFlowExpander->expand($flow, [$embeddingPreset, $vectorStorePreset]);
		$warnings = $expanded['warnings'];
		if($warnings !== []) {
			throw new \RuntimeException('Unable to expand embedding orchestrator presets: ' . implode(' ', array_map('strval', $warnings)));
		}

		$flow = $expanded['flow'];
		$resourceIds = $expanded['resource_ids'];
		$embeddingResourceId = trim((string)($resourceIds[$embeddingPreset] ?? ''));
		$vectorStoreResourceId = trim((string)($resourceIds[$vectorStorePreset] ?? ''));

		if($embeddingResourceId === '' || $vectorStoreResourceId === ''
			|| !in_array($embeddingResourceId, array_column($flow['resources'], 'id'), true)
			|| !in_array($vectorStoreResourceId, array_column($flow['resources'], 'id'), true)) {
			throw new \RuntimeException('Embedding orchestrator presets could not be materialized into the indexing flow.');
		}

		$flow['nodes'][] = [
			'id' => 'indexing',
			'type' => 'aiindexingnode',
			'docks' => [
				'extractor' => $sourceDocks['extractor'],
				'parser' => $sourceDocks['parser'],
				'chunker' => $sourceDocks['chunker'],
				'embedder' => [$embeddingResourceId],
				'vectordb' => [$vectorStoreResourceId],
				'logger' => ['logger']
			],
			'inputs' => [
				'mode' => 'replace',
				'debug' => false,
				'debug_preview_len' => 180
			]
		];

		return $flow;
	}

	public function resolveSourceForCollection(string $collectionKey): IEmbeddingSourceDefinition {
		$definition = $this->collectionRepository->getCollection($collectionKey)['definition'];
		return $this->findSource(null, $definition);
	}

	private function resolveSource(string $sourceSystem): IEmbeddingSourceDefinition {
		return $this->findSource($sourceSystem, null);
	}

	/**
	 * Source identity and schema matching use the same discovery boundary.
	 */
	private function findSource(?string $sourceSystem, ?string $definition): IEmbeddingSourceDefinition {
		$source = null;
		$identity = $sourceSystem ?? $definition;
		foreach ($this->classMap->getInstancesByInterface(IEmbeddingSourceDefinition::class) as $candidate) {
			if (!$candidate instanceof IEmbeddingSourceDefinition) continue;
			if ($sourceSystem !== null && $candidate->getSourceSystem() !== $sourceSystem) continue;
			if ($definition !== null && $candidate->getCollectionDefinitionName() !== $definition) continue;
			if ($source !== null) throw new \RuntimeException('Duplicate embedding source: ' . $identity);
			$source = $candidate;
		}
		if ($source === null) throw new \RuntimeException('Embedding source unavailable: ' . $identity);
		return $source;
	}
}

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

use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingInventoryRunner;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingOrchestratorScheduler;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;

/**
 * Selects one configured orchestrator for each invocation of an existing worker job.
 */
final class EmbeddingOrchestratorScheduler implements IEmbeddingOrchestratorScheduler {

	public function __construct(
		private readonly IEmbeddingOrchestratorConfigRepository $orchestrators,
		private readonly IEmbeddingFlowDefinitionFactory $flowDefinitionFactory,
		private readonly IStateStore $state,
		private readonly IEmbeddingInventoryRunner $inventory
	) {}

	/**
	 * {@inheritDoc}
	 */
	public function next(string $jobName): ?string {
		$ids = [];
		foreach ($this->orchestrators->getConfigs() as $id => $config) {
			if ($config['enabled']) $ids[] = (string)$id;
		}
		if ($ids === []) return null;
		sort($ids, SORT_STRING);
		$key = 'missionbay.embedding.schedule.' . $jobName . '.last_id';
		$previous = (string)$this->state->get($key, '');
		$next = $ids[0];
		foreach ($ids as $id) {
			if (strcmp($id, $previous) > 0) {
				$next = $id;
				break;
			}
		}
		$this->state->set($key, $next);
		$this->state->flush();
		return $next;
	}

	/**
	 * {@inheritDoc}
	 */
	public function resolveSource(string $id): IEmbeddingSourceDefinition {
		$configs = $this->orchestrators->getConfigs();
		$config = $configs[$id] ?? null;
		if ($config === null || !$config['enabled']) throw new \RuntimeException('Embedding orchestrator unavailable: ' . $id);
		$collection = $config['collection_key'];
		if ($collection === '' || $config['embedding_preset'] === '' || $config['vector_store_preset'] === '') {
			throw new \RuntimeException('Embedding orchestrator is not configured.');
		}
		foreach ($configs as $otherId => $other) {
			if ((string)$otherId !== $id && $other['collection_key'] === $collection) {
				throw new \RuntimeException('Collection is already assigned to orchestrator: ' . $otherId);
			}
		}
		return $this->flowDefinitionFactory->resolveSourceForCollection($collection);
	}

	/**
	 * {@inheritDoc}
	 */
	public function requestInventoryForSource(string $sourceSystem): void {
		foreach ($this->matchingConfigs($sourceSystem) as $id => $config) {
			$this->markScanRequested((string)$id);
		}
		$this->state->flush();
	}

	/**
	 * {@inheritDoc}
	 */
	public function requestRefreshForSource(string $sourceSystem, string $sourceKind, array $sourceIntIds): void {
		if (!preg_match('/^[a-z0-9._-]{1,32}$/D', $sourceSystem) || !preg_match('/^[a-z0-9._-]{1,32}$/D', $sourceKind)) {
			throw new \InvalidArgumentException('Invalid embedding source identity.');
		}
		foreach ($sourceIntIds as $id) {
			if (!is_int($id) || $id <= 0 || $id > 2147483647) throw new \InvalidArgumentException('Invalid native embedding source ID.');
		}
		if ($sourceIntIds === []) return;
		$failure = null;
		foreach ($this->matchingConfigs($sourceSystem) as $id => $config) {
			try {
				if ($config['enabled']) {
					$this->inventory->requestRefresh((string)$id, $sourceSystem, $sourceKind, $sourceIntIds);
				} else {
					$this->markScanRequested((string)$id);
				}
			} catch (\Throwable $e) {
				$failure ??= $e;
			}
		}
		$this->state->flush();
		if ($failure !== null) throw $failure;
	}

	private function markScanRequested(string $id): void {
		$this->state->set('missionbay.embedding.enqueue.' . $id . '.requested_scan', bin2hex(random_bytes(16)));
	}

	private function matchingConfigs(string $sourceSystem): iterable {
		foreach ($this->orchestrators->getConfigs() as $id => $config) {
			if ($config['collection_key'] === '') continue;
			try {
				$source = $this->flowDefinitionFactory->resolveSourceForCollection($config['collection_key']);
			} catch (\InvalidArgumentException | \RuntimeException $e) {
				// Do not turn invalid configuration into an empty inventory or block unrelated sources.
				error_log('MissionBay embedding inventory request: ' . $id . ': ' . $e->getMessage());
				continue;
			}
			if ($source->getSourceSystem() !== $sourceSystem) continue;
			yield $id => $config;
		}
	}
}

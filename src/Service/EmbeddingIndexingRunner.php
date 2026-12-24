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

use Base3\MissionBay\Api\IAgentContextFactory;
use Base3\MissionBay\Api\IAgentFlowFactory;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingIndexingRunner;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;

/**
 * Runs the existing indexing flow for one scope; the extractor owns claim eligibility.
 */
final class EmbeddingIndexingRunner implements IEmbeddingIndexingRunner {

	public function __construct(
		private readonly IAgentContextFactory $contextFactory,
		private readonly IAgentFlowFactory $flowFactory,
		private readonly IEmbeddingFlowDefinitionFactory $flowDefinitionFactory,
		private readonly IEmbeddingOrchestratorConfigRepository $orchestrators
	) {}

	public function run(string $orchestratorId, string $sourceSystem): string {
		try {
			$config = $this->orchestrators->getConfig($orchestratorId);
			if (!$config['enabled']) return 'Skip (orchestrator disabled)';
			if (!is_array($config['filters'] ?? null)) return 'Embedding filter configuration not migrated';
			$flowConfig = $this->flowDefinitionFactory->create($orchestratorId, $sourceSystem, $config);
			$context = $this->contextFactory->createContext();
			$flow = $this->flowFactory->createFromArray('strictflow', $flowConfig, $context);
			$out = $flow->run([]);
		}
		catch(\Throwable $e) {
			return 'Embedding flow failed: ' . $e->getMessage();
		}

		$stats = $out['indexing']['stats'] ?? [];
		$error = $out['indexing']['error'] ?? null;

		$msg = 'Worker done';

		if(is_array($stats)) {
			$msg .= ' - items: ' . (int)($stats['num_items_done'] ?? 0)
				. ', failed: ' . (int)($stats['num_items_failed'] ?? 0)
				. ', chunks: ' . (int)($stats['num_chunks'] ?? 0)
				. ', vectors: ' . (int)($stats['num_vectors'] ?? 0);
		}

		if($error) {
			$msg .= ' - error: ' . (string)$error;
		}

		return $msg;
	}
}

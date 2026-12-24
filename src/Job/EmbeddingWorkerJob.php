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

namespace Base3\MissionBay\Job;

use Base3\CoreFoundation\Worker\Api\IJob;
use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\MissionBay\Api\IEmbeddingIndexingRunner;
use Base3\MissionBay\Api\IEmbeddingOrchestratorScheduler;

/**
 * Executes one bounded orchestrator step using the existing MasterWorker.
 */
final class EmbeddingWorkerJob implements IJob {

	private const DEFAULT_PRIORITY = 5;

	public function __construct(
		private readonly IConfiguration $configuration,
		private readonly IDatabase $db,
		private readonly IEmbeddingIndexingRunner $runner,
		private readonly IEmbeddingOrchestratorScheduler $scheduler
	) {}

	public static function getName(): string {
		return 'embeddingworkerjob';
	}

	public function isActive() {
		return ((int)$this->configuration->getValue('job', self::getName() . '.active', 0)) === 1;
	}

	public function getPriority() {
		return (int)$this->configuration->getValue('job', self::getName() . '.priority', self::DEFAULT_PRIORITY);
	}

	public function go() {
		$this->db->connect();
		if (!$this->db->connected()) return 'DB not connected';
		try {
			$this->configuration->reload();
			$id = $this->scheduler->next(self::getName());
			if ($id === null) return 'Skip (no enabled embedding orchestrator)';
			$source = $this->scheduler->resolveSource($id);
			return $id . ' | ' . $this->runner->run($id, $source->getSourceSystem());
		} catch (\Throwable $e) {
			return 'Embedding job failed' . (isset($id) ? ' (' . $id . ')' : '') . ': ' . $e->getMessage();
		}
	}
}

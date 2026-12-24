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

namespace Base3\MissionBay\Migration;

use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Migration\Api\IDatabaseMigrationProvider;
use Base3\CoreFoundation\State\Api\IStateStore;

/**
 * The single schema owner for MissionBay's shared embedding inventory and queue.
 */
final class EmbeddingQueueMigrationProvider implements IDatabaseMigrationProvider {

	public function __construct(private readonly IContainer $container) {}

	public static function getName(): string {
		return 'embeddingqueuemigrationprovider';
	}

	public function isActive(): bool {
		return $this->container->has(IDatabase::class);
	}

	public function getMigrations(): array {
		$db = $this->container->get(IDatabase::class);
		return [
			new Migration001EmbeddingQueueSchema($db),
			new Migration002EmbeddingCleanupState($this->container->get(IStateStore::class)),
			new Migration003EmbeddingRefreshRequests($db)
		];
	}
}

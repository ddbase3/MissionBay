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

namespace Base3\MissionBay\Migration;

use Base3\CoreFoundation\Migration\Api\IDatabaseMigration;
use Base3\CoreFoundation\State\Api\IStateStore;

/** Transfers the existing daily checkpoints and retention options to MissionBay. */
final class Migration002EmbeddingCleanupState implements IDatabaseMigration {

	public function __construct(private readonly IStateStore $state) {}

	public static function getName(): string { return 'migration002embeddingcleanupstate'; }

	public function getVersion(): string { return '20261208003'; }

	public function getDescription(): string { return 'Move embedding cleanup state from MissionBayIlias to MissionBay.'; }

	public function up(): void {
		foreach ([
			'embeddingqueuecleanup' => ['last_run_at', 'ttl_hours', 'delete_batch', 'cleanup_seen_deletes'],
			'embeddingcachecleanup' => ['last_run_at', 'retention_hours', 'delete_batch', 'table']
		] as $job => $keys) {
			foreach ($keys as $key) {
				$old = 'missionbayilias.job.' . $job . '.' . $key;
				$new = 'missionbay.job.' . $job . '.' . $key;
				if (!$this->state->has($old)) continue;
				if (!$this->state->has($new)) {
					$value = $this->state->get($old);
					$this->state->set($new, $value);
					$this->state->flush();
					if (!$this->state->has($new) || $this->state->get($new) !== $value) {
						throw new \RuntimeException('Cannot transfer embedding cleanup state: ' . $key);
					}
				}
				$this->state->delete($old);
				$this->state->flush();
				if ($this->state->has($old)) throw new \RuntimeException('Cannot remove old embedding cleanup state: ' . $key);
			}
		}
	}
}

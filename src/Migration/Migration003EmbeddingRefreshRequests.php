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

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Migration\Api\IDatabaseMigration;
use Base3\CoreFoundation\Migration\Exception\MigrationException;

/** Adds identity-only refresh requests to the existing shared queue. */
final class Migration003EmbeddingRefreshRequests implements IDatabaseMigration {

	public function __construct(private readonly IDatabase $db) {}

	public static function getName(): string { return 'migration003embeddingrefreshrequests'; }

	public function getVersion(): string { return '20261208004'; }

	public function getDescription(): string { return 'Support targeted refresh requests in the shared embedding queue.'; }

	public function up(): void {
		$this->db->connect();
		$column = $this->db->singleQuery("SHOW COLUMNS FROM base3_embedding_job WHERE Field = 'job_type'");
		$this->assertSuccess();
		$type = strtolower((string)($column['Type'] ?? ''));
		if (!in_array($type, ["enum('upsert','delete')", "enum('upsert','delete','refresh')"], true) || ($column['Null'] ?? '') !== 'NO') {
			throw new MigrationException('Unexpected embedding job type column.');
		}
		$rows = $this->db->multiQuery("SHOW INDEX FROM base3_embedding_job WHERE Key_name = 'ix_refresh'");
		$this->assertSuccess();
		$columns = [];
		foreach ($rows as $row) {
			if ((int)$row['Non_unique'] !== 1 || ($row['Sub_part'] ?? null) !== null) throw new MigrationException('Unexpected embedding refresh index.');
			$columns[(int)$row['Seq_in_index']] = $row['Column_name'];
		}
		ksort($columns);
		$expected = ['orchestrator_id', 'job_type', 'state', 'source_kind', 'attempts', 'job_id'];
		if ($columns !== [] && array_values($columns) !== $expected) throw new MigrationException('Unexpected embedding refresh index.');
		$changes = [];
		if ($type !== "enum('upsert','delete','refresh')") $changes[] = "MODIFY COLUMN job_type ENUM('upsert','delete','refresh') NOT NULL";
		if ($columns === []) $changes[] = 'ADD KEY ix_refresh (' . implode(', ', $expected) . ')';
		if ($changes !== []) {
			$this->db->nonQuery('ALTER TABLE base3_embedding_job ' . implode(', ', $changes));
			$this->assertSuccess();
		}
	}

	private function assertSuccess(): void {
		if ($this->db->isError()) throw new MigrationException('Cannot migrate embedding refresh requests: ' . $this->db->errorMessage());
	}
}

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

/**
 * Takes over the existing embedding tables without rewriting migration history.
 * Creates the final schema for new deployments and upgrades the known historical
 * inventory layout in place. An incompatible schema must be resolved explicitly
 * by the operator; this migration never drops tables or deletes inventory rows.
 */
final class Migration001EmbeddingQueueSchema implements IDatabaseMigration {

	public function __construct(private readonly IDatabase $db) {}

	public static function getName(): string {
		return 'missionbay_embedding_queue_001_schema';
	}

	public function getVersion(): string {
		return '20261208002';
	}

	public function getDescription(): string {
		return 'Establish MissionBay as the owner of the orchestrator-scoped embedding inventory and queue.';
	}

	public function up(): void {
		$this->db->connect();
		$schema = self::schema();
		$plans = [];
		$missing = [];
		foreach ($schema as $table => $definition) {
			$engine = $this->db->scalarQuery("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . $table . "'");
			$this->assertSuccess('Cannot inspect table ' . $table);
			if ($engine === null) {
				$missing[] = $table;
				$plans[$table] = [$this->createSql($table, $definition)];
				continue;
			}
			if (strcasecmp((string)$engine, 'InnoDB') !== 0) {
				throw new MigrationException('Embedding table is not InnoDB: ' . $table);
			}
			$plans[$table] = $this->planExisting($table, $definition);
		}

		// A half-created empty schema may be resumed. A missing partner of a
		// populated inventory or queue requires operator recovery, not guessing.
		if (count($missing) === 1) {
			$existing = array_values(array_diff(array_keys($schema), $missing))[0];
			$count = $this->db->scalarQuery('SELECT COUNT(*) FROM ' . $existing);
			$this->assertSuccess('Cannot inspect remaining embedding table');
			if ($count === null || (int)$count !== 0) {
				throw new MigrationException('An embedding table is missing while its partner contains data. Restore the backup before proceeding.');
			}
		}

		// Inspect both tables completely before the first DDL statement.
		foreach ($plans as $statements) {
			foreach ($statements as $sql) {
				$this->db->nonQuery($sql);
				$this->assertSuccess('Cannot apply embedding queue schema');
			}
		}
	}

	/** @return array<string, array{columns:array<string,string>,indexes:array<string,array{string,list<string>}>}> */
	private static function schema(): array {
		return [
			'base3_embedding_seen' => [
				'columns' => [
					'content_id' => "BINARY(16) NOT NULL",
					'source_system' => "VARCHAR(32) NOT NULL",
					'source_kind' => "VARCHAR(32) NOT NULL",
					'source_locator' => "VARCHAR(255) NOT NULL",
					'container_obj_id' => "INT NULL",
					'source_int_id' => "INT NULL",
					'last_seen_version' => "DATETIME NOT NULL",
					'last_seen_version_token' => "VARCHAR(64) NULL",
					'last_seen_at' => "DATETIME NOT NULL",
					'inventory_scan_token' => "CHAR(32) NOT NULL DEFAULT ''",
					'missing_since' => "DATETIME NULL",
					'delete_job_id' => "BIGINT NULL",
					'deleted_at' => "DATETIME NULL",
					'orchestrator_id' => "VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL",
				],
				'indexes' => [
					'PRIMARY' => ['PRIMARY KEY', ['orchestrator_id', 'content_id']],
					'uq_source' => ['UNIQUE KEY uq_source', ['orchestrator_id', 'source_system', 'source_kind', 'source_locator']],
					'ix_kind' => ['KEY ix_kind', ['source_kind']],
					'ix_source_int' => ['KEY ix_source_int', ['orchestrator_id', 'source_kind', 'source_int_id']],
					'ix_container' => ['KEY ix_container', ['container_obj_id']],
					'ix_missing' => ['KEY ix_missing', ['missing_since']],
					'ix_delete_job' => ['KEY ix_delete_job', ['delete_job_id']],
					'ix_last_seen' => ['KEY ix_last_seen', ['last_seen_at']],
					'ix_inventory_scan' => ['KEY ix_inventory_scan', ['orchestrator_id', 'source_system', 'source_kind', 'inventory_scan_token']],
				]
			],
			'base3_embedding_job' => [
				'columns' => [
					'job_id' => "BIGINT NOT NULL AUTO_INCREMENT",
					'content_id' => "BINARY(16) NOT NULL",
					'source_kind' => "VARCHAR(32) NOT NULL",
					'source_locator' => "VARCHAR(255) NULL",
					'container_obj_id' => "INT NULL",
					'source_int_id' => "INT NULL",
					'source_version' => "DATETIME NULL",
					'source_version_token' => "VARCHAR(64) NOT NULL DEFAULT ''",
					'job_type' => "ENUM('upsert','delete') NOT NULL",
					'state' => "ENUM('pending','running','done','error','superseded') NOT NULL DEFAULT 'pending'",
					'priority' => "TINYINT NOT NULL DEFAULT 1",
					'attempts' => "INT NOT NULL DEFAULT 0",
					'locked_until' => "DATETIME NULL",
					'claim_token' => "CHAR(36) NULL",
					'claimed_at' => "DATETIME NULL",
					'created_at' => "DATETIME NOT NULL",
					'updated_at' => "DATETIME NOT NULL",
					'error_message' => "TEXT NULL",
					'orchestrator_id' => "VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL",
				],
				'indexes' => [
					'PRIMARY' => ['PRIMARY KEY', ['job_id']],
					'uq_job' => ['UNIQUE KEY uq_job', ['orchestrator_id', 'content_id', 'source_version', 'source_version_token', 'job_type']],
					'ix_claim' => ['KEY ix_claim', ['orchestrator_id', 'state', 'priority', 'locked_until', 'updated_at']],
					'ix_claim_token' => ['KEY ix_claim_token', ['claim_token']],
					'ix_kind' => ['KEY ix_kind', ['source_kind']],
					'ix_content' => ['KEY ix_content', ['orchestrator_id', 'content_id', 'job_type']],
					'ix_container' => ['KEY ix_container', ['container_obj_id']],
					'ix_source_int' => ['KEY ix_source_int', ['orchestrator_id', 'source_kind', 'source_int_id']],
				]
			],
		];
	}

	private function createSql(string $table, array $definition): string {
		$parts = [];
		foreach ($definition['columns'] as $name => $declaration) $parts[] = $name . ' ' . $declaration;
		foreach ($definition['indexes'] as [$declaration, $columns]) $parts[] = $declaration . ' (' . implode(', ', $columns) . ')';
		return 'CREATE TABLE ' . $table . " (\n\t" . implode(",\n\t", $parts) . "\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
	}

	/** @return list<string> Non-destructive DDL/DML for a known schema or a resumable partial upgrade. */
	private function planExisting(string $table, array $definition): array {
		$columns = [];
		foreach ($this->query('SHOW FULL COLUMNS FROM ' . $table) as $row) $columns[(string)$row['Field']] = $row;
		$scope = isset($columns['orchestrator_id']);
		$clauses = [];
		$before = [];
		$after = [];
		foreach ($columns as $name => $row) {
			if (!isset($definition['columns'][$name])) $this->unexpected($table, 'column ' . $name);
		}
		foreach ($definition['columns'] as $name => $declaration) {
			if (!isset($columns[$name])) {
				if ($name === 'orchestrator_id') {
					$clauses[] = 'ADD COLUMN ' . $name . ' ' . $declaration . " DEFAULT 'default'";
					continue;
				}
				if ($name === 'inventory_scan_token' && !$scope) {
					$clauses[] = 'ADD COLUMN ' . $name . ' ' . $declaration;
					continue;
				}
				$this->unexpected($table, 'missing column ' . $name);
			}
			$row = $columns[$name];
			preg_match('/^[a-z]+(?:\([^)]*\))?/i', $declaration, $match);
			$actualType = preg_replace('/^(tinyint|int|bigint)\(\d+\)$/i', '$1', strtolower((string)$row['Type']));
			if ($actualType !== strtolower($match[0])) $this->unexpected($table, 'type of ' . $name);
			$expectedNull = str_contains($declaration, 'NOT NULL') ? 'NO' : 'YES';
			if ($name === 'source_version_token' && $row['Null'] !== 'NO') {
				// The old version-token migration normalized NULL to the empty string.
				$before[] = "UPDATE " . $table . " SET source_version_token = '' WHERE source_version_token IS NULL";
				$clauses[] = 'MODIFY COLUMN ' . $name . ' ' . $declaration;
			} elseif ($row['Null'] !== $expectedNull) {
				$this->unexpected($table, 'nullability of ' . $name);
			}
			if ($name === 'orchestrator_id' && (string)$row['Collation'] !== 'ascii_bin') $this->unexpected($table, 'collation of orchestrator_id');
		}

		$indexes = [];
		foreach ($this->query('SHOW INDEX FROM ' . $table) as $row) {
			$name = (string)$row['Key_name'];
			if (!isset($definition['indexes'][$name])) {
				if ((int)$row['Non_unique'] === 0) $this->unexpected($table, 'unique index ' . $name);
				continue;
			}
			$unique = str_starts_with($definition['indexes'][$name][0], 'KEY ') ? 1 : 0;
			if ((int)$row['Non_unique'] !== $unique || ($row['Sub_part'] ?? null) !== null) $this->unexpected($table, 'index ' . $name);
			$indexes[$name][(int)$row['Seq_in_index']] = (string)$row['Column_name'];
		}
		foreach ($definition['indexes'] as $name => [$declaration, $expected]) {
			$actual = $indexes[$name] ?? [];
			ksort($actual);
			$actual = array_values($actual);
			if ($actual === $expected) continue;
			$legacy = $expected[0] === 'orchestrator_id' ? array_slice($expected, 1) : $expected;
			$known = $actual === $legacy
				|| ($name === 'uq_job' && $actual === ['content_id', 'source_version', 'job_type'])
				|| ($actual === [] && !in_array($name, ['PRIMARY', 'uq_source'], true));
			if (!$known) $this->unexpected($table, 'index ' . $name);
			if ($actual !== []) $clauses[] = $name === 'PRIMARY' ? 'DROP PRIMARY KEY' : 'DROP INDEX ' . $name;
			$clauses[] = 'ADD ' . $declaration . ' (' . implode(', ', $expected) . ')';
		}
		if (!$scope || ($columns['orchestrator_id']['Default'] ?? null) !== null) {
			$after[] = 'ALTER TABLE ' . $table . ' ALTER COLUMN orchestrator_id DROP DEFAULT';
		}
		return array_merge($before, $clauses === [] ? [] : ['ALTER TABLE ' . $table . ' ' . implode(', ', $clauses)], $after);
	}

	private function query(string $sql): array {
		$rows = $this->db->multiQuery($sql);
		$this->assertSuccess('Cannot inspect embedding queue schema');
		return $rows;
	}

	private function unexpected(string $table, string $detail): never {
		throw new MigrationException('Incompatible embedding schema in ' . $table . ': ' . $detail . '. No automatic reset is performed.');
	}

	private function assertSuccess(string $message): void {
		if ($this->db->isError()) throw new MigrationException($message . ': ' . $this->db->errorMessage());
	}
}

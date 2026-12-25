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

namespace Base3\MissionBay\Test\Migration;

use Base3\CoreFoundation\Database\Api\IDatabase;

/**
 * Metadata fixture derived from the former ILIAS migrations, not the new migration's private declarations.
 */
final class EmbeddingQueueSchemaDatabaseStub implements IDatabase {

	public array $tables = [];
	public array $writes = [];
	public array $reads = [];
	public array $counts = [];
	public ?string $failRead = null;
	public ?int $failWrite = null;
	private bool $error = false;
	private array $result = [];

	public function __construct(bool $scoped = true, bool $oldTokenIndex = false) {
		$definitions = [
			'base3_embedding_seen' => [
				"content_id BINARY(16) NOT NULL",
				"source_system VARCHAR(32) NOT NULL",
				"source_kind VARCHAR(32) NOT NULL",
				"source_locator VARCHAR(255) NOT NULL",
				"container_obj_id INT NULL",
				"source_int_id INT NULL",
				"last_seen_version DATETIME NOT NULL",
				"last_seen_version_token VARCHAR(64) NULL",
				"last_seen_at DATETIME NOT NULL",
				"inventory_scan_token CHAR(32) NOT NULL DEFAULT ''",
				"missing_since DATETIME NULL",
				"delete_job_id BIGINT NULL",
				"deleted_at DATETIME NULL",
				"PRIMARY KEY (content_id)",
				"UNIQUE KEY uq_source (source_system, source_kind, source_locator)",
				"KEY ix_kind (source_kind)",
				"KEY ix_source_int (source_kind, source_int_id)",
				"KEY ix_container (container_obj_id)",
				"KEY ix_missing (missing_since)",
				"KEY ix_delete_job (delete_job_id)",
				"KEY ix_last_seen (last_seen_at)",
				"KEY ix_inventory_scan (source_system, source_kind, inventory_scan_token)",
			],
			'base3_embedding_job' => [
				"job_id BIGINT NOT NULL AUTO_INCREMENT",
				"content_id BINARY(16) NOT NULL",
				"source_kind VARCHAR(32) NOT NULL",
				"source_locator VARCHAR(255) NULL",
				"container_obj_id INT NULL",
				"source_int_id INT NULL",
				"source_version DATETIME NULL",
				"source_version_token VARCHAR(64) NOT NULL DEFAULT ''",
				"job_type ENUM('upsert','delete') NOT NULL",
				"state ENUM('pending','running','done','error','superseded') NOT NULL DEFAULT 'pending'",
				"priority TINYINT NOT NULL DEFAULT 1",
				"attempts INT NOT NULL DEFAULT 0",
				"locked_until DATETIME NULL",
				"claim_token CHAR(36) NULL",
				"claimed_at DATETIME NULL",
				"created_at DATETIME NOT NULL",
				"updated_at DATETIME NOT NULL",
				"error_message TEXT NULL",
				"PRIMARY KEY (job_id)",
				"UNIQUE KEY uq_job (content_id, source_version, source_version_token, job_type)",
				"KEY ix_claim (state, priority, locked_until, updated_at)",
				"KEY ix_claim_token (claim_token)",
				"KEY ix_kind (source_kind)",
				"KEY ix_content (content_id, job_type)",
				"KEY ix_container (container_obj_id)",
				"KEY ix_source_int (source_kind, source_int_id)",
			],
		];
		foreach ($definitions as $table => $lines) {
			$this->tables[$table] = ['columns' => [], 'indexes' => [], 'engine' => 'InnoDB'];
			foreach ($lines as $line) {
				if (preg_match('/^(PRIMARY KEY|(?:UNIQUE )?KEY (\w+)) \((.*)\)$/', $line, $match)) {
					$name = $match[1] === 'PRIMARY KEY' ? 'PRIMARY' : $match[2];
					$columns = explode(', ', $match[3]);
					$scopedNames = $table === 'base3_embedding_seen' ? ['PRIMARY', 'uq_source', 'ix_source_int', 'ix_inventory_scan'] : ['uq_job', 'ix_claim', 'ix_content', 'ix_source_int'];
					if ($scoped && in_array($name, $scopedNames, true)) array_unshift($columns, 'orchestrator_id');
					if ($oldTokenIndex && $name === 'uq_job') $columns = ['content_id', 'source_version', 'job_type'];
					if ($oldTokenIndex && $name === 'ix_inventory_scan') continue;
					foreach ($columns as $i => $column) $this->tables[$table]['indexes'][] = [
						'Key_name' => $name, 'Non_unique' => str_starts_with($match[1], 'KEY ') ? '1' : '0',
						'Seq_in_index' => (string)($i + 1), 'Column_name' => $column, 'Sub_part' => null
					];
					continue;
				}
				[$name, $declaration] = explode(' ', $line, 2);
				if ($oldTokenIndex && $name === 'inventory_scan_token') continue;
				preg_match('/^[a-z]+(?:\([^)]*\))?/i', $declaration, $match);
				$type = strtolower($match[0]);
				$type = ['int' => 'int(11)', 'bigint' => 'bigint(20)', 'tinyint' => 'tinyint(4)'][$type] ?? $type;
				$this->tables[$table]['columns'][] = [
					'Field' => $name, 'Type' => $type, 'Collation' => null,
					'Null' => str_contains($declaration, 'NOT NULL') && !($oldTokenIndex && $name === 'source_version_token') ? 'NO' : 'YES',
					'Default' => null
				];
			}
			if ($scoped) $this->tables[$table]['columns'][] = ['Field' => 'orchestrator_id', 'Type' => 'varchar(190)', 'Collation' => 'ascii_bin', 'Null' => 'NO', 'Default' => null];
		}
	}
	public function withConnectionScope(callable $work): mixed { return $work(); }


	public function connect(): void {}
	public function connected(): bool { return true; }
	public function disconnect(): void {}
	public function beginTransaction(): void { throw new \LogicException('DDL must not be wrapped in a transaction.'); }
	public function commit(): void { throw new \LogicException('Unexpected commit.'); }
	public function rollback(): void { throw new \LogicException('Unexpected rollback.'); }

	public function nonQuery(string $query): void {
		$this->writes[] = $query;
		$this->error = $this->failWrite === count($this->writes);
	}

	public function scalarQuery(string $query): mixed {
		$this->reads[] = $query;
		$this->error = $this->failRead !== null && str_contains($query, $this->failRead);
		if ($this->error) return null;
		if (preg_match("/TABLE_NAME = '([^']+)'/", $query, $match)) return $this->tables[$match[1]]['engine'] ?? null;
		if (preg_match('/^SELECT COUNT\(\*\) FROM (\w+)$/', $query, $match)) return $this->counts[$match[1]] ?? 0;
		throw new \LogicException('Unexpected SQL: ' . $query);
	}

	public function singleQuery(string $query): ?array {
		$this->reads[] = $query;
		$this->error = $this->failRead !== null && str_contains($query, $this->failRead);
		if ($this->error) return null;
		if (preg_match("/^SHOW COLUMNS FROM (\w+) WHERE Field = '([^']+)'$/", $query, $match)) {
			foreach ($this->tables[$match[1]]['columns'] ?? [] as $row) if ($row['Field'] === $match[2]) return $row;
			return null;
		}
		throw new \LogicException('Unexpected SQL: ' . $query);
	}
	public function &listQuery(string $query): array { throw new \LogicException('Unexpected SQL: ' . $query); }
	public function &multiQuery(string $query): array {
		$this->reads[] = $query;
		$this->error = $this->failRead !== null && str_contains($query, $this->failRead);
		if ($this->error) { $this->result = []; return $this->result; }
		if (preg_match("/^SHOW INDEX FROM (\w+) WHERE Key_name = '([^']+)'$/", $query, $match)) {
			$this->result = array_values(array_filter($this->tables[$match[1]]['indexes'] ?? [], static fn(array $row): bool => $row['Key_name'] === $match[2]));
			return $this->result;
		}
		if (preg_match('/^SHOW (FULL COLUMNS|INDEX) FROM (\w+)$/', $query, $match)) {
			$this->result = $this->tables[$match[2]][$match[1] === 'INDEX' ? 'indexes' : 'columns'];
			return $this->result;
		}
		throw new \LogicException('Unexpected SQL: ' . $query);
	}

	public function affectedRows(): int { return 0; }
	public function insertId(): int|string { return 0; }
	public function escape(string $str): string { return addslashes($str); }
	public function isError(): bool { return $this->error; }
	public function errorNumber(): int { return $this->error ? 1 : 0; }
	public function errorMessage(): string { return $this->error ? 'injected database failure' : ''; }
}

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

use Base3\CoreFoundation\Migration\Exception\MigrationException;
use Base3\MissionBay\Migration\Migration001EmbeddingQueueSchema;
use PHPUnit\Framework\TestCase;

final class EmbeddingQueueSchemaMigrationTest extends TestCase {

	public function testFreshInstallationCreatesOnlyTheTwoScopedTables(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub();
		$db->tables = [];
		(new Migration001EmbeddingQueueSchema($db))->up();
		self::assertCount(2, $db->writes);
		self::assertStringStartsWith('CREATE TABLE base3_embedding_seen', $db->writes[0]);
		self::assertStringStartsWith('CREATE TABLE base3_embedding_job', $db->writes[1]);
		self::assertStringContainsString('PRIMARY KEY (orchestrator_id, content_id)', $db->writes[0]);
		self::assertStringContainsString('UNIQUE KEY uq_source (orchestrator_id, source_system, source_kind, source_locator)', $db->writes[0]);
		self::assertStringContainsString('UNIQUE KEY uq_job (orchestrator_id, content_id, source_version, source_version_token, job_type)', $db->writes[1]);
		foreach ($db->writes as $sql) {
			self::assertStringContainsString('orchestrator_id VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL', $sql);
			self::assertStringContainsString('ENGINE=InnoDB', $sql);
			self::assertStringNotContainsString("DEFAULT 'default'", $sql);
		}
	}

	public function testExistingScopedIliasTablesAreAdoptedWithoutWrites(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub();
		$db->counts = ['base3_embedding_seen' => 96, 'base3_embedding_job' => 368];
		(new Migration001EmbeddingQueueSchema($db))->up();
		self::assertSame([], $db->writes);
		self::assertCount(6, $db->reads);
	}

	public function testKnownLegacyLayoutReceivesDefaultScopeWithoutChangingIds(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		(new Migration001EmbeddingQueueSchema($db))->up();
		self::assertCount(4, $db->writes);
		self::assertStringContainsString("DEFAULT 'default'", $db->writes[0]);
		self::assertStringContainsString('ADD PRIMARY KEY (orchestrator_id, content_id)', $db->writes[0]);
		self::assertStringContainsString('ADD UNIQUE KEY uq_job (orchestrator_id, content_id, source_version, source_version_token, job_type)', $db->writes[2]);
		self::assertSame('ALTER TABLE base3_embedding_seen ALTER COLUMN orchestrator_id DROP DEFAULT', $db->writes[1]);
		self::assertSame('ALTER TABLE base3_embedding_job ALTER COLUMN orchestrator_id DROP DEFAULT', $db->writes[3]);
		self::assertStringNotContainsString('DROP TABLE', implode("\n", $db->writes));
		self::assertStringNotContainsString('DELETE FROM', implode("\n", $db->writes));
	}

	public function testOlderVersionTokenAndScanMarkerAreUpgradedTogetherWithScope(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false, true);
		(new Migration001EmbeddingQueueSchema($db))->up();
		self::assertCount(5, $db->writes);
		self::assertStringContainsString('ADD COLUMN inventory_scan_token', $db->writes[0]);
		self::assertStringContainsString('ADD KEY ix_inventory_scan (orchestrator_id, source_system, source_kind, inventory_scan_token)', $db->writes[0]);
		self::assertSame("UPDATE base3_embedding_job SET source_version_token = '' WHERE source_version_token IS NULL", $db->writes[2]);
		self::assertStringContainsString("MODIFY COLUMN source_version_token VARCHAR(64) NOT NULL DEFAULT ''", $db->writes[3]);
	}

	public function testInterruptedScopeUpgradeResumesFromActualTableMetadata(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		$scoped = new EmbeddingQueueSchemaDatabaseStub();
		$db->tables['base3_embedding_seen'] = $scoped->tables['base3_embedding_seen'];
		foreach ($db->tables['base3_embedding_seen']['columns'] as &$row) {
			if ($row['Field'] === 'orchestrator_id') $row['Default'] = 'default';
		}
		unset($row);
		(new Migration001EmbeddingQueueSchema($db))->up();
		self::assertCount(3, $db->writes);
		self::assertSame('ALTER TABLE base3_embedding_seen ALTER COLUMN orchestrator_id DROP DEFAULT', $db->writes[0]);
		self::assertStringStartsWith('ALTER TABLE base3_embedding_job ADD COLUMN orchestrator_id', $db->writes[1]);
	}

	public function testPartialFreshCreationCanResumeOnlyWhenPartnerIsEmpty(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub();
		unset($db->tables['base3_embedding_job']);
		(new Migration001EmbeddingQueueSchema($db))->up();
		self::assertCount(1, $db->writes);
		self::assertStringStartsWith('CREATE TABLE base3_embedding_job', $db->writes[0]);
		$db->writes = [];
		$db->counts['base3_embedding_seen'] = 96;
		$this->assertRejectedWithoutWrites($db, 'Restore the backup');
	}

	public function testLegacyXrmSchemaIsNeverAutomaticallyReset(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		$db->tables['base3_embedding_job']['columns'] = [['Field' => 'source_uuid', 'Type' => 'varbinary(16)']];
		$this->assertRejectedWithoutWrites($db, 'Incompatible embedding schema');
	}

	public function testUnexpectedUniqueIndexIsRejectedBeforeEitherTableChanges(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		$db->tables['base3_embedding_job']['indexes'][] = ['Key_name' => 'uq_unknown', 'Non_unique' => '0', 'Seq_in_index' => 1, 'Column_name' => 'content_id'];
		$this->assertRejectedWithoutWrites($db, 'unique index uq_unknown');
	}

	public function testNonTransactionalStorageIsRejected(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		$db->tables['base3_embedding_job']['engine'] = 'MyISAM';
		$this->assertRejectedWithoutWrites($db, 'not InnoDB');
	}

	public function testMetadataErrorCannotBeMistakenForMissingTable(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		$db->failRead = "TABLE_NAME = 'base3_embedding_job'";
		$this->assertRejectedWithoutWrites($db, 'injected database failure');
	}

	public function testIndexInspectionErrorStopsBeforeFirstWrite(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		$db->failRead = 'SHOW INDEX FROM base3_embedding_job';
		$this->assertRejectedWithoutWrites($db, 'injected database failure');
	}

	public function testDdlErrorStopsTheRemainingPlan(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub(false);
		$db->failWrite = 1;
		try {
			(new Migration001EmbeddingQueueSchema($db))->up();
			self::fail('Expected migration exception.');
		} catch (MigrationException $error) {
			self::assertStringContainsString('injected database failure', $error->getMessage());
		}
		self::assertCount(1, $db->writes);
	}

	private function assertRejectedWithoutWrites(EmbeddingQueueSchemaDatabaseStub $db, string $message): void {
		try {
			(new Migration001EmbeddingQueueSchema($db))->up();
			self::fail('Expected migration exception.');
		} catch (MigrationException $error) {
			self::assertStringContainsString($message, $error->getMessage());
		}
		self::assertSame([], $db->writes);
	}
}

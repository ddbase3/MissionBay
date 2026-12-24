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


use Base3\MissionBay\Migration\Migration003EmbeddingRefreshRequests;
use Base3\MissionBay\Test\Migration\EmbeddingQueueSchemaDatabaseStub;
use Base3\CoreFoundation\Migration\Exception\MigrationException;

$root = dirname(__DIR__, 4);
if (!defined('DIR_PLUGIN')) define('DIR_PLUGIN', $root . '/plugin/');
require_once $root . '/bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();
$checks = 0;
function check(bool $condition, string $message): void {
	global $checks;
	if (!$condition) throw new RuntimeException($message);
	$checks++;
}
$db = new EmbeddingQueueSchemaDatabaseStub();
$migration = new Migration003EmbeddingRefreshRequests($db);
check($migration->getVersion() === '20261208004', 'Unexpected migration version.');
$migration->up();
check(count($db->writes) === 1, 'Expected one additive DDL operation.');
check($db->writes[0] === "ALTER TABLE base3_embedding_job MODIFY COLUMN job_type ENUM('upsert','delete','refresh') NOT NULL, ADD KEY ix_refresh (orchestrator_id, job_type, state, source_kind, attempts, job_id)", 'Unexpected schema modification.');
$table = 'base3_embedding_job';
foreach ($db->tables[$table]['columns'] as &$row) if ($row['Field'] === 'job_type') $row['Type'] = "enum('upsert','delete','refresh')";
unset($row);
$migration->up();
check($db->writes[1] === 'ALTER TABLE base3_embedding_job ADD KEY ix_refresh (orchestrator_id, job_type, state, source_kind, attempts, job_id)', 'Interrupted schema change did not resume from actual metadata.');
foreach (['orchestrator_id', 'job_type', 'state', 'source_kind', 'attempts', 'job_id'] as $i => $column) {
	$db->tables[$table]['indexes'][] = ['Key_name' => 'ix_refresh', 'Non_unique' => 1, 'Seq_in_index' => $i + 1, 'Column_name' => $column, 'Sub_part' => null];
}
$migration->up();
check(count($db->writes) === 2, 'Completed migration performed further DDL.');
$db->tables[$table]['indexes'][array_key_last($db->tables[$table]['indexes'])]['Column_name'] = 'content_id';
try { $migration->up(); throw new LogicException('Expected incompatible index rejection.'); }
catch (MigrationException) { check(count($db->writes) === 2, 'Unexpected index was modified.'); }
$db = new EmbeddingQueueSchemaDatabaseStub();
$db->failRead = 'SHOW COLUMNS';
try { (new Migration003EmbeddingRefreshRequests($db))->up(); throw new LogicException('Expected metadata failure.'); }
catch (MigrationException) { check($db->writes === [], 'Failed metadata read caused DDL.'); }
$db = new EmbeddingQueueSchemaDatabaseStub();
$db->failWrite = 1;
try { (new Migration003EmbeddingRefreshRequests($db))->up(); throw new LogicException('Expected DDL failure.'); }
catch (MigrationException) { check(count($db->writes) === 1, 'DDL failure was hidden.'); }
echo "Embedding refresh migration smoke: $checks checks passed (metadata double)\n";

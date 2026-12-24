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

namespace Base3\MissionBay\Test\Service;

use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;
use Base3\MissionBay\Service\EmbeddingOrchestratorStatusService;
use PHPUnit\Framework\TestCase;

final class EmbeddingOrchestratorStatusServiceTest extends TestCase {

	public function testProgressAggregatesByScopeAndRetainsOutstandingDeletes(): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->expects(self::once())->method('multiQuery')->with(self::callback(static fn(string $sql): bool =>
			str_contains($sql, 'PARTITION BY j.orchestrator_id, j.content_id')
			&& str_contains($sql, 'lj.orchestrator_id = s.orchestrator_id')
			&& str_contains($sql, 's.orchestrator_id=j.orchestrator_id')
			&& str_contains($sql, "j.state <> 'done'")
			&& str_contains($sql, "IN ('a', 'b', 'empty')")
		))->willReturn([
			['orchestrator_id' => 'a', 'bucket' => 'done', 'cnt' => 4],
			['orchestrator_id' => 'a', 'bucket' => 'pending_upsert', 'cnt' => 2],
			['orchestrator_id' => 'a', 'bucket' => 'pending_delete', 'cnt' => 1],
			['orchestrator_id' => 'b', 'bucket' => 'running', 'cnt' => 1],
			['orchestrator_id' => 'b', 'bucket' => 'error', 'cnt' => 3],
			['orchestrator_id' => 'empty', 'bucket' => 'refresh_pending', 'cnt' => 1],
			['orchestrator_id' => 'foreign', 'bucket' => 'done', 'cnt' => 100]
		]);
		$config = ['filters' => []];
		$selection = EmbeddingFilterEvaluator::selectionHash($config);
		$state = $this->createStub(IStateStore::class);
		$state->method('get')->willReturnCallback(static fn(string $key, mixed $default = null): mixed =>
			in_array($key, ['missionbay.embedding.enqueue.a.completed_selection', 'missionbay.embedding.enqueue.a.scan_selection', 'missionbay.embedding.enqueue.empty.completed_selection', 'missionbay.embedding.enqueue.empty.scan_selection'], true) ? $selection : $default);
		$result = (new EmbeddingOrchestratorStatusService($db, $state, $this->createStub(IEmbeddingOrchestratorConfigRepository::class)))->getProgress(['a' => $config, 'b' => $config, 'empty' => $config]);
		self::assertSame(['done' => 4, 'error' => 0, 'running' => 0, 'pending_upsert' => 2, 'pending_delete' => 1], $result['a']['buckets']);
		self::assertSame(7, $result['a']['total']);
		self::assertSame(4, $result['b']['total']);
		self::assertSame(0, $result['empty']['total']);
		self::assertTrue($result['empty']['inventory_pending']);
		self::assertFalse($result['a']['inventory_pending']);
		self::assertTrue($result['b']['inventory_pending']);
		self::assertArrayNotHasKey('foreign', $result);
	}

	public function testInventoryProgressDistinguishesOpenScanFromPendingAndLastCompletion(): void {
		$db = $this->createStub(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->method('multiQuery')->willReturn([['orchestrator_id' => 'xrm', 'bucket' => 'done', 'cnt' => 11990]]);
		$config = ['filters' => []];
		$selection = EmbeddingFilterEvaluator::selectionHash($config);
		$values = ['completed_selection' => $selection, 'scan_selection' => $selection, 'last_run_at' => '2026-12-15 01:45:10', 'scan_started_at' => 'scan-token'];
		$state = $this->createStub(IStateStore::class);
		$state->method('get')->willReturnCallback(static function(string $key, mixed $default = null) use (&$values): mixed {
			return $values[substr($key, strlen('missionbay.embedding.enqueue.xrm.'))] ?? $default;
		});
		$service = new EmbeddingOrchestratorStatusService($db, $state, $this->createStub(IEmbeddingOrchestratorConfigRepository::class));
		$progress = $service->getProgress(['xrm' => $config])['xrm'];
		self::assertSame(11990, $progress['buckets']['done']);
		self::assertTrue($progress['inventory_in_progress']);
		self::assertTrue($progress['inventory_pending']);
		self::assertSame('2026-12-15 01:45:10', $progress['inventory_last_completed_at']);
		unset($values['scan_started_at']);
		$values['last_run_at'] = '2026-12-15 03:20:00';
		$progress = $service->getProgress(['xrm' => $config])['xrm'];
		self::assertFalse($progress['inventory_in_progress']);
		self::assertFalse($progress['inventory_pending']);
		self::assertSame('2026-12-15 03:20:00', $progress['inventory_last_completed_at']);
		$values['requested_scan'] = 'new-request';
		$progress = $service->getProgress(['xrm' => $config])['xrm'];
		self::assertFalse($progress['inventory_in_progress']);
		self::assertTrue($progress['inventory_pending']);
	}

	public function testUnknownOrchestratorCannotReadQueue(): void {
		$db = $this->createMock(IDatabase::class);
		$db->expects(self::never())->method('connect');
		$db->expects(self::never())->method('multiQuery');
		$repository = $this->createStub(IEmbeddingOrchestratorConfigRepository::class);
		$repository->method('getConfigs')->willReturn(['a' => []]);
		$this->expectException(\InvalidArgumentException::class);
		(new EmbeddingOrchestratorStatusService($db, $this->createStub(IStateStore::class), $repository))->getQueue('foreign');
	}

	public function testQueuePreservesMetricsAndScopesEveryRead(): void {
		$metrics = array_fill_keys(explode(' ', 'pending_total pending_upsert pending_delete pending_refresh pending_high_prio oldest_pending_age running_total locked_active locked_expired claimed_15m avg_attempts_running oldest_running_age done_15m done_24h created_15m superseded_24h error_total error_24h pending_retries error_max_attempts'), 0);
		$metrics['pending_total'] = 2000;
		$metrics['locked_expired'] = 1;
		$metrics['created_15m'] = 5;
		$metrics['error_24h'] = 50;
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->expects(self::exactly(4))->method('multiQuery')->willReturnCallback(function (string $sql) use ($metrics): array {
			self::assertStringContainsString("orchestrator_id='b'", $sql);
			if (str_contains($sql, 'AS pending_total')) {
				self::assertStringNotContainsString('UTC_TIMESTAMP()', $sql);
				self::assertStringContainsString('created_at END), NOW()', $sql);
				self::assertStringContainsString('locked_until > NOW()', $sql);
				return [$metrics];
			}
			if (str_contains($sql, 'AS missing_total')) return [['missing_total' => 2, 'missing_with_delete_job' => 1]];
			if (str_contains($sql, 'LIMIT 10')) return [['job_id' => '2', 'attempts' => '1', 'priority' => '2', 'source_kind' => 'file', 'source_locator' => '2']];
			self::assertStringContainsString('LIMIT 1', $sql);
			return [['updated_at' => '2026-01-01 00:00:00', 'error_message' => 'failed']];
		});
		$repository = $this->createStub(IEmbeddingOrchestratorConfigRepository::class);
		$repository->method('getConfigs')->willReturn(['a' => [], 'b' => []]);
		$result = (new EmbeddingOrchestratorStatusService($db, $this->createStub(IStateStore::class), $repository))->getQueue('b');
		self::assertSame(['backlog' => 'jam', 'running' => 'stuck', 'throughput' => 'slow', 'errors' => 'alarm'], $result['badges']);
		self::assertSame(2, $result['recent_jobs'][0]['job_id']);
		self::assertSame(['missing_total' => 2, 'missing_with_delete_job' => 1], $result['seen']);
	}

	public function testDatabaseFailureCannotBePresentedAsEmptyInventory(): void {
		$db = $this->createStub(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->method('isError')->willReturn(true);
		$this->expectException(\RuntimeException::class);
		(new EmbeddingOrchestratorStatusService($db, $this->createStub(IStateStore::class), $this->createStub(IEmbeddingOrchestratorConfigRepository::class)))->getProgress(['a' => ['filters' => []]]);
	}
}

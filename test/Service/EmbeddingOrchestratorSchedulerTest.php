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

use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingInventoryRunner;
use Base3\MissionBay\Api\IEmbeddingIndexingRunner;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Job\EmbeddingEnqueueJob;
use Base3\MissionBay\Job\EmbeddingWorkerJob;
use Base3\MissionBay\Service\EmbeddingOrchestratorScheduler;
use PHPUnit\Framework\TestCase;

final class EmbeddingOrchestratorSchedulerTest extends TestCase {

	private array $configs = [];
	private array $state = [];

	public function testRotationUsesIndependentCursorsAndSkipsDisabledRecords(): void {
		$this->configs = ['c' => $this->record('c'), 'a' => $this->record('a'), 'b' => $this->record('b', false)];
		$scheduler = $this->scheduler();
		self::assertSame('a', $scheduler->next('embeddingenqueuejob'));
		self::assertSame('c', $scheduler->next('embeddingenqueuejob'));
		self::assertSame('a', $scheduler->next('embeddingworkerjob'));
		self::assertSame('a', $scheduler->next('embeddingenqueuejob'));
		unset($this->configs['a']);
		$this->configs['b']['enabled'] = true;
		self::assertSame('b', $scheduler->next('embeddingenqueuejob'));
		self::assertSame('c', $scheduler->next('embeddingenqueuejob'));
		$this->configs = [];
		self::assertNull($scheduler->next('embeddingenqueuejob'));
	}

	public function testJobsKeepLimitsAtTheRunnerAndRotateEvenAfterFailure(): void {
		$this->configs = ['a' => $this->record('a'), 'b' => $this->record('b')];
		$scheduler = $this->scheduler();
		$db = $this->createStub(IDatabase::class);
		$db->method('connected')->willReturn(true);
		$configuration = $this->createStub(IConfiguration::class);
		$configuration->method('getValue')->willReturnCallback(static fn(string $g, string $k, $d) => match ($k) {
			'embeddingenqueuejob.active', 'embeddingworkerjob.active' => 1,
			'embeddingenqueuejob.priority' => 7, 'embeddingworkerjob.priority' => 13, default => $d
		});
		$inventory = $this->createMock(IEmbeddingInventoryRunner::class);
		$inventory->expects(self::exactly(2))->method('run')->willReturnCallback(static function(string $id, IEmbeddingSourceDefinition $source): string {
			if ($id === 'a') throw new \RuntimeException('source failed');
			self::assertSame('xrm', $source->getSourceSystem());
			return 'inventory complete';
		});
		$worker = $this->createMock(IEmbeddingIndexingRunner::class);
		$ids = [];
		$worker->expects(self::exactly(2))->method('run')->willReturnCallback(static function(string $id, string $source) use (&$ids): string {
			$ids[] = [$id, $source]; return 'batch done';
		});
		$enqueue = new EmbeddingEnqueueJob($configuration, $db, $inventory, $scheduler);
		$index = new EmbeddingWorkerJob($configuration, $db, $worker, $scheduler);
		self::assertTrue($enqueue->isActive());
		self::assertTrue($index->isActive());
		self::assertSame(7, $enqueue->getPriority());
		self::assertSame(13, $index->getPriority());
		self::assertStringContainsString('source failed', $enqueue->go());
		self::assertSame('b | inventory complete', $enqueue->go());
		self::assertSame('a | batch done', $index->go());
		self::assertSame('b | batch done', $index->go());
		self::assertSame([['a', 'ilias'], ['b', 'xrm']], $ids);
	}

	public function testDuplicateTargetDoesNotReachEitherRunner(): void {
		$this->configs = ['a' => $this->record('a'), 'b' => $this->record('a', false)];
		$db = $this->createStub(IDatabase::class);
		$db->method('connected')->willReturn(true);
		$runner = $this->createMock(IEmbeddingIndexingRunner::class);
		$runner->expects(self::never())->method('run');
		$job = new EmbeddingWorkerJob($this->createStub(IConfiguration::class), $db, $runner, $this->scheduler());
		self::assertStringContainsString('Collection is already assigned', $job->go());
	}

	public function testNativeEventMarksAllMatchingInventoriesAndNotOtherSources(): void {
		$this->configs = ['a' => $this->record('a'), 'b' => $this->record('b'), 'disabled' => $this->record('c', false)];
		$scheduler = $this->scheduler();
		$scheduler->requestInventoryForSource('ilias');
		self::assertArrayHasKey('missionbay.embedding.enqueue.a.requested_scan', $this->state);
		self::assertArrayHasKey('missionbay.embedding.enqueue.disabled.requested_scan', $this->state);
		self::assertArrayNotHasKey('missionbay.embedding.enqueue.b.requested_scan', $this->state);
	}

	private function record(string $collection, bool $enabled = true): array {
		return ['embedding_preset' => 'e', 'vector_store_preset' => 'v', 'collection_key' => $collection, 'filters' => [], 'enabled' => $enabled];
	}

	private function scheduler(): EmbeddingOrchestratorScheduler {
		$repo = $this->createStub(IEmbeddingOrchestratorConfigRepository::class);
		$repo->method('getConfigs')->willReturnCallback(fn() => $this->configs);
		$factory = $this->createStub(IEmbeddingFlowDefinitionFactory::class);
		$factory->method('resolveSourceForCollection')->willReturnCallback(function(string $key): IEmbeddingSourceDefinition {
			$source = $this->createStub(IEmbeddingSourceDefinition::class);
			$source->method('getSourceSystem')->willReturn($key === 'b' ? 'xrm' : 'ilias');
			return $source;
		});
		$state = $this->createStub(IStateStore::class);
		$state->method('get')->willReturnCallback(fn(string $key, mixed $default = null) => $this->state[$key] ?? $default);
		$state->method('set')->willReturnCallback(function(string $key, mixed $value): void { $this->state[$key] = $value; });
		return new EmbeddingOrchestratorScheduler($repo, $factory, $state, $this->createStub(IEmbeddingInventoryRunner::class));
	}
}

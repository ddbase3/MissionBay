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

use Base3\AssistantFoundation\Api\IEmbeddingContentProvider;
use Base3\AssistantFoundation\Base\AbstractEmbeddingContentProvider;
use Base3\AssistantFoundation\Dto\ContentBatchDto;
use Base3\AssistantFoundation\Dto\ContentCursorDto;
use Base3\AssistantFoundation\Dto\ContentUnitDto;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;
use Base3\MissionBay\Service\EmbeddingInventoryRunner;
use PHPUnit\Framework\TestCase;

final class EmbeddingInventoryRunnerTest extends TestCase {

	public function testSourceNeutralInventoryWritesOnlySelectedScope(): void {
		$provider = $this->provider();
		$foreign = $this->provider('foreign');
		$source = $this->source(true);
		$queries = [];
		$stateValues = [];
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->method('multiQuery')->willReturn([]);
		$db->expects(self::exactly(8))->method('nonQuery')->willReturnCallback(static function(string $query) use (&$queries): void {
			$queries[] = $query;
		});
		$db->expects(self::exactly(2))->method('beginTransaction');
		$db->expects(self::exactly(2))->method('commit');
		$runner = $this->runner($db, $this->state($stateValues), [$provider, $foreign]);

		self::assertStringContainsString('inventory complete - changed:1', $runner->run('scope-a', $source));
		self::assertSame('Skip', $runner->run('scope-a', $source));
		self::assertStringContainsString('inventory complete - changed:1', $runner->run('scope-b', $source));
		self::assertSame(2, $provider->calls);
		self::assertSame(0, $foreign->calls);
		foreach ($queries as $index => $query) {
			$scope = $index < 4 ? 'scope-a' : 'scope-b';
			self::assertStringContainsString("'$scope'", $query);
			self::assertStringContainsString(strtoupper(md5('example|entry|uuid:abc')), $query);
		}
		self::assertSame(hash('sha256', '[]'), $stateValues['missionbay.embedding.enqueue.scope-a.completed_selection']);
		self::assertSame(hash('sha256', '[]'), $stateValues['missionbay.embedding.enqueue.scope-b.completed_selection']);
	}

	public function testNativeMetadataFailureCannotTriggerDeletionOrCompleteScan(): void {
		$provider = $this->provider();
		$source = $this->source();
		$source->method('isInventoryUnitIndexable')->willThrowException(new \RuntimeException('Metadata unavailable'));
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		// The initial seen-map read is permitted, a deletion sweep is not.
		$db->expects(self::once())->method('multiQuery')->willReturn([]);
		$db->expects(self::never())->method('nonQuery');
		$values = [];
		$runner = $this->runner($db, $this->state($values), [$provider]);
		$result = $runner->run('scope-a', $source);
		self::assertStringContainsString('errors:1', $result);
		self::assertStringContainsString('testinventoryprovider [scan]: RuntimeException: Metadata unavailable', $result);
		self::assertArrayNotHasKey('missionbay.embedding.enqueue.scope-a.completed_selection', $values);
	}

	public function testExcludedUnitQueuesDeletionWithoutRemovingInventory(): void {
		$source = $this->source(false);
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->method('multiQuery')->willReturnCallback(static fn(string $query): array => str_contains($query, 'inventory_scan_token <>')
			? [['cid' => strtoupper(md5('example|entry|uuid:abc')), 'source_locator' => 'uuid:abc', 'last_seen_version' => '2026-12-07 00:00:00']] : []);
		$queries = [];
		$db->expects(self::exactly(3))->method('nonQuery')->willReturnCallback(static function(string $query) use (&$queries): void { $queries[] = $query; });
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('commit');
		$values = [];
		$runner = $this->runner($db, $this->state($values), [$this->provider()]);
		self::assertStringContainsString('deleted:1', $runner->run('scope-a', $source));
		self::assertStringContainsString("'delete','pending'", $queries[0]);
		self::assertStringContainsString("state IN ('pending', 'error')", $queries[1]);
		self::assertStringContainsString('missing_since = NOW()', $queries[2]);
		foreach ($queries as $query) {
			self::assertStringContainsString("'scope-a'", $query);
			self::assertStringNotContainsString('DELETE FROM base3_embedding_seen', $query);
		}
	}

	public function testSweepFailureIsReportedAndRetriedWithoutCompletingScan(): void {
		$source = $this->source(false);
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$failSweep = true;
		$db->method('multiQuery')->willReturnCallback(static function(string $query) use (&$failSweep): array {
			if (str_contains($query, 'inventory_scan_token <>') && $failSweep) {
				throw new \RuntimeException("Sweep failed\nDatabase unavailable");
			}
			return [];
		});
		$db->expects(self::never())->method('nonQuery');
		$values = [];
		$runner = $this->runner($db, $this->state($values), [$this->provider()]);

		$result = $runner->run('scope-a', $source);
		self::assertStringContainsString('inventory continuing', $result);
		self::assertStringContainsString('errors:1', $result);
		self::assertStringContainsString('testinventoryprovider [sweep]: RuntimeException: Sweep failed Database unavailable', $result);
		self::assertArrayNotHasKey('missionbay.embedding.enqueue.scope-a.completed_selection', $values);
		self::assertArrayNotHasKey('missionbay.embedding.enqueue.scope-a.last_run_at', $values);

		$failSweep = false;
		$result = $runner->run('scope-a', $source);
		self::assertStringContainsString('inventory complete', $result);
		self::assertStringContainsString('errors:0', $result);
		self::assertStringNotContainsString('Sweep failed', $result);
		self::assertArrayHasKey('missionbay.embedding.enqueue.scope-a.completed_selection', $values);
	}

	public function testMissingProviderCannotCompleteScan(): void {
		$db = $this->createMock(IDatabase::class);
		$db->expects(self::never())->method('nonQuery');
		$db->expects(self::never())->method('multiQuery');
		$values = [];
		$runner = $this->runner($db, $this->state($values), [$this->provider('foreign')]);
		self::assertSame('Embedding source providers unavailable', $runner->run('scope-a', $this->source()));
		self::assertSame([], $values);
	}

	private function runner(IDatabase $db, IStateStore $state, array $providers): EmbeddingInventoryRunner {
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstancesByInterface')->willReturnCallback(static fn($interface) => $interface === IEmbeddingContentProvider::class ? $providers : []);
		$repository = $this->createStub(IEmbeddingOrchestratorConfigRepository::class);
		$repository->method('getConfig')->willReturn(['embedding_preset' => 'cache', 'vector_store_preset' => 'vectors', 'collection_key' => 'collection', 'filters' => [], 'enabled' => true]);
		return new EmbeddingInventoryRunner($db, $state, $repository, new EmbeddingFilterEvaluator($map), $map);
	}

	private function state(array &$values): IStateStore {
		$state = $this->createStub(IStateStore::class);
		$state->method('get')->willReturnCallback(static function(string $key, mixed $default = null) use (&$values): mixed { return $values[$key] ?? $default; });
		$state->method('set')->willReturnCallback(static function(string $key, mixed $value) use (&$values): void { $values[$key] = $value; });
		$state->method('delete')->willReturnCallback(static function(string $key) use (&$values): bool { $exists = array_key_exists($key, $values); unset($values[$key]); return $exists; });
		return $state;
	}

	private function source(?bool $indexable = null): IEmbeddingSourceDefinition {
		$source = $this->createStub(IEmbeddingSourceDefinition::class);
		$source->method('getInventoryBatchSize')->willReturn(5000);
		$source->method('getSourceSystem')->willReturn('example');
		if ($indexable !== null) $source->method('isInventoryUnitIndexable')->willReturn($indexable);
		$source->method('getInventoryFingerprintValues')->willReturn(['native-value']);
		return $source;
	}

	private function provider(string $system = 'example'): IEmbeddingContentProvider {
		return new class($system) extends AbstractEmbeddingContentProvider {
			public int $calls = 0;
			public function __construct(private readonly string $system) {}
			public static function getName(): string { return 'testinventoryprovider'; }
			public function isActive() { return true; }
			public function getSourceSystem(): string { return $this->system; }
			public function getSourceKind(): string { return 'entry'; }
			public function fetchChanged(ContentCursorDto $cursor, int $limit): ContentBatchDto {
				$this->calls++;
				return new ContentBatchDto([new ContentUnitDto($this->system, 'entry', 'uuid:abc', null, null, 'Title', null, '2026-12-07 00:00:00', null)], new ContentCursorDto('2026-12-07 00:00:00', 1));
			}
			public function fetchContent(string $sourceLocator, ?int $containerObjId, ?int $sourceIntId): array {
				return ['title' => 'Title', 'content' => 'Text'];
			}
		};
	}
}

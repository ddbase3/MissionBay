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

namespace Base3\MissionBay\Test\Resource;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Api\IEmbeddingContentProvider;
use Base3\AssistantFoundation\Dto\ContentUnitDto;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Resource\Extractor\EmbeddingQueue\EmbeddingQueueExtractorAgentResource;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;
use PHPUnit\Framework\TestCase;

final class EmbeddingQueueExtractorAgentResourceTest extends TestCase {

	public function testSharedExtractorUsesOnlyTheOwningSourceEvenForIdenticalKindNames(): void {
		$db = $this->database();
		$db->expects(self::exactly(2))->method('multiQuery')->willReturnOnConsecutiveCalls(
			[['job_id' => 7]], [$this->row()]
		);
		$writes = [];
		$db->expects(self::exactly(2))->method('nonQuery')->willReturnCallback(static function(string $sql) use (&$writes): void { $writes[] = $sql; });
		$foreign = $this->provider('other');
		$foreign->expects(self::never())->method('fetchContent');
		$own = $this->provider('native');
		$own->expects(self::once())->method('fetchContent')->with('entry:abc', null, null)->willReturn(['title' => 'Entry', 'content' => 'Body']);
		$source = $this->source();
		$source->expects(self::once())->method('getIndexingPayload')->willReturnCallback(
			static function(IEmbeddingContentProvider $provider, ContentUnitDto $unit, string $uuid, array $body) use ($own): array {
				self::assertSame($own, $provider);
				self::assertSame('native', $unit->sourceSystem);
				self::assertSame('entry:abc', $unit->sourceLocator);
				return ['content_type' => 'application/x-native-json', 'content' => $body, 'metadata' => ['read_roles' => [42], 'content_uuid' => 'forged']];
			}
		);
		$resource = $this->resource($db, $source, [$foreign, $own]);
		$items = $resource->extract($this->createStub(IAgentContext::class));
		self::assertCount(1, $items);
		self::assertSame('scope-collection', $items[0]->collectionKey);
		self::assertSame('application/x-native-json', $items[0]->contentType);
		self::assertSame(str_repeat('A', 32), $items[0]->metadata['content_uuid']);
		self::assertSame([42], $items[0]->metadata['read_roles']);
		$resource->ack($items[0]);
		self::assertStringContainsString("orchestrator_id = 'scope'", $writes[0]);
		self::assertStringContainsString("orchestrator_id = 'scope'", $writes[1]);
		self::assertStringContainsString("job_type = 'upsert'", $writes[1]);
		preg_match("/claim_token = '([a-f0-9]{32})'/", $writes[0], $match);
		self::assertStringContainsString("claim_token = '" . $match[1] . "'", $writes[1]);
	}

	public function testWrongCollectionIsRejectedBeforeClaimingAnyJobs(): void {
		$db = $this->database();
		$db->expects(self::never())->method('multiQuery');
		$db->expects(self::never())->method('nonQuery');
		$resource = $this->resource($db, $this->source(), [], 'another-collection');
		$this->expectExceptionMessage('Embedding queue scope does not match an enabled orchestrator.');
		$resource->extract($this->createStub(IAgentContext::class));
	}

	public function testDisabledScopeCannotClaimAnyJobs(): void {
		$db = $this->database();
		$db->expects(self::never())->method('multiQuery');
		$db->expects(self::never())->method('nonQuery');
		$resource = $this->resource($db, $this->source(), [], 'scope-collection', false);
		$this->expectExceptionMessage('Embedding queue scope does not match an enabled orchestrator.');
		$resource->extract($this->createStub(IAgentContext::class));
	}

	public function testSourcePayloadFailureIsRetriedWithoutProducingAContentItem(): void {
		$db = $this->database();
		$db->method('multiQuery')->willReturnOnConsecutiveCalls([['job_id' => 7]], [$this->row()]);
		$writes = [];
		$db->expects(self::exactly(2))->method('nonQuery')->willReturnCallback(static function(string $sql) use (&$writes): void { $writes[] = $sql; });
		$provider = $this->provider('native');
		$provider->method('fetchContent')->willReturn(['title' => 'Entry', 'content' => 'Body']);
		$source = $this->source();
		$source->method('getIndexingPayload')->willThrowException(new \RuntimeException('Native metadata unavailable'));
		self::assertSame([], $this->resource($db, $source, [$provider])->extract($this->createStub(IAgentContext::class)));
		self::assertStringContainsString("state = 'pending'", $writes[1]);
		self::assertStringContainsString('Native metadata unavailable', $writes[1]);
		self::assertStringContainsString("orchestrator_id = 'scope'", $writes[1]);
	}

	public function testAnotherScopesCompletedSelectionCannotAuthorizeAClaim(): void {
		$db = $this->database();
		$db->expects(self::never())->method('multiQuery');
		$db->expects(self::never())->method('nonQuery');
		$state = $this->createStub(IStateStore::class);
		$state->method('get')->willReturnCallback(static fn(string $key, mixed $default = null): mixed =>
			str_contains($key, '.foreign.') ? hash('sha256', '[]') : $default);
		self::assertSame([], $this->resource($db, $this->source(), [], state: $state)->extract($this->createStub(IAgentContext::class)));
	}

	public function testPartialScanClaimsOnlyCurrentUpsertsAndRechecksRefreshAtClaim(): void {
		$db = $this->database();
		$scanToken = str_repeat('a', 32);
		$state = $this->createStub(IStateStore::class);
		$state->method('get')->willReturnCallback(static fn(string $key, mixed $default = null): mixed => match ($key) {
			'missionbay.embedding.enqueue.scope.scan_selection' => hash('sha256', '[]'),
			'missionbay.embedding.enqueue.scope.scan_started_at' => $scanToken,
			default => $default
		});
		$eligibility = static fn(string $sql): bool => str_contains($sql, "j.orchestrator_id = 'scope'")
			&& str_contains($sql, "j.job_type = 'upsert'")
			&& str_contains($sql, "s.inventory_scan_token = '$scanToken'")
			&& str_contains($sql, 's.orchestrator_id = j.orchestrator_id AND s.content_id = j.content_id')
			&& str_contains($sql, 's.missing_since IS NULL AND s.deleted_at IS NULL')
			&& str_contains($sql, 's.last_seen_version = j.source_version')
			&& str_contains($sql, "COALESCE(s.last_seen_version_token, '') = j.source_version_token")
			&& str_contains($sql, "r.job_type = 'refresh' AND r.state = 'pending'")
			&& str_contains($sql, 'r.job_id IS NULL');
		$db->expects(self::exactly(2))->method('multiQuery')->willReturnCallback(static function(string $sql) use ($eligibility): array {
			if (str_starts_with($sql, 'SELECT j.job_id')) {
				self::assertTrue($eligibility($sql));
				return [['job_id' => 7]];
			}
			// A refresh arrived before the claim update: no row was actually claimed.
			return [];
		});
		$db->expects(self::once())->method('nonQuery')->with(self::callback($eligibility));
		$provider = $this->provider('native');
		$provider->expects(self::never())->method('fetchContent');
		self::assertSame([], $this->resource($db, $this->source(), [$provider], state: $state)->extract($this->createStub(IAgentContext::class)));
	}

	private function database(): IDatabase {
		$db = $this->createMock(IDatabase::class);
		$db->method('connected')->willReturn(true);
		$db->method('escape')->willReturnCallback(static fn(string $s): string => $s);
		return $db;
	}

	private function provider(string $system): IEmbeddingContentProvider {
		$provider = $this->createMock(IEmbeddingContentProvider::class);
		$provider->method('getSourceSystem')->willReturn($system);
		$provider->method('getSourceKind')->willReturn('entry');
		$provider->method('isActive')->willReturn(true);
		return $provider;
	}

	private function source(): IEmbeddingSourceDefinition {
		$source = $this->createMock(IEmbeddingSourceDefinition::class);
		$source->method('getSourceSystem')->willReturn('native');
		return $source;
	}

	private function resource(IDatabase $db, IEmbeddingSourceDefinition $source, array $providers, string $collection = 'scope-collection', bool $enabled = true, ?IStateStore $state = null): EmbeddingQueueExtractorAgentResource {
		$resolver = $this->createStub(IAgentConfigValueResolver::class);
		$resolver->method('resolveValue')->willReturnCallback(static fn(mixed $v): mixed => $v);
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstancesByInterface')->willReturn($providers);
		$factory = $this->createStub(IEmbeddingFlowDefinitionFactory::class);
		$factory->method('resolveSourceForCollection')->willReturn($source);
		$repository = $this->createStub(IEmbeddingOrchestratorConfigRepository::class);
		$config = ['collection_key' => 'scope-collection', 'enabled' => $enabled, 'filters' => []];
		$repository->method('getConfig')->willReturn($config);
		if ($state === null) {
			$state = $this->createStub(IStateStore::class);
			$state->method('get')->willReturn(EmbeddingFilterEvaluator::selectionHash($config));
		}
		$resource = new EmbeddingQueueExtractorAgentResource($db, $resolver, $map, $factory, $repository, $state);
		$resource->setConfig(['orchestrator_id' => 'scope', 'collection_key' => $collection, 'claim_limit' => 3]);
		return $resource;
	}

	private function row(): array {
		return ['job_id' => 7, 'job_type' => 'upsert', 'attempts' => 1, 'content_id_hex' => str_repeat('A', 32), 'source_kind' => 'entry', 'source_locator' => 'entry:abc', 'source_version' => '2026-12-08 10:00:00', 'source_version_token' => 'token'];
	}
}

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

use Base3\AssistantFoundation\Api\IAiEmbeddingModel;
use Base3\AssistantFoundation\Api\IRetrievalCollectionDefinition;
use Base3\AssistantFoundation\Api\IRetrievalIndex;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\MissionBay\Api\IAgentComponentPresetCatalog;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use Base3\MissionBay\Api\IEmbeddingSourceDefinition;
use Base3\MissionBay\Api\IRetrievalCollectionConfigRepository;
use Base3\MissionBay\Service\AgentComponentPresetFlowExpander;
use Base3\MissionBay\Service\EmbeddingFlowDefinitionFactory;
use PHPUnit\Framework\TestCase;

final class EmbeddingFlowDefinitionFactoryTest extends TestCase {

	public function testDifferentSourceSystemsUseTheSameFactoryWithoutOverridingEachOther(): void {
		$factory = $this->factory([$this->source('first'), $this->source('second')]);
		foreach (['first', 'second'] as $system) {
			$id = 'scope-' . $system;
			$flow = $factory->create($id, $system, $this->config($system));
			self::assertCount(1, $flow['nodes']);
			self::assertSame('aiindexingnode', $flow['nodes'][0]['type']);
			self::assertSame(['extractor'], $flow['nodes'][0]['docks']['extractor']);
			self::assertSame([$system . '-parser'], $flow['nodes'][0]['docks']['parser']);
			self::assertSame([$system . '-chunker'], $flow['nodes'][0]['docks']['chunker']);
			self::assertSame(['preset_cache'], $flow['nodes'][0]['docks']['embedder']);
			self::assertSame(['preset_vectors'], $flow['nodes'][0]['docks']['vectordb']);
			$resources = array_column($flow['resources'], null, 'id');
			self::assertSame($id, $resources['extractor']['config']['orchestrator_id']['value']);
			self::assertSame($system, $resources['extractor']['config']['collection_key']['value']);
			self::assertSame(['preset_embedding'], $resources['preset_cache']['docks']['embedding']);
			self::assertSame('embeddingqueueextractoragentresource', $resources['extractor']['type']);
			self::assertSame(3, $resources['extractor']['config']['claim_limit']['value']);
		}
	}

	public function testSourceCanDeclareSeveralNativeParsersInOneFlow(): void {
		$source = $this->createStub(IEmbeddingSourceDefinition::class);
		$source->method('getSourceSystem')->willReturn('first');
		$source->method('getCollectionDefinitionName')->willReturn('firstschema');
		$source->method('getIndexingResources')->willReturn([
			'claim_limit' => 5,
			'parsers' => [
				['id' => 'native', 'type' => 'nativeparser'],
				['id' => 'structured', 'type' => 'structuredparser']
			],
			'chunker' => ['id' => 'chunker', 'type' => 'testchunker']
		]);
		$flow = $this->factory([$source])->create('scope-first', 'first', $this->config('first'));
		self::assertSame(['native', 'structured'], $flow['nodes'][0]['docks']['parser']);
		self::assertSame(['extractor'], $flow['nodes'][0]['docks']['extractor']);
		$resources = array_column($flow['resources'], null, 'id');
		self::assertSame('nativeparser', $resources['native']['type']);
		self::assertSame('structuredparser', $resources['structured']['type']);
	}

	public function testAnUnavailableSourceDoesNotUseAnotherSource(): void {
		$this->expectExceptionMessage('Embedding source unavailable: second');
		$this->factory([$this->source('first')])->create('scope', 'second', $this->config('second'));
	}

	public function testDuplicateSourceDefinitionsAreRejected(): void {
		$this->expectExceptionMessage('Duplicate embedding source: first');
		$this->factory([$this->source('first'), $this->source('first')])->create('scope', 'first', $this->config('first'));
	}

	public function testSourceCannotIndexAnotherSourcesCollection(): void {
		$this->expectExceptionMessage('Incompatible collection definition for embedding source first: second');
		$this->factory([$this->source('first'), $this->source('second')])->create('scope', 'first', $this->config('second'));
	}

	public function testSourceCannotOverrideAPresetResource(): void {
		$source = $this->source('first', 'preset_cache');
		$this->expectExceptionMessage('Invalid indexing resource for source first: parser');
		$this->factory([$source])->create('scope', 'first', $this->config('first'));
	}

	public function testSourceIsDerivedFromTheConfiguredCollectionDefinition(): void {
		$factory = $this->factory([$this->source('first'), $this->source('second')]);
		self::assertSame('first', $factory->resolveSourceForCollection('first')->getSourceSystem());
		self::assertSame('second', $factory->resolveSourceForCollection('second')->getSourceSystem());
	}

	public function testAmbiguousCollectionDefinitionCannotSelectASource(): void {
		$this->expectExceptionMessage('Duplicate embedding source: firstschema');
		$this->factory([$this->source('first'), $this->source('first')])->resolveSourceForCollection('first');
	}

	private function source(string $system, ?string $parser = null): IEmbeddingSourceDefinition {
		$source = $this->createStub(IEmbeddingSourceDefinition::class);
		$source->method('getSourceSystem')->willReturn($system);
		$source->method('getCollectionDefinitionName')->willReturn($system . 'schema');
		$source->method('getIndexingResources')->willReturnCallback(static fn(string $id, string $key): array => [
			'claim_limit' => 3,
			'parsers' => [['id' => $parser ?? $system . '-parser', 'type' => 'testparser']],
			'chunker' => ['id' => $system . '-chunker', 'type' => 'testchunker']
		]);
		return $source;
	}

	private function config(string $collection): array {
		return ['embedding_preset' => 'cache', 'vector_store_preset' => 'vectors', 'collection_key' => $collection];
	}

	private function factory(array $sources): EmbeddingFlowDefinitionFactory {
		$classMap = $this->createStub(IClassMap::class);
		$classMap->method('getInstancesByInterface')->willReturn($sources);
		$catalog = $this->createStub(IAgentComponentPresetCatalog::class);
		$catalog->method('presetImplements')->willReturnCallback(static fn(string $id, string $interface): bool =>
			($id === 'cache' && $interface === IAiEmbeddingModel::class) || ($id === 'vectors' && $interface === IRetrievalIndex::class));
		$presets = $this->createStub(IAgentComponentPresetRepository::class);
		$presets->method('getPreset')->willReturnCallback(static fn(string $id, array $default = []): array => match ($id) {
			'cache' => ['type' => 'embeddingcacheagentresource', 'docks' => ['embedding' => ['embedding']]],
			'embedding' => ['type' => 'configuredembeddingmodelagentresource'],
			'vectors' => ['type' => 'configuredvectorstoreagentresource'],
			default => $default
		});
		$collections = $this->createStub(IRetrievalCollectionDefinition::class);
		$collections->method('getCollectionKeys')->willReturn(['first', 'second']);
		$repository = $this->createStub(IRetrievalCollectionConfigRepository::class);
		$repository->method('getCollection')->willReturnCallback(static fn(string $key): array => ['definition' => $key . 'schema']);
		return new EmbeddingFlowDefinitionFactory($classMap, $catalog, new AgentComponentPresetFlowExpander($presets), $collections, $repository);
	}
}

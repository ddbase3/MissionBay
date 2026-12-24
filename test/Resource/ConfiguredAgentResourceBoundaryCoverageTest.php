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

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Api\IConfiguredParserServiceResolver;
use Base3\MissionBay\Api\IParserService;
use Base3\MissionBay\Dto\AgentContentItem;
use Base3\MissionBay\Dto\AgentParsedContent;
use Base3\MissionBay\Resource\EmbeddingModel\Configured\ConfiguredEmbeddingModelAgentResource;
use Base3\MissionBay\Resource\Parser\Configured\ConfiguredParserServiceAgentResource;
use Base3\MissionBay\Resource\VectorSearch\Configured\ConfiguredVectorSearchAgentResource;
use Base3\MissionBay\Resource\VectorStore\Configured\ConfiguredVectorStoreAgentResource;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use PHPUnit\Framework\TestCase;

final class ConfiguredAgentResourceBoundaryCoverageTest extends TestCase {

	private function configValues(): IAgentConfigValueResolver {
		$resolver = $this->createStub(IAgentConfigValueResolver::class);
		$resolver->method('resolveValue')->willReturnCallback(static fn(mixed $value): mixed => $value);
		return $resolver;
	}

	private function runtime(ISettingsStore $settings, IAgentConfigValueResolver $resolver): ConfiguredServiceRuntimeResolver {
		return new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($settings, new \Base3\MissionBay\Service\ConnectionConfigurationService($settings, new \Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap([]), new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $this->createStub(IClassMap::class), $resolver, new \Base3\MissionBay\Service\ConnectionConfigurationService($settings, new \Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap([]), new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
	}

	private function item(): AgentContentItem {
		return new AgentContentItem('upsert', 'documents', 'item-a', 'hash-a', 'text/plain', 'hello world', false, 11);
	}

	public function testParserResourceExposesUniqueIdentity(): void {
		$resource = new ConfiguredParserServiceAgentResource($this->configValues(),
			$this->createStub(IConfiguredParserServiceResolver::class), 'parser-resource');
		$this->assertSame('configuredparserserviceagentresource', $resource::getName());
		$this->assertSame('parser-resource', $resource->getId());
		$this->assertNotSame('', $resource->getDescription());
	}

	public function testParserResourceRequiresAConfiguredService(): void {
		$resource = new ConfiguredParserServiceAgentResource($this->configValues(),
			$this->createStub(IConfiguredParserServiceResolver::class));
		$this->expectException(\RuntimeException::class);
		$resource->getPriority();
	}

	public function testParserResourceDelegatesPrioritySupportAndParsing(): void {
		$parser = $this->createStub(IParserService::class);
		$parsed = new AgentParsedContent('plain text', ['title' => 'Example']);
		$parser->method('getPriority')->willReturn(45);
		$parser->method('getOptions')->willReturn(['language' => 'de']);
		$parser->method('supports')->willReturn(true);
		$parser->method('parse')->willReturn($parsed);
		$backend = $this->createStub(IConfiguredParserServiceResolver::class);
		$backend->method('resolve')->willReturn($parser);
		$resource = new ConfiguredParserServiceAgentResource($this->configValues(), $backend);
		$resource->setConfig(['service' => 'docling']);
		$this->assertSame(45, $resource->getPriority());
		$this->assertTrue($resource->supports($this->item()));
		$this->assertSame($parsed, $resource->parse($this->item()));
		$this->assertSame(['language' => 'de'], $resource->getOptions());
	}

	public function testChangingParserConfigInvalidatesCachedAdapter(): void {
		$parser = $this->createStub(IParserService::class);
		$parser->method('getPriority')->willReturn(9);
		$parser->method('getOptions')->willReturn([]);
		$calls = 0;
		$backend = $this->createStub(IConfiguredParserServiceResolver::class);
		$backend->method('resolve')->willReturnCallback(static function () use (&$calls, $parser): IParserService {
			$calls++;
			return $parser;
		});
		$resource = new ConfiguredParserServiceAgentResource($this->configValues(), $backend);
		$resource->setConfig(['service' => 'parser-one']);
		$this->assertSame(9, $resource->getPriority());
		$resource->setConfig(['service' => 'parser-two']);
		$this->assertSame(9, $resource->getPriority());
		$this->assertSame(2, $calls);
	}

	public function testEmbeddingResourceSchemaListsOnlyMatchingEnabledServices(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$settings->method('getGroup')->willReturn([
			'active' => ['serviceType' => 'embedding', 'enabled' => true, 'model' => 'embed-one'],
			'disabled' => ['serviceType' => 'embedding', 'enabled' => false],
			'wrong-type' => ['serviceType' => 'llm', 'enabled' => true]
		]);
		$resolver = $this->configValues();
		$resource = new ConfiguredEmbeddingModelAgentResource($resolver, $this->runtime($settings, $resolver));
		$this->assertSame(['active'], $resource->getSchema()['properties']['service']['enum']);
		$this->assertSame(['service'], $resource->getSchema()['required']);
	}

	public function testEmbeddingResourceRejectsMissingServiceBeforeBackendResolution(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$resolver = $this->configValues();
		$resource = new ConfiguredEmbeddingModelAgentResource($resolver, $this->runtime($settings, $resolver));
		$this->expectException(\RuntimeException::class);
		$resource->embed(['test']);
	}

	public function testVectorSearchResourceDeclaresRequiredService(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$resolver = $this->configValues();
		$resource = new ConfiguredVectorSearchAgentResource($resolver, $this->runtime($settings, $resolver));
		$this->assertSame(['service'], $resource->getSchema()['required']);
		$this->assertSame('string', $resource->getSchema()['properties']['service']['type']);
	}

	public function testVectorSearchResourceRejectsMissingServiceBeforeSearch(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$resolver = $this->configValues();
		$resource = new ConfiguredVectorSearchAgentResource($resolver, $this->runtime($settings, $resolver));
		$this->expectException(\RuntimeException::class);
		$resource->search([0.5, 0.3]);
	}

	public function testVectorStoreSchemaExcludesDisabledAndWrongTypeServices(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$settings->method('getGroup')->willReturn([
			'store-one' => ['serviceType' => 'vectorstore', 'enabled' => true],
			'store-two' => ['serviceType' => 'vectorstore', 'enabled' => false],
			'search-one' => ['serviceType' => 'vectorsearch', 'enabled' => true]
		]);
		$resolver = $this->configValues();
		$resource = new ConfiguredVectorStoreAgentResource($resolver, $this->runtime($settings, $resolver), $this->createStub(\Base3\MissionBay\Api\IRetrievalCollectionConfigRepository::class));
		$this->assertSame(['store-one'], $resource->getSchema()['properties']['service']['enum']);
	}

	public function testVectorStoreResourceRejectsMissingServiceBeforeInspectingIndex(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$resolver = $this->configValues();
		$resource = new ConfiguredVectorStoreAgentResource($resolver, $this->runtime($settings, $resolver), $this->createStub(\Base3\MissionBay\Api\IRetrievalCollectionConfigRepository::class));
		$this->expectException(\RuntimeException::class);
		$resource->getInfo('documents');
	}
}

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

use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Service\RetrievalCollectionConfigRepository;
use PHPUnit\Framework\TestCase;

final class RetrievalCollectionConfigRepositoryTest extends TestCase {

	private const DEFINITION = 'defaultretrievalcollectiondefinition';

	public function testLegacyRecordRemainsEditableButCannotResolveBackend(): void {
		$stored = ['ILIAS' => ['backend_collection' => 'physical']];
		$repository = $this->repository($stored);
		self::assertSame(['ilias'], array_keys($repository->getCollections()));
		self::assertSame('', $repository->getCollections()['ilias']['vector_store_service']);
		self::assertTrue($repository->hasCollection(' ILIAS '));
		$this->expectException(\InvalidArgumentException::class);
		$repository->getBackendCollectionName('ilias');
	}

	public function testSamePhysicalNameOnDifferentConnectionsAndConfiguredDimension(): void {
		$stored = [];
		$repository = $this->repository($stored);
		$repository->saveCollection('First', 'content', 'embed-a', 'store-a', self::DEFINITION);
		$repository->saveCollection('Second', 'content', 'embed-b', 'store-b', self::DEFINITION);
		self::assertSame(['first', 'second'], array_keys($repository->getCollections()));
		self::assertSame('content', $repository->getBackendCollectionName('first'));
		self::assertSame('store-b', $repository->getCollection('second')['vector_store_service']);
		self::assertSame(1024, $repository->getDimensions('first'));
		self::assertSame(768, $repository->getDimensions('second'));
		$repository->saveCollection('first', 'content', 'embed-a', 'store-a', self::DEFINITION);
		$repository->removeCollection('second');
		self::assertSame(['first'], array_keys($stored));
	}

	public function testDuplicateBackendOnSameConnectionIsRejectedBeforeWriting(): void {
		$stored = [];
		$repository = $this->repository($stored);
		$repository->saveCollection('first', 'content', 'embed-a', 'store-a', self::DEFINITION);
		try {
			$repository->saveCollection('second', 'content', 'embed-b', 'store-a2', self::DEFINITION);
			self::fail('Duplicate physical target was accepted.');
		} catch (\InvalidArgumentException $exception) {
			self::assertStringContainsString('first', $exception->getMessage());
		}
		self::assertSame(['first'], array_keys($stored));
	}

	public function testMissingDimensionsAndDefinitionAreRejectedWithoutWriting(): void {
		$stored = [];
		$repository = $this->repository($stored);
		foreach ([['no-dim', self::DEFINITION], ['embed-a', 'missing']] as [$embedding, $definition]) {
			try {
				$repository->saveCollection('key', 'content', $embedding, 'store-a', $definition);
				self::fail('Invalid collection was saved.');
			} catch (\InvalidArgumentException $exception) {
				self::assertNotEmpty($exception->getMessage());
			}
		}
		self::assertSame([], $stored);
	}

	private function repository(array &$stored): RetrievalCollectionConfigRepository {
		$records = [
			'connection' => ['a' => ['baseUrl' => 'https://a.example.org'], 'b' => ['baseUrl' => 'https://b.example.org']],
			'service-embedding' => [
				'embed-a' => ['serviceType' => 'embedding', 'connection' => 'a', 'driver' => 'test', 'options' => ['dimensions' => 1024]],
				'embed-b' => ['serviceType' => 'embedding', 'connection' => 'b', 'driver' => 'test', 'options' => ['dimensions' => 768]],
				'no-dim' => ['serviceType' => 'embedding', 'connection' => 'a', 'driver' => 'test']
			],
			'service-vectorstore' => [
				'store-a' => ['serviceType' => 'vectorstore', 'connection' => 'a', 'driver' => 'qdrant-vectorstore'],
				'store-a2' => ['serviceType' => 'vectorstore', 'connection' => 'a', 'driver' => 'qdrant-vectorstore'],
				'store-b' => ['serviceType' => 'vectorstore', 'connection' => 'b', 'driver' => 'qdrant-vectorstore']
			]
		];
		$settings = $this->createStub(ISettingsStore::class);
		$settings->method('getGroup')->willReturnCallback(static function(string $group) use (&$stored, $records): array {
			return $group === 'retrieval-collection' ? $stored : ($records[$group] ?? []);
		});
		$settings->method('get')->willReturnCallback(static fn(string $group, string $name, array $default): array => $records[$group][$name] ?? $default);
		$settings->method('set')->willReturnCallback(static function(string $group, string $name, array $data) use (&$stored): void { $stored[$name] = $data; });
		$settings->method('remove')->willReturnCallback(static function(string $group, string $name) use (&$stored): void { unset($stored[$name]); });
		$classMap = $this->createStub(\Base3\CoreFoundation\Api\IClassMap::class);
		$classMap->method('getClassByInterfaceName')->willReturnCallback(static fn(string $interface, string $name): ?string => $name === self::DEFINITION ? \Base3\MissionBay\Retrieval\DefaultRetrievalCollectionDefinition::class : null);
		$resolver = new \Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver($settings, $classMap, $this->createStub(\Base3\MissionBay\Api\IAgentConfigValueResolver::class), new \Base3\MissionBay\Service\ConnectionConfigurationService($settings, new \Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap([]), new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
		return new RetrievalCollectionConfigRepository($settings, $resolver, $classMap);
	}
}

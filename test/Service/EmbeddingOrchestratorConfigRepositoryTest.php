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
use Base3\MissionBay\Service\EmbeddingOrchestratorConfigRepository;
use PHPUnit\Framework\TestCase;

final class EmbeddingOrchestratorConfigRepositoryTest extends TestCase {

	public function testMissingSettingsRequireExplicitFilterConfiguration(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$settings->method('get')->willReturn([]);
		$this->assertSame(['embedding_preset' => '', 'vector_store_preset' => '', 'collection_key' => '', 'filters' => null, 'enabled' => true, 'label' => ''], (new EmbeddingOrchestratorConfigRepository($settings))->getConfig('default'));
	}

	public function testKeysAreCanonicalizedOnRead(): void {
		$settings = $this->createStub(ISettingsStore::class);
		$settings->method('get')->willReturn(['embedding_preset' => ' EMBEDDING / v1 ', 'vector_store_preset' => ' Qdrant_2 ', 'collection_key' => ' Articles:2026 ']);
		$this->assertSame([
			'embedding_preset' => 'embeddingv1',
			'vector_store_preset' => 'qdrant_2',
			'collection_key' => 'articles2026',
			'filters' => null,
			'enabled' => true,
			'label' => ''
		], (new EmbeddingOrchestratorConfigRepository($settings))->getConfig('default'));
	}

	public function testSaveWritesNormalizedConfigAndPersistsExactlyOnce(): void {
		$settings = $this->createMock(ISettingsStore::class);
		$settings->expects($this->once())->method('set')->with('embedding-orchestrator', 'default', [
			'embedding_preset' => 'openai_v1',
			'vector_store_preset' => 'qdrant.2',
			'collection_key' => 'articles-2026',
			'filters' => [],
			'enabled' => true,
			'label' => ''
		]);
		$settings->expects($this->once())->method('save');
		(new EmbeddingOrchestratorConfigRepository($settings))->saveConfig('default', ' OpenAI_V1 ', ' Qdrant.2 ', ' Articles-2026 ', []);
	}

	public function testConfigurationsAreReadAndWrittenByExplicitId(): void {
		$default = ['embedding_preset' => 'embed-a', 'vector_store_preset' => 'store-a', 'collection_key' => 'a', 'filters' => [], 'enabled' => true, 'label' => ''];
		$second = ['embedding_preset' => 'embed-b', 'vector_store_preset' => 'store-b', 'collection_key' => 'b', 'filters' => [], 'enabled' => true, 'label' => ''];
		$settings = $this->createMock(ISettingsStore::class);
		$settings->expects($this->exactly(2))->method('getGroup')->with('embedding-orchestrator')->willReturn(['second' => $second, 'default' => $default]);
		$settings->method('get')->willReturnCallback(static fn(string $group, string $name, array $fallback = []): array => ['default' => $default, 'second' => $second][$name] ?? $fallback);
		$settings->expects($this->once())->method('set')->with('embedding-orchestrator', 'second', $second);
		$settings->expects($this->once())->method('save');
		$repository = new EmbeddingOrchestratorConfigRepository($settings);
		$this->assertSame(['default' => $default, 'second' => $second], $repository->getConfigs());
		$this->assertSame($default, $repository->getConfig('default'));
		$this->assertSame($second, $repository->getConfig('second'));
		$this->assertSame(['embedding_preset' => '', 'vector_store_preset' => '', 'collection_key' => '', 'filters' => null, 'enabled' => true, 'label' => ''], $repository->getConfig('missing'));
		$repository->saveConfig('second', 'embed-b', 'store-b', 'b', []);
	}

	public function testInvalidIdCannotAliasExistingRecord(): void {
		$settings = $this->createMock(ISettingsStore::class);
		$settings->expects($this->never())->method('set');
		$settings->expects($this->never())->method('save');
		$this->expectException(\InvalidArgumentException::class);
		(new EmbeddingOrchestratorConfigRepository($settings))->saveConfig('Default', 'embed', 'store', 'a', []);
	}

	public function testBlankNormalizedKeysAreRejectedWithoutPersistentWrites(): void {
		$settings = $this->createMock(ISettingsStore::class);
		$settings->expects($this->never())->method('set');
		$settings->expects($this->never())->method('save');
		$repository = new EmbeddingOrchestratorConfigRepository($settings);
		foreach ([['?', 'valid', 'valid'], ['valid', ' / ', 'valid'], ['valid', 'valid', '???']] as $values) {
			try {
				$repository->saveConfig('default', ...array_merge($values, [[]]));
				$this->fail('Invalid normalized configuration should not be persisted.');
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString('required', $e->getMessage());
			}
		}
	}

	public function testDisabledRecordsKeepTheirCollectionAndActivationWhenEdited(): void {
		$settings = $this->createMock(ISettingsStore::class);
		$record = ['embedding_preset' => 'e', 'vector_store_preset' => 'v', 'collection_key' => 'target', 'filters' => [], 'enabled' => false, 'label' => 'Existing'];
		$settings->method('getGroup')->willReturn(['existing' => $record]);
		$settings->expects(self::once())->method('set')->with('embedding-orchestrator', 'existing', $record);
		(new EmbeddingOrchestratorConfigRepository($settings))->saveConfig('existing', 'e', 'v', 'target', []);
	}

	public function testDuplicateTargetCannotBeAssignedEvenWhenOtherOrchestratorIsDisabled(): void {
		$settings = $this->createMock(ISettingsStore::class);
		$settings->method('getGroup')->willReturn(['existing' => ['collection_key' => 'target', 'enabled' => false]]);
		$settings->expects(self::never())->method('set');
		$this->expectException(\InvalidArgumentException::class);
		(new EmbeddingOrchestratorConfigRepository($settings))->saveConfig('new', 'e', 'v', 'target', []);
	}

	public function testExistingInventoryCannotBeReboundToAnotherCollection(): void {
		$settings = $this->createMock(ISettingsStore::class);
		$settings->method('getGroup')->willReturn(['existing' => ['collection_key' => 'target']]);
		$settings->expects(self::never())->method('set');
		$this->expectException(\InvalidArgumentException::class);
		(new EmbeddingOrchestratorConfigRepository($settings))->saveConfig('existing', 'e', 'v', 'other', []);
	}
}

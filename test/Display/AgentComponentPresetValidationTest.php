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

namespace Base3\MissionBay\Test\Display;

use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Display\AgentComponentPresetAdminDisplay;
use PHPUnit\Framework\TestCase;

final class AgentComponentPresetValidationTest extends TestCase {

	public function testValidPresetDefinitionPassesSchemaAndDockValidation(): void {
		$display = $this->createDisplay();

		$this->invokeValidation($display, 'source-main', '', [
			'limit' => 2
		], [
			'target' => ['target-main']
		]);

		$this->addToAssertionCount(1);
	}

	public function testRequiredDockMustBeConfigured(): void {
		$display = $this->createDisplay();
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Required dock has no target: target');

		$this->invokeValidation($display, 'source-main', '', ['limit' => 2], []);
	}

	public function testDockTargetMustImplementRequiredInterface(): void {
		$display = $this->createDisplay();
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('does not implement Example\\Api\\ITarget');

		$this->invokeValidation($display, 'source-main', '', ['limit' => 2], [
			'target' => ['wrong-main']
		]);
	}

	public function testRenameCannotDockFormerPresetIdAsSelfReference(): void {
		$display = $this->createDisplay();
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Preset cannot dock itself: source-renamed');

		$this->invokeValidation($display, 'source-renamed', 'source-main', ['limit' => 2], [
			'target' => ['source-main']
		]);
	}

	public function testSchemaMinimumIsValidatedAtPresetSaveBoundary(): void {
		$display = $this->createDisplay();
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid config field "limit"');

		$this->invokeValidation($display, 'source-main', '', ['limit' => 0], [
			'target' => ['target-main']
		]);
	}

	public function testMalformedDockPayloadIsRejected(): void {
		$display = $this->createDisplay();
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Dock targets must be a string or array.');

		$this->invokeValidation($display, 'source-main', '', ['limit' => 2], [
			'target' => 123
		]);
	}

	public function testMultipleCompatibleTargetsAreAccepted(): void {
		$display = $this->createDisplay(null);
		$this->invokeValidation($display, 'source-main', '', ['limit' => 2], [
			'target' => ['target-main', 'target-second']
		]);
		$this->addToAssertionCount(1);
	}

	public function testSingleTargetLimitStillApplies(): void {
		$display = $this->createDisplay();
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('allows at most 1 target(s)');
		$this->invokeValidation($display, 'source-main', '', ['limit' => 2], [
			'target' => ['target-main', 'target-second']
		]);
	}

	public function testSavingRemovesObsoleteMetadataAndKeepsDescriptionAndDocks(): void {
		$display = $this->createDisplay();
		$reflection = new \ReflectionClass($display);
		$store = $reflection->getProperty('settingsStore')->getValue($display);
		$stored = $store->get('agent-component-preset', 'source-main');
		$stored['meta'] = ['description' => 'Old', 'category' => 'tool', 'risk' => 'none', 'status' => 'ready', 'version' => 1, 'extension' => 'keep'];
		$store->set('agent-component-preset', 'source-main', $stored);
		$translation = $this->createStub(\Base3\CoreFoundation\Translation\Api\ITranslation::class);
		$translation->method('translate')->willReturnCallback(static fn(string $set, string $section, string $key, string $fallback): string => $fallback);
		$reflection->getProperty('translation')->setValue($display, $translation);
		$result = $reflection->getMethod('buildSaveResponse')->invoke($display, [
			'old_id' => 'source-main', 'id' => 'source-main', 'type' => 'sourceresource', 'label' => 'Source', 'enabled' => true,
			'description' => 'New description', 'config_json' => '{"limit":2}', 'docks_json' => '{"target":["target-main"]}'
		]);
		$this->assertTrue($result['ok'], $result['error'] ?? '');
		$actual = $store->get('agent-component-preset', 'source-main');
		$this->assertSame(['description' => 'New description', 'extension' => 'keep'], $actual['meta']);
		$this->assertSame(['target' => ['target-main']], $actual['docks']);
		$this->assertSame(['limit' => 2], $actual['config']);
	}

	private function createDisplay(?int $maxConnections = 1): AgentComponentPresetAdminDisplay {
		$reflection = new \ReflectionClass(AgentComponentPresetAdminDisplay::class);
		$display = $reflection->newInstanceWithoutConstructor();

		$settingsProperty = $reflection->getProperty('settingsStore');
		$settingsProperty->setAccessible(true);
		$settingsProperty->setValue($display, new AgentComponentPresetValidationSettingsStore([
			'target-main' => [
				'id' => 'target-main',
				'type' => 'targetresource',
				'enabled' => true
			],
			'target-second' => [
				'id' => 'target-second',
				'type' => 'targetresource',
				'enabled' => true
			],
			'wrong-main' => [
				'id' => 'wrong-main',
				'type' => 'wrongresource',
				'enabled' => true
			],
			'source-main' => [
				'id' => 'source-main',
				'type' => 'sourceresource',
				'enabled' => true
			]
		]));

		$reflection->getProperty('presetRepository')->setValue($display, new \Base3\MissionBay\Service\AgentComponentPresetRepository($settingsProperty->getValue($display), new \Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap([]), new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));

		$optionsProperty = $reflection->getProperty('resourceOptionsCache');
		$optionsProperty->setAccessible(true);
		$optionsProperty->setValue($display, [
			[
				'id' => 'sourceresource',
				'interfaces' => [],
				'schema' => [
					'type' => 'object',
					'properties' => [
						'limit' => [
							'type' => 'integer',
							'minimum' => 1
						]
					],
					'required' => ['limit']
				],
				'docks' => [[
					'name' => 'target',
					'interface' => 'Example\\Api\\ITarget',
					'maxConnections' => $maxConnections,
					'required' => true
				]]
			],
			[
				'id' => 'targetresource',
				'interfaces' => ['Example\\Api\\ITarget'],
				'schema' => [],
				'docks' => []
			],
			[
				'id' => 'wrongresource',
				'interfaces' => ['Example\\Api\\IOther'],
				'schema' => [],
				'docks' => []
			]
		]);

		return $display;
	}

	/**
	 * @param array<string,mixed> $config
	 * @param array<string,mixed> $docks
	 */
	private function invokeValidation(
		AgentComponentPresetAdminDisplay $display,
		string $id,
		string $oldId,
		array $config,
		array $docks
	): void {
		$method = new \ReflectionMethod($display, 'validatePresetDefinition');
		$method->setAccessible(true);
		$method->invoke($display, $id, $oldId, 'sourceresource', $config, $docks);
	}
}

require_once __DIR__ . '/AgentComponentPresetValidationSettingsStore.php';

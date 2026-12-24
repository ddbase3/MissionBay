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

use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Display\AgentComponentPresetAdminDisplay;
use PHPUnit\Framework\TestCase;

final class AgentComponentPresetPresentationTest extends TestCase {

	public function testTranslatedNamesAreDisplayOnlyAndSearchable(): void {
		$display = $this->createDisplay();
		$row = $this->invoke($display, 'normalizeRow', ['retrieval', [
			'type' => 'retrievalagenttool',
			'label' => 'Search',
			'docks' => ['filters' => ['first', 'second']],
			'meta' => ['description' => 'Search content', 'category' => 'tool', 'status' => 'ready', 'risk' => 'reads_context', 'version' => 1]
		]]);

		$this->assertSame('Retrieval-Werkzeug', $row['type_label']);
		$this->assertSame('retrievalagenttool', $row['type']);
		$this->assertSame('retrievalagenttool', $row['preset']['type']);
		$this->assertArrayNotHasKey('type_label', $row['preset']);
		$this->assertSame(['first', 'second'], $row['docks']['filters']);
		$this->assertSame(['description' => 'Search content'], $row['preset']['meta']);
		$this->assertSame('Search content', $row['description']);
		foreach(['category', 'status', 'risk', 'version', 'meta_json'] as $removed) {
			$this->assertArrayNotHasKey($removed, $row);
		}
		$this->assertSame([], $this->invoke($display, 'applySearch', [[$row], 'reads_context']));
		$this->assertSame(['type' => 'retrievalagenttool'], $this->invoke($display, 'normalizeFilters', [['type' => 'retrievalagenttool', 'status' => 'ready', 'category' => 'tool']]));
		$this->assertSame([$row], $this->invoke($display, 'applySearch', [[$row], 'Retrieval-Werkzeug']));
		$this->assertSame([$row], $this->invoke($display, 'applySearch', [[$row], 'retrievalagenttool']));
		$this->assertSame([$row], $this->invoke($display, 'applyFilters', [[$row], ['type' => 'retrievalagenttool']]));
	}

	public function testUntranslatedTypeKeepsItsTechnicalName(): void {
		$display = $this->createDisplay();
		$this->assertSame('thirdpartyresource', $this->invoke($display, 'resourceTypeLabel', ['thirdpartyresource']));
	}

	private function createDisplay(): AgentComponentPresetAdminDisplay {
		$reflection = new \ReflectionClass(AgentComponentPresetAdminDisplay::class);
		$display = $reflection->newInstanceWithoutConstructor();
		$translation = $this->createMock(ITranslation::class);
		$translation->method('translate')->willReturnCallback(
			static function(string $set, string $section, string $key, string $fallback): string {
				return $set === 'AgentResourceTypes' && $section === 'retrievalagenttool' && $key === 'label'
					? 'Retrieval-Werkzeug' : $fallback;
			}
		);
		$reflection->getProperty('translation')->setValue($display, $translation);
		$reflection->getProperty('resourceOptionsCache')->setValue($display, []);
		return $display;
	}

	private function invoke(AgentComponentPresetAdminDisplay $display, string $method, array $arguments): mixed {
		return (new \ReflectionMethod($display, $method))->invokeArgs($display, $arguments);
	}
}

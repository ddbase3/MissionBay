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

namespace Base3\MissionBay\Test\Tool;

use Base3\MissionBay\Orchestrator\Service\AgentToolDefinitionSemantics;
use Base3\MissionBay\Tool\Profile\MissionBayAgentToolSet;
use PHPUnit\Framework\TestCase;

final class MissionBayAgentToolSetRiskTest extends TestCase {

	public function testExplicitRiskHintOverridesDestructiveFallback(): void {
		$reflection = new \ReflectionClass(MissionBayAgentToolSet::class);
		$toolSet = $reflection->newInstanceWithoutConstructor();
		$property = $reflection->getProperty('definitionSemantics');
		$property->setValue($toolSet, new AgentToolDefinitionSemantics());
		$method = $reflection->getMethod('readRisk');

		$this->assertSame('high', $method->invoke($toolSet, [
			'annotations' => [
				'riskHint' => 'high',
				'destructiveHint' => false
			],
			'function' => ['name' => 'remote_tool']
		]));
	}
}

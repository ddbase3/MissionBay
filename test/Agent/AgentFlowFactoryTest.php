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

namespace Base3\MissionBay\Test\Agent;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\MissionBay\Agent\AgentFlowFactory;
use Base3\MissionBay\Api\IAgentFlow;
use Base3\MissionBay\Api\IAgentNodeFactory;
use Base3\MissionBay\Context\AgentContext;
use PHPUnit\Framework\TestCase;

final class AgentFlowFactoryTest extends TestCase {

	public function testCreatesEmptyFlowWithExplicitContext(): void {
		$context = new AgentContext();
		$flow = $this->createMock(IAgentFlow::class);
		$flow->expects($this->once())->method('setContext')->with($context);
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstanceByInterfaceName')->willReturn($flow);
		$factory = new AgentFlowFactory($map, $this->createStub(IAgentNodeFactory::class));
		$this->assertSame($flow, $factory->createEmpty('dynamic', $context));
	}

	public function testCreatesEmptyFlowWithoutContextMutation(): void {
		$flow = $this->createMock(IAgentFlow::class);
		$flow->expects($this->never())->method('setContext');
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstanceByInterfaceName')->willReturn($flow);
		$this->assertSame($flow, (new AgentFlowFactory($map, $this->createStub(IAgentNodeFactory::class)))->createEmpty('dynamic'));
	}

	public function testUnknownFlowTypeIsRejected(): void {
		$map = $this->createStub(IClassMap::class);
		$map->method('getInstanceByInterfaceName')->willReturn(null);
		$factory = new AgentFlowFactory($map, $this->createStub(IAgentNodeFactory::class));
		$this->expectException(\RuntimeException::class);
		$factory->createEmpty('missing');
	}
}

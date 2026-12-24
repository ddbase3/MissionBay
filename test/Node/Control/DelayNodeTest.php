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

namespace Base3\MissionBay\Test\Node\Control;

use Base3\MissionBay\Context\AgentContext;
use Base3\MissionBay\Node\Control\DelayNode;
use PHPUnit\Framework\TestCase;

final class DelayNodeTest extends TestCase {

	public function testZeroDelayReturnsSuccessWithoutWaiting(): void {
		$node = new DelayNode();
		$this->assertSame(['done' => true], $node->execute(['seconds' => 0], [], new AgentContext()));
	}

	public function testNegativeAndExcessiveDelaysAreRejected(): void {
		$node = new DelayNode();
		$context = new AgentContext();
		foreach ([-1, 61, 'not-a-time'] as $invalid) {
			$this->assertStringContainsString('Invalid delay time', $node->execute(['seconds' => $invalid], [], $context)['error']);
		}
	}

	public function testNumericZeroStringIsAccepted(): void {
		$node = new DelayNode();
		$this->assertSame(['done' => true], $node->execute(['seconds' => '0'], [], new AgentContext()));
	}
}

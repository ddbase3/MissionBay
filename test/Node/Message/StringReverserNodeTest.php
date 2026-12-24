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

namespace Base3\MissionBay\Test\Node\Message;

use Base3\MissionBay\Context\AgentContext;
use Base3\MissionBay\Node\Message\StringReverserNode;
use PHPUnit\Framework\TestCase;

final class StringReverserNodeTest extends TestCase {

	public function testReversesAsciiAndPreservesWhitespace(): void {
		$node = new StringReverserNode();
		$this->assertSame(['reversed' => 'cba'], $node->execute(['text' => 'abc'], [], new AgentContext()));
		$this->assertSame(['reversed' => ' cba '], $node->execute(['text' => ' abc '], [], new AgentContext()));
	}

	public function testMissingInputDefaultsToEmptyString(): void {
		$this->assertSame(['reversed' => ''], (new StringReverserNode())->execute([], [], new AgentContext()));
	}

	public function testPortAndIdentityAreDeclared(): void {
		$node = new StringReverserNode();
		$this->assertSame('stringreversernode', StringReverserNode::getName());
		$this->assertSame('text', $node->getInputDefinitions()[0]->name);
		$this->assertSame('reversed', $node->getOutputDefinitions()[0]->name);
	}
}

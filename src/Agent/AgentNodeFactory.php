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

namespace Base3\MissionBay\Agent;

use Base3\MissionBay\Api\IAgentNodeFactory;
use Base3\MissionBay\Api\IAgentNode;
use Base3\CoreFoundation\Api\IClassMap;

class AgentNodeFactory implements IAgentNodeFactory {

	public function __construct(private readonly IClassMap $classmap) {}

	public function createNode(string $type): ?IAgentNode {
		$node = $this->classmap->getInstanceByInterfaceName(IAgentNode::class, $type);
		return $node instanceof IAgentNode ? $node : null;
	}
}


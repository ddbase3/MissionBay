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

namespace Base3\MissionBay\Node\Control;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\MissionBay\Agent\AgentNodePort;
use Base3\MissionBay\Node\AbstractAgentNode;

class IfNode extends AbstractAgentNode {

	public static function getName(): string {
		return 'ifnode';
	}

	public function getInputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'condition',
				description: 'The boolean value to evaluate.',
				type: 'bool',
				required: true
			)
		];
	}

	public function getOutputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'true',
				description: 'Activated if the condition is true.',
				type: 'int',
				required: false
			),
			new AgentNodePort(
				name: 'false',
				description: 'Activated if the condition is false.',
				type: 'int',
				required: false
			),
			new AgentNodePort(
				name: 'error',
				description: 'Error message if the input is missing or not boolean.',
				type: 'string',
				required: false
			)
		];
	}

	public function execute(array $inputs, array $resources, IAgentContext $context): array {
		if (!array_key_exists('condition', $inputs)) {
			return ['error' => $this->error('Missing "condition" input')];
		}

		$cond = $inputs['condition'];

		if (!is_bool($cond)) {
			return ['error' => $this->error('IfNode: "condition" must be boolean')];
		}

		return $cond ? ['true' => 1] : ['false' => 1];
	}

	public function getDescription(): string {
		return 'Evaluates a boolean condition and routes the flow to either the "true" or "false" output. Useful for simple conditional branching within flows.';
	}
}


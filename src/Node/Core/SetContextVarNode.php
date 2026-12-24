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

namespace Base3\MissionBay\Node\Core;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\MissionBay\Agent\AgentNodePort;
use Base3\MissionBay\Node\AbstractAgentNode;

class SetContextVarNode extends AbstractAgentNode {

	public static function getName(): string {
		return 'setcontextvarnode';
	}

	public function getInputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'key',
				description: 'The name under which the value should be stored in the AgentContext.',
				type: 'string',
				required: true
			),
			new AgentNodePort(
				name: 'value',
				description: 'The value to store in context (any type).',
				type: 'mixed',
				required: true
			)
		];
	}

	public function getOutputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'success',
				description: 'True if the value was successfully stored.',
				type: 'bool',
				required: false
			),
			new AgentNodePort(
				name: 'error',
				description: 'Error message if key input is invalid.',
				type: 'string',
				required: false
			)
		];
	}

	public function execute(array $inputs, array $resources, IAgentContext $context): array {
		$key = $inputs['key'] ?? null;
		$value = $inputs['value'] ?? null;

		if (!is_string($key)) {
			return ['error' => $this->error('SetContextVarNode: "key" must be a string')];
		}

		$context->setVar($key, $value);
		return ['success' => true];
	}

	public function getDescription(): string {
		return 'Stores a value in the AgentContext under a given key. Useful for sharing data between nodes, caching intermediate results, or persisting values across flow steps.';
	}
}


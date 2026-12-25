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
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\MissionBay\Agent\AgentNodePort;
use Base3\MissionBay\Node\AbstractAgentNode;

/**
 * ConditionalPassNode
 *
 * Prüft eine Session-Variable. Wenn der Wert mit "expected" übereinstimmt,
 * geht der Input auf "blocked", sonst auf "passed".
 */
class ConditionalPassNode extends AbstractAgentNode {

	public function __construct(private readonly ISession $session, ?string $id = null) {
		parent::__construct($id);
	}

	public static function getName(): string {
		return 'conditionalpassnode';
	}

	public function getInputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'input',
				description: 'The payload to be routed.',
				type: 'mixed',
				required: false
			),
			new AgentNodePort(
				name: 'varname',
				description: 'Name of the $_SESSION variable to check.',
				type: 'string',
				required: true
			),
			new AgentNodePort(
				name: 'expected',
				description: 'Expected value of the $_SESSION variable.',
				type: 'string',
				required: true
			)
		];
	}

	public function getOutputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'passed',
				description: 'Emits the input payload if session var does not match expected.',
				type: 'mixed',
				required: false
			),
			new AgentNodePort(
				name: 'blocked',
				description: 'Emits the input payload if session var matches expected.',
				type: 'mixed',
				required: false
			),
			new AgentNodePort(
				name: 'error',
				description: 'Error if varname not provided.',
				type: 'string',
				required: false
			)
		];
	}

	public function execute(array $inputs, array $resources, IAgentContext $context): array {
		$payload  = $inputs['input'] ?? null;
		$varname  = $inputs['varname'] ?? null;
		$expected = $inputs['expected'] ?? null;

		if (!$varname) {
			return ['error' => 'No varname provided'];
		}

		$current = $this->session->withSession(fn() => $this->session->get((string)$varname));

		if ($current === $expected) {
			return ['blocked' => $payload];
		}

		return ['passed' => $payload];
	}

	public function getDescription(): string {
		return 'Checks a $_SESSION variable against an expected value. '
			 . 'If it matches, input goes to "blocked", otherwise to "passed".';
	}
}


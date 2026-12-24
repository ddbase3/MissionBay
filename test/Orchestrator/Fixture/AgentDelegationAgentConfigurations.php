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


namespace Base3\MissionBay\Test\Orchestrator\Fixture;

use Base3\AssistantFoundation\Api\IAgentConfigurationService;

/**
 * Fixed in-memory agent catalog for nested execution verification only.
 */
final class AgentDelegationAgentConfigurations implements IAgentConfigurationService {

	/**
	 * @var array<string,array<string,mixed>>
	 */
	private array $agents;

	public function __construct() {
		$this->agents = [
			'agent-b' => ['label' => 'Agent B', 'enabled' => true, 'user_prompt' => 'Delegate to C'],
			'agent-c' => ['label' => 'Agent C', 'enabled' => true, 'user_prompt' => 'Update one record']
		];
	}

	public function getAgents(string $settingsGroup = 'agent'): array {
		return $settingsGroup === 'agent' ? $this->agents : [];
	}

	public function getAgent(string $id, string $settingsGroup = 'agent'): ?array {
		return $settingsGroup === 'agent' ? ($this->agents[$id] ?? null) : null;
	}

	public function hasAgent(string $id, string $settingsGroup = 'agent'): bool {
		return $this->getAgent($id, $settingsGroup) !== null;
	}

	public function isFixed(string $id): bool {
		return false;
	}

	public function saveAgent(string $id, array $settings): void {
		throw new \LogicException('The test catalog is read-only.');
	}

	public function deleteAgent(string $id): void {
		throw new \LogicException('The test catalog is read-only.');
	}

	public function reload(): void {}
}

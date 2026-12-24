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


namespace Base3\MissionBay\Test\Policy\Fixture;

use Base3\AssistantFoundation\Api\IAgentConfigurationService;

final class PolicyTestAgentConfigurations implements IAgentConfigurationService {

	public array $agents = [];

	public function getAgents(string $settingsGroup = 'agent'): array {
		return $this->agents;
	}

	public function getAgent(string $id, string $settingsGroup = 'agent'): ?array {
		return $this->agents[$id] ?? null;
	}

	public function hasAgent(string $id, string $settingsGroup = 'agent'): bool {
		return array_key_exists($id, $this->agents);
	}

	public function isFixed(string $id): bool { return false; }

	public function saveAgent(string $id, array $settings): void { $this->agents[$id] = $settings; }

	public function deleteAgent(string $id): void { unset($this->agents[$id]); }

	public function reload(): void {}
}

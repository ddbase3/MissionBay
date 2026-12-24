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

namespace Base3\MissionBay\Dto\Assistant;

use Base3\AssistantFoundation\Api\IAgentContextContributor;
use Base3\AssistantFoundation\Api\IAgentMemory;
use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MissionBay\Api\IAgentProfileSelector;
use Base3\MissionBay\Api\IAgentTool;

final class AgentAssistantTurnResources {

	/**
	 * @param array<int,IAgentMemory> $memories
	 * @param array<int,IAgentTool> $tools
	 * @param array<int,IAgentContextContributor> $contextContributors
	 */
	public function __construct(
		private IAiChatModel $model,
		private array $memories = [],
		private array $tools = [],
		private ?ILogger $logger = null,
		private ?IAgentProfileSelector $profileSelector = null,
		private array $contextContributors = []
	) {
	}

	public function getModel(): IAiChatModel {
		return $this->model;
	}

	/**
	 * @return array<int,IAgentMemory>
	 */
	public function getMemories(): array {
		return $this->memories;
	}

	/**
	 * @return array<int,IAgentContextContributor>
	 */
	public function getContextContributors(): array {
		return $this->contextContributors;
	}

	/**
	 * @return array<int,IAgentTool>
	 */
	public function getTools(): array {
		return $this->tools;
	}

	public function getLogger(): ?ILogger {
		return $this->logger;
	}

	public function getProfileSelector(): ?IAgentProfileSelector {
		return $this->profileSelector;
	}
}

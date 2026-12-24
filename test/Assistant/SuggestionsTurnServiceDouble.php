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

namespace Base3\MissionBay\Test\Assistant;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\AssistantFoundation\Dto\AiChatResult;
use Base3\AssistantFoundation\Dto\AiResultMetadata;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MissionBay\Api\IAgentAssistantFallbackBuilder;
use Base3\MissionBay\Api\IAgentAssistantFinalResponseService;
use Base3\MissionBay\Api\IAgentAssistantMemoryService;
use Base3\MissionBay\Api\IAgentAssistantTurnService;
use Base3\MissionBay\Context\AgentContext;
use Base3\MissionBay\Dto\Assistant\AgentAssistantTurnOptions;
use Base3\MissionBay\Dto\Assistant\AgentAssistantTurnResources;
use Base3\MissionBay\Dto\Assistant\AgentAssistantTurnResult;
use Base3\MissionBay\Node\Ai\AiAssistantNode;
use Base3\MissionBay\Orchestrator\AgentToolOrchestratorResult;
use PHPUnit\Framework\TestCase;

final class SuggestionsTurnServiceDouble implements IAgentAssistantTurnService {

	private ?AgentAssistantTurnOptions $options = null;

	public function run(
		AgentAssistantTurnResources $resources,
		IAgentContext $context,
		AgentAssistantTurnOptions $options,
		?callable $eventCallback = null
	): AgentAssistantTurnResult {
		$this->options = $options;

		return new AgentAssistantTurnResult(
			messages: [],
			userMessage: ['role' => 'user', 'content' => $options->getPrompt()],
			memories: [],
			nodeId: $options->getNodeId(),
			assistantMessageId: $options->getAssistantMessageId(),
			memoryWriteEnabled: $options->isMemoryWriteEnabled(),
			completed: false,
			fallbackContent: 'Suggestions'
		);
	}

	public function getOptions(): ?AgentAssistantTurnOptions {
		return $this->options;
	}
}

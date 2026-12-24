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

namespace Base3\MissionBay\Test\Mcp;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Api\IAgentComponentPresetMaterializer;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Api\IConfirmableAgentTool;
use Base3\MissionBay\Context\AgentContext;
use Base3\MissionBay\Dto\AgentComponentPresetMaterialization;
use Base3\MissionBay\Mcp\McpJsonRpcHandler;
use Base3\MissionBay\Mcp\McpToolDefinitionMapper;
use Base3\MissionBay\Mcp\McpToolPresetMaterializer;
use Base3\MissionBay\Mcp\McpToolProfileRepository;
use Base3\MissionBay\Mcp\McpToolResultMapper;
use PHPUnit\Framework\TestCase;

final class ClientAuthorizedPresetMaterializer implements IAgentComponentPresetMaterializer {

	public int $materializations = 0;

	public function __construct(private readonly ClientAuthorizedToolTestDouble $tool) {}

	public function createContext(array $vars = []): IAgentContext {
		return new AgentContext(null, $vars);
	}

	public function materialize(string $presetId, IAgentContext $context): AgentComponentPresetMaterialization {
		$this->materializations++;
		$tool = match ($presetId) {
			'test-tool' => $this->tool,
			'extra-tool' => new McpPresetCapabilityResource('extra-tool'),
			'duplicate-tool' => new ClientAuthorizedToolTestDouble(),
			default => null
		};
		return new AgentComponentPresetMaterialization(
			$presetId,
			[
				'id' => $presetId,
				'type' => ClientAuthorizedToolTestDouble::getName(),
				'enabled' => true,
				'capabilities' => ['tool']
			],
			$tool instanceof McpPresetCapabilityResource ? $tool : null,
			$tool,
			null,
			null,
			['tool']
		);
	}
}

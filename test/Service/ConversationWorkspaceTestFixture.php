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


namespace Base3\MissionBay\Test\Service;

use Base3\AssistantFoundation\Api\IConnectionConfigurationService;
use Base3\AssistantFoundation\Api\IServiceConfigurationService;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\CoreFoundation\Usermanager\Api\IUsermanager;
use Base3\MissionBay\Api\IAgentComponentPresetMaterializer;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Api\IAgentResourceFactory;
use Base3\MissionBay\Orchestrator\AgentActionFingerprint;
use Base3\MissionBay\Profile\AgentMemoryProfileResolver;
use Base3\MissionBay\Service\AgentConversationService;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\ConversationWorkspaceLifecycle;
use Base3\MissionBay\Test\Orchestrator\ApprovalMemoryStateStore;

/**
 * Composes the actual lifecycle for existing unit tests that do not use a workspace.
 */
final class ConversationWorkspaceTestFixture {

	public static function lifecycle(callable $stub, IStateStore $state): ConversationWorkspaceLifecycle {
		return new ConversationWorkspaceLifecycle(
			new ConfiguredServiceRuntimeResolver($stub(IServiceConfigurationService::class), $stub(IClassMap::class),
				$stub(IAgentConfigValueResolver::class), $stub(IConnectionConfigurationService::class)),
			$stub(IAuthorizationService::class), $stub(IUsermanager::class), $stub(IConfiguration::class), $state
		);
	}

	public static function conversations(callable $stub): AgentConversationService {
		$state = new ApprovalMemoryStateStore();
		return new AgentConversationService(
			new AgentMemoryProfileResolver($stub(ISettingsStore::class), $stub(IAgentComponentPresetRepository::class), $stub(IAgentResourceFactory::class)),
			$stub(IAgentComponentPresetMaterializer::class), $state, new AgentActionFingerprint(), self::lifecycle($stub, $state)
		);
	}
}

require_once dirname(__DIR__) . '/Orchestrator/ApprovalMemoryStateStore.php';

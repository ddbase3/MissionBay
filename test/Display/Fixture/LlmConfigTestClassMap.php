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


namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\AssistantFoundation\Api\IAiServiceTester;
use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\Core\ConfigValue\Mode\FixedConfigValueModeResolver;
use Base3\Core\PluginClassMap;
use Base3\CoreFoundation\ConfigValue\Api\IConfigValueModeResolver;
use Base3\MissionBay\ChatModel\OpenAiChatModel;
use Base3\MissionBay\ServiceDriver\OpenAiChatServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\OpenAiEmbeddingServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\OpenAiResponsesChatServiceDriverDefinition;

/**
 * Replaces only provider I/O while exercising the real service resolver and tester.
 */
final class LlmConfigTestClassMap extends PluginClassMap {

	public IAiChatModel $model;
	public IAiServiceTester $tester;

	public function &getInstanceByInterfaceName($interface, $name, $retry = false) {
		// These provider execution doubles deliberately have no installed report exporters.
		if($interface === \Base3\ResourceFoundation\Api\IReportExporter::class) {
			$result = null;
			return $result;
		}
		return parent::getInstanceByInterfaceName($interface, $name, $retry);
	}

	public function &getInstancesByInterface($interface) {
		$result = match ($interface) {
			IServiceDriverDefinition::class => [new OpenAiChatServiceDriverDefinition(), new OpenAiResponsesChatServiceDriverDefinition(), new OpenAiEmbeddingServiceDriverDefinition()],
			IConfigValueModeResolver::class => [new FixedConfigValueModeResolver()],
			IAiServiceTester::class => [$this->tester],
			default => []
		};
		return $result;
	}

	public function getClassByInterfaceName(string $interface, string $name): ?string {
		return $interface === IAiChatModel::class && $name === OpenAiChatModel::getName() ? OpenAiChatModel::class : null;
	}

	public function instantiate(string $class) {
		return $class === OpenAiChatModel::class ? $this->model : null;
	}
}

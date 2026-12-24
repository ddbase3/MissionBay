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

use Base3\AssistantFoundation\Api\IAiServiceTester;
use Base3\AssistantFoundation\Api\IImageGenerationModel;
use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\Core\ConfigValue\Mode\FixedConfigValueModeResolver;
use Base3\Core\PluginClassMap;
use Base3\CoreFoundation\ConfigValue\Api\IConfigValueModeResolver;
use Base3\MissionBay\Api\ISearchService;
use Base3\MissionBay\ImageModel\OpenAiImageModel;
use Base3\MissionBay\ImageModel\OpenAiCompatibleImageModel;
use Base3\MissionBay\ImageModel\MistralImageModel;
use Base3\MissionBay\SearchService\OpenAiWebSearchService;
use Base3\MissionBay\SearchService\MistralWebSearchService;
use Base3\MissionBay\ServiceDriver\OpenAiImageServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\OpenAiCompatibleImageServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\MistralImageServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\OpenAiWebSearchServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\MistralWebSearchServiceDriverDefinition;

/**
 * Uses the production driver definitions and replaces their I/O implementations.
 */
final class ImageSearchConfigTestClassMap extends PluginClassMap {

	public IAiServiceTester $tester;
	public array $drivers = [];
	public array $extraDefinitions = [];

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
			IServiceDriverDefinition::class => [new OpenAiImageServiceDriverDefinition(), new OpenAiCompatibleImageServiceDriverDefinition(), new MistralImageServiceDriverDefinition(), new OpenAiWebSearchServiceDriverDefinition(), new MistralWebSearchServiceDriverDefinition(), ...$this->extraDefinitions],
			IConfigValueModeResolver::class => [new FixedConfigValueModeResolver()],
			IAiServiceTester::class => [$this->tester],
			default => []
		};
		return $result;
	}

	public function getClassByInterfaceName(string $interface, string $name): ?string {
		return match ($interface) {
			IImageGenerationModel::class => match ($name) {
				OpenAiImageModel::getName() => OpenAiImageModel::class,
				OpenAiCompatibleImageModel::getName() => OpenAiCompatibleImageModel::class,
				MistralImageModel::getName() => MistralImageModel::class,
				default => null
			},
			ISearchService::class => match ($name) {
				OpenAiWebSearchService::getName() => OpenAiWebSearchService::class,
				MistralWebSearchService::getName() => MistralWebSearchService::class,
				default => null
			},
			default => null
		};
	}

	public function instantiate(string $class) {
		return $this->drivers[$class] ?? null;
	}
}

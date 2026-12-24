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

use Base3\AssistantFoundation\Api\IAiEmbeddingModel;
use Base3\AssistantFoundation\Api\IAiServiceTester;
use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\Core\ConfigValue\Mode\FixedConfigValueModeResolver;
use Base3\Core\PluginClassMap;
use Base3\CoreFoundation\ConfigValue\Api\IConfigValueModeResolver;
use Base3\MissionBay\EmbeddingModel\OpenAiEmbeddingModel;
use Base3\MissionBay\EmbeddingModel\OpenAiCompatibleEmbeddingModel;
use Base3\MissionBay\ServiceDriver\OpenAiEmbeddingServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\OpenAiCompatibleEmbeddingServiceDriverDefinition;

/**
 * Replaces only the provider implementation during the display smoke test.
 */
final class EmbeddingConfigTestClassMap extends PluginClassMap {

	public IAiEmbeddingModel $model;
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
			IServiceDriverDefinition::class => [new OpenAiEmbeddingServiceDriverDefinition(), new OpenAiCompatibleEmbeddingServiceDriverDefinition()],
			IConfigValueModeResolver::class => [new FixedConfigValueModeResolver()],
			IAiServiceTester::class => [$this->tester],
			default => []
		};
		return $result;
	}

	public function getClassByInterfaceName(string $interface, string $name): ?string {
		if ($interface !== IAiEmbeddingModel::class) return null;
		return match ($name) {
			OpenAiEmbeddingModel::getName() => OpenAiEmbeddingModel::class,
			OpenAiCompatibleEmbeddingModel::getName() => OpenAiCompatibleEmbeddingModel::class,
			default => null
		};
	}

	public function instantiate(string $class) {
		return in_array($class, [OpenAiEmbeddingModel::class, OpenAiCompatibleEmbeddingModel::class], true) ? $this->model : null;
	}
}

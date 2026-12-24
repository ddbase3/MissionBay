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
use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\Core\ConfigValue\Mode\FixedConfigValueModeResolver;
use Base3\Core\PluginClassMap;
use Base3\CoreFoundation\ConfigValue\Api\IConfigValueModeResolver;
use Base3\MissionBay\Api\IParserService;
use Base3\MissionBay\Api\IVectorStoreService;
use Base3\MissionBay\ParserService\DoclingParserService;
use Base3\MissionBay\ParserService\UnstructuredParserService;
use Base3\MissionBay\ServiceDriver\DoclingParserServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\UnstructuredParserServiceDriverDefinition;
use Base3\MissionBay\ServiceDriver\QdrantVectorStoreServiceDriverDefinition;
use Base3\MissionBay\VectorStore\QdrantVectorStoreService;

/**
 * Real parser/vector-store definitions with injected I/O doubles.
 */
final class ParserVectorConfigTestClassMap extends PluginClassMap {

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
			IServiceDriverDefinition::class => [new DoclingParserServiceDriverDefinition(), new UnstructuredParserServiceDriverDefinition(), new QdrantVectorStoreServiceDriverDefinition(), ...$this->extraDefinitions],
			IConfigValueModeResolver::class => [new FixedConfigValueModeResolver()],
			IAiServiceTester::class => [$this->tester],
			default => []
		};
		return $result;
	}

	public function getClassByInterfaceName(string $interface, string $name): ?string {
		return match ($interface) {
			IParserService::class => match ($name) {
				DoclingParserService::getName() => DoclingParserService::class,
				UnstructuredParserService::getName() => UnstructuredParserService::class,
				default => null
			},
			IVectorStoreService::class => $name === QdrantVectorStoreService::getName() ? QdrantVectorStoreService::class : null,
			default => null
		};
	}

	public function instantiate(string $class) {
		return $this->drivers[$class] ?? null;
	}
}

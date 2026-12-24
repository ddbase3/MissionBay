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
use Base3\MissionBay\Api\ISpeechToTextDriver;
use Base3\MissionBay\Api\ITextToSpeechDriver;
use Base3\MissionBay\ServiceDriver\MistralSpeechToTextDriverDefinition;
use Base3\MissionBay\ServiceDriver\MistralTextToSpeechDriverDefinition;
use Base3\MissionBay\ServiceDriver\OpenAiSpeechToTextDriverDefinition;
use Base3\MissionBay\ServiceDriver\OpenAiTextToSpeechDriverDefinition;
use Base3\MissionBay\Speech\MistralSpeechToTextDriver;
use Base3\MissionBay\Speech\MistralTextToSpeechDriver;
use Base3\MissionBay\Speech\OpenAiSpeechToTextDriver;
use Base3\MissionBay\Speech\OpenAiTextToSpeechDriver;

/**
 * Retains the real driver definitions and substitutes provider I/O.
 */
final class SpeechConfigTestClassMap extends PluginClassMap {

	public IAiServiceTester $tester;
	public array $drivers = [];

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
			IServiceDriverDefinition::class => [new OpenAiSpeechToTextDriverDefinition(), new MistralSpeechToTextDriverDefinition(), new OpenAiTextToSpeechDriverDefinition(), new MistralTextToSpeechDriverDefinition()],
			IConfigValueModeResolver::class => [new FixedConfigValueModeResolver()],
			IAiServiceTester::class => [$this->tester],
			default => []
		};
		return $result;
	}

	public function getClassByInterfaceName(string $interface, string $name): ?string {
		return match ($interface) {
			ISpeechToTextDriver::class => match ($name) {
				OpenAiSpeechToTextDriver::getName() => OpenAiSpeechToTextDriver::class,
				MistralSpeechToTextDriver::getName() => MistralSpeechToTextDriver::class,
				default => null
			},
			ITextToSpeechDriver::class => match ($name) {
				OpenAiTextToSpeechDriver::getName() => OpenAiTextToSpeechDriver::class,
				MistralTextToSpeechDriver::getName() => MistralTextToSpeechDriver::class,
				default => null
			},
			default => null
		};
	}

	public function instantiate(string $class) {
		return $this->drivers[$class] ?? null;
	}
}

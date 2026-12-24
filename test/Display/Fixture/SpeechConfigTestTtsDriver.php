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

use Base3\AssistantFoundation\Api\ITextToSpeechStream;
use Base3\AssistantFoundation\Dto\TextToSpeechRequest;
use Base3\AssistantFoundation\Dto\TextToSpeechResult;
use Base3\MediaFoundation\Model\AudioMedia;
use Base3\MissionBay\Api\ITextToSpeechDriver;
use Base3\MissionBay\Connection\ConnectionConfig;
use Base3\MissionBay\Service\ServiceConfig;
use RuntimeException;

/**
 * Simulates only the provider audio response.
 */
final class SpeechConfigTestTtsDriver implements ITextToSpeechDriver {

	public array $calls = [];
	public bool $fail = false;

	public function __construct(private readonly string $driver) {}

	public static function getName(): string {
		return 'speechconfigtestttsdriver';
	}

	public function getDriver(): string {
		return $this->driver;
	}

	public function synthesize(ServiceConfig $serviceConfig, ConnectionConfig $connectionConfig, string $secret, TextToSpeechRequest $request): TextToSpeechResult {
		$this->calls[] = [$serviceConfig, $connectionConfig, $secret, $request];
		return new TextToSpeechResult('audio/mpeg', $this->fail ? null : new AudioMedia('private-fixture-audio', 'audio/mpeg', 0.0, 0));
	}

	public function stream(ServiceConfig $serviceConfig, ConnectionConfig $connectionConfig, string $secret, TextToSpeechRequest $request, ITextToSpeechStream $stream): TextToSpeechResult {
		throw new RuntimeException('The configured service test must not stream audio.');
	}
}

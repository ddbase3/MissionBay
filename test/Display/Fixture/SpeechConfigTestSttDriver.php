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

use Base3\AssistantFoundation\Dto\RealtimeSpeechToTextSession;
use Base3\AssistantFoundation\Dto\RealtimeSpeechToTextSessionRequest;
use Base3\MissionBay\Api\ISpeechToTextDriver;
use Base3\MissionBay\Connection\ConnectionConfig;
use Base3\MissionBay\Service\ServiceConfig;

/**
 * Simulates only the provider session response.
 */
final class SpeechConfigTestSttDriver implements ISpeechToTextDriver {

	public array $calls = [];
	public bool $fail = false;

	public function __construct(private readonly string $driver) {}

	public static function getName(): string {
		return 'speechconfigteststtdriver';
	}

	public function getDriver(): string {
		return $this->driver;
	}

	public function createSession(ServiceConfig $serviceConfig, ConnectionConfig $connectionConfig, string $secret, RealtimeSpeechToTextSessionRequest $request): RealtimeSpeechToTextSession {
		$this->calls[] = [$serviceConfig, $connectionConfig, $secret, $request];
		return new RealtimeSpeechToTextSession('fixture', 'webrtc', 'https://fixture.invalid', $this->fail ? '' : 'private-client-token', '2026-12-10T00:00:00Z', 'resolved-stt-model', 'pcm16', 24000);
	}
}

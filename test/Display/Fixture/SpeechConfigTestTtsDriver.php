<?php declare(strict_types=1);

namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\AssistantFoundation\Api\ITextToSpeechStream;
use Base3\AssistantFoundation\Dto\TextToSpeechRequest;
use Base3\AssistantFoundation\Dto\TextToSpeechResult;
use Base3\MediaFoundation\Model\AudioMedia;
use Base3\MissionBay\Api\ITextToSpeechDriver;
use Base3\MissionBay\Connection\ConnectionConfig;
use Base3\MissionBay\Service\ServiceConfig;
use RuntimeException;

/** Simulates only the provider audio response. */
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

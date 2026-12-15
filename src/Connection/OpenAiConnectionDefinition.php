<?php declare(strict_types=1);

namespace Base3\MissionBay\Connection;

use Base3\AssistantFoundation\Api\IConnectionDefinition;
use Base3\CoreFoundation\Settings\Base\AbstractFixedSettingsDefinition;

/** Standard OpenAI connection, available without stored settings or credentials. */
final class OpenAiConnectionDefinition extends AbstractFixedSettingsDefinition implements IConnectionDefinition {

	public static function getName(): string {
		return 'openaiconnectiondefinition';
	}

	public function getId(): string {
		return 'openai_connection';
	}

	public function getLabel(): string {
		return 'OpenAI';
	}

	public function isEditable(): bool {
		return true;
	}

	public function getDefaultSettings(): array {
		return [
			'type' => 'http',
			'driver' => 'http',
			'baseUrl' => 'https://api.openai.com',
			'auth' => ['type' => 'bearer', 'headerName' => 'Authorization'],
			'timeoutSeconds' => 60,
			'scope' => 'global',
			'enabled' => false,
			'options' => []
		];
	}
}

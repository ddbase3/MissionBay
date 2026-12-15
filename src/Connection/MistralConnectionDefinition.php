<?php declare(strict_types=1);

namespace Base3\MissionBay\Connection;

use Base3\AssistantFoundation\Api\IConnectionDefinition;
use Base3\CoreFoundation\Settings\Base\AbstractFixedSettingsDefinition;

/** Standard Mistral connection, available without stored settings or credentials. */
final class MistralConnectionDefinition extends AbstractFixedSettingsDefinition implements IConnectionDefinition {

	public static function getName(): string {
		return 'mistralconnectiondefinition';
	}

	public function getId(): string {
		return 'mistral_connection';
	}

	public function getLabel(): string {
		return 'Mistral';
	}

	public function isEditable(): bool {
		return true;
	}

	public function getDefaultSettings(): array {
		return [
			'type' => 'http',
			'driver' => 'http',
			'baseUrl' => 'https://api.mistral.ai',
			'auth' => ['type' => 'bearer', 'headerName' => 'Authorization'],
			'timeoutSeconds' => 60,
			'scope' => 'global',
			'enabled' => false,
			'options' => []
		];
	}
}

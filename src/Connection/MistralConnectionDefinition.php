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


namespace Base3\MissionBay\Connection;

use Base3\AssistantFoundation\Api\IConnectionDefinition;
use Base3\CoreFoundation\Settings\Base\AbstractFixedSettingsDefinition;

/**
 * Standard Mistral connection, available without stored settings or credentials.
 */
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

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


namespace Base3\MissionBay\ServiceDriver;

use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\MissionBay\Api\IWorkspaceService;
use Base3\MissionBay\Workspace\Base3WorkspaceService;

/**
 * AgentSandbox provider driver; connections and credentials stay with the existing connection owner.
 */
final class Base3WorkspaceServiceDriverDefinition implements IServiceDriverDefinition {

	public static function getName(): string {
		return 'base3workspaceservicedriverdefinition';
	}

	public function getDriver(): string {
		return 'agentsandbox-http';
	}

	public function getServiceType(): string {
		return 'workspace';
	}

	public function getLabel(): string {
		return 'BASE3 AgentSandbox';
	}

	public function requiresConnection(): bool {
		return true;
	}

	public function getSupportedConnectionTypes(): array {
		return ['http'];
	}

	public function getImplementationInterface(): string {
		return IWorkspaceService::class;
	}

	public function getImplementationName(): string {
		return Base3WorkspaceService::getName();
	}

	public function getConfigSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'model' => ['type' => 'string', 'default' => 'agentsandbox-v1', 'required' => true],
				'timeoutSeconds' => ['type' => 'integer', 'default' => 60, 'minimum' => 1, 'maximum' => 3600],
				'connectTimeoutSeconds' => ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 300],
				'maxTransferBytes' => ['type' => 'integer', 'default' => 2147483648, 'minimum' => 1]
			]
		];
	}

	public function getDefaultConfig(): array {
		return [
			'serviceType' => 'workspace',
			'driver' => 'agentsandbox-http',
			'model' => 'agentsandbox-v1',
			'enabled' => true,
			'options' => ['timeoutSeconds' => 60, 'connectTimeoutSeconds' => 10, 'maxTransferBytes' => 2147483648]
		];
	}
}

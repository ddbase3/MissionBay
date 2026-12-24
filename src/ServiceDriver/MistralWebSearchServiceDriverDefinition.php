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
use Base3\MissionBay\Api\ISearchService;
use Base3\MissionBay\SearchService\MistralWebSearchService;

final class MistralWebSearchServiceDriverDefinition implements IServiceDriverDefinition {

	public static function getName(): string {
		return 'mistralwebsearchservicedriverdefinition';
	}

	public function getDriver(): string {
		return 'mistral-websearch';
	}

	public function getServiceType(): string {
		return 'search';
	}

	public function getLabel(): string {
		return 'Mistral Web Search';
	}

	public function requiresConnection(): bool {
		return true;
	}

	public function getSupportedConnectionTypes(): array {
		return ['http'];
	}

	public function getImplementationInterface(): string {
		return ISearchService::class;
	}

	public function getImplementationName(): string {
		return MistralWebSearchService::getName();
	}

	public function getConfigSchema(): array {
		return [
			'type' => 'object',
			'modelRequired' => true,
			'requiresModel' => true,
			'properties' => [
				'model' => [
					'type' => 'string',
					'label' => 'Model',
					'default' => '',
					'required' => true
				],
				'maxResults' => [
					'type' => 'integer',
					'label' => 'Max results',
					'default' => 10
				]
			]
		];
	}

	public function getDefaultConfig(): array {
		return [
			'serviceType' => 'search',
			'driver' => 'mistral-websearch',
			'model' => '',
			'modelRequired' => true,
			'requiresModel' => true,
			'enabled' => true,
			'options' => [
				'externalWebAccess' => true,
				'maxResults' => 10,
				'allowedDomains' => [],
				'blockedDomains' => []
			]
		];
	}
}

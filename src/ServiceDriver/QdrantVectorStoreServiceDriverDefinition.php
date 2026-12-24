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
use Base3\MissionBay\Api\IVectorStoreService;
use Base3\MissionBay\VectorStore\QdrantVectorStoreService;

final class QdrantVectorStoreServiceDriverDefinition implements IServiceDriverDefinition {

	public static function getName(): string {
		return 'qdrantvectorstoreservicedriverdefinition';
	}

	public function getDriver(): string {
		return 'qdrant-vectorstore';
	}

	public function getServiceType(): string {
		return 'vectorstore';
	}

	public function getLabel(): string {
		return 'Qdrant Vector Store';
	}

	public function requiresConnection(): bool {
		return true;
	}

	public function getSupportedConnectionTypes(): array {
		return ['http'];
	}

	public function getImplementationInterface(): string {
		return IVectorStoreService::class;
	}

	public function getImplementationName(): string {
		return QdrantVectorStoreService::getName();
	}

	public function getConfigSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'model' => [
					'type' => 'string',
					'label' => 'Engine',
					'default' => 'qdrant',
					'required' => true
				],
				'createPayloadIndexes' => [
					'type' => 'boolean',
					'label' => 'Create payload indexes',
					'default' => true
				]
			]
		];
	}

	public function getDefaultConfig(): array {
		return [
			'serviceType' => 'vectorstore',
			'driver' => 'qdrant-vectorstore',
			'model' => 'qdrant',
			'enabled' => true,
			'options' => [
				'createPayloadIndexes' => true,
				'timeoutSeconds' => 90,
				'connectTimeoutSeconds' => 20
			]
		];
	}
}

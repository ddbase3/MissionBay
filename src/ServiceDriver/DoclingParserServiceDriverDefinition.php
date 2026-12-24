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
use Base3\MissionBay\Api\IParserService;
use Base3\MissionBay\ParserService\DoclingParserService;

final class DoclingParserServiceDriverDefinition implements IServiceDriverDefinition {

	public static function getName(): string {
		return 'doclingparserservicedriverdefinition';
	}

	public function getDriver(): string {
		return 'qualitus-docling-parser';
	}

	public function getServiceType(): string {
		return 'parser';
	}

	public function getLabel(): string {
		return 'Qualitus Docling Parser';
	}

	public function requiresConnection(): bool {
		return true;
	}

	public function getSupportedConnectionTypes(): array {
		return ['http'];
	}

	public function getImplementationInterface(): string {
		return IParserService::class;
	}

	public function getImplementationName(): string {
		return DoclingParserService::getName();
	}

	public function getConfigSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'model' => [
					'type' => 'string',
					'label' => 'Engine',
					'default' => 'default',
					'required' => true
				],
				'convertPath' => [
					'type' => 'string',
					'label' => 'Convert path',
					'default' => '/v1/convert/file',
					'runtimeKey' => 'convert_path'
				],
				'contentType' => [
					'type' => 'string',
					'label' => 'Content type',
					'default' => 'application/x-agent-content-json'
				],
				'supportedTypes' => [
					'type' => 'array',
					'label' => 'Supported types',
					'default' => ['file']
				],
				'supportedExtensions' => [
					'type' => 'array',
					'label' => 'Supported extensions',
					'default' => ['pdf', 'docx', 'pptx', 'xlsx', 'txt']
				],
				'priority' => [
					'type' => 'integer',
					'label' => 'Priority',
					'default' => 45
				],
				'fileField' => [
					'type' => 'string',
					'label' => 'Multipart file field',
					'default' => 'file'
				]
			]
		];
	}

	public function getDefaultConfig(): array {
		return [
			'serviceType' => 'parser',
			'driver' => 'qualitus-docling-parser',
			'model' => 'default',
			'enabled' => true,
			'options' => [
				'convertPath' => '/v1/convert/file',
				'contentType' => 'application/x-agent-content-json',
				'supportedTypes' => ['file'],
				'supportedExtensions' => ['pdf', 'docx', 'pptx', 'xlsx', 'txt'],
				'priority' => 45,
				'fileField' => 'file',
				'timeoutSeconds' => 90,
				'connectTimeoutSeconds' => 20,
				'maxBytes' => 0
			]
		];
	}
}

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
use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\MissionBay\ChatModel\OpenAiChatModel;

final class OpenAiChatServiceDriverDefinition implements IServiceDriverDefinition {

	public static function getName(): string {
		return 'openaichatservicedriverdefinition';
	}

	public function getDriver(): string {
		return 'openai-chat';
	}

	public function getServiceType(): string {
		return 'llm';
	}

	public function getLabel(): string {
		return 'OpenAI Chat';
	}

	public function requiresConnection(): bool {
		return true;
	}

	public function getSupportedConnectionTypes(): array {
		return ['http'];
	}

	public function getImplementationInterface(): string {
		return IAiChatModel::class;
	}

	public function getImplementationName(): string {
		return OpenAiChatModel::getName();
	}

	public function getConfigSchema(): array {
		return [
			'type' => 'object',
			'properties' => [
				'model' => [
					'type' => 'string',
					'label' => 'Model',
					'default' => 'gpt-4o-mini',
					'required' => true
				],
				'temperature' => [
					'type' => 'number',
					'label' => 'Temperature',
					'default' => 0.3
				],
				'maxTokens' => [
					'type' => 'integer',
					'label' => 'Max tokens',
					'default' => 4000
				],
				'topP' => [
					'type' => 'number',
					'label' => 'Top P',
					'default' => 1
				]
			]
		];
	}

	public function getDefaultConfig(): array {
		return [
			'serviceType' => 'llm',
			'driver' => 'openai-chat',
			'model' => 'gpt-4o-mini',
			'enabled' => true,
			'options' => [
				'temperature' => 0.3,
				'maxTokens' => 4000,
				'topP' => 1
			]
		];
	}
}

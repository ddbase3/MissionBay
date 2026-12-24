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

namespace Base3\MissionBay\ImageModel;

use Base3\MissionBay\Transport\MistralTransport;
use RuntimeException;

class MistralImageModel extends AbstractImageGenerationModel {

	public static function getName(): string {
		return 'mistralimagemodel';
	}

	protected function getProviderName(): string {
		return MistralTransport::getName();
	}

	protected function getDefaultEndpoint(): string {
		return 'https://api.mistral.ai';
	}

	protected function getDefaultModel(): string {
		return 'mistral-small-latest';
	}

	protected function getDefaultGenerationPath(): string {
		return '/v1/chat/completions';
	}

	/**
	 * @param array<string,mixed> $runtimeOptions
	 * @return array<string,mixed>
	 */
	protected function buildPayload(string $prompt, array $runtimeOptions): array {
		$model = $this->getModel($runtimeOptions);

		if($model === '') {
			throw new RuntimeException('Missing model name for Mistral image generation.');
		}

		return [
			'model' => $model,
			'messages' => [
				[
					'role' => 'user',
					'content' => $prompt
				]
			],
			'tools' => [
				[
					'type' => 'image_generation'
				]
			]
		];
	}

	/**
	 * @param array<string,mixed> $result
	 * @param array<string,mixed> $runtimeOptions
	 * @return array<int,array<string,mixed>>
	 */
	protected function extractImages(array $result, array $runtimeOptions): array {
		$choices = $result['choices'] ?? null;

		if(!is_array($choices)) {
			throw new RuntimeException('Malformed Mistral image generation response.');
		}

		$urls = [];

		foreach($choices as $choice) {
			if(!is_array($choice)) {
				continue;
			}

			$imageCalls = [];
			foreach($this->getChoiceMessages($choice) as $message) {
				$content = $message['content'] ?? null;
				$role = $message['role'] ?? null;

				if($role === 'assistant' && is_array($message['tool_calls'] ?? null)) {
					foreach($message['tool_calls'] as $call) {
						$id = $call['id'] ?? null;
						if(is_string($id) && $id !== '') {
							$imageCalls[$id] = ($call['type'] ?? null) === 'function'
								&& ($call['function']['name'] ?? null) === 'generate_image';
						}
					}
				}

				if($role === 'tool' && !is_array($content)) {
					$id = $message['tool_call_id'] ?? null;
					if(!is_string($id) || !($imageCalls[$id] ?? false)) {
						continue;
					}
					unset($imageCalls[$id]);
					if(($message['metadata']['tool_call_result']['type'] ?? null) !== 'success' || !is_string($content)) {
						continue;
					}

					$payload = json_decode($content, true);
					$url = $payload['url'] ?? null;
					if(is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https') {
						$urls[$url] = true;
					}
					continue;
				}

				if(!is_array($content)) {
					continue;
				}

				foreach($content as $chunk) {
					if(!is_array($chunk) || ($chunk['type'] ?? null) !== 'image_url') {
						continue;
					}

					$url = $chunk['image_url'] ?? null;
					if(is_string($url) && trim($url) !== '') {
						$urls[trim($url)] = true;
					}
				}
			}
		}

		$images = [];
		foreach(array_keys($urls) as $url) {
			$images[] = [
				'index' => count($images),
				'mime_type' => '',
				'format' => '',
				'b64_json' => '',
				'url' => $url,
				'revised_prompt' => ''
			];
		}

		if($images === []) {
			throw new RuntimeException('Mistral image generation response contains no image URL.');
		}

		return $images;
	}

	/**
	 * @param array<string,mixed> $choice
	 * @return array<int,array<string,mixed>>
	 */
	private function getChoiceMessages(array $choice): array {
		$messages = $choice['messages'] ?? null;

		if(is_array($messages)) {
			return array_values(array_filter($messages, 'is_array'));
		}

		$message = $choice['message'] ?? null;

		if(is_array($message)) {
			return [$message];
		}

		return [];
	}
}

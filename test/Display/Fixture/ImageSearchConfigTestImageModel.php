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


namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\AssistantFoundation\Api\IImageGenerationModel;
use Base3\AssistantFoundation\Dto\AiImageResult;
use Base3\AssistantFoundation\Dto\AiResultMetadata;

/**
 * Replaces only provider image generation during the display smoke test.
 */
final class ImageSearchConfigTestImageModel implements IImageGenerationModel {

	private array $options = [];
	public array $calls = [];
	public bool $fail = false;

	public static function getName(): string {
		return 'imagesearchconfigtestimagemodel';
	}

	public function generateResult(string $prompt, array $options = []): AiImageResult {
		$this->calls[] = [$prompt, $this->options, $options];
		return new AiImageResult($this->fail ? [] : [['b64_json' => 'private-fixture-image']], new AiResultMetadata('image', 'fixture', 'resolved-image-model'));
	}

	public function generate(string $prompt, array $options = []): array {
		return $this->generateResult($prompt, $options)->getImages();
	}

	public function setOptions(array $options): void {
		$this->options = $options;
	}

	public function getOptions(): array {
		return $this->options;
	}
}

<?php declare(strict_types=1);

namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\AssistantFoundation\Api\IImageGenerationModel;
use Base3\AssistantFoundation\Dto\AiImageResult;
use Base3\AssistantFoundation\Dto\AiResultMetadata;

/** Replaces only provider image generation during the display smoke test. */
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

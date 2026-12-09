<?php declare(strict_types=1);

namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\AssistantFoundation\Api\IAiEmbeddingModel;
use Base3\AssistantFoundation\Dto\AiEmbeddingResult;

/** Simulates provider I/O while keeping the real service tester and resolver. */
final class EmbeddingConfigTestModel implements IAiEmbeddingModel {

	private array $options = [];
	public array $inputs = [];

	/** @param list<AiEmbeddingResult> $results */
	public function __construct(private array $results) {}

	public function embedResult(array $texts): AiEmbeddingResult {
		$this->inputs[] = $texts;
		$result = array_shift($this->results);
		if (!$result instanceof AiEmbeddingResult) {
			throw new \RuntimeException('No queued embedding result available.');
		}
		return $result;
	}

	public function embed(array $texts): array {
		return $this->embedResult($texts)->getEmbeddings();
	}

	public function setOptions(array $options): void {
		$this->options = $options;
	}

	public function getOptions(): array {
		return $this->options;
	}
}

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

use Base3\AssistantFoundation\Api\IAiEmbeddingModel;
use Base3\AssistantFoundation\Dto\AiEmbeddingResult;

/**
 * Simulates provider I/O while keeping the real service tester and resolver.
 */
final class EmbeddingConfigTestModel implements IAiEmbeddingModel {

	private array $options = [];
	public array $inputs = [];

	/**
	 * @param list<AiEmbeddingResult> $results
	 */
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

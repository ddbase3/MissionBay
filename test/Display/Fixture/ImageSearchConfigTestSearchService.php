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

use Base3\AssistantFoundation\Dto\AiResultMetadata;
use Base3\AssistantFoundation\Dto\AiSearchResult;
use Base3\MissionBay\Api\ISearchService;

/**
 * Replaces only provider search I/O during the display smoke test.
 */
final class ImageSearchConfigTestSearchService implements ISearchService {

	private array $options = [];
	public array $calls = [];
	public bool $fail = false;

	public static function getName(): string {
		return 'imagesearchconfigtestsearchservice';
	}

	public function searchResult(string $query, array $options = []): AiSearchResult {
		$this->calls[] = [$query, $this->options, $options];
		return new AiSearchResult($query, $this->fail ? '' : 'Fixture search answer', $this->fail ? [] : [['url' => 'https://example.invalid/result']], $this->fail ? [] : [['url' => 'https://example.invalid/citation']], new AiResultMetadata('search', 'fixture', 'resolved-search-model'));
	}

	public function search(string $query, array $options = []): array {
		return $this->searchResult($query, $options)->toArray();
	}

	public function setOptions(array $options): void {
		$this->options = $options;
	}

	public function getOptions(): array {
		return $this->options;
	}
}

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

use Base3\AssistantFoundation\Dto\ParserFileRequest;
use Base3\AssistantFoundation\Dto\ParserServiceResult;
use Base3\MissionBay\Api\IParserService;
use Base3\MissionBay\Dto\AgentContentItem;
use Base3\MissionBay\Dto\AgentParsedContent;

/**
 * Simulates parser I/O while the actual parser tester generates and validates its input.
 */
final class ParserVectorConfigTestParser implements IParserService {

	private array $options = [];
	public array $calls = [];
	public bool $fail = false;
	public ?string $lastFile = null;

	public static function getName(): string { return 'parservectorconfigtestparser'; }
	public function setOptions(array $options): void { $this->options = $options; }
	public function getOptions(): array { return $this->options; }
	public function getPriority(): int { return (int)($this->options['priority'] ?? 50); }
	public function supportsFile(ParserFileRequest $request): bool { return true; }
	public function parseFile(ParserFileRequest $request): ParserServiceResult { throw new \LogicException('The parser tester uses parse().'); }
	public function supports(AgentContentItem $item): bool { return true; }
	public function parse(AgentContentItem $item): AgentParsedContent {
		$this->lastFile = null;
		if (is_array($item->content)) {
			$this->lastFile = $item->content['content']['meta']['file_path'];
			$text = file_get_contents($this->lastFile);
		} elseif (is_resource($item->content)) {
			$text = stream_get_contents($item->content);
		} else {
			$text = (string)$item->content;
		}
		$this->calls[] = ['options' => $this->options, 'text' => $text];
		return new AgentParsedContent($this->fail ? 'Missing marker' : (string)$text);
	}
}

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

namespace Base3\MissionBay\Capability;

use Base3\AssistantFoundation\Api\IAgentCapabilitySelector;
use Base3\AssistantFoundation\Dto\AgentCapability;
use Base3\AssistantFoundation\Dto\AgentCapabilityCatalog;
use Base3\AssistantFoundation\Dto\AgentCapabilitySelection;
use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionConfig;
use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionRequest;

/**
 * Deterministic selector using hard agent filters plus lexical relevance,
 * tool metadata, priority, and short-term selection stability.
 */
final class HybridAgentCapabilitySelector implements IAgentCapabilitySelector {

	public function select(
		AgentCapabilityCatalog $catalog,
		AgentCapabilitySelectionRequest $request
	): AgentCapabilitySelection {
		$config = $request->getConfig();
		$eligible = $this->eligibleCapabilities($catalog, $config);
		$required = $this->requiredNames($eligible, $request);

		if (
			!$config->isEnabled()
			|| $config->getStrategy() === AgentCapabilitySelectionConfig::STRATEGY_ALL
			|| (
				$config->getSelectAllThreshold() > 0
				&& count($eligible) <= min($config->getSelectAllThreshold(), $config->getMaxTools())
			)
		) {
			return $this->selectAll($catalog, $eligible, $request, $config->isEnabled() ? 'small-pool-or-all' : 'disabled');
		}

		if (count($required) > $config->getMaxTools()) {
			throw new \RuntimeException(
				'Capability selection requires ' . count($required) . ' mandatory tools but maxTools is ' . $config->getMaxTools() . '.'
			);
		}

		$ranked = $this->rankCapabilities(
			$eligible,
			$request->getContextText(),
			$config->isSticky() ? $request->getPreviousSelectedToolNames() : [],
			$request->getRecentToolNames(),
			$required
		);

		$selected = [];
		$scores = [];
		$reasons = [];

		foreach ($ranked as $entry) {
			if (count($selected) >= $config->getMaxTools()) {
				break;
			}
			$capability = $entry['capability'];
			$selected[] = $capability;
			$scores[$capability->getName()] = round((float)$entry['score'], 3);
			$reasons[$capability->getName()] = $entry['reasons'];
		}

		return new AgentCapabilitySelection(
			iteration: $request->getIteration(),
			strategy: AgentCapabilitySelectionConfig::STRATEGY_HYBRID,
			catalogSize: count($catalog),
			eligibleSize: count($eligible),
			capabilities: $selected,
			scores: $scores,
			reasons: $reasons
		);
	}

	/**
	 * Searches an already eligible capability set using the same lexical relevance
	 * ranking as hybrid selection. Unrelated results are not padded with defaults.
	 * Does not modify the catalog or the active working set.
	 *
	 * @param array<int,AgentCapability> $eligible
	 * @return array<int,AgentCapability>
	 */
	public function search(array $eligible, string $query, int $limit, int $offset = 0): array {
		$matches = array_values(array_filter(
			$this->rankCapabilities($eligible, $query, [], [], []),
			static fn(array $entry): bool => $entry['relevance'] > 0
		));
		return array_map(static fn(array $entry): AgentCapability => $entry['capability'], array_slice($matches, $offset, $limit));
	}

	/**
	 * @param array<int,AgentCapability> $eligible
	 */
	private function rankCapabilities(array $eligible, string $query, array $previousNames, array $recentNames, array $required): array {
		$contextText = $this->normalizeText($query);
		$contextTokens = $this->tokenize($contextText);
		$previous = array_fill_keys($previousNames, true);
		$recent = array_fill_keys($recentNames, true);
		$requiredMap = array_fill_keys($required, true);
		$ranked = [];

		foreach ($eligible as $capability) {
			$rank = $this->rank(
				$capability,
				$contextText,
				$contextTokens,
				isset($previous[$capability->getName()]),
				isset($recent[$capability->getName()]),
				isset($requiredMap[$capability->getName()])
			);
			$ranked[] = [
				'capability' => $capability,
				'required' => $rank['required'],
				'relevance' => $rank['relevance'],
				'stability' => $rank['stability'],
				'score' => $rank['score'],
				'reasons' => $rank['reasons']
			];
		}

		usort($ranked, static function(array $left, array $right): int {
			$required = $right['required'] <=> $left['required'];
			if ($required !== 0) {
				return $required;
			}
			$relevance = $right['relevance'] <=> $left['relevance'];
			if ($relevance !== 0) {
				return $relevance;
			}
			$stability = $right['stability'] <=> $left['stability'];
			if ($stability !== 0) {
				return $stability;
			}
			$priority = $right['capability']->getPriority() <=> $left['capability']->getPriority();
			if ($priority !== 0) {
				return $priority;
			}
			return strcmp($left['capability']->getName(), $right['capability']->getName());
		});

		return $ranked;
	}

	/**
	 * @return array<int,AgentCapability>
	 */
	private function eligibleCapabilities(
		AgentCapabilityCatalog $catalog,
		AgentCapabilitySelectionConfig $config
	): array {
		$includeTools = array_fill_keys($config->getIncludeTools(), true);
		$excludeTools = array_fill_keys($config->getExcludeTools(), true);
		$includeTags = array_fill_keys(array_map('strtolower', $config->getIncludeTags()), true);
		$excludeTags = array_fill_keys(array_map('strtolower', $config->getExcludeTags()), true);
		$includeCategories = array_fill_keys(array_map('strtolower', $config->getIncludeCategories()), true);
		$excludeCategories = array_fill_keys(array_map('strtolower', $config->getExcludeCategories()), true);
		$result = [];

		foreach ($catalog->all() as $capability) {
			$name = $capability->getName();
			$category = strtolower($capability->getCategory());
			$tags = array_fill_keys(array_map('strtolower', $capability->getTags()), true);

			if ($includeTools !== [] && !isset($includeTools[$name])) {
				continue;
			}
			if (isset($excludeTools[$name])) {
				continue;
			}
			if ($includeCategories !== [] && !isset($includeCategories[$category])) {
				continue;
			}
			if (isset($excludeCategories[$category])) {
				continue;
			}
			if ($includeTags !== [] && !$this->mapsIntersect($tags, $includeTags)) {
				continue;
			}
			if ($excludeTags !== [] && $this->mapsIntersect($tags, $excludeTags)) {
				continue;
			}
			$result[] = $capability;
		}

		return $result;
	}

	/**
	 * @param array<int,AgentCapability> $eligible
	 * @return array<int,string>
	 */
	private function requiredNames(array $eligible, AgentCapabilitySelectionRequest $request): array {
		$eligibleMap = [];
		foreach ($eligible as $capability) {
			$eligibleMap[$capability->getName()] = $capability;
		}

		$required = [];
		foreach ($request->getConfig()->getAlwaysAvailable() as $name) {
			$required[$name] = true;
		}
		foreach ($request->getRequiredToolNames() as $name) {
			$required[$name] = true;
		}
		foreach ($eligible as $capability) {
			if ($capability->isAlwaysAvailable()) {
				$required[$capability->getName()] = true;
			}
		}

		$missing = array_values(array_diff(array_keys($required), array_keys($eligibleMap)));
		if ($missing !== []) {
			sort($missing);
			throw new \RuntimeException('Mandatory capabilities are unavailable after agent filters: ' . implode(', ', $missing));
		}

		return array_keys($required);
	}

	/**
	 * @param array<int,AgentCapability> $eligible
	 */
	private function selectAll(
		AgentCapabilityCatalog $catalog,
		array $eligible,
		AgentCapabilitySelectionRequest $request,
		string $reason
	): AgentCapabilitySelection {
		$scores = [];
		$reasons = [];
		foreach ($eligible as $capability) {
			$scores[$capability->getName()] = (float)$capability->getPriority();
			$reasons[$capability->getName()] = [$reason];
		}
		return new AgentCapabilitySelection(
			$request->getIteration(),
			AgentCapabilitySelectionConfig::STRATEGY_ALL,
			count($catalog),
			count($eligible),
			$eligible,
			$scores,
			$reasons
		);
	}

	/**
	 * @return array{required:int,relevance:float,stability:int,score:float,reasons:array<int,string>}
	 */
	private function rank(
		AgentCapability $capability,
		string $contextText,
		array $contextTokens,
		bool $previous,
		bool $recent,
		bool $required
	): array {
		$relevance = 0.0;
		$stability = 0;
		$reasons = ['priority'];
		$name = strtolower($capability->getName());
		$title = strtolower($capability->getTitle());
		$category = strtolower($capability->getCategory());

		if ($required) {
			$reasons[] = 'mandatory';
		}
		if ($recent) {
			$stability += 2;
			$reasons[] = 'recent-tool';
		}
		if ($previous) {
			$stability++;
			$reasons[] = 'sticky';
		}
		if ($name !== '' && str_contains($contextText, $name)) {
			$relevance += 90;
			$reasons[] = 'name-match';
		}
		if ($title !== '' && str_contains($contextText, $title)) {
			$relevance += 45;
			$reasons[] = 'title-match';
		}
		if ($category !== '' && isset($contextTokens[$category])) {
			$relevance += 30;
			$reasons[] = 'category-match';
		}

		foreach ($capability->getTags() as $tag) {
			$tag = strtolower($tag);
			if ($tag !== '' && (isset($contextTokens[$tag]) || str_contains($contextText, $tag))) {
				$relevance += 24;
				$reasons[] = 'tag:' . $tag;
			}
		}

		$searchable = implode(' ', [
			$capability->getName(),
			$capability->getTitle(),
			$capability->getDescription(),
			$capability->getCategory(),
			implode(' ', $capability->getTags()),
			implode(' ', array_keys((array)($capability->getDefinition()['function']['parameters']['properties'] ?? [])))
		]);
		$overlap = 0;
		foreach ($this->tokenize($this->normalizeText($searchable)) as $token => $_) {
			if (isset($contextTokens[$token])) {
				$overlap++;
			}
		}
		if ($overlap > 0) {
			$relevance += min(36, $overlap * 4);
			$reasons[] = 'token-overlap:' . $overlap;
		}

		return [
			'required' => $required ? 1 : 0,
			'relevance' => $relevance,
			'stability' => $stability,
			'score' => ($required ? 1000.0 : 0.0) + $relevance,
			'reasons' => array_values(array_unique($reasons))
		];
	}

	/**
	 * @return array<string,bool>
	 */
	private function tokenize(string $text): array {
		$parts = preg_split('/[^\p{L}\p{N}_]+/u', $text) ?: [];
		$result = [];
		foreach ($parts as $part) {
			if (strlen($part) >= 2) {
				$result[$part] = true;
			}
		}
		return $result;
	}

	private function normalizeText(string $text): string {
		$text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
		$text = str_replace(['-', '.', '/', '\\'], ' ', $text);
		return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
	}

	/**
	 * @param array<string,bool> $left @param array<string,bool> $right
	 */
	private function mapsIntersect(array $left, array $right): bool {
		foreach ($left as $key => $_) {
			if (isset($right[$key])) {
				return true;
			}
		}
		return false;
	}
}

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

namespace Base3\MissionBay\Orchestrator\Service;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Dto\AgentCapability;
use Base3\AssistantFoundation\Dto\AgentCapabilityCatalog;
use Base3\AssistantFoundation\Dto\AgentCapabilitySelection;
use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionConfig;
use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionRequest;
use Base3\MissionBay\Api\IAgentCapabilitySourceMetadata;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Capability\HybridAgentCapabilitySelector;
use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys as Keys;

/**
 * Builds the compact source universe used by the agent-selected native
 * orchestrator and resolves one exact active source set to callable functions.
 *
 * Hard capability filters remain authoritative. Function search delegates to
 * the existing hybrid ranker; the main agent chooses the actual working set.
 */
final class AgentCapabilitySourceCatalogService {

	private HybridAgentCapabilitySelector $eligibilitySelector;

	public function __construct(?HybridAgentCapabilitySelector $eligibilitySelector = null) {
		$this->eligibilitySelector = $eligibilitySelector ?? new HybridAgentCapabilitySelector();
	}

	/**
	 * @param array<int,mixed> $tools
	 * @param array<int,string> $requiredToolNames
	 * @return array<string,array{
	 *     source_id:string,
	 *     label:string,
	 *     description:string,
	 *     capabilities:array<int,AgentCapability>
	 * }>
	 */
	public function buildSources(
		AgentCapabilityCatalog $catalog,
		array $tools,
		AgentCapabilitySelectionConfig $config,
		array $requiredToolNames = []
	): array {
		$eligible = $this->eligibleCapabilities($catalog, $config, $requiredToolNames);
		$eligibleByName = [];
		foreach ($eligible as $capability) {
			$eligibleByName[$capability->getName()] = $capability;
		}

		$sources = [];
		$mappedNames = [];

		foreach ($tools as $tool) {
			if (!$tool instanceof IAgentTool) {
				continue;
			}

			$capabilities = [];
			foreach ($tool->getToolDefinitions() as $definition) {
				if (!is_array($definition)) {
					continue;
				}
				$name = trim((string)($definition['function']['name'] ?? ''));
				if ($name === '' || !isset($eligibleByName[$name])) {
					continue;
				}
				$capabilities[$name] = $eligibleByName[$name];
				$mappedNames[$name] = true;
			}

			if ($capabilities === []) {
				continue;
			}

			$metadata = $this->sourceMetadata($tool, array_values($capabilities));
			$sourceId = $metadata['source_id'];
			if (!isset($sources[$sourceId])) {
				$sources[$sourceId] = [
					'source_id' => $sourceId,
					'label' => $metadata['label'],
					'description' => $metadata['description'],
					'capabilities' => []
				];
			}

			foreach ($capabilities as $name => $capability) {
				$sources[$sourceId]['capabilities'][$name] = $capability;
			}
		}

		// Direct compatibility tools should normally have been mapped above.
		// Preserve every remaining eligible capability instead of hiding it from
		// the main agent merely because its source has no configured metadata.
		foreach ($eligible as $capability) {
			if (isset($mappedNames[$capability->getName()])) {
				continue;
			}
			$sourceId = $this->fallbackCapabilitySourceId($capability);
			if (!isset($sources[$sourceId])) {
				$sources[$sourceId] = [
					'source_id' => $sourceId,
					'label' => $sourceId,
					'description' => trim($capability->getDescription()),
					'capabilities' => []
				];
			}
			$sources[$sourceId]['capabilities'][$capability->getName()] = $capability;
		}

		ksort($sources);
		foreach ($sources as &$source) {
			$source['capabilities'] = array_values($source['capabilities']);
		}
		unset($source);

		return $sources;
	}

	/**
	 * @param array<string,array{source_id:string,label:string,description:string,capabilities:array<int,AgentCapability>}> $sources
	 * @param array<int,string> $sourceIds
	 * @param array<int,string> $requiredToolNames
	 */
	public function selectSources(
		AgentCapabilityCatalog $catalog,
		array $sources,
		array $sourceIds,
		AgentCapabilitySelectionConfig $config,
		array $requiredToolNames,
		int $iteration
	): AgentCapabilitySelection {
		$sourceIds = $this->normalizeSourceIds($sourceIds);
		if (count($sourceIds) > $config->getMaxSources()) {
			throw new \RuntimeException(
				'Capability source selection requested ' . count($sourceIds)
				. ' sources but maxSources is ' . $config->getMaxSources() . '.'
			);
		}

		$selected = [];
		$selectedSourceByTool = [];
		foreach ($sourceIds as $sourceId) {
			if (!isset($sources[$sourceId])) {
				throw new \RuntimeException('Unknown capability source id: ' . $sourceId);
			}
			foreach ($sources[$sourceId]['capabilities'] as $capability) {
				$selected[$capability->getName()] = $capability;
				$selectedSourceByTool[$capability->getName()] = $sourceId;
			}
		}

		return $this->createSelection($catalog, $this->eligibleByName($sources), $selected, $selectedSourceByTool, $config, $requiredToolNames, $iteration, 'agent-source-selection');
	}

	/**
	 * @return array<string,AgentCapability>
	 */
	public function eligibleByName(array $sources): array {
		$eligible = [];
		foreach ($sources as $source) {
			foreach ($source['capabilities'] as $capability) {
				$eligible[$capability->getName()] = $capability;
			}
		}
		return $eligible;
	}

	/**
	 * Selects exact individual eligible functions, including mandatory tools.
	 * Unlike source selection, one large source need not be exposed in full.
	 * The existing active function and source limits still apply.
	 */
	public function selectFunctions(AgentCapabilityCatalog $catalog, array $sources, array $names, AgentCapabilitySelectionConfig $config, array $requiredToolNames, int $iteration): AgentCapabilitySelection {
		$eligible = $this->eligibleByName($sources);
		$selected = [];
		$mandatory = array_fill_keys($this->mandatoryToolNames(array_values($eligible), $config, $requiredToolNames), true);
		$sourceByName = [];
		foreach ($sources as $id => $source) {
			foreach ($source['capabilities'] as $capability) {
				$sourceByName[$capability->getName()] = $id;
			}
		}
		$sourceIds = [];
		foreach ($names as $name) {
			if (!is_string($name) || !isset($eligible[$name])) {
				throw new \RuntimeException('Requested function is not eligible for the current agent.');
			}
			$selected[$name] = $eligible[$name];
			if (!isset($mandatory[$name])) { $sourceIds[$sourceByName[$name]] = true; }
		}
		if (count($sourceIds) > $config->getMaxSources()) {
			throw new \RuntimeException('Function selection exceeds the configured active source limit.');
		}
		return $this->createSelection($catalog, $eligible, $selected, $sourceByName, $config, $requiredToolNames, $iteration, 'agent-function-selection');
	}

	/**
	 * Searches only the existing filtered source universe; no schema or callable
	 * implementation is copied into the result. Results are intentionally compact.
	 */
	public function searchFunctions(array $sources, string $query, int $limit, int $offset): array {
		$sourceByName = [];
		foreach ($sources as $id => $source) {
			foreach ($source['capabilities'] as $capability) {
				$sourceByName[$capability->getName()] = $id;
			}
		}
		$eligible = array_values($this->eligibleByName($sources));
		$result = [];
		foreach ($this->eligibilitySelector->search($eligible, $query, $limit, $offset) as $capability) {
			$result[] = [
				'name' => $capability->getName(),
				'title' => $this->limitText($capability->getTitle(), 160),
				'description' => $this->limitText($capability->getDescription(), 400),
				'category' => $this->limitText($capability->getCategory(), 100),
				'source_id' => (string)$sourceByName[$capability->getName()]
			];
		}
		return $result;
	}

	/**
	 * Builds the normal selection patch and emits the existing selection event.
	 */
	public function selectionPatch(IAgentContext $context, AgentCapabilitySelection $selection, array $sources, array $historicalMutationNames, string $selectionOwner = 'main-agent'): array {
		$definitions = $selection->getToolDefinitions();
		$names = $selection->getToolNames();
		$selections = (array)$context->getVar(Keys::CAPABILITY_SELECTIONS);
		$selections[] = $selection;
		$callback = $context->getVar(Keys::EVENT_CALLBACK);
		if (is_callable($callback)) {
			try {
				$callback('capability.selection', array_merge($selection->toArray(), [
					'selection_owner' => $selectionOwner,
					'source_ids' => $this->sourceIdsForToolNames($sources, $names)
				]));
			} catch (\Throwable) {}
		}
		return [
			Keys::TOOL_DEFINITIONS => $definitions,
			Keys::SELECTED_TOOL_NAMES => $names,
			Keys::CAPABILITY_SELECTION_APPLIED => true,
			Keys::CAPABILITY_SELECTIONS => $selections,
			Keys::MUTATION_TOOL_NAMES => array_values(array_unique(array_merge($historicalMutationNames, (new AgentToolDefinitionSemantics())->getMutationToolNames($definitions))))
		];
	}

	private function createSelection(AgentCapabilityCatalog $catalog, array $eligible, array $selected, array $selectedSourceByTool, AgentCapabilitySelectionConfig $config, array $requiredToolNames, int $iteration, string $reason): AgentCapabilitySelection {
		$mandatory = $this->mandatoryToolNames(array_values($eligible), $config, $requiredToolNames);
		foreach ($mandatory as $name) {
			$selected[$name] = $eligible[$name];
		}

		if (count($selected) > $config->getMaxTools()) {
			throw new \RuntimeException(
				'Capability source selection exposes ' . count($selected)
				. ' functions but maxTools is ' . $config->getMaxTools() . '.'
			);
		}

		$capabilities = array_values($selected);
		usort(
			$capabilities,
			static fn(AgentCapability $left, AgentCapability $right): int => strcmp($left->getName(), $right->getName())
		);
		$scores = [];
		$reasons = [];
		$mandatoryMap = array_fill_keys($mandatory, true);
		foreach ($capabilities as $capability) {
			$name = $capability->getName();
			$scores[$name] = isset($mandatoryMap[$name]) ? 1000.0 : 100.0;
			$reasons[$name] = isset($mandatoryMap[$name])
				? ['mandatory', $reason]
				: [$reason, 'source:' . ($selectedSourceByTool[$name] ?? 'configured')];
		}

		return new AgentCapabilitySelection(
			iteration: $iteration,
			strategy: AgentCapabilitySelectionConfig::STRATEGY_ALL,
			catalogSize: count($catalog),
			eligibleSize: count($eligible),
			capabilities: $capabilities,
			scores: $scores,
			reasons: $reasons
		);
	}

	/**
	 * @param array<string,array{source_id:string,label:string,description:string,capabilities:array<int,AgentCapability>}> $sources
	 * @param array<int,string> $toolNames
	 * @return array<int,string>
	 */
	public function sourceIdsForToolNames(array $sources, array $toolNames): array {
		$toolMap = [];
		foreach ($toolNames as $toolName) {
			$toolName = trim((string)$toolName);
			if ($toolName !== '') {
				$toolMap[$toolName] = true;
			}
		}

		$result = [];
		foreach ($sources as $sourceId => $source) {
			foreach ($source['capabilities'] as $capability) {
				if (isset($toolMap[$capability->getName()])) {
					$result[] = $sourceId;
					break;
				}
			}
		}

		return $result;
	}

	/**
	 * @param array<string,array{source_id:string,label:string,description:string,capabilities:array<int,AgentCapability>}> $sources
	 */
	public function renderCatalog(array $sources, int $maxCharacters): string {
		$maxCharacters = max(2000, $maxCharacters);
		foreach ([1200, 600, 240, 80, 0] as $descriptionLimit) {
			$rows = [];
			foreach ($sources as $source) {
				$row = [
					'source_id' => $source['source_id'],
					'label' => $source['label'],
					'function_count' => count($source['capabilities'])
				];
				$description = trim($source['description']);
				if ($descriptionLimit > 0 && $description !== '') {
					$row['description'] = $this->limitText($description, $descriptionLimit);
				}
				$rows[] = $row;
			}

			$json = $this->encode($rows);
			if (strlen($json) <= $maxCharacters) {
				return $json;
			}
		}

		return $this->encode([
			'source_ids' => array_values(array_keys($sources))
		]);
	}

	/**
	 * @param array<int,string> $sourceIds
	 * @return array<int,string>
	 */
	private function normalizeSourceIds(array $sourceIds): array {
		$result = [];
		foreach ($sourceIds as $sourceId) {
			$sourceId = is_scalar($sourceId) ? trim((string)$sourceId) : '';
			if ($sourceId !== '') {
				$result[$sourceId] = true;
			}
		}

		return array_keys($result);
	}

	/**
	 * @param array<int,string> $requiredToolNames
	 * @return array<int,AgentCapability>
	 */
	private function eligibleCapabilities(
		AgentCapabilityCatalog $catalog,
		AgentCapabilitySelectionConfig $config,
		array $requiredToolNames
	): array {
		$data = $config->toArray();
		$data['enabled'] = false;
		$data['strategy'] = AgentCapabilitySelectionConfig::STRATEGY_ALL;
		$eligibilityConfig = AgentCapabilitySelectionConfig::fromArray($data);
		$selection = $this->eligibilitySelector->select(
			$catalog,
			new AgentCapabilitySelectionRequest(
				iteration: 0,
				contextText: '',
				config: $eligibilityConfig,
				previousSelectedToolNames: [],
				recentToolNames: [],
				requiredToolNames: $requiredToolNames,
				model: null,
				messages: []
			)
		);

		return $selection->getCapabilities();
	}

	/**
	 * @param array<int,AgentCapability> $eligible
	 * @param array<int,string> $requiredToolNames
	 * @return array<int,string>
	 */
	private function mandatoryToolNames(
		array $eligible,
		AgentCapabilitySelectionConfig $config,
		array $requiredToolNames
	): array {
		$eligibleMap = [];
		foreach ($eligible as $capability) {
			$eligibleMap[$capability->getName()] = $capability;
		}

		$required = [];
		foreach ($config->getAlwaysAvailable() as $name) {
			$name = trim((string)$name);
			if ($name !== '') {
				$required[$name] = true;
			}
		}
		foreach ($requiredToolNames as $name) {
			$name = trim((string)$name);
			if ($name !== '') {
				$required[$name] = true;
			}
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
	 * @param array<int,AgentCapability> $capabilities
	 * @return array{source_id:string,label:string,description:string}
	 */
	private function sourceMetadata(IAgentTool $tool, array $capabilities): array {
		if ($tool instanceof IAgentCapabilitySourceMetadata) {
			$sourceId = trim($tool->getCapabilitySourceId());
			$label = trim($tool->getCapabilitySourceLabel());
			$description = trim($tool->getCapabilitySourceDescription());
		}
		else {
			$sourceId = $tool::getName();
			$label = $sourceId;
			$description = $this->capabilityDescription($capabilities);
		}

		if ($sourceId === '') {
			$sourceId = $tool::getName();
		}
		if ($label === '') {
			$label = $sourceId;
		}
		if ($description === '') {
			$description = $this->capabilityDescription($capabilities);
		}

		return [
			'source_id' => $sourceId,
			'label' => $label,
			'description' => $description
		];
	}

	/**
	 * @param array<int,AgentCapability> $capabilities
	 */
	private function capabilityDescription(array $capabilities): string {
		$descriptions = [];
		foreach ($capabilities as $capability) {
			$description = trim($capability->getDescription());
			if ($description !== '') {
				$descriptions[$description] = true;
			}
			if (count($descriptions) >= 3) {
				break;
			}
		}

		return implode(' ', array_keys($descriptions));
	}

	private function fallbackCapabilitySourceId(AgentCapability $capability): string {
		$sourceId = trim($capability->getSourceId());
		if ($sourceId !== '') {
			return $sourceId;
		}
		$sourceName = trim($capability->getSourceName());
		if ($sourceName !== '') {
			return $sourceName;
		}
		return 'tool:' . $capability->getName();
	}

	private function limitText(string $text, int $maxCharacters): string {
		if (strlen($text) <= $maxCharacters) {
			return $text;
		}
		if ($maxCharacters <= 3) {
			return substr($text, 0, $maxCharacters);
		}
		$prefix = substr($text, 0, $maxCharacters - 3);
		for ($i = 0; $i < 3 && preg_match('//u', $prefix) !== 1; $i++) { $prefix = substr($prefix, 0, -1); }
		return $prefix . '...';
	}

	private function encode(mixed $value): string {
		$json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if (!is_string($json)) {
			throw new \RuntimeException('Capability source catalog could not be encoded.');
		}
		return $json;
	}
}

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

namespace Base3\MissionBay\Orchestrator\Profile;

use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionConfig;
use Base3\MissionBay\Dto\Orchestrator\AgentModelDecisionConfig;

/**
 * Immutable, runtime-ready orchestration profile.
 *
 * Stage ordering is intentionally not configurable. Profiles only toggle
 * optional stages inside the canonical MissionBay pipeline. Zero tool loops
 * disable that pipeline entirely.
 */
final class AgentOrchestratorProfile {

	private AgentModelDecisionConfig $modelDecision;

	/**
	 * Maximum configurable model/tool-loop iterations per turn.
	 * Individual program, budget and provider limits remain independent.
	 */
	public const MAX_TOOL_LOOPS = 1000;

	public const MODE_SIMPLE = 'simple';
	public const MODE_STANDARD = 'standard';
	public const MODE_DELIBERATE = 'deliberate';
	public const MODE_GOVERNED = 'governed';

	/**
	 * @var array<int,string>
	 */
	private const MODES = [
		self::MODE_SIMPLE,
		self::MODE_STANDARD,
		self::MODE_DELIBERATE,
		self::MODE_GOVERNED
	];

	public function __construct(
		private readonly string $id,
		private readonly string $label,
		private readonly string $description,
		private readonly bool $enabled,
		private readonly string $mode,
		private readonly int $maxToolLoops,
		private readonly bool $capabilityDiscoveryEnabled,
		private readonly bool $capabilitySelectionEnabled,
		private readonly bool $aiCapabilitySelectionEnabled,
		private readonly bool $contextCompactionEnabled,
		private readonly bool $semanticVerificationEnabled,
		private readonly AgentCapabilitySelectionConfig $capabilitySelection,
		private readonly bool $deliberatePlanningEnabled = false,
		private readonly bool $builtin = false,
		?AgentModelDecisionConfig $modelDecision = null
	) {
		$this->modelDecision = $modelDecision ?? AgentModelDecisionConfig::aiGuarded();
		if (trim($this->id) === '') {
			throw new \InvalidArgumentException('Orchestrator profile id must not be empty.');
		}
		if (!in_array($this->mode, self::MODES, true)) {
			throw new \InvalidArgumentException('Unknown orchestrator profile mode: ' . $this->mode);
		}
		if ($this->maxToolLoops < 0 || $this->maxToolLoops > self::MAX_TOOL_LOOPS) {
			throw new \InvalidArgumentException('Max tool loops must be between 0 and ' . self::MAX_TOOL_LOOPS . '.');
		}
		if ($this->maxToolLoops === 0 && (in_array(true, $this->getOptionalStages(), true)
			|| $this->capabilitySelection->isEnabled() || $this->deliberatePlanningEnabled)) {
			throw new \InvalidArgumentException('A profile without tool loops cannot enable orchestration stages or planning.');
		}
		if ($this->modelDecision->isProgramEnabled() && ($this->maxToolLoops === 0
			|| $this->capabilitySelectionEnabled || $this->aiCapabilitySelectionEnabled || $this->deliberatePlanningEnabled)) {
			throw new \InvalidArgumentException('Tool programs require positive loops and agent-selected capabilities without a second selection or planning stage.');
		}
		if ($this->capabilitySelectionEnabled && $this->aiCapabilitySelectionEnabled) {
			throw new \InvalidArgumentException('Deterministic and AI capability selection stages are mutually exclusive.');
		}
		if ($this->capabilitySelection->selectsSources() && !$this->aiCapabilitySelectionEnabled) {
			throw new \InvalidArgumentException('Source-complete capability selection requires the AI capability selection stage.');
		}
		if (
			$this->modelDecision->usesNativeStreaming()
			&& $this->semanticVerificationEnabled
		) {
			throw new \InvalidArgumentException(
				'Native model decision cannot be combined with semantic verification because terminal output may already be visible.'
			);
		}
	}

	public function getId(): string { return $this->id; }
	public function getLabel(): string { return $this->label; }
	public function getDescription(): string { return $this->description; }
	public function isEnabled(): bool { return $this->enabled; }
	public function getMode(): string { return $this->mode; }
	public function getMaxToolLoops(): int { return $this->maxToolLoops; }
	public function isBuiltin(): bool { return $this->builtin; }
	public function getCapabilitySelection(): AgentCapabilitySelectionConfig { return $this->capabilitySelection; }
	public function getModelDecision(): AgentModelDecisionConfig { return $this->modelDecision; }
	public function isDeliberatePlanningEnabled(): bool { return $this->deliberatePlanningEnabled; }
	public function isCapabilitySelectionEnabled(): bool { return $this->capabilitySelectionEnabled; }
	public function isAiCapabilitySelectionEnabled(): bool { return $this->aiCapabilitySelectionEnabled; }

	/**
	 * Returns the canonical ordered stage ids. Required stages cannot be
	 * disabled for a positive loop limit. A zero limit has no stages.
	 *
	 * @return array<int,string>
	 */
	public function getStageIds(): array {
		if ($this->maxToolLoops === 0) {
			return [];
		}
		$stageIds = [];

		if ($this->capabilityDiscoveryEnabled) {
			$stageIds[] = 'capability-discovery';
		}
		if ($this->capabilitySelectionEnabled) {
			$stageIds[] = 'capability-selection';
		}
		if ($this->aiCapabilitySelectionEnabled) {
			$stageIds[] = 'ai-capability-selection';
		}

		$stageIds[] = 'model-decision';
		$stageIds[] = 'action-policy';
		$stageIds[] = 'tool-execution';

		if ($this->contextCompactionEnabled) {
			$stageIds[] = 'context-compaction';
		}

		$stageIds[] = 'tool-observation';

		if ($this->semanticVerificationEnabled) {
			$stageIds[] = 'semantic-verification';
		}

		return $stageIds;
	}

	/**
	 * @return array<string,bool>
	 */
	public function getOptionalStages(): array {
		return [
			'capability-discovery' => $this->capabilityDiscoveryEnabled,
			'capability-selection' => $this->capabilitySelectionEnabled,
			'ai-capability-selection' => $this->aiCapabilitySelectionEnabled,
			'context-compaction' => $this->contextCompactionEnabled,
			'semantic-verification' => $this->semanticVerificationEnabled
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return [
			'id' => $this->id,
			'label' => $this->label,
			'description' => $this->description,
			'enabled' => $this->enabled,
			'mode' => $this->mode,
			'max_tool_loops' => $this->maxToolLoops,
			'optional_stages' => $this->getOptionalStages(),
			'stage_ids' => $this->getStageIds(),
			'capability_selection' => $this->capabilitySelection->toArray(),
			'model_decision' => $this->modelDecision->toArray(),
			'deliberate_planning' => $this->deliberatePlanningEnabled,
			'builtin' => $this->builtin
		];
	}
}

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

namespace Base3\MissionBay\Test\Orchestrator;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Api\IAgentStage;
use Base3\AssistantFoundation\Dto\AgentStageMount;
use Base3\AssistantFoundation\Dto\AgentStageResult;
use Base3\AssistantFoundation\Dto\AgentStageSlot;
use Base3\CoreFoundation\Api\IComponent;
use Base3\CoreFoundation\Api\IComponentResolver;
use Base3\MissionBay\Orchestrator\AgentStagePipelineResolver;
use PHPUnit\Framework\TestCase;

final class AgentStagePipelineResolverTest extends TestCase {

	private const DEFAULT_STAGE_IDS = [
		'capability-discovery',
		'capability-selection',
		'model-decision',
		'action-policy',
		'tool-execution',
		'context-compaction',
		'tool-observation',
		'semantic-verification'
	];

	public function testEmptyConfigurationResolvesDefaultPipelineInOrder(): void {
		$components = new RecordingAgentStageComponentResolver([
			'capability-discovery' => new RecordingResolvedAgentStage('capability-discovery'),
			'capability-selection' => new RecordingResolvedAgentStage('capability-selection'),
			'model-decision' => new RecordingResolvedAgentStage('model-decision'),
			'action-policy' => new RecordingResolvedAgentStage('action-policy'),
			'tool-execution' => new RecordingResolvedAgentStage('tool-execution'),
			'context-compaction' => new RecordingResolvedAgentStage('context-compaction'),
			'tool-observation' => new RecordingResolvedAgentStage('tool-observation'),
			'semantic-verification' => new RecordingResolvedAgentStage('semantic-verification')
		]);
		$resolver = new AgentStagePipelineResolver($components, self::DEFAULT_STAGE_IDS);

		$stages = $resolver->resolve();

		$this->assertSame(self::DEFAULT_STAGE_IDS, array_map(fn(IAgentStage $stage) => $stage->id(), $stages));
		$this->assertSame(self::DEFAULT_STAGE_IDS, $components->getRequestedIds());
	}

	public function testConfiguredPipelineAcceptsCanonicalOptionalSubset(): void {
		$components = new RecordingAgentStageComponentResolver([
			'capability-selection' => new RecordingResolvedAgentStage('capability-selection'),
			'model-decision' => new RecordingResolvedAgentStage('model-decision'),
			'action-policy' => new RecordingResolvedAgentStage('action-policy'),
			'tool-execution' => new RecordingResolvedAgentStage('tool-execution'),
			'tool-observation' => new RecordingResolvedAgentStage('tool-observation')
		]);
		$resolver = new AgentStagePipelineResolver($components, self::DEFAULT_STAGE_IDS);

		$stages = $resolver->resolve([
			'capability-selection',
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation'
		]);

		$this->assertSame([
			'capability-selection',
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation'
		], array_map(fn(IAgentStage $stage) => $stage->id(), $stages));
	}

	public function testConfiguredPipelineAcceptsAiCapabilitySelectionAsAlternative(): void {
		$components = new RecordingAgentStageComponentResolver([
			'capability-discovery' => new RecordingResolvedAgentStage('capability-discovery'),
			'ai-capability-selection' => new RecordingResolvedAgentStage('ai-capability-selection'),
			'model-decision' => new RecordingResolvedAgentStage('model-decision'),
			'action-policy' => new RecordingResolvedAgentStage('action-policy'),
			'tool-execution' => new RecordingResolvedAgentStage('tool-execution'),
			'tool-observation' => new RecordingResolvedAgentStage('tool-observation')
		]);
		$resolver = new AgentStagePipelineResolver($components, self::DEFAULT_STAGE_IDS);

		$stages = $resolver->resolve([
			'capability-discovery',
			'ai-capability-selection',
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation'
		]);

		$this->assertSame([
			'capability-discovery',
			'ai-capability-selection',
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation'
		], array_map(fn(IAgentStage $stage) => $stage->id(), $stages));
	}

	public function testDeterministicAndAiCapabilitySelectionCannotBeCombined(): void {
		$resolver = new AgentStagePipelineResolver(
			new RecordingAgentStageComponentResolver([]),
			self::DEFAULT_STAGE_IDS
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Capability selection stages are mutually exclusive');

		$resolver->resolve([
			'capability-selection',
			'ai-capability-selection',
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation'
		]);
	}

	public function testFreeReorderingIsRejected(): void {
		$resolver = new AgentStagePipelineResolver(
			new RecordingAgentStageComponentResolver([]),
			self::DEFAULT_STAGE_IDS
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Invalid agent stage order near: action-policy');

		$resolver->resolve([
			'model-decision',
			'tool-execution',
			'action-policy',
			'tool-observation'
		]);
	}

	public function testExplicitPipelineCanSelectSemanticVerification(): void {
		$components = new RecordingAgentStageComponentResolver([
			'model-decision' => new RecordingResolvedAgentStage('model-decision'),
			'action-policy' => new RecordingResolvedAgentStage('action-policy'),
			'tool-execution' => new RecordingResolvedAgentStage('tool-execution'),
			'tool-observation' => new RecordingResolvedAgentStage('tool-observation'),
			'semantic-verification' => new RecordingResolvedAgentStage('semantic-verification')
		]);
		$resolver = new AgentStagePipelineResolver($components, self::DEFAULT_STAGE_IDS);

		$stages = $resolver->resolve([
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation',
			'semantic-verification'
		]);

		$this->assertSame([
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation',
			'semantic-verification'
		], array_map(fn(IAgentStage $stage) => $stage->id(), $stages));
	}


	public function testRunLocalModuleStagesAreMountedIntoSemanticSlots(): void {
		$components = new RecordingAgentStageComponentResolver([
			'capability-discovery' => new RecordingResolvedAgentStage('capability-discovery'),
			'capability-selection' => new RecordingResolvedAgentStage('capability-selection'),
			'model-decision' => new RecordingResolvedAgentStage('model-decision'),
			'action-policy' => new RecordingResolvedAgentStage('action-policy'),
			'tool-execution' => new RecordingResolvedAgentStage('tool-execution'),
			'context-compaction' => new RecordingResolvedAgentStage('context-compaction'),
			'tool-observation' => new RecordingResolvedAgentStage('tool-observation'),
			'semantic-verification' => new RecordingResolvedAgentStage('semantic-verification')
		]);
		$resolver = new AgentStagePipelineResolver($components, self::DEFAULT_STAGE_IDS);

		$stages = $resolver->resolve([], [
			new AgentStageMount(AgentStageSlot::BEFORE_TOOL_CALL, new RecordingResolvedAgentStage('module-before-tool'), 20),
			new AgentStageMount(AgentStageSlot::BEFORE_TOOL_CALL, new RecordingResolvedAgentStage('module-before-tool-first'), 10),
			new AgentStageMount(AgentStageSlot::AFTER_TOOL_CALL, new RecordingResolvedAgentStage('module-after-tool')),
			new AgentStageMount(AgentStageSlot::BEFORE_FINAL_ANSWER, new RecordingResolvedAgentStage('module-before-final'))
		]);

		$this->assertSame([
			'capability-discovery',
			'capability-selection',
			'model-decision',
			'action-policy',
			'module-before-tool-first',
			'module-before-tool',
			'tool-execution',
			'module-after-tool',
			'context-compaction',
			'tool-observation',
			'module-before-final',
			'semantic-verification'
		], array_map(fn(IAgentStage $stage) => $stage->id(), $stages));
	}

	public function testMountWithoutSelectedPipelineAnchorIsRejected(): void {
		$resolver = new AgentStagePipelineResolver(
			new RecordingAgentStageComponentResolver([
				'model-decision' => new RecordingResolvedAgentStage('model-decision'),
				'action-policy' => new RecordingResolvedAgentStage('action-policy'),
				'tool-execution' => new RecordingResolvedAgentStage('tool-execution'),
				'tool-observation' => new RecordingResolvedAgentStage('tool-observation')
			]),
			self::DEFAULT_STAGE_IDS
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('no anchor for slot: before_final_answer');

		$resolver->resolve(['model-decision', 'action-policy', 'tool-execution', 'tool-observation'], [
			new AgentStageMount(AgentStageSlot::BEFORE_FINAL_ANSWER, new RecordingResolvedAgentStage('module-before-final'))
		]);
	}

	public function testMissingConfiguredStageIsRejected(): void {
		$resolver = new AgentStagePipelineResolver(
			new RecordingAgentStageComponentResolver([]),
			self::DEFAULT_STAGE_IDS
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Configured agent stage could not be resolved: model-decision');

		$resolver->resolve(['model-decision', 'action-policy', 'tool-execution', 'tool-observation']);
	}

	public function testDuplicateConfiguredStageIdsAreRejected(): void {
		$resolver = new AgentStagePipelineResolver(
			new RecordingAgentStageComponentResolver([
				'model-decision' => new RecordingResolvedAgentStage('model-decision')
			]),
			self::DEFAULT_STAGE_IDS
		);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Duplicate agent stage id: model-decision');

		$resolver->resolve(['model-decision', 'model-decision']);
	}
}

require_once __DIR__ . '/RecordingAgentStageComponentResolver.php';
require_once __DIR__ . '/RecordingResolvedAgentStage.php';

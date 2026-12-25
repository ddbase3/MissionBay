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

use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionConfig;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Dto\Orchestrator\AgentModelDecisionConfig;
use Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/NativeProfileRepositoryTestSupport.php';

final class AgentOrchestratorProfileRepositoryTest extends TestCase {

	use NativeProfileRepositoryTestSupport;

	public function testAutoSelectionDoesNotCreateProfilesOrChangeExplicitChoices(): void {
		$store = $this->settingsStore();
		$repository = $this->nativeRepository($store);
		$before = $repository->getProfiles();
		$this->assertSame('auto', AgentOrchestratorProfileRepository::DEFAULT_PROFILE_ID);
		$this->assertSame('direct-call', $repository->resolveAutoSelection([], false)->getId());
		$this->assertSame('program-tool-loop', $repository->resolveAutoSelection([], true)->getId());
		$this->assertSame('native-tool-loop', $repository->getProfile('')->getId());
		$this->assertSame(array_keys($before), array_keys($repository->getProfiles()));
		$this->assertSame([], $store->getGroup(AgentOrchestratorProfileRepository::SETTINGS_GROUP));
		$this->assertFalse($repository->exists('auto'));
		$this->expectException(\InvalidArgumentException::class);
		$repository->save('auto', []);
	}

	public function testAutoSelectionUsesPriorityAndStableIdAndStopsAtFirstMatch(): void {
		$disabled = new AutoSelectableProfileTestDefinition('disabled', 1000, true, false);
		$zero = new AutoSelectableProfileTestDefinition('zero', 900, true, true, 0);
		$rejected = new AutoSelectableProfileTestDefinition('rejected', 500, false);
		$first = new AutoSelectableProfileTestDefinition('a-first', 200);
		$last = new AutoSelectableProfileTestDefinition('z-last', 200);
		$repository = $this->nativeRepository(null, array_merge($this->nativeDefinitions(), [$last, $zero, $disabled, $rejected, $first]));
		$this->assertSame('a-first', $repository->getProfile('a-first')->getId());
		$this->assertSame(0, $first->checks);
		$this->assertSame('a-first', $repository->resolveAutoSelection([], true)->getId());
		$this->assertSame([0, 0, 1, 1, 0], [$disabled->checks, $zero->checks, $rejected->checks, $first->checks, $last->checks]);
	}

	public function testNoSuitableAutoDefinitionFailsWithoutChoosingAnExplicitOnlyProfile(): void {
		$definitions = array_filter($this->nativeDefinitions(), static fn($definition): bool => !$definition instanceof \Base3\AssistantFoundation\Api\IAutoSelectableAgentOrchestratorProfile);
		$this->expectException(\RuntimeException::class);
		$this->nativeRepository(null, $definitions)->resolveAutoSelection([], true);
	}

	public function testNativeProfilesMatchThePreviousRuntimeDefinitions(): void {
		$profiles = $this->nativeRepository()->getProfiles();
		$actual = array_map(static fn($profile): array => $profile->toArray(), $profiles);
		ksort($actual);
		$expected = json_decode(file_get_contents(__DIR__ . '/fixtures/builtin-profiles-before-refactor.json'), true, 512, JSON_THROW_ON_ERROR);
		$this->assertCount(5, $profiles);
		unset($actual['direct-call'], $actual['program-tool-loop']);
		$this->assertSame($expected, $actual);
	}

	public function testProgramProfileUsesExistingAgentSelectedPipelineAndRoundTrips(): void {
		$repository = $this->nativeRepository($this->settingsStore());
		$program = $repository->getProfile('program-tool-loop');
		$native = $repository->getProfile('agent-selected-native');
		$this->assertTrue($program->getModelDecision()->isProgramEnabled());
		$this->assertFalse($native->getModelDecision()->isProgramEnabled());
		$this->assertSame($native->getStageIds(), $program->getStageIds());
		$copy = $repository->save('custom-program', $program->toArray());
		$repository->reload();
		$this->assertSame($copy->toArray(), $repository->getProfile('custom-program')->toArray());
	}

	public function testExtendedProgramLimitPersistsAndReloadsWithoutChangingBuiltins(): void {
		$repository = $this->nativeRepository($this->settingsStore());
		$program = $repository->getProfile('program-tool-loop');
		$this->assertSame(32, $program->getMaxToolLoops());
		foreach ([100 => 100, 101 => 101, 1000 => 1000, 1001 => 1000] as $input => $expected) {
			$copy = $repository->save('custom-extended', array_replace($program->toArray(), ['max_tool_loops' => $input]));
			$this->assertSame($expected, $copy->getMaxToolLoops());
			$repository->reload();
			$this->assertSame($copy->toArray(), $repository->getProfile('custom-extended')->toArray());
			$this->assertSame($program->getStageIds(), $copy->getStageIds());
			$this->assertSame($program->getModelDecision()->isProgramEnabled(), $copy->getModelDecision()->isProgramEnabled());
		}
		$this->assertSame($program->toArray(), $repository->getProfile('program-tool-loop')->toArray());
		$builder = $this->createStub(\Base3\MissionBay\Api\IAgentComponentFlowBuilder::class);
		$builder->method('build')->willReturnCallback(static function(array $flow): array {
			$flow['nodes'][0]['docks']['chatmodel'] = ['resolved-model'];
			return $flow;
		});
		$builder->method('getWarnings')->willReturn([]);
		$compiler = new \Base3\MissionBay\Service\AgentFlowCompiler($builder, $repository);
		$flow = $compiler->compile(['chatmodel' => 'model', 'orchestrator_profile' => 'custom-extended'])->getFlow();
		$this->assertSame(1000, $flow['nodes'][0]['inputs']['maxtoolloops']);
		$this->assertSame('custom-extended', $flow['nodes'][0]['inputs']['orchestratorprofile']);
	}

	public function testDirectCallHasNoOrchestrationStages(): void {
		$repository = $this->nativeRepository();
		$profile = $repository->getProfile('direct-call');
		$this->assertTrue($profile->isBuiltin());
		$this->assertSame(0, $profile->getMaxToolLoops());
		$this->assertSame([], $profile->getStageIds());
		$this->assertFalse($profile->getCapabilitySelection()->isEnabled());
		$this->assertNotContains(true, $profile->getOptionalStages());
	}

	public function testStoredZeroLoopLimitDisablesStagesAndSurvivesReload(): void {
		$repository = $this->nativeRepository($this->settingsStore());
		$profile = $repository->save('custom-direct', [
			'mode' => 'deliberate',
			'max_tool_loops' => 0,
			'optional_stages' => ['capability-selection' => true],
			'capability_selection' => ['enabled' => true]
		]);
		$repository->reload();
		$this->assertSame(0, $profile->getMaxToolLoops());
		$this->assertSame([], $profile->getStageIds());
		$this->assertSame($profile->toArray(), $repository->getProfile('custom-direct')->toArray());
	}

	public function testMissingChoiceUsesNativeDefaultAndMissingLabProfileFails(): void {
		$repository = $this->nativeRepository();
		$this->assertSame('native-tool-loop', $repository->getProfile('')->getId());
		$this->assertSame('native-tool-loop', $repository->getProfile('  ')->getId());
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Orchestrator profile not found: standard');
		$repository->getProfile('standard');
	}

	public function testInvalidExplicitChoiceDoesNotResolveToDefault(): void {
		$this->expectException(\RuntimeException::class);
		$this->nativeRepository()->getProfile('!?');
	}

	public function testDuplicateDefinitionIdsAreRejected(): void {
		$definitions = $this->nativeDefinitions();
		$definitions[] = $definitions[0];
		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('Duplicate orchestrator profile id: native-tool-loop');
		$this->nativeRepository(null, $definitions)->getProfiles();
	}

	public function testForeignRuntimeIsIgnoredBeforeMaterialization(): void {
		$definitions = $this->nativeDefinitions();
		$definitions[] = new OtherRuntimeProfileDefinition();
		$this->assertCount(5, $this->nativeRepository(null, $definitions)->getProfiles());
	}

	public function testInvalidDefinitionIdIsRejected(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->nativeRepository(null, [new InvalidProfileDefinition()])->getProfiles();
	}

	public function testStoredRecordCannotOverrideCodeOwnedProfile(): void {
		$store = $this->settingsStore([AgentOrchestratorProfileRepository::SETTINGS_GROUP => [
			'native-tool-loop' => ['enabled' => false, 'mode' => 'governed'],
			'custom' => ['label' => 'My profile', 'mode' => 'simple']
		]]);
		$repository = $this->nativeRepository($store);
		$this->assertTrue($repository->getProfile('native-tool-loop')->isEnabled());
		$this->assertFalse($repository->getProfile('custom')->isBuiltin());
		$this->assertSame('My profile', $repository->getProfile('custom')->getLabel());
		$this->assertFalse($store->get(AgentOrchestratorProfileRepository::SETTINGS_GROUP, 'native-tool-loop')['enabled']);
	}

	public function testCodeOwnedProfilesCannotBeOverwritten(): void {
		$this->expectException(\RuntimeException::class);
		$this->nativeRepository()->save('native-tool-loop', []);
	}

	public function testCodeOwnedProfilesCannotBeRemoved(): void {
		$this->expectException(\RuntimeException::class);
		$this->nativeRepository()->remove('native-tool-loop');
	}

	public function testNoBuiltinProfileUsesLegacySimpleModelDecision(): void {
		$repository = $this->nativeRepository($this->settingsStore());

		foreach ($repository->getProfiles() as $profile) {
			$this->assertFalse(
				$profile->getModelDecision()->getStrategy() === AgentModelDecisionConfig::STRATEGY_SIMPLE
			);
		}
	}

	public function testNativeToolLoopProfileUsesLiveNativeSemantics(): void {
		$profile = ($this->nativeRepository($this->settingsStore()))->getProfile('native-tool-loop');

		$this->assertSame('Native tool loop', $profile->getLabel());
		$this->assertSame(AgentModelDecisionConfig::STRATEGY_NATIVE, $profile->getModelDecision()->getStrategy());
		$this->assertFalse($profile->getModelDecision()->isRepairEnabled());
		$this->assertSame(10, $profile->getMaxToolLoops());
		$this->assertFalse($profile->isCapabilitySelectionEnabled());
		$this->assertFalse($profile->isAiCapabilitySelectionEnabled());
		$this->assertSame([
			'model-decision',
			'action-policy',
			'tool-execution',
			'tool-observation'
		], $profile->getStageIds());
	}


	public function testLargeCatalogNativeUsesSourceCompleteSelectionAndNativeStreaming(): void {
		$profile = ($this->nativeRepository($this->settingsStore()))->getProfile('large-catalog-native');
		$config = $profile->getCapabilitySelection();

		$this->assertSame('Large catalog native tool loop', $profile->getLabel());
		$this->assertSame(AgentModelDecisionConfig::STRATEGY_NATIVE, $profile->getModelDecision()->getStrategy());
		$this->assertFalse($profile->getModelDecision()->isRepairEnabled());
		$this->assertFalse($profile->isCapabilitySelectionEnabled());
		$this->assertTrue($profile->isAiCapabilitySelectionEnabled());
		$this->assertSame(AgentCapabilitySelectionConfig::SELECTION_UNIT_SOURCE, $config->getSelectionUnit());
		$this->assertSame(16, $config->getMaxTools());
		$this->assertSame(16, $config->getMaxSources());
		$this->assertTrue($config->isSticky());
		$this->assertSame([
			'capability-discovery',
			'ai-capability-selection',
			'model-decision',
			'action-policy',
			'tool-execution',
			'context-compaction',
			'tool-observation'
		], $profile->getStageIds());
	}


	public function testAgentSelectedNativeUsesMainAgentSourceControlWithoutPreselectionStage(): void {
		$profile = ($this->nativeRepository($this->settingsStore()))->getProfile('agent-selected-native');
		$config = $profile->getCapabilitySelection();

		$this->assertSame('Agent-selected native tool loop', $profile->getLabel());
		$this->assertSame(AgentModelDecisionConfig::STRATEGY_NATIVE_CAPABILITY, $profile->getModelDecision()->getStrategy());
		$this->assertFalse($profile->getModelDecision()->isRepairEnabled());
		$this->assertSame(32, $profile->getMaxToolLoops());
		$this->assertFalse($profile->isCapabilitySelectionEnabled());
		$this->assertFalse($profile->isAiCapabilitySelectionEnabled());
		$this->assertFalse($config->isEnabled());
		$this->assertSame(64, $config->getMaxTools());
		$this->assertSame(8, $config->getMaxSources());
		$this->assertFalse($config->isSticky());
		$this->assertSame([
			'capability-discovery',
			'model-decision',
			'action-policy',
			'tool-execution',
			'context-compaction',
			'tool-observation'
		], $profile->getStageIds());
	}

	public function testNativeCustomProfileRejectsSemanticVerificationUntilNativeVerificationIsSupported(): void {
		$repository = $this->nativeRepository($this->settingsStore());

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Native model decision cannot be combined with semantic verification');

		$repository->save('native-verified', [
			'label' => 'Native verified',
			'mode' => 'standard',
			'model_decision' => AgentModelDecisionConfig::native()->toArray(),
			'optional_stages' => [
				'capability-discovery' => true,
				'capability-selection' => true,
				'ai-capability-selection' => false,
				'context-compaction' => true,
				'semantic-verification' => true
			]
		]);
	}

	public function testSourceCompleteSelectionRequiresAiCapabilitySelectionStage(): void {
		$repository = $this->nativeRepository($this->settingsStore());

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Source-complete capability selection requires the AI capability selection stage.');

		$repository->save('invalid-source-selection', [
			'label' => 'Invalid source selection',
			'mode' => 'standard',
			'optional_stages' => [
				'capability-discovery' => true,
				'capability-selection' => true,
				'ai-capability-selection' => false,
				'context-compaction' => true,
				'semantic-verification' => true
			],
			'capability_selection' => [
				'enabled' => true,
				'selection_unit' => AgentCapabilitySelectionConfig::SELECTION_UNIT_SOURCE
			]
		]);
	}

	public function testLegacySemanticCustomProfileMigratesToExplicitAiStage(): void {
		$repository = $this->nativeRepository($this->settingsStore([
			AgentOrchestratorProfileRepository::SETTINGS_GROUP => [
				'legacy-semantic' => [
					'label' => 'Legacy semantic',
					'mode' => 'standard',
					'optional_stages' => [
						'capability-discovery' => true,
						'capability-selection' => true,
						'context-compaction' => true,
						'semantic-verification' => true
					],
					'capability_selection' => [
						'strategy' => 'semantic',
						'max_tools' => 16,
						'select_all_threshold' => 12
					]
				]
			]
		]));

		$profile = $repository->getProfile('legacy-semantic');

		$this->assertFalse($profile->isCapabilitySelectionEnabled());
		$this->assertTrue($profile->isAiCapabilitySelectionEnabled());
		$this->assertContains('ai-capability-selection', $profile->getStageIds());
		$this->assertSame(AgentCapabilitySelectionConfig::STRATEGY_HYBRID, $profile->getCapabilitySelection()->getStrategy());
	}

	/**
	 * @param array<string,array<string,array<string,mixed>>> $groups
	 */
	private function settingsStore(array $groups = []): ISettingsStore {
		return new AgentOrchestratorProfileRepositoryTestDouble1($groups);
	}
}

require_once __DIR__ . '/AgentOrchestratorProfileRepositoryTestDouble1.php';
require_once __DIR__ . '/OtherRuntimeProfileDefinition.php';
require_once __DIR__ . '/InvalidProfileDefinition.php';

require_once __DIR__ . '/AutoSelectableProfileTestDefinition.php';

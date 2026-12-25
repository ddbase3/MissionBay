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

use Base3\AssistantFoundation\Dto\AgentProgressAssessment;
use Base3\AssistantFoundation\Dto\AgentToolResult;
use Base3\MissionBay\Context\AgentContext;
use Base3\MissionBay\Orchestrator\Service\AgentLoopProgressService;
use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys;
use PHPUnit\Framework\TestCase;

final class AgentLoopProgressServiceTest extends TestCase {

	public function testExactRepeatedReadStopsImmediately(): void {
		$context = $this->context([
			$this->toolResult('call-1', ['query' => 'alpha'], ['items' => [1]], 1),
			$this->toolResult('call-2', ['query' => 'alpha'], ['items' => [1]], 2)
		], 2);

		$patch = (new AgentLoopProgressService(2))->assess($context)->getPatch();
		$assessment = $patch[AgentToolLoopContextKeys::PROGRESS_ASSESSMENTS][0];

		$this->assertInstanceOf(AgentProgressAssessment::class, $assessment);
		$this->assertTrue($patch[AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED]);
		$this->assertSame(1, $patch[AgentToolLoopContextKeys::CONSECUTIVE_STALLED_ITERATIONS]);
		$this->assertSame('exact-call', $assessment->toArray()['metadata']['repeat_mode']);
	}

	public function testIdenticalLiveExecutionStatusDoesNotTerminateOrClaimProgress(): void {
		$name = 'workspace_execution__workspace_execution_status';
		$args = ['execution_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
		$output = ['status' => 'running', 'exit_code' => null, 'finished_at' => null,
			'output_complete' => false, 'stdout_bytes' => 0, 'stderr_bytes' => 0];
		$observations = [
			AgentToolResult::success('status-12', $name, $args, $output, ['iteration' => 12]),
			AgentToolResult::success('status-13', $name, $args, $output, ['iteration' => 13])
		];
		$context = $this->context($observations, 13);
		$definition = ['function' => ['name' => $name], 'readOnlyHint' => true];
		$context->setVar(AgentToolLoopContextKeys::TOOL_DEFINITIONS, [$definition]);
		$service = new AgentLoopProgressService();
		$this->assertTrue($service->assess($context)->getPatch()[AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED],
			'The original unannotated regression must be reproducible.');
		foreach ([
			$definition + ['volatileResult' => true],
			$definition + ['annotations' => ['volatileResult' => true]],
			['function' => ['name' => $name, 'annotations' => ['volatileResult' => true, 'readOnlyHint' => true]]]
		] as $liveDefinition) {
			$context->setVar(AgentToolLoopContextKeys::TOOL_DEFINITIONS, [$liveDefinition]);
			$patch = $service->assess($context)->getPatch();
			$this->assertFalse($patch[AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED]);
			$this->assertSame(0, $patch[AgentToolLoopContextKeys::CONSECUTIVE_STALLED_ITERATIONS]);
			$this->assertSame(AgentProgressAssessment::VERDICT_UNKNOWN, $patch[AgentToolLoopContextKeys::PROGRESS_ASSESSMENTS][0]->getVerdict());
			$this->assertSame(1, $patch[AgentToolLoopContextKeys::PROGRESS_ASSESSMENTS][0]->toArray()['metadata']['volatile_result_count']);
			$this->assertArrayNotHasKey(AgentToolLoopContextKeys::COMPLETED, $patch);
		}
	}

	public function testChangedArgumentsWithSameOutputGetsOneWarningBeforeStopping(): void {
		$firstContext = $this->context([
			$this->toolResult('call-1', ['query' => 'alpha'], ['items' => [1]], 1),
			$this->toolResult('call-2', ['query' => 'alpha detail'], ['items' => [1]], 2)
		], 2);

		$firstPatch = (new AgentLoopProgressService(2))->assess($firstContext)->getPatch();
		$this->assertFalse($firstPatch[AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED]);
		$this->assertSame(1, $firstPatch[AgentToolLoopContextKeys::CONSECUTIVE_STALLED_ITERATIONS]);
		$this->assertStringContainsString('do not merely rephrase', strtolower($firstPatch[AgentToolLoopContextKeys::CONTINUATION_HINT]));

		$secondContext = $this->context([
			$this->toolResult('call-1', ['query' => 'alpha'], ['items' => [1]], 1),
			$this->toolResult('call-2', ['query' => 'alpha detail'], ['items' => [1]], 2),
			$this->toolResult('call-3', ['query' => 'alpha more detail'], ['items' => [1]], 3)
		], 3, 1);

		$secondPatch = (new AgentLoopProgressService(2))->assess($secondContext)->getPatch();
		$assessment = $secondPatch[AgentToolLoopContextKeys::PROGRESS_ASSESSMENTS][0];

		$this->assertTrue($secondPatch[AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED]);
		$this->assertSame(2, $secondPatch[AgentToolLoopContextKeys::CONSECUTIVE_STALLED_ITERATIONS]);
		$this->assertSame('unchanged-output', $assessment->toArray()['metadata']['repeat_mode']);
	}

	public function testDifferentIdentifierWithSameOutputCountsAsProgress(): void {
		$context = $this->context([
			$this->toolResult('call-1', ['item_id' => 'item-1'], ['active' => true], 1),
			$this->toolResult('call-2', ['item_id' => 'item-2'], ['active' => true], 2)
		], 2, 1);

		$patch = (new AgentLoopProgressService(2))->assess($context)->getPatch();
		$assessment = $patch[AgentToolLoopContextKeys::PROGRESS_ASSESSMENTS][0];

		$this->assertFalse($patch[AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED]);
		$this->assertSame(0, $patch[AgentToolLoopContextKeys::CONSECUTIVE_STALLED_ITERATIONS]);
		$this->assertSame(AgentProgressAssessment::VERDICT_PROGRESS, $assessment->getVerdict());
	}

	public function testChangedReadOutputCountsAsProgress(): void {
		$context = $this->context([
			$this->toolResult('call-1', ['query' => 'alpha'], ['items' => [1]], 1),
			$this->toolResult('call-2', ['query' => 'alpha detail'], ['items' => [1, 2]], 2)
		], 2, 1);

		$patch = (new AgentLoopProgressService(2))->assess($context)->getPatch();
		$assessment = $patch[AgentToolLoopContextKeys::PROGRESS_ASSESSMENTS][0];

		$this->assertFalse($patch[AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED]);
		$this->assertSame(0, $patch[AgentToolLoopContextKeys::CONSECUTIVE_STALLED_ITERATIONS]);
		$this->assertSame(AgentProgressAssessment::VERDICT_PROGRESS, $assessment->getVerdict());
	}

	/**
	 * @param array<int,AgentToolResult> $observations
	 */
	private function context(array $observations, int $iteration, int $consecutiveStalled = 0): AgentContext {
		return new AgentContext(vars: [
			AgentToolLoopContextKeys::ITERATION => $iteration,
			AgentToolLoopContextKeys::OBSERVATIONS => $observations,
			AgentToolLoopContextKeys::TOOL_DEFINITIONS => [[
				'type' => 'function',
				'annotations' => ['readOnlyHint' => true],
				'function' => [
					'name' => 'lookup',
					'parameters' => ['type' => 'object']
				]
			]],
			AgentToolLoopContextKeys::PROGRESS_ASSESSMENTS => [],
			AgentToolLoopContextKeys::CONSECUTIVE_STALLED_ITERATIONS => $consecutiveStalled,
			AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED => false
		]);
	}

	private function toolResult(string $callId, array $arguments, array $output, int $iteration): AgentToolResult {
		return AgentToolResult::success(
			$callId,
			'lookup',
			$arguments,
			$output,
			['iteration' => $iteration]
		);
	}
}

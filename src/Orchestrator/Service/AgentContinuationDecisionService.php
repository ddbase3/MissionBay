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

use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Dto\AgentContinuationDecision;
use Base3\AssistantFoundation\Dto\AgentResultVerification;
use Base3\AssistantFoundation\Dto\AgentStageResult;

/**
 * AgentContinuationDecisionService
 *
 * Evaluates one semantic verification after the primary model has already
 * produced a terminal tool-phase decision. A valid failed verification reopens
 * the loop for a material resolvable gap even when its reported confidence is low.
 * Missing, malformed, or inconclusive verifier output keeps the terminal decision intact.
 */
final class AgentContinuationDecisionService {

	public function __construct(
		private readonly float $minAnswerConfidence = 0.75,
		private readonly float $minClarifyConfidence = 0.75,
		private readonly float $minContinueConfidence = 0.70
	) {}

	public function decide(IAgentContext $context): AgentStageResult {
		$iteration = (int)($context->getVar(AgentToolLoopContextKeys::ITERATION) ?? 0);
		$verification = $this->findSemanticVerification($context, $iteration);
		$decisions = $context->getVar(AgentToolLoopContextKeys::CONTINUATION_DECISIONS);
		$progressTerminated = $context->getVar(AgentToolLoopContextKeys::LOOP_PROGRESS_TERMINATED) === true;
		$existingFinalInstruction = trim((string)($context->getVar(AgentToolLoopContextKeys::FINAL_RESPONSE_INSTRUCTION) ?? ''));

		if (!is_array($decisions)) {
			$decisions = [];
		}

		if (!$verification instanceof AgentResultVerification) {
			return AgentStageResult::none();
		}

		$metadata = $verification->getMetadata();
		$recommendation = strtolower(trim((string)($metadata['recommendation'] ?? 'unknown')));
		$confidence = isset($metadata['confidence']) && is_numeric($metadata['confidence'])
			? max(0.0, min(1.0, (float)$metadata['confidence']))
			: null;
		$continueBecauseFailed = $verification->getVerdict() === AgentResultVerification::VERDICT_FAILED
			&& $recommendation !== AgentContinuationDecision::DECISION_CLARIFY;
		$decisionName = AgentContinuationDecision::DECISION_ANSWER;
		$decisionReason = $this->buildDefaultAnswerReason($verification, $recommendation, $confidence, $progressTerminated);
		$patch = [
			AgentToolLoopContextKeys::CONTINUATION_HINT => '',
			AgentToolLoopContextKeys::FINAL_RESPONSE_INSTRUCTION => $this->mergeInstructions(
				$existingFinalInstruction,
				$this->buildAnswerInstruction($verification)
			),
			AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_COMPLETE,
			AgentToolLoopContextKeys::COMPLETED => true,
			AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_FINAL
		];

		if (
			!$progressTerminated
			&& (
				$continueBecauseFailed
				|| (
					$recommendation === AgentContinuationDecision::DECISION_CONTINUE
					&& $this->meetsThreshold($confidence, $this->minContinueConfidence)
				)
			)
		) {
			$decisionName = AgentContinuationDecision::DECISION_CONTINUE;
			$decisionReason = $verification->getSummary();
			$patch = [
				AgentToolLoopContextKeys::CONTINUATION_HINT => $this->buildContinuationHint(
					$verification,
					AgentContinuationDecision::DECISION_CONTINUE,
					$confidence
				),
				AgentToolLoopContextKeys::FINAL_ASSISTANT_MESSAGE => null,
				AgentToolLoopContextKeys::FINAL_RESPONSE_INSTRUCTION => '',
				AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_NONE,
				AgentToolLoopContextKeys::COMPLETED => false,
				AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_MODEL
			];
		} elseif (
			$recommendation === AgentContinuationDecision::DECISION_CLARIFY
			&& $this->meetsThreshold($confidence, $this->minClarifyConfidence)
		) {
			$decisionName = AgentContinuationDecision::DECISION_CLARIFY;
			$decisionReason = $verification->getSummary();
			$patch[AgentToolLoopContextKeys::FINAL_RESPONSE_INSTRUCTION] = $this->mergeInstructions(
				$existingFinalInstruction,
				$this->buildClarificationInstruction($verification)
			);
		} elseif (
			$recommendation === AgentContinuationDecision::DECISION_ANSWER
			&& $verification->isVerified()
			&& $this->meetsThreshold($confidence, $this->minAnswerConfidence)
		) {
			$decisionReason = $verification->getSummary();
		}

		$decision = new AgentContinuationDecision(
			iteration: $iteration,
			decision: $decisionName,
			reason: $decisionReason,
			source: $verification->getVerifier(),
			confidence: $confidence,
			metadata: [
				'verdict' => $verification->getVerdict(),
				'recommendation' => $recommendation,
				'min_answer_confidence' => $this->minAnswerConfidence,
				'min_clarify_confidence' => $this->minClarifyConfidence,
				'min_continue_confidence' => $this->minContinueConfidence,
				'primary_terminal_decision_preserved' => $decisionName !== AgentContinuationDecision::DECISION_CONTINUE,
				'loop_progress_terminated' => $progressTerminated,
				'continue_for_failed_verification' => $continueBecauseFailed && !$progressTerminated,
				'issues' => $verification->getIssues()
			]
		);
		$decisions[] = $decision;
		$patch[AgentToolLoopContextKeys::CONTINUATION_DECISIONS] = $decisions;

		return AgentStageResult::patch($patch, [
			'continuation' => $decision->toArray()
		]);
	}

	private function findSemanticVerification(IAgentContext $context, int $iteration): ?AgentResultVerification {
		$verifications = $context->getVar(AgentToolLoopContextKeys::RESULT_VERIFICATIONS);

		if (!is_array($verifications)) {
			return null;
		}

		foreach (array_reverse($verifications) as $verification) {
			if (!$verification instanceof AgentResultVerification) {
				continue;
			}

			if ($verification->getIteration() !== $iteration) {
				continue;
			}

			if ($verification->getVerifier() !== AgentSemanticVerificationService::VERIFIER_NAME) {
				continue;
			}

			return $verification;
		}

		return null;
	}

	private function meetsThreshold(?float $confidence, float $threshold): bool {
		return $confidence !== null && $confidence >= $threshold;
	}

	private function buildAnswerInstruction(AgentResultVerification $verification): string {
		return implode("\n", [
			'The tool-decision model has ended the tool phase.',
			'Produce the user-facing answer from the available conversation and tool observations.',
			'Ground material factual claims in the available evidence. Keep verified facts separate from uncertainty, do not broaden partial evidence, and do not claim checks or successful actions that are not present in the evidence.',
			'Semantic assessment: ' . $verification->getSummary()
		]);
	}

	private function buildClarificationInstruction(AgentResultVerification $verification): string {
		return implode("\n", [
			'The available evidence indicates that a user clarification is required before further reliable tool work.',
			'Ask one concise, specific clarification question. Do not pretend that the missing information was verified.',
			'Assessment summary: ' . $verification->getSummary(),
			'Open issues: ' . $this->formatIssues($verification->getIssues())
		]);
	}

	private function mergeInstructions(string ...$instructions): string {
		$parts = [];

		foreach ($instructions as $instruction) {
			$instruction = trim($instruction);
			if ($instruction !== '' && !in_array($instruction, $parts, true)) {
				$parts[] = $instruction;
			}
		}

		return implode("\n\n", $parts);
	}

	private function buildDefaultAnswerReason(
		AgentResultVerification $verification,
		string $recommendation,
		?float $confidence,
		bool $progressTerminated
	): string {
		if ($progressTerminated) {
			return 'The terminal decision is kept because the deterministic loop-progress guard detected repeated read-only observations without new evidence.';
		}

		if ($recommendation === AgentContinuationDecision::DECISION_CONTINUE) {
			return $confidence === null
				? 'The terminal model decision is kept because the verifier did not report a usable continue confidence.'
				: 'The terminal model decision is kept because continue confidence was below the configured threshold.';
		}

		if ($recommendation === AgentContinuationDecision::DECISION_ANSWER && !$verification->isVerified()) {
			return 'The terminal model decision is kept; semantic verification did not provide a verified answer assessment.';
		}

		if ($recommendation === AgentContinuationDecision::DECISION_CLARIFY) {
			return 'The terminal model decision is kept because clarification confidence was below the configured threshold.';
		}

		return 'The terminal model decision is kept because semantic verification was inconclusive or unavailable.';
	}

	private function buildContinuationHint(
		AgentResultVerification $verification,
		string $recommendation,
		?float $confidence
	): string {
		$confidenceText = $confidence === null
			? 'unknown'
			: rtrim(rtrim(number_format($confidence, 3, '.', ''), '0'), '.');

		return implode("\n", [
			'Guidance from the previous semantic verification:',
			'- recommendation: ' . ($recommendation !== '' ? $recommendation : 'unknown'),
			'- confidence: ' . $confidenceText,
			'- summary: ' . $verification->getSummary(),
			'- open issues: ' . $this->formatIssues($verification->getIssues()),
			'Use the available tools to close the reported material gaps. Follow dependent tool steps when one result supplies values required by the next. Do not repeat an equivalent successful read, and do not merely rephrase a query without a concrete reason to expect new evidence. If the accumulated evidence now covers the requested scope and requested actions are verified complete, end the tool phase.'
		]);
	}

	/**
	 * @param array<int,array<string,mixed>> $issues
	 */
	private function formatIssues(array $issues): string {
		$messages = [];

		foreach ($issues as $issue) {
			if (!is_array($issue)) {
				continue;
			}

			$message = trim((string)($issue['message'] ?? ''));
			if ($message !== '') {
				$messages[] = $message;
			}
		}

		return $messages === [] ? 'none reported' : implode('; ', $messages);
	}

	private function assertConfidence(float $confidence, string $name): void {
		if ($confidence < 0.0 || $confidence > 1.0) {
			throw new \InvalidArgumentException($name . ' must be between 0.0 and 1.0.');
		}
	}
}

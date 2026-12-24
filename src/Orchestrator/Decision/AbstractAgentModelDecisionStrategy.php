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

namespace Base3\MissionBay\Orchestrator\Decision;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\AssistantFoundation\Dto\AgentStageResult;
use Base3\AssistantFoundation\Dto\AiChatResult;
use Base3\AssistantFoundation\Dto\AiToolCall;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MissionBay\Ai\AgentChatMessageAdapter;
use Base3\MissionBay\Dto\Orchestrator\AgentModelDecisionAssessment;
use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys;

abstract class AbstractAgentModelDecisionStrategy {

	/**
	 * @return array{model:IAiChatModel,messages:array,tool_definitions:array,iteration:int,logger:mixed,continuation_hint:string,model_results:array,mutation_tool_names:array,event_callback:mixed}
	 */
	protected function readRuntime(IAgentContext $context): array {
		$model = $context->getVar(AgentToolLoopContextKeys::MODEL);
		if (!$model instanceof IAiChatModel) {
			throw new \RuntimeException('Model decision stage did not receive an AI chat model.');
		}
		$messages = $context->getVar(AgentToolLoopContextKeys::MESSAGES);
		$toolDefinitions = $context->getVar(AgentToolLoopContextKeys::TOOL_DEFINITIONS);
		$modelResults = $context->getVar(AgentToolLoopContextKeys::MODEL_RESULTS);
		$mutationToolNames = $context->getVar(AgentToolLoopContextKeys::MUTATION_TOOL_NAMES);
		$continuationHint = $context->getVar(AgentToolLoopContextKeys::CONTINUATION_HINT);

		return [
			'model' => $model,
			'messages' => is_array($messages) ? $messages : [],
			'tool_definitions' => is_array($toolDefinitions) ? $toolDefinitions : [],
			'iteration' => (int)($context->getVar(AgentToolLoopContextKeys::ITERATION) ?? 0),
			'logger' => $context->getVar(AgentToolLoopContextKeys::LOGGER),
			'continuation_hint' => is_scalar($continuationHint) ? trim((string)$continuationHint) : '',
			'model_results' => is_array($modelResults) ? $modelResults : [],
			'mutation_tool_names' => is_array($mutationToolNames) ? array_values(array_filter($mutationToolNames, 'is_string')) : [],
			'event_callback' => $context->getVar(AgentToolLoopContextKeys::EVENT_CALLBACK)
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $messages @param array<int,array<string,mixed>> $toolDefinitions
	 */
	protected function callModel(IAiChatModel $model, array $messages, array $toolDefinitions, array &$modelResults): AiChatResult {
		$result = $model->complete($messages, $toolDefinitions);
		$modelResults[] = $result->getMetadata()->toArray();
		return $result;
	}

	/**
	 * @param array<int,array<string,mixed>> $messages @param array<int,array<string,mixed>> $toolDefinitions
	 */
	protected function streamModel(
		IAiChatModel $model,
		array $messages,
		array $toolDefinitions,
		callable $onData,
		?callable $onMeta,
		array &$modelResults
	): AiChatResult {
		$result = $model->streamResult($messages, $toolDefinitions, $onData, $onMeta);
		$modelResults[] = $result->getMetadata()->toArray();
		return $result;
	}

	/**
	 * @param array<int,array<string,mixed>> $messages
	 */
	protected function buildMessages(array $messages, string $instruction): array {
		$result = $messages;
		foreach ($result as $index => $message) {
			if (
				!is_array($message)
				|| ($message['role'] ?? null) !== 'system'
				|| !is_scalar($message['content'] ?? null)
			) {
				continue;
			}
			$content = trim((string)$message['content']);
			$result[$index]['content'] = $content === '' ? $instruction : $content . "\n\n" . $instruction;
			return $result;
		}
		array_unshift($result, ['role' => 'system', 'content' => $instruction]);
		return $result;
	}

	/**
	 * @param array<int,AiToolCall> $toolCalls @return array<int,string>
	 */
	protected function getToolNames(array $toolCalls): array {
		$result = [];
		foreach ($toolCalls as $toolCall) {
			if (!$toolCall instanceof AiToolCall) {
				continue;
			}
			$name = trim($toolCall->getName());
			if ($name !== '') {
				$result[$name] = $name;
			}
		}
		return array_values($result);
	}

	/**
	 * @param array<int,array<string,mixed>> $messages @param array<int,AiToolCall> $toolCalls @param array<int,array<string,mixed>> $modelResults @param array<int,AgentModelDecisionAssessment> $priorAssessments
	 */
	protected function toolCallResult(IAgentContext $context, array $messages, AiChatResult $result, array $toolCalls, array $modelResults, AgentModelDecisionAssessment $assessment, array $priorAssessments = []): AgentStageResult {
		// Text accompanying tool calls is control-phase output. It may already have
		// been streamed as progress, but it must not enter assistant history or
		// compete with structured review stages.
		$assistantResult = new AiChatResult('', $toolCalls, $result->getMetadata(), $result->getRaw());
		$messages[] = AgentChatMessageAdapter::assistantMessage($assistantResult);

		$existing = $context->getVar(AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS);
		$assessments = $this->appendAssessments(is_array($existing) ? $existing : [], $priorAssessments, $assessment);

		return AgentStageResult::patch([
			AgentToolLoopContextKeys::MESSAGES => $messages,
			AgentToolLoopContextKeys::MODEL_RESULTS => $modelResults,
			AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS => $assessments,
			AgentToolLoopContextKeys::CONTINUATION_HINT => '',
			AgentToolLoopContextKeys::FINAL_OUTPUT_CONTENT => '',
			AgentToolLoopContextKeys::FINAL_OUTPUT_DELIVERY => AgentToolLoopContextKeys::FINAL_OUTPUT_DELIVERY_NONE,
			AgentToolLoopContextKeys::PENDING_TOOL_CALLS => $toolCalls,
			AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_TOOLS
		]);
	}

	/**
	 * @param array<int,array<string,mixed>> $modelResults @param array<int,AgentModelDecisionAssessment> $priorAssessments
	 */
	protected function completeResult(
		IAgentContext $context,
		AiChatResult $result,
		array $modelResults,
		AgentModelDecisionAssessment $assessment,
		string $instruction = '',
		array $priorAssessments = [],
		?string $finalOutputContent = null,
		string $finalOutputDelivery = AgentToolLoopContextKeys::FINAL_OUTPUT_DELIVERY_NONE
	): AgentStageResult {
		$existing = $context->getVar(AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS);
		$assessments = $this->appendAssessments(is_array($existing) ? $existing : [], $priorAssessments, $assessment);
		$assistantContent = $finalOutputContent ?? $result->getContent();
		$assistant = AgentChatMessageAdapter::assistantMessage(new AiChatResult($assistantContent, [], $result->getMetadata()));
		$patch = [
			AgentToolLoopContextKeys::FINAL_ASSISTANT_MESSAGE => $assistant,
			AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_COMPLETE,
			AgentToolLoopContextKeys::MODEL_RESULTS => $modelResults,
			AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS => $assessments,
			AgentToolLoopContextKeys::CONTINUATION_HINT => '',
			AgentToolLoopContextKeys::PENDING_TOOL_CALLS => [],
			AgentToolLoopContextKeys::COMPLETED => true,
			AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_FINAL
		];
		if (trim($instruction) !== '') {
			$patch[AgentToolLoopContextKeys::FINAL_RESPONSE_INSTRUCTION] = trim($instruction);
		}
		if ($finalOutputContent !== null) {
			$patch[AgentToolLoopContextKeys::FINAL_OUTPUT_CONTENT] = $finalOutputContent;
			$patch[AgentToolLoopContextKeys::FINAL_OUTPUT_DELIVERY] = $finalOutputDelivery;
		}
		return AgentStageResult::patch($patch);
	}

	/**
	 * @param array<int,array<string,mixed>> $existing @param array<int,AgentModelDecisionAssessment> $priorAssessments @return array<int,array<string,mixed>>
	 */
	protected function appendAssessments(array $existing, array $priorAssessments, AgentModelDecisionAssessment $assessment): array {
		foreach ($priorAssessments as $priorAssessment) {
			if ($priorAssessment instanceof AgentModelDecisionAssessment) {
				$existing[] = $priorAssessment->toArray();
			}
		}
		$existing[] = $assessment->toArray();
		return $existing;
	}

	/**
	 * @param array<int,array<string,mixed>> $modelResults @param array<int,AgentModelDecisionAssessment> $assessments
	 */
	protected function recoverModelFailure(IAgentContext $context, \Throwable $e, array $modelResults = [], array $assessments = []): AgentStageResult {
		$observations = $context->getVar(AgentToolLoopContextKeys::OBSERVATIONS);
		$existingAssessments = $context->getVar(AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS);
		$serializedAssessments = is_array($existingAssessments) ? $existingAssessments : [];
		foreach ($assessments as $assessment) {
			if ($assessment instanceof AgentModelDecisionAssessment) {
				$serializedAssessments[] = $assessment->toArray();
			}
		}
		if (is_array($observations) && $observations !== []) {
			return AgentStageResult::patch([
				AgentToolLoopContextKeys::MODEL_RESULTS => $modelResults,
				AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS => $serializedAssessments,
				AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_PARTIAL,
				AgentToolLoopContextKeys::TERMINAL_EVIDENCE_READY => true,
				AgentToolLoopContextKeys::FINAL_RESPONSE_INSTRUCTION => implode("\n", [
					'The next tool-decision call failed after successful tool observations were already collected.',
					'Produce a direct answer only from the available conversation and tool observations.',
					'Do not fill factual gaps from model knowledge. State uncertainty where evidence is incomplete and do not expose internal orchestration details.'
				]),
				AgentToolLoopContextKeys::PENDING_TOOL_CALLS => [],
				AgentToolLoopContextKeys::COMPLETED => true,
				AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_FINAL
			], [
				'recovered_from_model_error' => true,
				'error_type' => get_class($e),
				'error_message' => $e->getMessage(),
				'error_code' => $e->getCode()
			]);
		}
		return AgentStageResult::patch([
			AgentToolLoopContextKeys::MODEL_RESULTS => $modelResults,
			AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS => $serializedAssessments,
			AgentToolLoopContextKeys::FAILURE_CODE => 'model_raw_error',
			AgentToolLoopContextKeys::FAILURE_MESSAGE => 'Model call failed: ' . $this->formatModelFailure($e),
			AgentToolLoopContextKeys::FAILURE_DETAIL => [
				'type' => get_class($e),
				'message' => $e->getMessage(),
				'code' => $e->getCode()
			],
			AgentToolLoopContextKeys::COMPLETED => false,
			AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_FAILED
		]);
	}

	private function formatModelFailure(\Throwable $e): string {
		$message = trim($e->getMessage());
		if ($message === '') {
			$message = get_class($e);
		}

		$message = preg_replace('/Bearer\s+[^\s,;]+/i', 'Bearer [REDACTED]', $message) ?? $message;
		$message = preg_replace('/Basic\s+[^\s,;]+/i', 'Basic [REDACTED]', $message) ?? $message;
		$message = preg_replace('/((?:Authorization|X-Api-Key|Api-Key)\s*:\s*)[^\r\n,;]+/i', '$1[REDACTED]', $message) ?? $message;
		$message = preg_replace('/([?&](?:api[_-]?key|access[_-]?token|token|key|client[_-]?secret)=)[^&\s]+/i', '$1[REDACTED]', $message) ?? $message;
		$message = preg_replace('/("(?:api[_-]?key|access[_-]?token|token|secret|client[_-]?secret|password|authorization)"\s*:\s*")[^"]+("?)/i', '$1[REDACTED]$2', $message) ?? $message;

		return function_exists('mb_substr')
			? mb_substr($message, 0, 2000)
			: substr($message, 0, 2000);
	}

	/**
	 * @param array<string,mixed> $detail
	 */
	protected function failure(string $code, string $message, array $detail): AgentStageResult {
		return AgentStageResult::patch([
			AgentToolLoopContextKeys::FAILURE_CODE => $code,
			AgentToolLoopContextKeys::FAILURE_MESSAGE => $message,
			AgentToolLoopContextKeys::FAILURE_DETAIL => $detail,
			AgentToolLoopContextKeys::COMPLETED => false,
			AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_FAILED
		]);
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	protected function emitEvent(mixed $callback, string $event, array $payload): void {
		if (is_callable($callback)) {
			$callback($event, $payload);
		}
	}

	protected function log(mixed $logger, string $message): void {
		if ($logger instanceof ILogger) {
			$logger->log('agentmodeldecision', $message);
		}
	}

	protected function logError(mixed $logger, string $message): void {
		$this->log($logger, '[ERROR] ' . $message);
	}
}

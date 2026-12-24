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
use Base3\AssistantFoundation\Api\IAgentSuspensionRepository;
use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\AssistantFoundation\Dto\AgentAction;
use Base3\AssistantFoundation\Dto\AgentExecutionStatus;
use Base3\AssistantFoundation\Dto\AgentInteractionRequest;
use Base3\AssistantFoundation\Dto\AgentInteractionResponse;
use Base3\AssistantFoundation\Dto\AgentResume;
use Base3\AssistantFoundation\Dto\AgentStageResult;
use Base3\AssistantFoundation\Dto\AgentSuspensionClaim;
use Base3\AssistantFoundation\Dto\AgentSuspensionResolution;
use Base3\AssistantFoundation\Dto\AgentToolResult;
use Base3\AssistantFoundation\Dto\AiToolCall;
use Base3\AssistantFoundation\Exception\AgentSuspensionRepositoryException;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Event\MissionBayAgentActionAuditEvent;
use Base3\MissionBay\Dto\Assistant\AgentInteractionResolution;
use Base3\MissionBay\Dto\Assistant\PreparedAgentResume;
use Base3\MissionBay\Orchestrator\AgentActionFingerprint;
use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys;

/**
 * Claims, validates, and consumes a durable one-time agent resume handle.
 */
final class AgentActionResumeService {

	private AgentInteractionResponseResolver $responseResolver;

	public function __construct(
		private readonly AgentActionFingerprint $fingerprint,
		private readonly IAgentSuspensionRepository $suspensionRepository,
		private readonly ?IEventManager $eventManager = null,
		?AgentInteractionResponseResolver $responseResolver = null,
		private readonly ?AgentBatchExecutionService $batchExecutionService = null,
		private readonly ?IStateStore $stateStore = null
	) {
		$this->responseResolver = $responseResolver ?? new AgentInteractionResponseResolver();
	}

	public function prepare(AgentResume $resume): PreparedAgentResume {
		return new PreparedAgentResume(
			$resume,
			$this->suspensionRepository->claim($resume->getResumeHandle())
		);
	}

	/**
	 * Releases the same owned claim when preparation or execution terminates before consumption.
	 */
	public function release(PreparedAgentResume $prepared): void {
		$this->releaseBestEffort($prepared->getClaim());
	}

	public function resume(IAgentContext $context): AgentStageResult {
		$prepared = $context->getVar(AgentToolLoopContextKeys::RESUME);
		if (!$prepared instanceof PreparedAgentResume) {
			return $this->failure('invalid_agent_resume', 'Prepared agent resume state is missing.');
		}

		$savedProfile = (string)($prepared->getSuspension()->getState()['orchestrator_profile'] ?? '');
		$currentProfile = (string)($context->getVar(AgentToolLoopContextKeys::ORCHESTRATOR_PROFILE) ?? '');
		if ($savedProfile !== '' && $savedProfile !== $currentProfile) {
			return $this->releaseFailure($prepared, 'orchestrator_profile_changed', 'The suspended agent turn requires its original orchestrator profile.');
		}

		$resume = $prepared->getResume();
		$delegation = $prepared->getSuspension()->getState()['delegated_resume'] ?? null;
		if (is_array($delegation)) {
			return $this->resumeDelegation($prepared, $delegation);
		}
		$resolvedResponses = $resume->getResponses();
		$resolution = null;

		if ($resolvedResponses === [] && $resume->hasResponseText()) {
			$model = $context->getVar(AgentToolLoopContextKeys::MODEL);
			$resolution = $this->responseResolver->resolve(
				$model instanceof IAiChatModel ? $model : null,
				$prepared->getSuspension()->getRequests(),
				$resume->getResponseText()
			);

			if ($resolution->isUnclear()) {
				return $this->releaseUnclear($context, $prepared, $resolution);
			}

			$resolvedResponses = $resolution->getResponses();
		}

		$responses = [];
		foreach ($resolvedResponses as $response) {
			if (isset($responses[$response->getRequestId()])) {
				return $this->releaseFailure(
					$prepared,
					'duplicate_agent_resume_response',
					'Duplicate response for interaction request: ' . $response->getRequestId()
				);
			}
			$responses[$response->getRequestId()] = $response;
		}

		$pendingCalls = $context->getVar(AgentToolLoopContextKeys::PENDING_TOOL_CALLS);
		$toolResults = $context->getVar(AgentToolLoopContextKeys::TOOL_RESULTS);
		$preapproved = $context->getVar(AgentToolLoopContextKeys::PREAPPROVED_ACTIONS);
		$selectedToolNames = $context->getVar(AgentToolLoopContextKeys::SELECTED_TOOL_NAMES);
		$actions = $context->getVar(AgentToolLoopContextKeys::ACTIONS);
		$pendingCalls = is_array($pendingCalls) ? $pendingCalls : [];
		$toolResults = is_array($toolResults) ? $toolResults : [];
		$preapproved = is_array($preapproved) ? $preapproved : [];
		$selectedToolNames = is_array($selectedToolNames) ? $selectedToolNames : [];
		$actions = is_array($actions) ? $actions : [];
		$approvedCount = 0;
		$deniedCount = 0;
		$submittedCount = 0;
		$auditEvents = [];
		$chatApprovals = [];

		foreach ($prepared->getSuspension()->getRequests() as $request) {
			$validationError = $this->validateRequestIntegrity($request);
			if ($validationError !== null) {
				return $this->releaseFailure($prepared, 'invalid_agent_resume_snapshot', $validationError);
			}
			$response = $responses[$request->getId()] ?? null;
			if (!$response instanceof AgentInteractionResponse) {
				return $this->releaseFailure(
					$prepared,
					'missing_agent_resume_response',
					'Missing explicit response for interaction request: ' . $request->getId()
				);
			}
			unset($responses[$request->getId()]);

			$approvalScope = trim((string)($response->getMetadata()['approval_scope'] ?? ''));
			if ($approvalScope !== '' && $approvalScope !== 'conversation') {
				return $this->releaseFailure($prepared, 'invalid_agent_approval_scope', 'Unknown tool approval scope.');
			}
			if ($approvalScope === 'conversation') {
				if ($response->getDecision() !== AgentInteractionResponse::DECISION_APPROVE
					|| $request->getKind() !== AgentInteractionRequest::KIND_APPROVAL) {
					return $this->releaseFailure($prepared, 'invalid_agent_approval_scope', 'Chat-wide approval requires an explicit approval decision.');
				}
				$scope = $this->fingerprint->conversationApprovalScope($context);
				$key = $this->fingerprint->conversationApprovalKey($scope, $request->getAction()->getName());
				$decision = $request->getMetadata()['decision'] ?? null;
				$policyMetadata = is_array($decision) && is_array($decision['metadata'] ?? null) ? $decision['metadata'] : [];
				$definitionFingerprint = $policyMetadata['tool_definition_fingerprint'] ?? null;
				if ($key === '' || !$this->stateStore instanceof IStateStore
					|| !is_array($decision)
					|| ($decision['decision'] ?? '') !== 'require_approval'
					|| ($policyMetadata['policy_implementation'] ?? '') !== 'mutationapprovalagentactionpolicy'
					|| !is_string($definitionFingerprint)
					|| preg_match('/^[a-f0-9]{64}$/D', $definitionFingerprint) !== 1) {
					return $this->releaseFailure($prepared, 'invalid_agent_approval_scope', 'This approval cannot be retained for the conversation.');
				}
				$chatApprovals[$key] = [
					'scope' => 'conversation',
					'tool' => $request->getAction()->getName(),
					'fingerprint' => $definitionFingerprint,
					'approved_at' => gmdate('c')
				];
			}

			if ($response->getDecision() === AgentInteractionResponse::DECISION_DENY) {
				$toolResults[] = $this->createDeclinedResult($request, $response);
				$auditEvents[] = [
					'type' => MissionBayAgentActionAuditEvent::TYPE_APPROVAL_DENIED,
					'action' => $request->getAction(),
					'reason' => trim($response->getNote()) !== '' ? $response->getNote() : 'The user declined the pending action.',
					'metadata' => ['interaction_request_id' => $request->getId()]
				];
				$deniedCount++;
				continue;
			}
			if ($response->getDecision() === AgentInteractionResponse::DECISION_APPROVE) {
				if ($request->getKind() !== AgentInteractionRequest::KIND_APPROVAL) {
					return $this->releaseFailure(
						$prepared,
						'invalid_agent_resume_decision',
						'Only approval requests accept the approve decision: ' . $request->getId()
					);
				}
				$approvedCall = $this->readToolCall($request);
				$callMetadata = $approvedCall->getMetadata();
				$callMetadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_APPROVAL_FINGERPRINT] = $request->getActionFingerprint();
				$callMetadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_INTERACTION_REQUEST] = $request->getId();
				$commitSnapshot = $request->getMetadata()[AgentMutationCommitGuardService::TOOL_CALL_METADATA_SNAPSHOT] ?? null;
				if (is_array($commitSnapshot)) {
					$callMetadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_SNAPSHOT] = $commitSnapshot;
				}
				$approvedCall = new AiToolCall(
					$approvedCall->getId(),
					$approvedCall->getName(),
					$approvedCall->getArguments(),
					$callMetadata
				);
				if (
					$this->batchExecutionService instanceof AgentBatchExecutionService
					&& $this->batchExecutionService->isBatchCall($approvedCall, $context)
				) {
					try {
						$childCalls = $this->batchExecutionService->expandApprovedCall($approvedCall, $context);
					}
					catch (\Throwable $e) {
						return $this->releaseFailure(
							$prepared,
							'batch_expansion_failed',
							$e->getMessage()
						);
					}
					$actions = $this->withoutAction($actions, $request->getAction()->getId());
					foreach ($childCalls as $childCall) {
						$pendingCalls[] = $childCall;
						$childAction = new AgentAction(
							$childCall->getId(),
							AgentAction::TYPE_TOOL_CALL,
							$childCall->getName(),
							$childCall->getArguments(),
							['tool_call' => $childCall->getMetadata()]
						);
						$preapproved[$childAction->getId()] = $this->fingerprint->create($childAction);
						$selectedToolNames[$childCall->getName()] = $childCall->getName();
					}
				}
				else {
					$pendingCalls[] = $approvedCall;
					$preapproved[$request->getAction()->getId()] = $request->getActionFingerprint();
				}
				$auditEvents[] = [
					'type' => MissionBayAgentActionAuditEvent::TYPE_APPROVAL_GRANTED,
					'action' => $request->getAction(),
					'reason' => trim($response->getNote()) !== '' ? $response->getNote() : 'The user approved the exact pending action.',
					'metadata' => ['interaction_request_id' => $request->getId()]
				];
				$approvedCount++;
				continue;
			}
			if ($response->getDecision() === AgentInteractionResponse::DECISION_SUBMIT) {
				$originalCall = $this->readToolCall($request);
				$metadata = $originalCall->getMetadata();
				$metadata['resumed_from_interaction'] = $request->getId();
				$pendingCalls[] = new AiToolCall($originalCall->getId(), $originalCall->getName(), $response->getInput(), $metadata);
				$submittedCount++;
				continue;
			}
			return $this->releaseFailure($prepared, 'invalid_agent_resume_decision', 'Unsupported resume decision.');
		}

		if ($responses !== []) {
			return $this->releaseFailure(
				$prepared,
				'unknown_agent_resume_response',
				'Resume payload contains responses for unknown interaction requests.'
			);
		}

		$responseSource = $resolution instanceof AgentInteractionResolution ? 'natural_language_ai' : 'explicit';
		$suspensionResolution = new AgentSuspensionResolution(
			$resolvedResponses,
			$responseSource,
			gmdate('c')
		);

		try {
			$this->suspensionRepository->consume($prepared->getClaim(), $suspensionResolution);
		} catch (AgentSuspensionRepositoryException $e) {
			$this->releaseBestEffort($prepared->getClaim());
			return $this->failure(
				'agent_resume_consume_failed',
				$e->getMessage(),
				['reason' => $e->getReason()]
			);
		} catch (\Throwable $e) {
			$this->releaseBestEffort($prepared->getClaim());
			return $this->failure(
				'agent_resume_consume_failed',
				'Agent resume handle could not be consumed.',
				['type' => get_class($e), 'message' => $e->getMessage()]
			);
		}

		// Persist only after the one-time handle was consumed. Never grant an
		// approval for a resume that was rejected or failed its claim.
		try {
			foreach ($chatApprovals as $key => $grant) {
				$this->stateStore->set($key, $grant, 90 * 86400);
			}
		} catch (\Throwable $e) {
			return $this->failure('chat_approval_persistence_failed', 'Conversation approval could not be saved after resume; the tool was not executed.');
		}

		$this->emitInteractionResolved($context, $prepared, $suspensionResolution);

		foreach ($auditEvents as $auditEvent) {
			$this->emitAudit(
				$auditEvent['type'],
				$auditEvent['action'],
				$auditEvent['reason'],
				$context,
				$auditEvent['metadata']
			);
		}

		$modelResults = $context->getVar(AgentToolLoopContextKeys::MODEL_RESULTS);
		$modelResults = is_array($modelResults) ? $modelResults : [];
		if ($resolution instanceof AgentInteractionResolution) {
			$modelMetadata = $resolution->getMetadata()['model_metadata'] ?? null;
			if (is_array($modelMetadata)) {
				$modelResults[] = $modelMetadata;
			}
		}

		return AgentStageResult::patch([
			AgentToolLoopContextKeys::PENDING_TOOL_CALLS => $pendingCalls,
			AgentToolLoopContextKeys::TOOL_RESULTS => $toolResults,
			AgentToolLoopContextKeys::PREAPPROVED_ACTIONS => $preapproved,
			AgentToolLoopContextKeys::ACTIONS => $actions,
			AgentToolLoopContextKeys::SELECTED_TOOL_NAMES => array_values($selectedToolNames),
			AgentToolLoopContextKeys::MODEL_RESULTS => $modelResults,
			AgentToolLoopContextKeys::ACTION_REVIEW_CANDIDATES => [],
			AgentToolLoopContextKeys::INTERACTION_REQUESTS => [],
			AgentToolLoopContextKeys::SUSPENSION => null,
			AgentToolLoopContextKeys::RESUME_HANDLE => '',
			AgentToolLoopContextKeys::SUSPENDED => false,
			AgentToolLoopContextKeys::EXECUTION_STATUS => AgentExecutionStatus::RUNNING,
			AgentToolLoopContextKeys::PHASE => $pendingCalls === []
				? AgentToolLoopContextKeys::PHASE_AFTER_TOOLS
				: AgentToolLoopContextKeys::PHASE_TOOLS
		], [
			'approved' => $approvedCount,
			'denied' => $deniedCount,
			'submitted' => $submittedCount,
			'resume_handle_consumed' => true,
			'response_source' => $responseSource
		]);
	}


	/**
	 * Consumes the outer one-time handle before the already-approved parent
	 * tool call is continued. The original child service validates and consumes
	 * the internal child handle when that tool is resumed.
	 *
	 * @param array<string,mixed> $delegation
	 */
	private function resumeDelegation(PreparedAgentResume $prepared, array $delegation): AgentStageResult {
		$resume = $prepared->getResume();
		$state = $prepared->getSuspension()->getState();
		$calls = $state['pending_tool_calls'] ?? null;
		$call = is_array($calls) ? ($calls[0] ?? null) : null;
		$callId = trim((string)($delegation['call_id'] ?? ''));
		$toolName = trim((string)($delegation['tool_name'] ?? ''));
		$childHandle = trim((string)($delegation['child_resume_handle'] ?? ''));
		if (
			$callId === '' || $toolName === '' || $childHandle === ''
			|| !is_array($call)
			|| trim((string)($call['id'] ?? '')) !== $callId
			|| trim((string)($call['name'] ?? '')) !== $toolName
		) {
			return $this->releaseFailure($prepared, 'invalid_delegated_resume_snapshot', 'Delegated tool call does not match the saved parent suspension.');
		}

		$knownRequests = [];
		foreach ($prepared->getSuspension()->getRequests() as $request) {
			if (!hash_equals($request->getActionFingerprint(), $this->fingerprint->create($request->getAction()))) {
				return $this->releaseFailure($prepared, 'invalid_delegated_resume_snapshot', 'Delegated interaction fingerprint does not match the saved action.');
			}
			$knownRequests[$request->getId()] = $request;
		}

		$responses = $resume->getResponses();
		if ($responses === [] && !$resume->hasResponseText()) {
			return $this->releaseFailure($prepared, 'missing_agent_resume_response', 'Delegated interaction requires an explicit response or response text.');
		}
		$submitted = [];
		foreach ($responses as $response) {
			$id = $response->getRequestId();
			if (!isset($knownRequests[$id]) || isset($submitted[$id])) {
				return $this->releaseFailure($prepared, 'invalid_delegated_resume_response', 'Delegated interaction response is unknown or duplicated.');
			}
			$request = $knownRequests[$id];
			if (
				($response->getDecision() === AgentInteractionResponse::DECISION_APPROVE
					&& $request->getKind() !== AgentInteractionRequest::KIND_APPROVAL)
				|| ($response->getDecision() === AgentInteractionResponse::DECISION_SUBMIT
					&& $request->getKind() === AgentInteractionRequest::KIND_APPROVAL)
			) {
				return $this->releaseFailure($prepared, 'invalid_delegated_resume_decision', 'Delegated interaction decision does not match its request kind.');
			}
			$submitted[$id] = true;
		}
		if ($responses !== [] && count($submitted) !== count($knownRequests)) {
			return $this->releaseFailure($prepared, 'missing_agent_resume_response', 'Every delegated interaction requires an explicit response.');
		}

		$pendingCall = AiToolCall::fromArray($call);
		$metadata = $pendingCall->getMetadata();
		$priorApproval = trim((string)($metadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_APPROVAL_FINGERPRINT] ?? ''));
		$preapproved = [];
		if ($priorApproval !== '') {
			$action = new AgentAction($callId, AgentAction::TYPE_TOOL_CALL, $toolName, $pendingCall->getArguments());
			if (!hash_equals($priorApproval, $this->fingerprint->create($action))) {
				return $this->releaseFailure($prepared, 'invalid_delegated_resume_snapshot', 'Parent tool approval fingerprint was changed.');
			}
			$preapproved[$callId] = $priorApproval;
		}

		$resolution = new AgentSuspensionResolution(
			$responses,
			$responses === [] ? 'delegated_natural_language' : 'delegated_explicit',
			gmdate('c')
		);
		try {
			$this->suspensionRepository->consume($prepared->getClaim(), $resolution);
		} catch (AgentSuspensionRepositoryException $e) {
			$this->releaseBestEffort($prepared->getClaim());
			return $this->failure('agent_resume_consume_failed', $e->getMessage(), ['reason' => $e->getReason()]);
		} catch (\Throwable $e) {
			$this->releaseBestEffort($prepared->getClaim());
			return $this->failure('agent_resume_consume_failed', 'Delegated parent handle could not be consumed.', ['type' => get_class($e)]);
		}

		return AgentStageResult::patch([
			AgentToolLoopContextKeys::DELEGATED_RESUME => [
				'call_id' => $callId,
				'tool_name' => $toolName,
				'resume' => new AgentResume($childHandle, $responses, $resume->getResponseText())
			],
			AgentToolLoopContextKeys::PREAPPROVED_ACTIONS => $preapproved,
			AgentToolLoopContextKeys::INTERACTION_REQUESTS => [],
			AgentToolLoopContextKeys::SUSPENSION => null,
			AgentToolLoopContextKeys::RESUME_HANDLE => '',
			AgentToolLoopContextKeys::SUSPENDED => false,
			AgentToolLoopContextKeys::EXECUTION_STATUS => AgentExecutionStatus::RUNNING,
			AgentToolLoopContextKeys::ACTION_REVIEW_CANDIDATES => [],
			AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_TOOLS
		], [
			'delegated' => true,
			'resume_handle_consumed' => true,
			'response_source' => $responses === [] ? 'natural_language' : 'explicit'
		]);
	}

	/**
	 * @param array<int,mixed> $actions @return array<int,mixed>
	 */
	private function withoutAction(array $actions, string $actionId): array {
		return array_values(array_filter(
			$actions,
			static fn(mixed $action): bool => !($action instanceof AgentAction) || $action->getId() !== $actionId
		));
	}

	private function validateRequestIntegrity(AgentInteractionRequest $request): ?string {
		$computed = $this->fingerprint->create($request->getAction());
		if (!hash_equals($request->getActionFingerprint(), $computed)) {
			return 'Interaction request action fingerprint does not match its action payload: ' . $request->getId();
		}
		try {
			$call = $this->readToolCall($request);
		} catch (\Throwable $exception) {
			return $exception->getMessage();
		}
		$action = $request->getAction();
		if ($call->getId() !== $action->getId() || $call->getName() !== $action->getName() || $call->getArguments() !== $action->getInput()) {
			return 'Interaction request tool call does not match the reviewed action: ' . $request->getId();
		}
		return null;
	}

	private function readToolCall(AgentInteractionRequest $request): AiToolCall {
		$toolCall = $request->getMetadata()['tool_call'] ?? null;
		if (!is_array($toolCall)) {
			throw new \RuntimeException('Interaction request does not contain a resumable tool call: ' . $request->getId());
		}
		return AiToolCall::fromArray($toolCall);
	}

	private function createDeclinedResult(AgentInteractionRequest $request, AgentInteractionResponse $response): AgentToolResult {
		$message = trim($response->getNote());
		if ($message === '') {
			$message = 'The user declined the pending action.';
		}
		return AgentToolResult::failure(
			$request->getAction()->getId(),
			$request->getAction()->getName(),
			$request->getAction()->getInput(),
			'action_declined_by_user',
			$message,
			['interaction_request_id' => $request->getId(), 'user_decision' => $response->toArray()],
			['ok' => false, 'blocked' => true, 'decision' => 'deny', 'reason' => $message, 'action' => $request->getAction()->toArray()]
		);
	}


	private function emitInteractionResolved(
		IAgentContext $context,
		PreparedAgentResume $prepared,
		AgentSuspensionResolution $resolution
	): void {
		$eventCallback = $context->getVar(AgentToolLoopContextKeys::EVENT_CALLBACK);
		if (!is_callable($eventCallback)) {
			return;
		}

		$requests = array_map(
			static fn(AgentInteractionRequest $request): array => $request->toArray(),
			$this->createPublicRequests($prepared->getSuspension()->getRequests())
		);
		$metadata = $prepared->getSuspension()->getMetadata();

		try {
			$eventCallback('agent.interaction.resolved', [
				'id' => $prepared->getSuspension()->getId(),
				'lifecycle' => 'resolved',
				'status' => $prepared->getSuspension()->getStatus(),
				'resume_handle' => $prepared->getResumeHandle(),
				'interaction_requests' => $requests,
				'created_at' => $prepared->getSuspension()->getCreatedAt(),
				'expires_at' => trim((string)($metadata['expires_at'] ?? '')),
				'resolution' => $resolution->toArray()
			]);
		} catch (\Throwable) {
		}
	}

	/**
	 * @param array<string,mixed> $metadata
	 */
	private function emitAudit(
		string $type,
		AgentAction $action,
		string $reason,
		IAgentContext $context,
		array $metadata = []
	): void {
		if (!$this->eventManager instanceof IEventManager) {
			return;
		}
		$trace = $context->getVar(AgentToolLoopContextKeys::TRACE);
		$trace = is_array($trace) ? $trace : [];
		$trace['source'] = 'agent';
		$nodeId = trim((string)($context->getVar(AgentToolLoopContextKeys::NODE_ID) ?? ''));
		if ($nodeId !== '') {
			$trace['node_id'] = $nodeId;
		}

		try {
			$this->eventManager->fire(new MissionBayAgentActionAuditEvent(
				$type,
				$action,
				$reason,
				$trace,
				$metadata
			));
		} catch (\Throwable) {
		}
	}

	private function releaseUnclear(
		IAgentContext $context,
		PreparedAgentResume $prepared,
		AgentInteractionResolution $resolution
	): AgentStageResult {
		$this->releaseBestEffort($prepared->getClaim());
		$status = $prepared->getSuspension()->getStatus();
		$modelResults = $context->getVar(AgentToolLoopContextKeys::MODEL_RESULTS);
		$modelResults = is_array($modelResults) ? $modelResults : [];
		$modelMetadata = $resolution->getMetadata()['model_metadata'] ?? null;
		if (is_array($modelMetadata)) {
			$modelResults[] = $modelMetadata;
		}

		return AgentStageResult::patch([
			AgentToolLoopContextKeys::INTERACTION_REQUESTS => $this->createPublicRequests(
				$prepared->getSuspension()->getRequests()
			),
			AgentToolLoopContextKeys::SUSPENSION => null,
			AgentToolLoopContextKeys::RESUME_HANDLE => $prepared->getResumeHandle(),
			AgentToolLoopContextKeys::EXECUTION_STATUS => $status,
			AgentToolLoopContextKeys::SUSPENDED => true,
			AgentToolLoopContextKeys::COMPLETED => false,
			AgentToolLoopContextKeys::FAILURE_CODE => '',
			AgentToolLoopContextKeys::FAILURE_MESSAGE => '',
			AgentToolLoopContextKeys::FAILURE_DETAIL => [],
			AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_NONE,
			AgentToolLoopContextKeys::MODEL_RESULTS => $modelResults,
			AgentToolLoopContextKeys::PHASE => $status === AgentExecutionStatus::AWAITING_INPUT
				? AgentToolLoopContextKeys::PHASE_AWAITING_INPUT
				: AgentToolLoopContextKeys::PHASE_AWAITING_APPROVAL
		], [
			'resume_resolution' => $resolution->toArray(),
			'resume_handle_consumed' => false
		]);
	}

	/**
	 * @param array<int,AgentInteractionRequest> $requests
	 * @return array<int,AgentInteractionRequest>
	 */
	private function createPublicRequests(array $requests): array {
		$result = [];
		foreach ($requests as $request) {
			if (!$request instanceof AgentInteractionRequest) {
				continue;
			}
			$metadata = $request->getMetadata();
			unset($metadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_SNAPSHOT]);
			$result[] = new AgentInteractionRequest(
				$request->getId(),
				$request->getKind(),
				$request->getAction(),
				$request->getActionFingerprint(),
				$request->getTitle(),
				$request->getMessage(),
				$request->getSummary(),
				$request->getRisk(),
				$metadata
			);
		}
		return $result;
	}

	private function releaseFailure(
		PreparedAgentResume $prepared,
		string $code,
		string $message,
		array $detail = []
	): AgentStageResult {
		$this->releaseBestEffort($prepared->getClaim());
		return $this->failure($code, $message, $detail);
	}

	private function releaseBestEffort(AgentSuspensionClaim $claim): void {
		try {
			$this->suspensionRepository->release($claim);
		} catch (\Throwable) {
		}
	}

	/**
	 * @param array<string,mixed> $detail
	 */
	private function failure(string $code, string $message, array $detail = []): AgentStageResult {
		return AgentStageResult::patch([
			AgentToolLoopContextKeys::FAILURE_CODE => $code,
			AgentToolLoopContextKeys::FAILURE_MESSAGE => $message,
			AgentToolLoopContextKeys::FAILURE_DETAIL => $detail,
			AgentToolLoopContextKeys::EXECUTION_STATUS => AgentExecutionStatus::FAILED,
			AgentToolLoopContextKeys::PHASE => AgentToolLoopContextKeys::PHASE_FAILED,
			AgentToolLoopContextKeys::COMPLETED => false,
			AgentToolLoopContextKeys::SUSPENDED => false
		]);
	}
}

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
use Base3\AssistantFoundation\Api\IAgentEventSink;
use Base3\AssistantFoundation\Api\IAgentSuspensionRepository;
use Base3\AssistantFoundation\Dto\AgentAction;
use Base3\AssistantFoundation\Dto\AgentSuspensionState;
use Base3\AssistantFoundation\Dto\AgentActionReview;
use Base3\AssistantFoundation\Dto\AgentActionDecision;
use Base3\AssistantFoundation\Dto\AgentExecutionStatus;
use Base3\AssistantFoundation\Dto\AgentInteractionRequest;
use Base3\AssistantFoundation\Dto\AgentStageResult;
use Base3\AssistantFoundation\Dto\AgentSuspension;
use Base3\AssistantFoundation\Dto\AgentSuspensionClaim;
use Base3\AssistantFoundation\Dto\AgentSuspensionResolution;
use Base3\AssistantFoundation\Dto\AgentSuspensionScope;
use Base3\AssistantFoundation\Dto\AgentToolResult;
use Base3\AssistantFoundation\Dto\AiToolCall;
use Base3\AssistantFoundation\Exception\AgentSuspensionRepositoryException;
use Base3\CoreFoundation\Event\Api\IEventManager;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Api\IConfirmableAgentTool;
use Base3\MissionBay\Event\MissionBayAgentActionAuditEvent;
use Base3\MissionBay\Orchestrator\AgentActionFingerprint;
use Base3\MissionBay\Exception\AgentSubAgentSuspendedException;
use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys;

/**
 * Converts policy review decisions into a durable, transport-neutral suspension.
 */
final class AgentActionReviewService {

	private AgentMutationCommitGuardService $mutationCommitGuardService;

	public function __construct(
		private readonly AgentActionFingerprint $fingerprint,
		private readonly IAgentSuspensionRepository $suspensionRepository,
		private readonly int $suspensionTtlSeconds = 900,
		?AgentMutationCommitGuardService $mutationCommitGuardService = null,
		private readonly ?IEventManager $eventManager = null
	) {
		$this->mutationCommitGuardService = $mutationCommitGuardService
			?? new AgentMutationCommitGuardService($this->fingerprint, $this->eventManager);
		if ($suspensionTtlSeconds < 1) {
			throw new \InvalidArgumentException('Agent suspension TTL must be greater than zero.');
		}
	}

	/**
	 * Reuses the original commit-guard owner when a previously granted tool
	 * definition permits a new concrete action. The snapshot is still checked
	 * against that exact action immediately before executing the tool.
	 */
	public function prepareReusableApprovedCall(AgentAction $action, AiToolCall $call, IAgentContext $context): AiToolCall {
		$snapshot = $this->mutationCommitGuardService->capture($action, $call, $context);
		if ($snapshot === null) {
			return $call;
		}
		$metadata = $call->getMetadata();
		$metadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_APPROVAL_FINGERPRINT] = $this->fingerprint->create($action);
		$metadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_SNAPSHOT] = $snapshot->toArray();
		return new AiToolCall($call->getId(), $call->getName(), $call->getArguments(), $metadata);
	}

	public function review(IAgentContext $context, array $projectedPatch = []): AgentStageResult {
		if ($this->isCancellationRequested($context)) {
			return $this->cancelled($projectedPatch);
		}

		$candidates = $projectedPatch[AgentToolLoopContextKeys::ACTION_REVIEW_CANDIDATES]
			?? $context->getVar(AgentToolLoopContextKeys::ACTION_REVIEW_CANDIDATES);
		if (!is_array($candidates) || $candidates === []) {
			return AgentStageResult::none();
		}

		$requests = [];
		$suspensionRequests = [];
		$reviewCandidates = [];
		$toolResults = $this->arrayValue($context, AgentToolLoopContextKeys::TOOL_RESULTS, $projectedPatch);
		$preflightRejectionCount = 0;
		$hasInputRequest = false;
		$iteration = (int)($context->getVar(AgentToolLoopContextKeys::ITERATION) ?? 0);
		$suspensionId = $this->createSuspensionId();
		$createdTimestamp = time();
		$createdAt = gmdate('c', $createdTimestamp);
		$expiresAt = gmdate('c', $createdTimestamp + $this->suspensionTtlSeconds);
		foreach ($candidates as $candidate) {
			if (!is_array($candidate)) {
				return $this->failure('invalid_action_review_candidate', 'Action review candidate must be an array.');
			}
			$action = $candidate['action'] ?? null;
			$decision = $candidate['decision'] ?? null;
			$toolCall = $candidate['tool_call'] ?? null;
			if (!$action instanceof AgentAction || !$decision instanceof AgentActionDecision || !$toolCall instanceof AiToolCall) {
				return $this->failure('invalid_action_review_candidate', 'Action review candidate contains invalid runtime objects.');
			}

			$kind = $this->resolveKind($decision);
			if ($kind !== AgentInteractionRequest::KIND_APPROVAL) {
				$hasInputRequest = true;
			}
			$interaction = $decision->getMetadata()['interaction'] ?? [];
			if (!is_array($interaction)) {
				$interaction = [];
			}
			$actionFingerprint = $this->fingerprint->create($action);
			$requestId = 'air-' . substr($actionFingerprint, 0, 16) . '-' . $action->getId();
			$review = $this->buildDefaultReview($action, $decision, $interaction, $kind, $context);
			$risk = trim((string)($interaction['risk'] ?? 'medium'));

			$publicMetadata = [
				'decision' => $decision->toArray(),
				'tool_call' => $toolCall->toArray(),
				'suspension_id' => $suspensionId,
				'created_at' => $createdAt,
				'expires_at' => $expiresAt
			];
			$suspensionMetadata = $publicMetadata;

			if ($kind === AgentInteractionRequest::KIND_APPROVAL) {
				try {
					$commitSnapshot = $this->mutationCommitGuardService->capture($action, $toolCall, $context);
				} catch (\LogicException $e) {
					$toolResults[] = $this->createPreflightRejectedResult($action, $decision, $e, $iteration);
					$preflightRejectionCount++;
					$this->emitPreflightRejectedAudit($action, $e, $context);
					continue;
				} catch (\Throwable $e) {
					return $this->failure(
						'mutation_commit_snapshot_failed',
						$e->getMessage(),
						['type' => get_class($e), 'action_id' => $action->getId()]
					);
				}
				if ($commitSnapshot !== null) {
					try {
						$review = $this->mutationCommitGuardService->getActionReview(
							$action,
							$toolCall,
							$commitSnapshot,
							$context
						);
					} catch (\LogicException $e) {
						$toolResults[] = $this->createPreflightRejectedResult($action, $decision, $e, $iteration);
						$preflightRejectionCount++;
						$this->emitPreflightRejectedAudit($action, $e, $context);
						continue;
					} catch (\Throwable $e) {
						return $this->failure(
							'mutation_action_review_failed',
							$e->getMessage(),
							['type' => get_class($e), 'action_id' => $action->getId()]
						);
					}
					$suspensionMetadata[AgentMutationCommitGuardService::TOOL_CALL_METADATA_SNAPSHOT] = $commitSnapshot->toArray();
				}
			}

			$requestArguments = [
				'id' => $requestId,
				'kind' => $kind,
				'action' => $action,
				'actionFingerprint' => $actionFingerprint,
				'title' => $review->getTitle(),
				'message' => $review->getMessage(),
				'summary' => $review->getSummary(),
				'risk' => $risk !== '' ? $risk : 'medium'
			];
			$requests[] = new AgentInteractionRequest(...$requestArguments, metadata: $publicMetadata);
			$suspensionRequests[] = new AgentInteractionRequest(...$requestArguments, metadata: $suspensionMetadata);
			$reviewCandidates[] = $candidate;
		}

		$projectedPatch[AgentToolLoopContextKeys::ACTION_REVIEW_CANDIDATES] = $reviewCandidates;
		$projectedPatch[AgentToolLoopContextKeys::TOOL_RESULTS] = $toolResults;
		if ($requests === []) {
			$pendingToolCalls = $this->arrayValue($context, AgentToolLoopContextKeys::PENDING_TOOL_CALLS, $projectedPatch);
			return AgentStageResult::patch(array_merge($projectedPatch, [
				AgentToolLoopContextKeys::INTERACTION_REQUESTS => [],
				AgentToolLoopContextKeys::SUSPENSION => null,
				AgentToolLoopContextKeys::RESUME_HANDLE => '',
				AgentToolLoopContextKeys::EXECUTION_STATUS => AgentExecutionStatus::RUNNING,
				AgentToolLoopContextKeys::SUSPENDED => false,
				AgentToolLoopContextKeys::PHASE => $pendingToolCalls === []
					? AgentToolLoopContextKeys::PHASE_AFTER_TOOLS
					: AgentToolLoopContextKeys::PHASE_TOOLS,
				AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_NONE
			]), [
				'preflight_rejection_count' => $preflightRejectionCount
			]);
		}

		$status = $hasInputRequest
			? AgentExecutionStatus::AWAITING_INPUT
			: AgentExecutionStatus::AWAITING_APPROVAL;
		$scopeId = AgentSuspensionScope::forConversation(
			trim((string)($context->getVar('conversation_channel_id') ?? '')),
			trim((string)($context->getVar('conversation_id') ?? '')),
			trim((string)($context->getVar('agent_suspension_subject') ?? ''))
		);
		$suspension = new AgentSuspension(
			id: $suspensionId,
			status: $status,
			requests: $suspensionRequests,
			state: $this->createSnapshot($context, $projectedPatch),
			createdAt: $createdAt,
			metadata: [
				'node_id' => (string)($context->getVar(AgentToolLoopContextKeys::NODE_ID) ?? ''),
				'iteration' => (int)($context->getVar(AgentToolLoopContextKeys::ITERATION) ?? 0),
				'created_at' => $createdAt,
				'expires_at' => $expiresAt
			],
			scopeId: $scopeId !== '' ? $scopeId : $suspensionId
		);

		if ($this->isCancellationRequested($context)) {
			return $this->cancelled($projectedPatch);
		}

		try {
			$resumeHandle = $this->suspensionRepository->create($suspension, $this->suspensionTtlSeconds);
		} catch (AgentSuspensionRepositoryException $e) {
			return $this->failure(
				'suspension_persistence_failed',
				$e->getMessage(),
				['reason' => $e->getReason()]
			);
		} catch (\Throwable $e) {
			return $this->failure(
				'suspension_persistence_failed',
				'Agent suspension could not be persisted.',
				['type' => get_class($e), 'message' => $e->getMessage()]
			);
		}

		if ($this->isCancellationRequested($context)) {
			$this->consumeCancelledSuspension($resumeHandle);
			return $this->cancelled($projectedPatch);
		}

		foreach ($requests as $request) {
			if ($request->getKind() !== AgentInteractionRequest::KIND_APPROVAL) {
				continue;
			}
			$this->emitAudit(
				MissionBayAgentActionAuditEvent::TYPE_APPROVAL_REQUESTED,
				$request->getAction(),
				$request->getMessage(),
				$context,
				[
					'interaction_request_id' => $request->getId(),
					'suspension_id' => $suspension->getId(),
					'risk' => $request->getRisk()
				]
			);
		}

		return AgentStageResult::patch(array_merge($projectedPatch, [
			AgentToolLoopContextKeys::INTERACTION_REQUESTS => $requests,
			AgentToolLoopContextKeys::SUSPENSION => null,
			AgentToolLoopContextKeys::RESUME_HANDLE => $resumeHandle,
			AgentToolLoopContextKeys::EXECUTION_STATUS => $status,
			AgentToolLoopContextKeys::SUSPENDED => true,
			AgentToolLoopContextKeys::PHASE => $status === AgentExecutionStatus::AWAITING_INPUT
				? AgentToolLoopContextKeys::PHASE_AWAITING_INPUT
				: AgentToolLoopContextKeys::PHASE_AWAITING_APPROVAL,
			AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_NONE
		]), [
			'suspension_id' => $suspension->getId(),
			'status' => $status,
			'request_count' => count($requests),
			'preflight_rejection_count' => $preflightRejectionCount,
			'ttl_seconds' => $this->suspensionTtlSeconds
		]);
	}


	/**
	 * Persists the already-reviewed parent tool batch when a delegated agent pauses.
	 * The child keeps the authoritative approval snapshot; only the outermost
	 * handle is returned to the current caller.
	 *
	 * @param array<string,mixed> $projectedPatch
	 */
	public function suspendDelegation(
		IAgentContext $context,
		AgentSubAgentSuspendedException $delegation,
		AiToolCall $call,
		array $projectedPatch
	): AgentStageResult {
		if ($this->isCancellationRequested($context)) {
			return $this->cancelled($projectedPatch);
		}

		$child = $delegation->getSuspension();
		$requests = $child->getInteractionRequests();
		if ($requests === [] || trim($child->getResumeHandle()) === '') {
			return $this->failure('invalid_delegated_suspension', 'Sub-agent did not return a resumable interaction.');
		}
		foreach ($requests as $request) {
			if (!$request instanceof AgentInteractionRequest) {
				return $this->failure('invalid_delegated_suspension', 'Sub-agent returned an invalid interaction request.');
			}
			if (!hash_equals($request->getActionFingerprint(), $this->fingerprint->create($request->getAction()))) {
				return $this->failure('invalid_delegated_suspension', 'Sub-agent interaction fingerprint is invalid.');
			}
		}

		$now = time();
		$ttl = $this->suspensionTtlSeconds;
		$childExpiry = trim($delegation->getExpiresAt());
		if ($childExpiry !== '') {
			$expiry = strtotime($childExpiry);
			if ($expiry === false || $expiry <= $now) {
				return $this->failure('delegated_suspension_expired', 'Sub-agent interaction has expired.');
			}
			$ttl = min($ttl, $expiry - $now);
		}

		$id = $this->createSuspensionId();
		$createdAt = gmdate('c', $now);
		$expiresAt = gmdate('c', $now + $ttl);
		$publicRequests = [];
		foreach ($requests as $request) {
			$publicRequests[] = new AgentInteractionRequest(
				$request->getId(),
				$request->getKind(),
				$request->getAction(),
				$request->getActionFingerprint(),
				$request->getTitle(),
				$request->getMessage(),
				$request->getSummary(),
				$request->getRisk(),
				[
					'suspension_id' => $id,
					'created_at' => $createdAt,
					'expires_at' => $expiresAt
				]
			);
		}

		$state = $this->createSnapshot($context, $projectedPatch);
		$state['delegated_resume'] = [
			'call_id' => $call->getId(),
			'tool_name' => $call->getName(),
			'child_resume_handle' => $child->getResumeHandle()
		];
		$scope = AgentSuspensionScope::forConversation(
			trim((string)($context->getVar('conversation_channel_id') ?? '')),
			trim((string)($context->getVar('conversation_id') ?? '')),
			trim((string)($context->getVar('agent_suspension_subject') ?? ''))
		);
		$suspension = new AgentSuspension(
			$id,
			$child->getStatus(),
			$publicRequests,
			$state,
			$createdAt,
			[
				'node_id' => (string)($context->getVar(AgentToolLoopContextKeys::NODE_ID) ?? ''),
				'iteration' => (int)($context->getVar(AgentToolLoopContextKeys::ITERATION) ?? 0),
				'created_at' => $createdAt,
				'expires_at' => $expiresAt
			],
			$scope !== '' ? $scope : $id
		);

		try {
			$resumeHandle = $this->suspensionRepository->create($suspension, $ttl);
		} catch (AgentSuspensionRepositoryException $e) {
			return $this->failure('suspension_persistence_failed', $e->getMessage(), ['reason' => $e->getReason()]);
		} catch (\Throwable $e) {
			return $this->failure('suspension_persistence_failed', 'Delegated suspension could not be persisted.', ['type' => get_class($e)]);
		}

		if ($this->isCancellationRequested($context)) {
			$this->consumeCancelledSuspension($resumeHandle);
			return $this->cancelled($projectedPatch);
		}

		$status = $child->getStatus();
		return AgentStageResult::patch(array_merge($projectedPatch, [
			AgentToolLoopContextKeys::INTERACTION_REQUESTS => $publicRequests,
			AgentToolLoopContextKeys::SUSPENSION => null,
			AgentToolLoopContextKeys::RESUME_HANDLE => $resumeHandle,
			AgentToolLoopContextKeys::EXECUTION_STATUS => $status,
			AgentToolLoopContextKeys::SUSPENDED => true,
			AgentToolLoopContextKeys::PHASE => $status === AgentExecutionStatus::AWAITING_INPUT
				? AgentToolLoopContextKeys::PHASE_AWAITING_INPUT
				: AgentToolLoopContextKeys::PHASE_AWAITING_APPROVAL,
			AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_NONE,
			AgentToolLoopContextKeys::DELEGATED_RESUME => null
		]), [
			'suspension_id' => $id,
			'status' => $status,
			'request_count' => count($publicRequests),
			'delegated' => true,
			'ttl_seconds' => $ttl
		]);
	}

	private function consumeCancelledSuspension(string $resumeHandle): void {
		$claim = $this->suspensionRepository->claim($resumeHandle);
		try {
			$this->suspensionRepository->consume(
				$claim,
				new AgentSuspensionResolution([], 'user_cancellation', gmdate('c'))
			);
		}
		catch (\Throwable $exception) {
			$this->releaseCancellationClaim($claim);
			throw $exception;
		}
	}

	private function releaseCancellationClaim(AgentSuspensionClaim $claim): void {
		try {
			$this->suspensionRepository->release($claim);
		}
		catch (\Throwable) {
		}
	}

	private function createPreflightRejectedResult(
		AgentAction $action,
		AgentActionDecision $decision,
		\Throwable $exception,
		int $iteration
	): AgentToolResult {
		$message = trim($exception->getMessage());
		if ($message === '') {
			$message = 'Mutation preflight rejected the proposed action.';
		}

		return AgentToolResult::failure(
			$action->getId(),
			$action->getName(),
			$action->getInput(),
			'mutation_preflight_rejected',
			$message,
			[
				'iteration' => $iteration,
				'action' => $action->toArray(),
				'action_decision' => $decision->toArray(),
				'exception_type' => get_class($exception),
				'blocked_before_approval' => true,
				'blocked_before_execution' => true
			],
			[
				'ok' => false,
				'blocked' => true,
				'phase' => 'preflight',
				'error_code' => 'mutation_preflight_rejected',
				'error' => $message
			]
		);
	}

	private function emitPreflightRejectedAudit(
		AgentAction $action,
		\Throwable $exception,
		IAgentContext $context
	): void {
		$message = trim($exception->getMessage());
		if ($message === '') {
			$message = 'Mutation preflight rejected the proposed action.';
		}

		$this->emitAudit(
			MissionBayAgentActionAuditEvent::TYPE_PREFLIGHT_REJECTED,
			$action,
			$message,
			$context,
			[
				'error_code' => 'mutation_preflight_rejected',
				'exception_type' => get_class($exception),
				'blocked_before_approval' => true,
				'blocked_before_execution' => true
			]
		);
	}

	/**
	 * Builds a deterministic review for actions that do not use the guarded
	 * mutation contract. Guarded mutation tools replace this review with their
	 * domain-specific AgentActionReview based on the captured snapshot.
	 *
	 * @param array<string,mixed> $interaction
	 */
	private function buildDefaultReview(
		AgentAction $action,
		AgentActionDecision $decision,
		array $interaction,
		string $kind,
		IAgentContext $context
	): AgentActionReview {
		$definition = $this->findToolDefinition($action->getName(), $context);
		$function = is_array($definition['function'] ?? null) ? $definition['function'] : $definition;
		$function = is_array($function) ? $function : [];

		$baseTitle = trim((string)(
			$definition['label']
			?? $function['title']
			?? $function['name']
			?? $action->getName()
		));
		$toolReview = $this->buildToolProvidedReview($action, $context);

		$title = trim((string)($interaction['title'] ?? ''));
		if ($title === '' && is_array($toolReview)) {
			$title = trim((string)($toolReview['title'] ?? ''));
		}
		if ($title === '') {
			$title = $kind === AgentInteractionRequest::KIND_APPROVAL
				? 'Confirm: ' . ($baseTitle !== '' ? $baseTitle : 'Tool action')
				: ($baseTitle !== '' ? $baseTitle : 'Review tool action');
		}

		$message = trim((string)($interaction['message'] ?? ''));
		if ($message === '' && is_array($toolReview)) {
			$message = trim((string)($toolReview['message'] ?? ''));
		}
		if ($message === '') {
			$message = trim($decision->getReason());
		}
		if ($message === '') {
			$message = 'Explicit user input is required before this action may continue.';
		}

		$summary = is_array($interaction['summary'] ?? null)
			? $interaction['summary']
			: (is_array($toolReview['summary'] ?? null)
				? $toolReview['summary']
				: $this->buildSchemaSummary($action, $function));

		return new AgentActionReview($title, $message, $summary);
	}

	/**
	 * @return ?array<string,mixed>
	 */
	private function buildToolProvidedReview(AgentAction $action, IAgentContext $context): ?array {
		$tool = $this->findTool($action->getName(), $context);
		if (!$tool instanceof IConfirmableAgentTool) {
			return null;
		}

		$review = $tool->getConfirmationRequest($action->getName(), $action->getInput(), $context);
		return is_array($review) ? $review : null;
	}

	private function findTool(string $toolName, IAgentContext $context): ?IAgentTool {
		$tools = $context->getVar(AgentToolLoopContextKeys::TOOLS);
		if (!is_array($tools)) {
			return null;
		}

		foreach ($tools as $tool) {
			if (!$tool instanceof IAgentTool) {
				continue;
			}
			foreach ($tool->getToolDefinitions() as $definition) {
				if (!is_array($definition)) {
					continue;
				}
				$function = is_array($definition['function'] ?? null) ? $definition['function'] : $definition;
				if (trim((string)($function['name'] ?? '')) === $toolName) {
					return $tool;
				}
			}
		}

		return null;
	}

	/**
	 * @param array<string,mixed> $function @return array<string,mixed>
	 */
	private function buildSchemaSummary(AgentAction $action, array $function): array {
		$parameters = is_array($function['parameters'] ?? null) ? $function['parameters'] : [];
		$properties = is_array($parameters['properties'] ?? null) ? $parameters['properties'] : [];
		$summary = [];
		foreach ($action->getInput() as $key => $value) {
			$property = is_array($properties[$key] ?? null) ? $properties[$key] : [];
			$label = trim((string)($property['title'] ?? ''));
			$summary[$label !== '' ? $label : $this->humanizeName((string)$key)] = $this->formatSummaryValue($value);
		}

		return $summary !== []
			? $summary
			: ['Action' => $this->humanizeName($action->getName())];
	}

	private function formatSummaryValue(mixed $value): mixed {
		if ($value === null) {
			return 'Not specified';
		}
		if (is_bool($value)) {
			return $value ? 'Yes' : 'No';
		}
		if (is_scalar($value)) {
			return (string)$value;
		}
		if (is_array($value) && array_is_list($value)) {
			$scalars = array_filter($value, static fn(mixed $entry): bool => is_scalar($entry) || $entry === null);
			if (count($scalars) === count($value)) {
				return implode(', ', array_map(fn(mixed $entry): string => (string)$this->formatSummaryValue($entry), $value));
			}
		}

		$json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		return is_string($json) ? $json : get_debug_type($value);
	}

	private function humanizeName(string $name): string {
		$name = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $name) ?? $name;
		$name = str_replace(['_', '-', '.'], ' ', $name);
		$name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
		return $name === '' ? 'Value' : ucfirst($name);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function findToolDefinition(string $toolName, IAgentContext $context): array {
		$definitions = $context->getVar(AgentToolLoopContextKeys::TOOL_DEFINITIONS);
		if (!is_array($definitions)) {
			return [];
		}
		foreach ($definitions as $definition) {
			if (!is_array($definition)) {
				continue;
			}
			$function = is_array($definition['function'] ?? null) ? $definition['function'] : $definition;
			if (trim((string)($function['name'] ?? '')) === $toolName) {
				return $definition;
			}
		}
		return [];
	}

	private function resolveKind(AgentActionDecision $decision): string {
		return match($decision->getDecision()) {
			AgentActionDecision::DECISION_REQUIRE_APPROVAL => AgentInteractionRequest::KIND_APPROVAL,
			AgentActionDecision::DECISION_REQUIRE_CLARIFICATION => AgentInteractionRequest::KIND_CLARIFICATION,
			AgentActionDecision::DECISION_REQUIRE_DRY_RUN => AgentInteractionRequest::KIND_DRY_RUN,
			default => throw new \RuntimeException('Unsupported action review decision: ' . $decision->getDecision())
		};
	}

	/**
	 * @return array<string,mixed>
	 */
	private function createSnapshot(IAgentContext $context, array $projectedPatch): array {
		return [
			'orchestrator_profile' => (string)($context->getVar(AgentToolLoopContextKeys::ORCHESTRATOR_PROFILE) ?? ''),
			'iteration' => (int)($context->getVar(AgentToolLoopContextKeys::ITERATION) ?? 0),
			'call_index' => (int)($projectedPatch[AgentToolLoopContextKeys::CALL_INDEX] ?? $context->getVar(AgentToolLoopContextKeys::CALL_INDEX) ?? 0),
			'messages' => $this->arrayValue($context, AgentToolLoopContextKeys::MESSAGES, $projectedPatch),
			'pending_tool_calls' => $this->mapObjects($this->arrayValue($context, AgentToolLoopContextKeys::PENDING_TOOL_CALLS, $projectedPatch), AiToolCall::class),
			'actions' => $this->mapObjects($this->arrayValue($context, AgentToolLoopContextKeys::ACTIONS, $projectedPatch), AgentAction::class),
			'action_decisions' => $this->mapObjects($this->arrayValue($context, AgentToolLoopContextKeys::ACTION_DECISIONS, $projectedPatch), AgentActionDecision::class),
			'program_state' => $this->arrayValue($context, AgentToolLoopContextKeys::PROGRAM_STATE, $projectedPatch),
			'tool_results' => $this->mapObjects($this->arrayValue($context, AgentToolLoopContextKeys::TOOL_RESULTS, $projectedPatch), AgentToolResult::class),
			'observations' => $this->mapObjects($this->arrayValue($context, AgentToolLoopContextKeys::OBSERVATIONS, $projectedPatch), AgentToolResult::class),
			'executed_tool_calls' => $this->arrayValue($context, AgentToolLoopContextKeys::EXECUTED_TOOL_CALLS, $projectedPatch),
			'tool_call_indexes' => $this->arrayValue($context, AgentToolLoopContextKeys::TOOL_CALL_INDEXES, $projectedPatch),
			'model_results' => $this->arrayValue($context, AgentToolLoopContextKeys::MODEL_RESULTS, $projectedPatch),
			'model_decision_assessments' => $this->arrayValue($context, AgentToolLoopContextKeys::MODEL_DECISION_ASSESSMENTS, $projectedPatch),
			'selected_tool_names' => $this->arrayValue($context, AgentToolLoopContextKeys::SELECTED_TOOL_NAMES, $projectedPatch),
			'capability_selection_applied' => $this->boolValue($context, AgentToolLoopContextKeys::CAPABILITY_SELECTION_APPLIED, $projectedPatch)
		];
	}

	/**
	 * @return array<int,mixed>
	 */
	private function arrayValue(IAgentContext $context, string $key, array $projectedPatch = []): array {
		$value = array_key_exists($key, $projectedPatch)
			? $projectedPatch[$key]
			: $context->getVar($key);
		return is_array($value) ? $value : [];
	}

	private function boolValue(IAgentContext $context, string $key, array $projectedPatch = []): bool {
		$value = array_key_exists($key, $projectedPatch)
			? $projectedPatch[$key]
			: $context->getVar($key);
		return $value === true;
	}

	/**
	 * @param array<int,mixed> $values @return array<int,array<string,mixed>>
	 */
	private function mapObjects(array $values, string $class): array {
		$result = [];
		foreach ($values as $value) {
			if ($value instanceof $class && method_exists($value, 'toArray')) {
				$result[] = $value->toArray();
			}
		}
		return $result;
	}


	/**
	 * @param array<string,mixed> $projectedPatch
	 */
	private function cancelled(array $projectedPatch): AgentStageResult {
		return AgentStageResult::patch(array_merge($projectedPatch, [
			AgentToolLoopContextKeys::ACTION_REVIEW_CANDIDATES => [],
			AgentToolLoopContextKeys::INTERACTION_REQUESTS => [],
			AgentToolLoopContextKeys::SUSPENSION => null,
			AgentToolLoopContextKeys::RESUME_HANDLE => '',
			AgentToolLoopContextKeys::PENDING_TOOL_CALLS => [],
			AgentToolLoopContextKeys::EXECUTION_STATUS => AgentExecutionStatus::CANCELLED,
			AgentToolLoopContextKeys::SUSPENDED => false,
			AgentToolLoopContextKeys::FINAL_RESPONSE_MODE => AgentToolLoopContextKeys::FINAL_RESPONSE_NONE,
			AgentToolLoopContextKeys::COMPLETED => false,
			AgentToolLoopContextKeys::FAILURE_CODE => '',
			AgentToolLoopContextKeys::FAILURE_MESSAGE => '',
			AgentToolLoopContextKeys::FAILURE_DETAIL => []
		]));
	}

	private function isCancellationRequested(IAgentContext $context): bool {
		$sink = $context->getVar(IAgentEventSink::CONTEXT_KEY);

		return $sink instanceof IAgentEventSink && $sink->isCancelled();
	}

	private function createSuspensionId(): string {
		try {
			return 'agent-susp-' . bin2hex(random_bytes(16));
		} catch (\Throwable) {
			return 'agent-susp-' . sha1(uniqid('', true));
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
			AgentToolLoopContextKeys::COMPLETED => false
		]);
	}
}

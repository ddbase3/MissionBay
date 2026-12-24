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

namespace Base3\MissionBay\Service;

use Base3\AssistantFoundation\Api\IAgentEventSink;
use Base3\AssistantFoundation\Api\IAgentRuntimeService;
use Base3\AssistantFoundation\Dto\AgentExecutionRequest;
use Base3\AssistantFoundation\Dto\AgentExecutionResult;
use Base3\AssistantFoundation\Dto\AgentConversationRequest;
use Base3\MissionBay\Dto\WorkspaceBinding;
use Base3\AssistantFoundation\Dto\AgentResume;
use Base3\AssistantFoundation\Dto\AgentSuspensionScope;
use Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository;
use Base3\MissionBay\Orchestrator\Service\AgentActionResumeService;
use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys;
use Base3\MissionBay\Api\IAgentContextFactory;
use Base3\MissionBay\Api\IAgentFlowCompiler;
use Base3\MissionBay\Api\IAgentFlowFactory;
use Base3\MissionBay\Api\IAgentStateContext;

/**
 * MissionBay implementation of the transport-neutral agent execution service.
 */
final class AgentExecutionService implements IAgentRuntimeService {

	private const ASSISTANT_NODE_ID = 'assistant';
	private const CANONICAL_USER_INPUT = 'prompt';
	private const LEGACY_USER_INPUT = 'user';
	private const CANONICAL_RESUME_INPUT = 'resume';
	private const CANONICAL_MODE_INPUT = 'mode';

	public function __construct(
		private readonly IAgentContextFactory $contextFactory,
		private readonly IAgentFlowFactory $flowFactory,
		private readonly IAgentFlowCompiler $flowCompiler,
		private readonly AgentActionResumeService $actionResumeService,
		private readonly AgentConversationService $conversationService
	) {}

	public static function getName(): string {
		return 'agentexecutionservice';
	}

	public static function getRuntimeId(): string {
		return 'missionbay';
	}

	public static function getRuntimeLabel(): string {
		return 'MissionBay';
	}

	public static function getRuntimeDescription(): string {
		return 'Executes declarative MissionBay agent flows, profiles, memory and tools.';
	}

	public static function getDefaultPriority(): int {
		return 100;
	}

	public function execute(
		AgentExecutionRequest $request,
		?IAgentEventSink $eventSink = null
	): AgentExecutionResult {
		$agentConfiguration = $request->getAgentConfiguration();
		$inputs = $this->normalizeInputs($request->getInputs());
		$preparedResume = null;
		$context = null;
		$contextVars = $request->getContext();
		try {
			if (AgentOrchestratorProfileRepository::resolveProfileId((string)($agentConfiguration['orchestrator_profile'] ?? '')) === AgentOrchestratorProfileRepository::AUTO_PROFILE_ID
				&& !empty($inputs[self::CANONICAL_RESUME_INPUT])) {
				$resume = AgentResume::fromArray($inputs[self::CANONICAL_RESUME_INPUT]);
				$preparedResume = $this->actionResumeService->prepare($resume);
				$suspension = $preparedResume->getSuspension();
				$scope = AgentSuspensionScope::forConversation(
					trim((string)($contextVars['conversation_channel_id'] ?? '')),
					trim((string)($contextVars['conversation_id'] ?? '')),
					trim((string)($contextVars['agent_suspension_subject'] ?? ''))
				);
				if ($scope !== '' && !hash_equals($suspension->getScopeId(), $scope)) {
					throw new \RuntimeException('Agent resume does not belong to the current conversation scope.');
				}
				$profileId = (string)($suspension->getState()['orchestrator_profile'] ?? '');
				if ($profileId === '' || $profileId === AgentOrchestratorProfileRepository::AUTO_PROFILE_ID) {
					throw new \RuntimeException('The suspension has no resolved orchestrator profile. Select its original profile explicitly to resume.');
				}
				// Only the local compilation choice is pinned. Current resources and policies
				// remain authoritative and the stored auto configuration is never changed.
				$agentConfiguration['orchestrator_profile'] = $profileId;
			}
			$compilation = $this->flowCompiler->compile($agentConfiguration);
			[$effectiveFlow, $executionWarnings] = $this->prepareFlowForInputs(
				$compilation->getFlow(),
				$inputs
			);
			if (($agentConfiguration['workspace_service'] ?? '') !== '') {
				$binding = $contextVars[WorkspaceBinding::CONTEXT_KEY] ?? null;
				if ($binding instanceof WorkspaceBinding) {
					if ($binding->workspace->sandbox->serviceId !== $agentConfiguration['workspace_service']) {
						throw new \RuntimeException('Host workspace does not match configured provider.');
					}
				} else {
					$conversationRequest = new AgentConversationRequest($agentConfiguration, $contextVars);
					$contextVars[WorkspaceBinding::CONTEXT_KEY] = ($inputs[self::CANONICAL_MODE_INPUT] ?? '') === 'scheduled_agent'
						? $this->conversationService->bindScheduledWorkspace($conversationRequest)
						: $this->conversationService->bindWorkspace($conversationRequest, (string)($contextVars['conversation_id'] ?? ''));
				}
			}
			[$flow, $context] = $this->createFlow($effectiveFlow, $contextVars, $eventSink);
			if ($preparedResume !== null) {
				$context->setVar(AgentToolLoopContextKeys::RESUME, $preparedResume);
			}
			$output = $flow->run($inputs);
			$agentResult = $context instanceof IAgentStateContext ? $context->getResult() : null;

			return new AgentExecutionResult(
				$output,
				array_values(array_unique(array_merge($compilation->getWarnings(), $executionWarnings))),
				$agentResult
			);
		} finally {
			if ($preparedResume !== null) {
				if ($context !== null) {
					$context->forgetVar(AgentToolLoopContextKeys::RESUME);
				}
				// Release is ownership-checked by the existing repository and leaves consumed handles intact.
				$this->actionResumeService->release($preparedResume);
			}
		}
	}

	/**
	 * @param array<string,mixed> $effectiveFlow
	 * @param array<string,mixed> $contextVars
	 * @return array{0:mixed,1:\Base3\AssistantFoundation\Api\IAgentContext}
	 */
	private function createFlow(
		array $effectiveFlow,
		array $contextVars,
		?IAgentEventSink $eventSink
	): array {
		$context = $this->contextFactory->createContext();

		foreach ($contextVars as $key => $value) {
			if (!is_string($key) && !is_int($key)) {
				continue;
			}
			$key = trim((string)$key);
			if ($key === '' || $key === AgentToolLoopContextKeys::RESUME || $key === AgentToolLoopContextKeys::ORCHESTRATOR_PROFILE) {
				continue;
			}
			$context->setVar($key, $value);
		}

		if ($eventSink !== null) {
			$context->setVar(IAgentEventSink::CONTEXT_KEY, $eventSink);
		}

		return [
			$this->flowFactory->createFromArray('strictflow', $effectiveFlow, $context),
			$context
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function normalizeInputs(array $inputs): array {
		if (!array_key_exists(self::CANONICAL_USER_INPUT, $inputs) && array_key_exists(self::LEGACY_USER_INPUT, $inputs)) {
			$inputs[self::CANONICAL_USER_INPUT] = $inputs[self::LEGACY_USER_INPUT];
		}
		unset($inputs[self::LEGACY_USER_INPUT]);
		return $inputs;
	}

	/**
	 * @param array<string,mixed> $flow
	 * @param array<string,mixed> $inputs
	 * @return array{0:array<string,mixed>,1:array<int,string>}
	 */
	private function prepareFlowForInputs(array $flow, array $inputs): array {
		$warnings = [];

		if (array_key_exists(self::CANONICAL_MODE_INPUT, $inputs)) {
			[$flow, $modeWarnings] = $this->ensureAssistantInputConnection(
				$flow,
				self::ASSISTANT_NODE_ID,
				self::CANONICAL_MODE_INPUT
			);
			$warnings = array_merge($warnings, $modeWarnings);
		}

		if (array_key_exists(self::CANONICAL_RESUME_INPUT, $inputs)) {
			[$flow, $resumeWarnings] = $this->ensureAssistantInputConnection(
				$flow,
				self::ASSISTANT_NODE_ID,
				self::CANONICAL_RESUME_INPUT
			);
			$warnings = array_merge($warnings, $resumeWarnings);
		}

		return [$flow, array_values(array_unique($warnings))];
	}

	/**
	 * @param array<string,mixed> $flow
	 * @return array{0:array<string,mixed>,1:array<int,string>}
	 */
	private function ensureAssistantInputConnection(
		array $flow,
		string $assistantNodeId,
		string $inputName
	): array {
		$nodeIndex = $this->findAssistantNodeIndex($flow, $assistantNodeId);
		if ($nodeIndex === null || !isset($flow['nodes'][$nodeIndex]) || !is_array($flow['nodes'][$nodeIndex])) {
			return [$flow, ['Assistant node not found for input connection: ' . $inputName]];
		}

		$targetNodeId = trim((string)($flow['nodes'][$nodeIndex]['id'] ?? ''));
		if ($targetNodeId === '') {
			return [$flow, ['Assistant node has no id for input connection: ' . $inputName]];
		}

		if (!isset($flow['connections']) || !is_array($flow['connections'])) {
			$flow['connections'] = [];
		}

		foreach ($flow['connections'] as $connection) {
			if (!is_array($connection)) {
				continue;
			}
			if (
				(string)($connection['from'] ?? '') === '__input__'
				&& (string)($connection['output'] ?? '') === $inputName
				&& (string)($connection['to'] ?? '') === $targetNodeId
				&& (string)($connection['input'] ?? '') === $inputName
			) {
				return [$flow, []];
			}
		}

		$flow['connections'][] = [
			'from' => '__input__',
			'output' => $inputName,
			'to' => $targetNodeId,
			'input' => $inputName
		];

		return [$flow, []];
	}

	/**
	 * @param array<string,mixed> $flow
	 */
	private function findAssistantNodeIndex(array $flow, string $assistantNodeId): ?int {
		foreach ($flow['nodes'] ?? [] as $index => $node) {
			if (!is_array($node)) {
				continue;
			}
			if ((string)($node['id'] ?? '') === $assistantNodeId) {
				return (int)$index;
			}
		}
		return null;
	}
}

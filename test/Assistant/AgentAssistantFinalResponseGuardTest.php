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

namespace Base3\MissionBay\Test\Assistant;

use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\AssistantFoundation\Dto\AiChatResult;
use Base3\AssistantFoundation\Dto\AgentToolResult;
use Base3\AssistantFoundation\Dto\AiResultMetadata;
use Base3\AssistantFoundation\Dto\AiToolCall;
use Base3\MissionBay\Dto\Assistant\AgentAssistantTurnResult;
use Base3\MissionBay\Dto\Orchestrator\AgentModelDecisionAssessment;
use Base3\MissionBay\Orchestrator\AgentToolOrchestratorResult;
use Base3\MissionBay\Service\Assistant\AgentAssistantFinalResponseService;
use Base3\MissionBay\Service\Assistant\AgentAssistantMessageFactory;
use PHPUnit\Framework\TestCase;

final class AgentAssistantFinalResponseGuardTest extends TestCase {

	public function testDirectResponseReplacesUnsupportedMutationSuccessClaim(): void {
		$model = new FinalResponseGuardChatModel(
			completeResults: [
				new AiChatResult(
					'Das ReadSpeaker-Plugin ist jetzt deaktiviert.',
					[],
					new AiResultMetadata('final_response', 'test', 'draft')
				),
				$this->replacementVerdict('Die Deaktivierung wurde nicht durchgeführt, weil kein Änderungs-Tool erfolgreich ausgeführt wurde.')
			]
		);
		$service = new AgentAssistantFinalResponseService(new AgentAssistantMessageFactory());

		$content = $service->createDirectResponse($model, $this->turnResult());

		$this->assertSame('Die Deaktivierung wurde nicht durchgeführt, weil kein Änderungs-Tool erfolgreich ausgeführt wurde.', $content);
		$this->assertSame(2, $model->getCompleteCalls());
	}

	public function testDirectResponseUsesSuccessfulMutationEvidenceAndResult(): void {
		$model = new FinalResponseGuardChatModel(
			completeResults: [
				new AiChatResult(
					'WebDAV ist deaktiviert.',
					[],
					new AiResultMetadata('final_response', 'test', 'draft')
				),
				$this->acceptVerdict()
			]
		);
		$service = new AgentAssistantFinalResponseService(new AgentAssistantMessageFactory());

		$content = $service->createDirectResponse($model, $this->successfulMutationTurnResult());

		$this->assertSame('WebDAV ist deaktiviert.', $content);
		$this->assertSame(2, $model->getCompleteCalls());
	}

	public function testStreamingResponseBuffersDraftUntilMutationGuardCompletes(): void {
		$model = new FinalResponseGuardChatModel(
			completeResults: [
				$this->replacementVerdict('Die Deaktivierung wurde nicht durchgeführt.')
			],
			streamResult: new AiChatResult(
				'Das ReadSpeaker-Plugin ist jetzt deaktiviert.',
				[],
				new AiResultMetadata('final_response', 'test', 'stream')
			)
		);
		$service = new AgentAssistantFinalResponseService(new AgentAssistantMessageFactory());
		$chunks = [];

		$content = $service->createStreamingResponse(
			$model,
			$this->turnResult(),
			static function(string $chunk) use (&$chunks): void { $chunks[] = $chunk; }
		);

		$this->assertSame('Die Deaktivierung wurde nicht durchgeführt.', $content);
		$this->assertSame(['Die Deaktivierung wurde nicht durchgeführt.'], $chunks);
		$this->assertSame(1, $model->getCompleteCalls());
		$this->assertSame(1, $model->getStreamCalls());
	}

	public function testStreamingResponseDoesNotRepublishPreparedNativeStream(): void {
		$model = new FinalResponseGuardChatModel(completeResults: []);
		$service = new AgentAssistantFinalResponseService(new AgentAssistantMessageFactory());
		$chunks = [];

		$content = $service->createStreamingResponse(
			$model,
			$this->nativeTerminalTurnResult(AgentToolOrchestratorResult::FINAL_OUTPUT_DELIVERY_STREAMED),
			static function(string $chunk) use (&$chunks): void { $chunks[] = $chunk; }
		);

		$this->assertSame('Der Datensatz 42 ist aktiv.', $content);
		$this->assertSame([], $chunks);
		$this->assertSame(0, $model->getCompleteCalls());
		$this->assertSame(0, $model->getStreamCalls());
	}

	public function testStreamingResponsePublishesBufferedNativeOutputOnce(): void {
		$model = new FinalResponseGuardChatModel(completeResults: []);
		$service = new AgentAssistantFinalResponseService(new AgentAssistantMessageFactory());
		$chunks = [];

		$content = $service->createStreamingResponse(
			$model,
			$this->nativeTerminalTurnResult(AgentToolOrchestratorResult::FINAL_OUTPUT_DELIVERY_BUFFERED),
			static function(string $chunk) use (&$chunks): void { $chunks[] = $chunk; }
		);

		$this->assertSame('Der Datensatz 42 ist aktiv.', $content);
		$this->assertSame(['Der Datensatz 42 ist aktiv.'], $chunks);
		$this->assertSame(0, $model->getCompleteCalls());
		$this->assertSame(0, $model->getStreamCalls());
	}

	private function nativeTerminalTurnResult(string $delivery): AgentAssistantTurnResult {
		$orchestrationResult = new AgentToolOrchestratorResult(
			messages: [
				['role' => 'system', 'content' => 'You are a helpful assistant.'],
				['role' => 'user', 'content' => 'Ist Datensatz 42 aktiv?']
			],
			finalAssistantMessage: ['role' => 'assistant', 'content' => 'Der Datensatz 42 ist aktiv.'],
			completed: true,
			iterations: 2,
			finalOutputContent: 'Der Datensatz 42 ist aktiv.',
			finalResponseMode: AgentToolOrchestratorResult::FINAL_RESPONSE_COMPLETE,
			finalOutputDelivery: $delivery
		);

		return new AgentAssistantTurnResult(
			messages: $orchestrationResult->getMessages(),
			userMessage: ['role' => 'user', 'content' => 'Ist Datensatz 42 aktiv?'],
			memories: [],
			nodeId: 'assistant',
			assistantMessageId: 'assistant-message',
			memoryWriteEnabled: false,
			orchestrationResult: $orchestrationResult
		);
	}

	private function turnResult(): AgentAssistantTurnResult {
		$orchestrationResult = new AgentToolOrchestratorResult(
			messages: [
				['role' => 'system', 'content' => 'You are a helpful assistant.'],
				['role' => 'user', 'content' => 'deaktoviern']
			],
			finalAssistantMessage: null,
			completed: true,
			iterations: 1,
			finalResponseMode: AgentToolOrchestratorResult::FINAL_RESPONSE_COMPLETE,
			mutationToolNames: ['set_ilias_plugin_activation_state'],
			modelDecisionAssessments: [
				[
					'decision' => AgentModelDecisionAssessment::DECISION_TOOL_REQUIRED,
					'intent' => AgentModelDecisionAssessment::INTENT_MUTATION,
					'confidence' => 0.92,
					'candidate_tools' => ['set_ilias_plugin_activation_state'],
					'reason' => 'The user requests a plugin state change.',
					'clarification' => '',
					'repair_attempted' => false,
					'mutation_intent' => true
				],
				[
					'decision' => AgentModelDecisionAssessment::DECISION_COMPLETE,
					'intent' => AgentModelDecisionAssessment::INTENT_CONVERSATION,
					'confidence' => 0.9,
					'candidate_tools' => [],
					'reason' => 'The repair call tried to terminate without a tool call.',
					'clarification' => '',
					'repair_attempted' => true,
					'mutation_intent' => false
				]
			],
			toolResults: []
		);

		return new AgentAssistantTurnResult(
			messages: $orchestrationResult->getMessages(),
			userMessage: ['role' => 'user', 'content' => 'deaktoviern'],
			memories: [],
			nodeId: 'assistant',
			assistantMessageId: 'assistant-message',
			memoryWriteEnabled: false,
			orchestrationResult: $orchestrationResult
		);
	}

	private function successfulMutationTurnResult(): AgentAssistantTurnResult {
		$orchestrationResult = new AgentToolOrchestratorResult(
			messages: [
				['role' => 'system', 'content' => 'You are a helpful assistant.'],
				['role' => 'user', 'content' => 'deaktiviern'],
				['role' => 'tool', 'tool_call_id' => 'call-webdav', 'content' => '{"enabled":false}']
			],
			finalAssistantMessage: null,
			completed: true,
			iterations: 2,
			finalResponseMode: AgentToolOrchestratorResult::FINAL_RESPONSE_COMPLETE,
			mutationToolNames: ['update_ilias_webdav_settings'],
			modelDecisionAssessments: [[
				'decision' => AgentModelDecisionAssessment::DECISION_TOOL_REQUIRED,
				'intent' => AgentModelDecisionAssessment::INTENT_MUTATION,
				'confidence' => 0.98,
				'candidate_tools' => ['update_ilias_webdav_settings'],
				'reason' => 'The user requests a WebDAV state change.',
				'clarification' => '',
				'repair_attempted' => false,
				'mutation_intent' => true
			]],
			toolResults: [
				AgentToolResult::success(
					'call-webdav',
					'update_ilias_webdav_settings',
					['enabled' => false],
					['enabled' => false],
					[]
				)
			]
		);

		return new AgentAssistantTurnResult(
			messages: $orchestrationResult->getMessages(),
			userMessage: ['role' => 'user', 'content' => 'deaktiviern'],
			memories: [],
			nodeId: 'assistant',
			assistantMessageId: 'assistant-message',
			memoryWriteEnabled: false,
			orchestrationResult: $orchestrationResult
		);
	}

	private function acceptVerdict(): AiChatResult {
		return new AiChatResult(
			'',
			[new AiToolCall('verdict-accept', 'missionbay_final_response_verdict', [
				'verdict' => 'accept',
				'has_unsupported_mutation_claim' => false,
				'reason' => 'The draft mutation claim is supported by the corresponding successful result.',
				'replacement' => ''
			])],
			new AiResultMetadata('final_response_guard', 'test', 'verdict')
		);
	}

	private function replacementVerdict(string $replacement): AiChatResult {
		return new AiChatResult(
			'',
			[new AiToolCall('verdict-1', 'missionbay_final_response_verdict', [
				'verdict' => 'replace',
				'has_unsupported_mutation_claim' => true,
				'reason' => 'The draft claims a successful mutation without execution evidence.',
				'replacement' => $replacement
			])],
			new AiResultMetadata('final_response_guard', 'test', 'verdict')
		);
	}
}

require_once __DIR__ . '/FinalResponseGuardChatModel.php';

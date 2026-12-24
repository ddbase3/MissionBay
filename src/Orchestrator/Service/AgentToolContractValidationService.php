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

use Base3\AssistantFoundation\Dto\AgentToolContractValidation;
use Base3\AssistantFoundation\Dto\AiToolCall;
use Base3\CoreFoundation\Api\IOutputSchemaProvider;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Api\IAgentBatchTool;
use Base3\MissionBay\Orchestrator\AgentActionFingerprint;
use Base3\MissionBay\Orchestrator\Validation\JsonSchemaValidator;

/**
 * AgentToolContractValidationService
 *
 * Resolves the declared input/output schema for one concrete tool function and
 * validates provider-neutral call arguments or runtime output. This mechanism
 * belongs inside action policy and tool execution; it is not a separately
 * reorderable agent stage.
 */
final class AgentToolContractValidationService {

	public function __construct(
		private readonly JsonSchemaValidator $validator = new JsonSchemaValidator()
	) {}

	/**
	 * @param array<int,mixed> $tools
	 */
	public function validateInput(AiToolCall $call, array $tools): AgentToolContractValidation {
		return $this->validate(
			$call,
			$call->getArguments(),
			$tools,
			AgentToolContractValidation::DIRECTION_INPUT
		);
	}

	/**
	 * @param array<int,mixed> $tools
	 */
	public function validateOutput(AiToolCall $call, mixed $output, array $tools): AgentToolContractValidation {
		return $this->validate(
			$call,
			$output,
			$tools,
			AgentToolContractValidation::DIRECTION_OUTPUT
		);
	}

	/**
	 * Returns the same declared input and output contracts used for validation,
	 * only when a concrete function is eligible for deterministic programs.
	 * Batch envelopes must remain in the existing batch orchestration path.
	 *
	 * @param array<int,mixed> $tools
	 * @return array{input:mixed,output:mixed,fingerprint:string}|null
	 */
	public function getProgramContract(string $name, array $tools): ?array {
		return $this->getProgramContracts([$name], $tools)[$name] ?? null;
	}

	/**
	 * Resolves multiple program contracts from the current tools in one pass.
	 * Uses the same schema resolution and validation as the single-name method.
	 * No index is retained across calls or suspension.
	 *
	 * @param array<int,string> $names
	 * @param array<int,mixed> $tools
	 * @return array<string,array{input:mixed,output:mixed,fingerprint:string}>
	 */
	public function getProgramContracts(array $names, array $tools): array {
		$result = [];
		$resolved = $this->resolveDefinitions($names, $tools);
		foreach ($names as $name) {
			$entry = $resolved[$name];
			if (!$entry['tool'] instanceof IAgentTool) { continue; }
			$contract = $this->getProgramContractForDefinition($name, $entry['tool'], $entry['definition']);
			if ($contract !== null) { $result[$name] = $contract; }
		}
		return $result;
	}

	/**
	 * Describes the actual input and output contracts of an already resolved
	 * tool definition. No contract is synthesized for an untyped function.
	 *
	 * @param array<string,mixed> $definition
	 * @return array{input:array{declared:bool,schema:mixed,source:string},output:array{declared:bool,schema:mixed,source:string}}
	 */
	public function getDeclaredSchemas(string $name, IAgentTool $tool, array $definition): array {
		return [
			'input' => $this->resolveSchema($tool, $definition, $name, AgentToolContractValidation::DIRECTION_INPUT),
			'output' => $this->resolveSchema($tool, $definition, $name, AgentToolContractValidation::DIRECTION_OUTPUT)
		];
	}

	/**
	 * @return array{input:mixed,output:mixed,fingerprint:string}|null
	 */
	public function getProgramContractForDefinition(string $name, IAgentTool $tool, array $definition): ?array {
		if ($tool instanceof IAgentBatchTool && $tool->isBatchFunction($name)) {
			return null;
		}
		$schemas = $this->getDeclaredSchemas($name, $tool, $definition);
		$input = $schemas['input'];
		$output = $schemas['output'];
		if (!$input['declared'] || !$output['declared']
			|| !$this->validator->isProgramSchema($input['schema']) || !$this->validator->isProgramSchema($output['schema'])) {
			return null;
		}
		return [
			'input' => $input['schema'],
			'output' => $output['schema'],
			'fingerprint' => (new AgentActionFingerprint())->createToolDefinitionFingerprint([
				'definition' => $definition,
				'input' => $input['schema'],
				'output' => $output['schema'],
				'implementation' => $tool::class
			])
		];
	}

	/**
	 * Validate the same resolved definition that was advertised to the caller.
	 */
	public function validateResolvedInput(AiToolCall $call, IAgentTool $tool, array $definition): AgentToolContractValidation {
		return $this->validateResolved($call, $call->getArguments(), $tool, $definition, AgentToolContractValidation::DIRECTION_INPUT);
	}

	/**
	 * Validate the output of the same resolved definition that was executed.
	 */
	public function validateResolvedOutput(AiToolCall $call, mixed $output, IAgentTool $tool, array $definition): AgentToolContractValidation {
		return $this->validateResolved($call, $output, $tool, $definition, AgentToolContractValidation::DIRECTION_OUTPUT);
	}

	/**
	 * @param array<int,mixed> $tools
	 */
	private function validate(
		AiToolCall $call,
		mixed $value,
		array $tools,
		string $direction
	): AgentToolContractValidation {
		$resolved = $this->resolveDefinition($call->getName(), $tools);
		$prefix = $direction === AgentToolContractValidation::DIRECTION_INPUT ? 'tool_input' : 'tool_output';

		if (!$resolved['tool'] instanceof IAgentTool) {
			return new AgentToolContractValidation(
				callId: $call->getId(),
				toolName: $call->getName(),
				direction: $direction,
				status: AgentToolContractValidation::STATUS_NOT_DECLARED,
				reasonCode: $prefix . '_contract_not_declared',
				summary: 'No executable tool definition was found for contract validation.',
				metadata: [
					'tool_found' => false,
					'definition_error' => $resolved['error']
				]
			);
		}

		return $this->validateResolved($call, $value, $resolved['tool'], $resolved['definition'], $direction);
	}

	private function validateResolved(AiToolCall $call, mixed $value, IAgentTool $tool, array $definition, string $direction): AgentToolContractValidation {
		$prefix = $direction === AgentToolContractValidation::DIRECTION_INPUT ? 'tool_input' : 'tool_output';
		$contract = $this->resolveSchema($tool, $definition, $call->getName(), $direction);

		if (!$contract['declared']) {
			return new AgentToolContractValidation(
				callId: $call->getId(),
				toolName: $call->getName(),
				direction: $direction,
				status: AgentToolContractValidation::STATUS_NOT_DECLARED,
				reasonCode: $prefix . '_contract_not_declared',
				summary: ucfirst($direction) . ' schema is not declared for this tool.',
				metadata: [
					'tool_found' => true,
					'tool_implementation' => $tool::class
				]
			);
		}

		$validation = $this->validator->validate($value, $contract['schema']);
		if (!$validation['valid']) {
			$reasonCode = $validation['schema_valid']
				? $prefix . '_contract_violation'
				: $prefix . '_schema_invalid';

			return new AgentToolContractValidation(
				callId: $call->getId(),
				toolName: $call->getName(),
				direction: $direction,
				status: AgentToolContractValidation::STATUS_INVALID,
				reasonCode: $reasonCode,
				summary: $validation['schema_valid']
					? ucfirst($direction) . ' does not satisfy the declared tool contract.'
					: ucfirst($direction) . ' could not be validated because the declared tool schema is invalid.',
				schemaSource: $contract['source'],
				issues: $validation['issues'],
				metadata: [
					'tool_found' => true,
					'tool_implementation' => $tool::class,
					'schema_valid' => $validation['schema_valid'],
					'issue_count' => count($validation['issues'])
				]
			);
		}

		return new AgentToolContractValidation(
			callId: $call->getId(),
			toolName: $call->getName(),
			direction: $direction,
			status: AgentToolContractValidation::STATUS_VALID,
			reasonCode: '',
			summary: ucfirst($direction) . ' satisfies the declared tool contract.',
			schemaSource: $contract['source'],
			metadata: [
				'tool_found' => true,
				'tool_implementation' => $tool::class,
				'schema_valid' => true,
				'issue_count' => 0
			]
		);
	}

	/**
	 * @param array<int,mixed> $tools
	 * @return array{tool:?IAgentTool,definition:array<string,mixed>,error:string}
	 */
	private function resolveDefinition(string $name, array $tools): array {
		return $this->resolveDefinitions([$name], $tools)[$name];
	}

	/**
	 * @return array<string,array{tool:?IAgentTool,definition:array<string,mixed>,error:string}>
	 */
	private function resolveDefinitions(array $names, array $tools): array {
		$wanted = array_fill_keys($names, true);
		$result = [];
		$lastError = '';
		foreach ($tools as $tool) {
			if ($wanted === []) { break; }
			if (!$tool instanceof IAgentTool) { continue; }
			try {
				$definitions = $tool->getToolDefinitions();
			} catch (\Throwable $e) {
				$lastError = 'Tool definitions could not be read: ' . $e->getMessage();
				continue;
			}
			foreach ($definitions as $definition) {
				if (!is_array($definition)) { continue; }
				$name = $this->definitionName($definition);
				if (!isset($wanted[$name])) { continue; }
				$result[$name] = ['tool' => $tool, 'definition' => $definition, 'error' => ''];
				unset($wanted[$name]);
				if ($wanted === []) { break; }
			}
		}
		foreach ($wanted as $name => $_) {
			$result[$name] = ['tool' => null, 'definition' => [], 'error' => $lastError];
		}
		return $result;
	}

	/**
	 * @param array<string,mixed> $definition
	 * @return array{declared:bool,schema:mixed,source:string}
	 */
	private function resolveSchema(
		IAgentTool $tool,
		array $definition,
		string $toolName,
		string $direction
	): array {
		$function = is_array($definition['function'] ?? null)
			? $definition['function']
			: $definition;

		if ($direction === AgentToolContractValidation::DIRECTION_INPUT) {
			foreach ([
				['container' => $function, 'key' => 'parameters', 'source' => 'function.parameters'],
				['container' => $function, 'key' => 'inputSchema', 'source' => 'function.inputSchema'],
				['container' => $definition, 'key' => 'inputSchema', 'source' => 'inputSchema'],
				['container' => $definition, 'key' => 'parameters', 'source' => 'parameters']
			] as $candidate) {
				if (array_key_exists($candidate['key'], $candidate['container'])) {
					return [
						'declared' => true,
						'schema' => $candidate['container'][$candidate['key']],
						'source' => $candidate['source']
					];
				}
			}

			return ['declared' => false, 'schema' => null, 'source' => ''];
		}

		foreach ([
			['container' => $definition, 'key' => 'outputSchema', 'source' => 'outputSchema'],
			['container' => $function, 'key' => 'outputSchema', 'source' => 'function.outputSchema']
		] as $candidate) {
			if (array_key_exists($candidate['key'], $candidate['container'])) {
				return [
					'declared' => true,
					'schema' => $candidate['container'][$candidate['key']],
					'source' => $candidate['source']
				];
			}
		}

		if ($tool instanceof IOutputSchemaProvider) {
			try {
				$schemas = $tool->getOutputSchemas();
			} catch (\Throwable $e) {
				return [
					'declared' => true,
					'schema' => 'Invalid output schema provider: ' . $e->getMessage(),
					'source' => IOutputSchemaProvider::class
				];
			}

			if (is_array($schemas) && array_key_exists($toolName, $schemas)) {
				return [
					'declared' => true,
					'schema' => $schemas[$toolName],
					'source' => IOutputSchemaProvider::class . '::getOutputSchemas'
				];
			}
		}

		return ['declared' => false, 'schema' => null, 'source' => ''];
	}

	/**
	 * @param array<string,mixed> $definition
	 */
	private function definitionName(array $definition): string {
		if (is_array($definition['function'] ?? null)) {
			return trim((string)($definition['function']['name'] ?? ''));
		}

		return trim((string)($definition['name'] ?? ''));
	}
}

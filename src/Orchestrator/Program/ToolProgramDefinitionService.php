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


namespace Base3\MissionBay\Orchestrator\Program;

use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionConfig;
use Base3\MissionBay\Orchestrator\Service\AgentToolContractValidationService;
use Base3\MissionBay\Orchestrator\Service\AgentToolDefinitionSemantics;

/**
 * Renders the existing active contracts for code generation, not a tool registry.
 */
final class ToolProgramDefinitionService {

	public const TOOL_NAME = 'missionbay_execute_program';

	public function __construct(
		private readonly AgentToolContractValidationService $contracts = new AgentToolContractValidationService(),
		private readonly AgentToolDefinitionSemantics $semantics = new AgentToolDefinitionSemantics()
	) {}

	/**
	 * @return array<string,array{input:mixed,output:mixed,fingerprint:string}>
	 */
	public function getContracts(array $definitions, array $tools): array {
		$names = [];
		foreach ($definitions as $definition) {
			$name = $this->semantics->getToolName($definition);
			if ($name !== '' && $name !== self::TOOL_NAME) { $names[] = $name; }
		}
		return $this->contracts->getProgramContracts($names, $tools);
	}

	/**
	 * Bounds the serialized active definitions plus program instruction, including output contracts.
	 */
	public function fitsModelBudget(array $definitions, array $contracts, AgentCapabilitySelectionConfig $config): bool {
		return strlen(json_encode($this->getModelDefinitions($definitions, $contracts), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
			+ strlen($this->getInstruction($contracts, true, $definitions)) <= $config->getSemanticMaxPromptCharacters();
	}

	/**
	 * Advertise each supported contract once, through the program function.
	 * Untyped and native batch functions remain ordinary model tools. The
	 * host's active definitions and concrete action policy are not changed.
	 *
	 * @param array $definitions Active native definitions.
	 * @param array $contracts Supported program contracts.
	 * @return array Provider-facing definitions.
	 */
	public function getModelDefinitions(array $definitions, array $contracts): array {
		$native = array_values(array_filter($definitions, fn(array $definition): bool =>
			!isset($contracts[$this->semantics->getToolName($definition)])));
		$native[] = $this->getDefinition();
		return $native;
	}

	public function getDefinition(): array {
		return [
			'type' => 'function',
			'function' => [
				'name' => self::TOOL_NAME,
				'description' => 'Execute a bounded program over active functions or explore the eligible catalog. Host approval and authorization apply to each concrete action. Return compact evidence.',
				'parameters' => [
					'type' => 'object',
					'properties' => [
						'program' => ['type' => 'string', 'maxLength' => ToolProgram::MAX_SOURCE_BYTES],
						'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 240, 'description' => 'Single-line user-language activity label: next step and verified counts or milestones only. No guessed percentages, secrets or raw data.']
					],
					'required' => ['program', 'description'],
					'additionalProperties' => false
				]
			]
		];
	}

	/**
	 * @return array<int,string> Shared syntax and value-domain reference for every consumer of the VM.
	 */
	public function getSyntaxReference(): array {
		return [
			'Restricted JavaScript, not full JS. Use let x = expression; x = expression; if (condition) { ... } else { ... } for (let item of array) { ... } for (let i = 0; i < array.length; i++) { ... } while (condition) { ... } break; continue; return expression;. Every path must return a JSON value. Braces and statement semicolons required. Local statement/loop updates: ++ -- += -= *= /= %=.',
			'JSON literals with explicit object keys, property/index reads, array.length, arrayVariable.push(value);, array.join(separator), array.includes(scalar), array.find(x => x.id === id), array.map(x => x.id), array.filter(x => x.active), array.some(x => x.active), array.every(x => x.active). Callbacks: pure single expressions, x or (x, index), no tool/catalog calls; use loops for those. find returns null if unmatched. Use JSON.stringify(value) for JSON serialization and `Count: ${count}` for scalar interpolation. arrayVariable.sort() sorts local scalar arrays by UTF-8 scalar text (no comparator, not in callbacks). No arbitrary methods, property writes, standalone functions, imports, host code or dynamic tool names.',
			'Numeric + - * / %, string/finite-number concatenation with +, === !== < <= > >=, ! && ||, condition ? whenTrue : whenFalse. JSON truthiness; && and || short-circuit and return the chosen operand. Missing properties are errors, not undefined. join uses strings/finite numbers and a string separator (default comma).',
		];
	}

	/**
	 * @return array<int,string> Shared call and resource-limit reference.
	 */
	public function getExecutionReference(): array {
		return [
			'Inside programs, call tools.NAME({key: value}) or tools["exact-name"]({key: value}) synchronously, without await. Tool and catalog result: {call_id, tool, arguments, status, output, error_code, error_message, metadata}. Check r.status === "success" (technical), then r.output for the domain outcome. Domain ok/items/result fields, if declared, are inside output. Syntax/contract errors do not prove unavailability or denial.',
			'Limits: 100 tool calls, 10000 instructions, 2 MiB state, 8 MiB cumulative tool results, 64 KiB return, 256 MiB state processing. Request only needed fields, use native count/filter/aggregation instead of downloading full lists, and check domain success before iterating. Pass IDs, ETags, releases and cursors directly from outputs. Page or poll in bounded windows; check terminal status and exit code before dependent work. Return compact evidence, keep bulk data in storage. Failed programs may have committed actions; inspect results before repair, do not replay committed actions.',
		];
	}

	public function getInstruction(array $contracts, bool $catalogAvailable = false, array $definitions = []): string {
		$functions = [];
		foreach ($definitions as $definition) {
			$name = $this->semantics->getToolName($definition);
			if (!isset($contracts[$name])) { continue; }
			$functions[$name] = [
				'description' => $definition['function']['description'] ?? $definition['description'] ?? '',
				'input' => $contracts[$name]['input'],
				'output' => $contracts[$name]['output']
			];
		}
		foreach ($contracts as $name => $contract) {
			$functions[$name] ??= ['input' => $contract['input'], 'output' => $contract['output']];
		}
		return implode("\n", [
			'<BASE3-TOOL-PROGRAM>',
			'Use ' . self::TOOL_NAME . ' for every function in the contract map; batch dependencies and polling. Submit one program per decision, with description for verified progress. Ordinary calls are for other registered functions.',
			...$this->getSyntaxReference(),
			'HITL is solely the orchestrator\'s responsibility. Never ask for action approval in chat or implement approval logic in code. Submit the requested action when arguments are known; the host pauses for approval and resumes the same program. Respect denial; never retry denied mutations. Ask only for missing task input.',
			...$this->getExecutionReference(),
			'Parent observation: status, result, execution. Child calls: exact names and contracts from the map, even in dead branches. For nested capabilities, discover their actual contracts.',
			...($catalogAvailable ? [
				'Explore the eligible catalog in a separate program. let r = catalog.search({query: "keywords", limit: 8}); return r.output; output is [{name, title, description, category, source_id}]. Query 1-512 bytes, limit 1-25, optional offset within catalog size; limit optional. Search does not change selection. Select all dependent functions together in the same exploration program when known.',
				'let s = catalog.select({names: ["exact_name"]}); return s.output; output.selected_tool_names is the selected list. Selection replaces the active set only on successful return, retaining mandatory functions. Next decision gets selected contracts. Invalid catalog operations abort. Max 20 operations; never mix catalog and domain calls. Discovery is not authorization.'
			] : []),
			...$this->getWorkspaceExample($contracts),
			'Available program contracts (description, input and output):',
			json_encode((object)$functions, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
			'</BASE3-TOOL-PROGRAM>'
		]);
	}

	/**
	 * A bounded polling recipe, only when all referenced contracts are active.
	 * The ordinary tool calls remain responsible for policy and actual execution.
	 */
	private function getWorkspaceExample(array $contracts): array {
		$names = [];
		foreach (array_keys($contracts) as $name) {
			if ($name !== 'workspace_execute' && !str_ends_with($name, '__workspace_execute')) { continue; }
			$prefix = substr($name, 0, -strlen('workspace_execute'));
			$status = $prefix . 'workspace_execution_status';
			$output = $prefix . 'workspace_execution_output';
			if (isset($contracts[$status], $contracts[$output])) {
				$names = ['workspace_execute' => $name, 'workspace_execution_status' => $status, 'workspace_execution_output' => $output];
				break;
			}
		}
		if ($names === []) { return []; }
		$example = [
			'Workspace: normally start, wait for terminal status, inspect exit code and fetch the needed output in ONE program. Poll an existing ID on continuation; never start the same command again just because it is still running. A wait window expiring is not a reason to cancel. Each argv element is at most 8192 UTF-8 bytes; write larger scripts to work before running them. Keep full extracted content and intermediate results in work; print compact summaries (counts, paths, errors). Do not read an entire large document into model context when local processing suffices.',
			'Example (adapt command, timeout and output limits; for a skill pin its verified catalog_release): let r = tools.workspace_execute({command:["python3","script.py"],cwd:"/workspace/work",timeout_seconds:300}); if (r.status !== "success") { return {error:r.error_message}; } let e = r.output; for (let i = 0; i < 40 && ["queued","running","cancelling"].includes(e.status); i++) { let p = tools.workspace_execution_status({execution_id:e.execution_id,wait_seconds:15}); if (p.status !== "success") { return {execution_id:e.execution_id,error:p.error_message}; } e = p.output; } if (["queued","running","cancelling"].includes(e.status)) { return {execution_id:e.execution_id,status:e.status}; } if (!e.output_complete) { return {execution_id:e.execution_id,status:e.status,exit_code:e.exit_code,output_complete:false}; } let stream = e.status === "completed" && e.exit_code === 0 ? "stdout" : "stderr"; let o = tools.workspace_execution_output({execution_id:e.execution_id,stream:stream,limit:4096}); return {execution_id:e.execution_id,status:e.status,exit_code:e.exit_code,output_complete:e.output_complete,output:o.status === "success" ? o.output : o.error_message};',
			'Read and verify skills before using them. Pass the exact release from a successful skill result inside the program, never regenerate the identifier. For commands independent of a skill, omit catalog_release. On release mismatch, rediscover the current skill and confirm its content before retrying only the unstarted action. Keep completed work. Collect total/processed/verified counts locally and state the current task phase in description; unknown totals remain unknown. Verify and publish the requested artifact.'
		];
		// Configured tools can add a namespace; use only the actual selected
		// names from the contract map in model examples.
		$substitutions = [];
		foreach ($names as $base => $actual) {
			$substitutions['tools.' . $base . '('] = 'tools[' . json_encode($actual, JSON_THROW_ON_ERROR) . '](';
		}
		return array_map(static fn(string $line): string => strtr($line, $substitutions), $example);
	}
}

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

namespace Base3\MissionBay\Mcp;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Dto\AgentToolResult;
use Base3\AssistantFoundation\Dto\AiToolCall;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MissionBay\Api\IAgentCapabilitySourceMetadata;
use Base3\MissionBay\Api\IAgentResource;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Audit\AgentToolAuditContext;
use Base3\MissionBay\Capability\AgentCapabilityCatalogBuilder;
use Base3\MissionBay\Capability\HybridAgentCapabilitySelector;
use Base3\MissionBay\Orchestrator\AgentActionFingerprint;
use Base3\MissionBay\Orchestrator\Program\ToolProgram;
use Base3\MissionBay\Orchestrator\Program\ToolProgramInterpreter;
use Base3\MissionBay\Orchestrator\Program\ToolProgramParser;
use Base3\MissionBay\Orchestrator\Program\ToolProgramState;
use Base3\MissionBay\Orchestrator\Service\AgentToolContractValidationService;
use Base3\MissionBay\Orchestrator\Service\AgentToolDefinitionSemantics;
use Base3\MissionBay\Orchestrator\Validation\JsonSchemaValidator;

/**
 * Request-local catalog of the effective tools in one authorized MCP profile.
 * Discovery and concrete execution share the same definitions and configured
 * wrappers. No selected tool set, approval grant or continuation is persisted.
 */
class McpToolCatalog {

	private const MAX_SINGLE_RESULT_BYTES = 1048576;

	/**
	 * @var array<string,array<string,mixed>>
	 */
	private array $definitionsByName = [];

	/**
	 * @var array<string,IAgentTool>
	 */
	private array $toolsByName = [];

	/**
	 * @var array<string,string>
	 */
	private array $fingerprints = [];

	/**
	 * @var array<int,IAgentTool>
	 */
	private array $tools;

	/**
	 * @param IAgentTool[] $tools Effective configured tools only, never global discovery.
	 */
	public function __construct(
		array $tools,
		private readonly McpToolDefinitionMapper $definitionMapper,
		private readonly ILogger $logger,
		private readonly AgentToolContractValidationService $contracts = new AgentToolContractValidationService(),
		private readonly AgentToolDefinitionSemantics $semantics = new AgentToolDefinitionSemantics(),
		private readonly AgentActionFingerprint $fingerprint = new AgentActionFingerprint(),
		private readonly AgentCapabilityCatalogBuilder $catalogBuilder = new AgentCapabilityCatalogBuilder(),
		private readonly HybridAgentCapabilitySelector $selector = new HybridAgentCapabilitySelector(),
		private readonly JsonSchemaValidator $validator = new JsonSchemaValidator()
	) {
		$this->tools = $tools;
		$this->build($tools);
	}

	public static function getName(): string {
		return 'mcptoolcatalog';
	}

	/**
	 * Read-only discovery over the current profile. A keyword search delegates to
	 * the existing hybrid capability ranker; exact names and enumeration require
	 * no model or index. Full details include the exact contract fingerprint.
	 *
	 * @param array<string,mixed> $arguments
	 * @return array<string,mixed>
	 * @throws \InvalidArgumentException On malformed search parameters.
	 * @throws \RuntimeException On an oversized discovery response.
	 */
	public function search(array $arguments): array {
		$this->validatePublicArguments(McpToolDefinitionMapper::SEARCH_TOOL, $arguments);
		$query = trim($arguments['query'] ?? '');
		$names = $arguments['names'] ?? null;
		$detail = $arguments['detail'] ?? 'summary';
		$limit = $arguments['limit'] ?? 8;
		$offset = $arguments['offset'] ?? 0;
		if (strlen($query) > 512 || ($names !== null && array_key_exists('query', $arguments))) {
			throw new \InvalidArgumentException('Use either query (up to 512 bytes) or exact names, not both.');
		}
		if ($names !== null) {
			$matches = array_values(array_unique(array_filter($names, fn(string $name): bool => isset($this->toolsByName[$name]))));
			$page = array_slice($matches, $offset, $limit + 1);
		}
		elseif ($query === '') {
			$matches = array_map('strval', array_keys($this->definitionsByName));
			sort($matches, SORT_STRING);
			$page = array_slice($matches, $offset, $limit + 1);
		}
		else {
			$definitions = array_values($this->definitionsByName);
			$catalog = $this->catalogBuilder->build($this->tools, $definitions);
			$page = array_map(static fn($capability): string => $capability->getName(), $this->selector->search($catalog->all(), $query, $limit + 1, $offset));
		}
		$hasNext = count($page) > $limit;
		$page = array_slice($page, 0, $limit);
		$result = ['tools' => []];
		foreach ($page as $name) {
			$definition = $this->getDefinition($name);
			$tool = $this->definitionMapper->toMcpTool($definition);
			if ($detail === 'full') {
				$tool['fingerprint'] = $this->fingerprints[$name];
				$tool['programCallable'] = $this->isProgramCallable($name);
				// These are discovery records, not MCP Tool registrations. Preserve
				// declared schemas even when they are not object-rooted MCP schemas.
				$schemas = $this->contracts->getDeclaredSchemas($name, $this->getTool($name), $definition);
				foreach (['input', 'output'] as $direction) {
					$key = $direction . 'Schema';
					if ($schemas[$direction]['declared']) {
						$tool[$key] = $this->definitionMapper->normalizeSchema($schemas[$direction]['schema']);
					}
					else {
						unset($tool[$key]);
					}
				}
			}
			else {
				unset($tool['inputSchema'], $tool['outputSchema']);
			}
			$result['tools'][] = $tool;
		}
		if ($hasNext) {
			$result['nextOffset'] = $offset + count($page);
		}
		if ($detail === 'full') {
			$result['programming'] = McpProfileResourceProvider::getProgrammingGuide();
		}
		$this->requireSize($result, ToolProgram::MAX_RESULT_BYTES, 'Discovery result exceeds 64 KiB. Reduce the limit or use summary.');
		return $result;
	}

	/**
	 * Executes one explicitly named function or one bounded read-only program.
	 * Both forms use call() and the existing configured tool audit boundary.
	 * The deadline is monotonic and is checked between VM instructions and
	 * concrete calls. It cannot interrupt synchronous domain code.
	 *
	 * @param array<string,mixed> $arguments
	 * @return array<string,mixed>
	 */
	public function execute(array $arguments, IAgentContext $context, int $deadline): array {
		$this->validatePublicArguments(McpToolDefinitionMapper::EXECUTE_TOOL, $arguments);
		$this->requireTime($deadline);
		if (array_key_exists('program', $arguments)) {
			if (count($arguments) !== 2 || !array_key_exists('fingerprints', $arguments)) {
				throw new \InvalidArgumentException('A program requires exactly program and fingerprints.');
			}
			return $this->executeProgram($arguments['program'], $arguments['fingerprints'], $context, $deadline);
		}
		if (count($arguments) !== 3 || !isset($arguments['tool'], $arguments['arguments'], $arguments['fingerprint'])) {
			throw new \InvalidArgumentException('A single call requires exactly tool, arguments and fingerprint.');
		}
		$name = $arguments['tool'];
		$this->requireFingerprint($name, $arguments['fingerprint']);
		$call = new AiToolCall(AgentToolAuditContext::generateCallId('mcp-call'), $name, $arguments['arguments']);
		$output = $this->call($call, $context, $deadline);
		$result = ['result' => $output];
		$this->requireSize($result, self::MAX_SINGLE_RESULT_BYTES, 'Tool result exceeds 1 MiB. The operation may already have taken effect; do not blindly retry.');
		return $result;
	}

	/**
	 * The single concrete invocation path for this catalog. Contract checks
	 * reuse the existing validator; undeclared contracts remain valid for
	 * ordinary calls. A failed output check does not undo a completed call.
	 *
	 * @throws \RuntimeException On a contract violation or exceeded deadline.
	 */
	public function call(AiToolCall $call, IAgentContext $context, int $deadline): mixed {
		$this->requireTime($deadline);
		$name = $call->getName();
		$tool = $this->getTool($name);
		$definition = $this->getDefinition($name);
		$input = $this->contracts->validateResolvedInput($call, $tool, $definition);
		if (!$input->passes()) {
			throw new \InvalidArgumentException($input->getSummary() . ' ' . $this->formatIssues($input->getIssues()));
		}
		$this->requireTime($deadline);
		$metadata = $call->getMetadata();
		$trace = [];
		if (isset($metadata['program_call_id'], $metadata['program_step'])) {
			$trace = ['program_call_id' => $metadata['program_call_id'], 'program_step' => $metadata['program_step'], 'turn_id' => $metadata['program_call_id']];
		}
		$previous = AgentToolAuditContext::push($context, [
			'source' => AgentToolAuditContext::SOURCE_MCP,
			'call_id' => $call->getId(),
			'call_index' => $metadata['program_step'] ?? 0,
			'trace' => $trace
		]);
		try {
			$output = $tool->callTool($name, $call->getArguments(), $context);
		}
		finally {
			AgentToolAuditContext::restore($context, $previous);
		}
		if (hrtime(true) >= $deadline) {
			throw new \RuntimeException('MCP execution deadline exceeded after a tool call. The operation may already have taken effect; do not blindly retry.');
		}
		$validation = $this->contracts->validateResolvedOutput($call, $output, $tool, $definition);
		if (!$validation->passes()) {
			throw new \RuntimeException($validation->getSummary() . ' The operation may already have taken effect; do not blindly retry.');
		}
		return $output;
	}

	public function getTool(string $name): IAgentTool {
		if (!isset($this->toolsByName[$name])) {
			throw new \InvalidArgumentException('Unknown or no longer available MCP function: ' . $name . '. Search the current profile.');
		}
		return $this->toolsByName[$name];
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getDefinition(string $name): array {
		$this->getTool($name);
		return $this->definitionsByName[$name];
	}

	private function isProgramCallable(string $name): bool {
		$definition = $this->getDefinition($name);
		return $this->semantics->isExplicitReadOnlyDefinition($definition)
			&& $this->contracts->getProgramContractForDefinition($name, $this->getTool($name), $definition) !== null;
	}

	private function requireFingerprint(string $name, string $fingerprint): void {
		$this->getTool($name);
		if (!hash_equals($this->fingerprints[$name], $fingerprint)) {
			throw new \InvalidArgumentException('Function contract changed: ' . $name . '. Search with detail=full and rebuild the call.');
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	private function executeProgram(string $source, array $fingerprints, IAgentContext $context, int $deadline): array {
		$program = (new ToolProgramParser())->parse($source);
		if ($program->catalogOperations !== []) {
			throw new \InvalidArgumentException('MCP programs cannot use catalog operations. Use missionbay_search_tools.');
		}
		if (count($fingerprints) !== count($program->toolNames) || array_diff($program->toolNames, array_keys($fingerprints)) !== []) {
			throw new \InvalidArgumentException('Provide exactly one current fingerprint for every function referenced by the program.');
		}
		foreach ($program->toolNames as $name) {
			$this->requireFingerprint($name, $fingerprints[$name]);
			if (!$this->isProgramCallable($name)) {
				throw new \InvalidArgumentException('Program function is not explicitly read-only with supported input and output contracts: ' . $name . '. Use a single call instead.');
			}
		}
		$state = new ToolProgramState();
		$interpreter = new ToolProgramInterpreter();
		$programId = AgentToolAuditContext::generateCallId('mcp-program');
		while (true) {
			$next = $interpreter->advance($program, $state, $programId, static fn(): bool => hrtime(true) >= $deadline || connection_aborted() !== 0);
			if (array_key_exists('result', $next)) {
				return ['result' => $next['result'], 'execution' => ['calls' => $state->calls, 'successful' => $state->successful, 'failed' => $state->failed]];
			}
			$call = $next['call'];
			// No dynamically named calls are possible; all syntactic references were checked above.
			$this->requireFingerprint($call->getName(), $fingerprints[$call->getName()]);
			try {
				$output = $this->call($call, $context, $deadline);
				$result = AgentToolResult::success($call->getId(), $call->getName(), $call->getArguments(), $output);
			}
			catch (\Throwable $e) {
				$this->requireTime($deadline);
				$this->logger->logLevel(ILogger::WARNING, 'MCP program tool call failed.', ['scope' => 'missionbay_mcp', 'tool' => $call->getName(), 'error_type' => $e::class]);
				$result = AgentToolResult::failure($call->getId(), $call->getName(), $call->getArguments(), 'tool_call_failed', 'The concrete tool call failed. Check the arguments and current availability.');
			}
			$interpreter->acceptResult($state, $result);
		}
	}

	/**
	 * One schema declaration is used for discovery and runtime parameter checks.
	 * PHP's associative decoding represents an empty JSON object as [].
	 */
	private function validatePublicArguments(string $name, array $arguments): void {
		foreach ($this->definitionMapper->getPublicTools() as $definition) {
			if ($definition['name'] !== $name) { continue; }
			$result = $this->validator->validate($arguments, $definition['inputSchema']);
			if (!$result['valid']) {
				throw new \InvalidArgumentException('Invalid MCP tool arguments. ' . $this->formatIssues($result['issues']));
			}
			return;
		}
		throw new \LogicException('Unknown public MCP tool.');
	}

	private function formatIssues(array $issues): string {
		return implode(' ', array_map(static fn(array $issue): string => ($issue['path'] ?? '$') . ': ' . ($issue['message'] ?? $issue['code'] ?? 'Invalid value.'), $issues));
	}

	private function requireTime(int $deadline): void {
		if (hrtime(true) >= $deadline || connection_aborted() !== 0) {
			throw new \RuntimeException('MCP execution deadline exceeded or request disconnected.');
		}
	}

	private function requireSize(mixed $value, int $limit, string $message): void {
		if (strlen(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) > $limit) {
			throw new \RuntimeException($message);
		}
	}

	/**
	 * @param IAgentTool[] $tools
	 */
	private function build(array $tools): void {
		foreach ($tools as $tool) {
			if (!$tool instanceof IAgentTool) { continue; }
			foreach ($tool->getToolDefinitions() as $definition) {
				if (!is_array($definition)) { continue; }
				$name = $this->semantics->getToolName($definition);
				if ($name === '') { continue; }
				if (isset($this->toolsByName[$name])) {
					throw new \RuntimeException('Duplicate MCP function name: ' . $name);
				}
				$schemas = $this->contracts->getDeclaredSchemas($name, $tool, $definition);
				$source = $tool instanceof IAgentCapabilitySourceMetadata ? $tool->getCapabilitySourceId() : ($tool instanceof IAgentResource ? $tool->getId() : $tool::getName());
				// Include the complete original declaration (including declared target
				// fingerprints), input/output contracts and stable configured source.
				$this->fingerprints[$name] = $this->fingerprint->createToolDefinitionFingerprint([
					'definition' => $definition,
					'input' => $schemas['input'],
					'output' => $schemas['output'],
					'implementation' => $tool::class,
					'source' => $source
				]);
				if (!is_array($definition['function'] ?? null)) {
					$definition['function'] = $definition;
				}
				if ($schemas['input']['declared']) {
					$definition['function']['parameters'] = $schemas['input']['schema'];
				}
				if ($schemas['output']['declared']) {
					$definition['outputSchema'] = $schemas['output']['schema'];
				}
				$this->definitionsByName[$name] = $definition;
				$this->toolsByName[$name] = $tool;
			}
		}
	}
}

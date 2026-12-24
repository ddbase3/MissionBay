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

use Base3\MissionBay\Orchestrator\Program\ToolProgram;

/**
 * McpToolDefinitionMapper
 *
 * Converts MissionBay/OpenAI-style tool definitions to MCP tool definitions.
 */
class McpToolDefinitionMapper {

	public const SEARCH_TOOL = 'missionbay_search_tools';
	public const EXECUTE_TOOL = 'missionbay_execute';

	/**
	 * Stable MCP instructions: no profile-specific names or schemas.
	 */
	public static function getInstructions(): string {
		return 'Use missionbay_search_tools to discover current profile functions. Search by keywords, exact names or an empty query to browse. Request detail=full for schemas, fingerprint and the programming guide. Use missionbay_execute with tool, arguments and fingerprint for one function, or program and fingerprints for a bounded read-only program. Search again if a function or its contract changes. Never invent names or reuse a generic approval for a different action. Obtain explicit client-side approval for each write-capable or unknown action. Programs cannot write. Resources missionbay://docs/usage, missionbay://docs/programming and missionbay://docs/examples provide optional help.';
	}

	/**
	 * @return array<int,array<string,mixed>> The complete profile-independent public MCP surface.
	 */
	public function getPublicTools(): array {
		return [
			[
				'name' => self::SEARCH_TOOL,
				'description' => 'Find current functions in the authorized MissionBay profile. Use query keywords, exact names (instead of query), or omit both to browse. detail=full returns the actual schemas, fingerprint and programming guide. Use nextOffset to continue. Call missionbay_execute with the returned exact name and fingerprint.',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'query' => ['type' => 'string', 'maxLength' => 512],
						'names' => ['type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1], 'minItems' => 1, 'maxItems' => 25],
						'detail' => ['type' => 'string', 'enum' => ['summary', 'full'], 'default' => 'summary'],
						'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25, 'default' => 8],
						'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0]
					],
					'additionalProperties' => false
				],
				'outputSchema' => [
					'type' => 'object',
					'properties' => [
						'tools' => ['type' => 'array', 'items' => ['type' => 'object']],
						'nextOffset' => ['type' => 'integer', 'minimum' => 0],
						'programming' => ['type' => 'string']
					],
					'required' => ['tools'],
					'additionalProperties' => false
				],
				'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true]
			],
			[
				'name' => self::EXECUTE_TOOL,
				'description' => 'Execute exactly one current function using tool, arguments (object) and its full-search fingerprint; OR run a bounded restricted-JavaScript read-only program using program and fingerprints (object mapping every referenced name to its fingerprint). Search with detail=full for schemas and syntax. Example: let r = tools["exact_name"]({}); return r.output; Check r.status before using output. Programs accept only explicitly read-only functions with supported input and output contracts. No catalog operations, arbitrary code or writes in programs. The client must confirm each write-capable or unknown single action; never grant blanket approval. Re-search stale contracts. Results are wrapped in result; program execution counts are in execution. A failed single action may already have taken effect; do not blindly retry.',
				'inputSchema' => [
					'type' => 'object',
					'properties' => [
						'tool' => ['type' => 'string', 'minLength' => 1],
						'arguments' => ['type' => 'object'],
						'fingerprint' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
						'program' => ['type' => 'string', 'minLength' => 1, 'maxLength' => ToolProgram::MAX_SOURCE_BYTES],
						'fingerprints' => ['type' => 'object', 'maxProperties' => ToolProgram::MAX_CALLS, 'additionalProperties' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$']]
					],
					'additionalProperties' => false
				],
				'outputSchema' => [
					'type' => 'object',
					'properties' => [
						'result' => (object)[],
						'execution' => ['type' => 'object', 'properties' => [
							'calls' => ['type' => 'integer'],
							'successful' => ['type' => 'integer'],
							'failed' => ['type' => 'integer']
						], 'required' => ['calls', 'successful', 'failed'], 'additionalProperties' => false]
					],
					'required' => ['result'],
					'additionalProperties' => false
				],
				'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true],
				'_meta' => ['missionbay/approvalReusable' => false]
			]
		];
	}

	/**
	 * @var array<int,string>
	 */
	private const MCP_ANNOTATION_KEYS = [
		'readOnlyHint',
		'destructiveHint',
		'idempotentHint',
		'openWorldHint'
	];

	public static function getName(): string {
		return 'mcptooldefinitionmapper';
	}

	/**
	 * @param array<string,mixed> $definition
	 * @return array<string,mixed>
	 */
	public function toMcpTool(array $definition): array {
		$function = is_array($definition['function'] ?? null) ? $definition['function'] : $definition;
		$name = trim((string)($function['name'] ?? $definition['name'] ?? ''));
		$description = trim((string)($function['description'] ?? $definition['description'] ?? ''));
		$inputSchema = is_array($function['parameters'] ?? null) ? $function['parameters'] : [];

		if($inputSchema === []) {
			$inputSchema = [
				'type' => 'object',
				'properties' => new \stdClass()
			];
		}

		$tool = [
			'name' => $name,
			'description' => $description,
			'inputSchema' => $this->normalizeSchema($inputSchema)
		];

		$label = trim((string)($definition['label'] ?? ''));
		$outputSchema = $this->getOutputSchema($definition, $function);

		if($label !== '') {
			$tool['title'] = $label;
		}

		if($outputSchema !== []) {
			$tool['outputSchema'] = $this->normalizeSchema($outputSchema);
		}

		$tool['annotations'] = $this->getAnnotations($definition, $function);
		foreach (['batchable', 'batchIndependent', 'maxBatchSize'] as $key) {
			if (array_key_exists($key, $definition)) {
				$tool['annotations'][$key] = $definition[$key];
			}
			elseif (array_key_exists($key, $function)) {
				$tool['annotations'][$key] = $function[$key];
			}
		}

		return $tool;
	}

	/**
	 * Preserve JSON Schema object positions when PHP represents an empty map as [].
	 */
	public function normalizeSchema(mixed $schema): mixed {
		if (!is_array($schema)) { return $schema; }
		if ($schema === []) { return (object)[]; }
		foreach (['properties', 'patternProperties', '$defs', 'definitions', 'dependentSchemas'] as $key) {
			if (!is_array($schema[$key] ?? null)) { continue; }
			$map = [];
			foreach ($schema[$key] as $name => $child) { $map[$name] = $this->normalizeSchema($child); }
			$schema[$key] = $map === [] ? (object)[] : $map;
		}
		foreach (['allOf', 'anyOf', 'oneOf', 'prefixItems'] as $key) {
			if (is_array($schema[$key] ?? null)) { $schema[$key] = array_map(fn(mixed $child): mixed => $this->normalizeSchema($child), $schema[$key]); }
		}
		foreach (['items', 'additionalProperties', 'contains', 'not', 'if', 'then', 'else', 'propertyNames'] as $key) {
			if (array_key_exists($key, $schema)) { $schema[$key] = $this->normalizeSchema($schema[$key]); }
		}
		if (($schema['dependentRequired'] ?? null) === []) { $schema['dependentRequired'] = (object)[]; }
		return $schema;
	}

	/**
	 * @param array<string,mixed> $definition
	 * @param array<string,mixed> $function
	 * @return array<string,mixed>
	 */
	private function getOutputSchema(array $definition, array $function): array {
		if(is_array($definition['outputSchema'] ?? null)) {
			return $definition['outputSchema'];
		}

		if(is_array($function['outputSchema'] ?? null)) {
			return $function['outputSchema'];
		}

		return [];
	}

	/**
	 * @param array<string,mixed> $definition
	 * @param array<string,mixed> $function
	 * @return array<string,mixed>
	 */
	private function getAnnotations(array $definition, array $function): array {
		$annotations = is_array($definition['annotations'] ?? null) ? $definition['annotations'] : [];

		if(is_array($function['annotations'] ?? null)) {
			$annotations = array_merge($annotations, $function['annotations']);
		}

		foreach(self::MCP_ANNOTATION_KEYS as $key) {
			if(array_key_exists($key, $definition) && is_bool($definition[$key])) {
				$annotations[$key] = $definition[$key];
			}

			if(array_key_exists($key, $function) && is_bool($function[$key])) {
				$annotations[$key] = $function[$key];
			}
		}

		$readOnly = ($annotations['readOnlyHint'] ?? false) === true;
		$annotations['readOnlyHint'] = $readOnly;
		$annotations['destructiveHint'] = $this->boolAnnotation(
			$annotations,
			'destructiveHint',
			!$readOnly
		);
		$annotations['idempotentHint'] = $this->boolAnnotation(
			$annotations,
			'idempotentHint',
			$readOnly
		);
		$annotations['openWorldHint'] = $this->boolAnnotation(
			$annotations,
			'openWorldHint',
			true
		);

		return $annotations;
	}

	/**
	 * @param array<string,mixed> $annotations
	 */
	private function boolAnnotation(array $annotations, string $key, bool $default): bool {
		return is_bool($annotations[$key] ?? null) ? $annotations[$key] : $default;
	}
}

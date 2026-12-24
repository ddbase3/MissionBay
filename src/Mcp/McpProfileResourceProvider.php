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
use Base3\MissionBay\Api\IAgentResourceProvider;
use Base3\MissionBay\Orchestrator\Program\ToolProgramDefinitionService;

/**
 * McpProfileResourceProvider
 *
 * Exposes the active MCP profile as a read-only MCP resource. Sensitive values
 * such as bearer tokens are intentionally not exposed.
 */
class McpProfileResourceProvider implements IAgentResourceProvider {

	private const URI_PREFIX = 'missionbay://profile/';
	private const DOC_PREFIX = 'missionbay://docs/';

	/**
	 * @param array<string,mixed> $profile
	 */
	public function __construct(private readonly array $profile) {}

	public static function getName(): string {
		return 'mcpprofileresourceprovider';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function getResourceDefinitions(IAgentContext $context): array {
		$id = $this->profileId();

		if($id === '') {
			return [];
		}

		$definitions = [[
			'uri' => self::URI_PREFIX . rawurlencode($id),
			'name' => 'missionbay-profile-' . $id,
			'title' => 'MissionBay MCP Profile: ' . $this->profileLabel(),
			'description' => $this->profileDescription(),
			'mimeType' => 'application/json'
		]];
		foreach (['usage', 'programming', 'examples'] as $name) {
			$definitions[] = [
				'uri' => self::DOC_PREFIX . $name,
				'name' => 'missionbay-' . $name,
				'mimeType' => 'text/plain'
			];
		}
		return $definitions;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function readResource(string $uri, IAgentContext $context): ?array {
		$id = $this->profileId();

		if ($id !== '' && str_starts_with($uri, self::DOC_PREFIX)) {
			$text = $this->getDocumentation(substr($uri, strlen(self::DOC_PREFIX)));
			return $text === null ? null : ['contents' => [['uri' => $uri, 'mimeType' => 'text/plain', 'text' => $text]]];
		}

		if($id === '' || $uri !== self::URI_PREFIX . rawurlencode($id)) {
			return null;
		}

		return [
			'contents' => [[
				'uri' => $uri,
				'mimeType' => 'application/json',
				'text' => $this->encode($this->safeProfile())
			]]
		];
	}

	/**
	 * Shared with full discovery results for clients that do not read resources.
	 */
	public static function getProgrammingGuide(): string {
		$language = new ToolProgramDefinitionService();
		return implode("\n", [
			'Run a program via missionbay_execute with program and fingerprints. The fingerprints object must contain exactly the names referenced by the program, using current full discovery fingerprints. Use {} for a program with no tool calls.',
			...$language->getSyntaxReference(),
			...$language->getExecutionReference(),
			'MCP permits only explicitly read-only functions with supported contracts inside programs. Catalog operations are not available in MCP programs; use missionbay_search_tools separately. One HTTP request has no suspended continuation. The server checks its execution deadline between instructions and calls; running domain code cannot be interrupted by this VM.'
		]);
	}

	private function getDocumentation(string $name): ?string {
		return match ($name) {
			'usage' => McpToolDefinitionMapper::getInstructions(),
			'programming' => self::getProgrammingGuide(),
			'examples' => implode("\n", [
				'Search: {"query":"time","detail":"full"}',
				'Single call: {"tool":"exact_name","arguments":{},"fingerprint":"<fingerprint from full search>"}',
				'Program: {"program":"let r = tools[\"exact_name\"]({}); return r;","fingerprints":{"exact_name":"<fingerprint from full search>"}}',
				'Examples use placeholder names and fingerprints. Always use the current actual schemas and exact discovered values.'
			]),
			default => null
		};
	}

	/**
	 * @return array<string,mixed>
	 */
	private function safeProfile(): array {
		$tools = $this->profile['tools'] ?? [];

		if(!is_array($tools)) {
			$tools = [];
		}

		$type = strtolower(trim((string)($this->profile['type'] ?? 'mcp')));
		$internalEnabled = array_key_exists('internal_enabled', $this->profile)
			? $this->toBool($this->profile['internal_enabled'])
			: true;
		$mcpEnabled = array_key_exists('mcp_enabled', $this->profile)
			? $this->toBool($this->profile['mcp_enabled'])
			: in_array($type, ['mcp', 'hybrid'], true);

		return [
			'id' => $this->profileId(),
			'label' => $this->profileLabel(),
			'description' => $this->profileDescription(),
			'type' => $type,
			'enabled' => $this->isEnabled(),
			'internal_enabled' => $internalEnabled,
			'mcp_enabled' => $mcpEnabled,
			'token_configured' => trim((string)($this->profile['token'] ?? '')) !== '',
			'tools' => array_values(array_map('strval', $tools))
		];
	}

	private function profileId(): string {
		return trim((string)($this->profile['id'] ?? ''));
	}

	private function profileLabel(): string {
		$label = trim((string)($this->profile['label'] ?? ''));

		return $label !== '' ? $label : $this->profileId();
	}

	private function profileDescription(): string {
		$description = trim((string)($this->profile['description'] ?? ''));

		if($description !== '') {
			return $description;
		}

		return 'MissionBay MCP profile.';
	}

	private function isEnabled(): bool {
		$value = $this->profile['enabled'] ?? true;

		if(is_bool($value)) {
			return $value;
		}

		if(is_int($value)) {
			return $value !== 0;
		}

		$value = strtolower(trim((string)$value));

		return !in_array($value, ['0', 'false', 'no', 'off'], true);
	}

	private function toBool(mixed $value): bool {
		if(is_bool($value)) return $value;
		if(is_int($value)) return $value !== 0;
		return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
	}

	private function encode(array $data): string {
		$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		return is_string($json) ? $json : '{}';
	}
}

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


namespace Base3\MissionBay\Resource\AgentTool\Workspace;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\CoreFoundation\Api\IOutputSchemaProvider;
use Base3\MissionBay\Workspace\WorkspaceProtocol;
use InvalidArgumentException;
use RuntimeException;

/**
 * Read-only tools for the current user's personal skills. Installation is a host operation only.
 */
final class WorkspaceSkillsAgentTool extends AbstractWorkspaceAgentTool implements IOutputSchemaProvider {

	public static function getName(): string {
		return 'workspaceskillsagenttool';
	}

	public function getToolDefinitions(): array {
		return [
			$this->definition('workspace_skills',
				['cursor' => ['type' => 'string'], 'limit' => ['type' => 'integer','minimum' => 1,'maximum' => 100]], []),
			$this->definition('workspace_skill',
				['name' => ['type' => 'string'], 'release' => ['type' => 'string']], ['name']),
			$this->definition('workspace_skill_file',
				['name' => ['type' => 'string'], 'path' => ['type' => 'string'], 'release' => ['type' => 'string'],
				'offset' => ['type' => 'integer','minimum' => 0], 'length' => ['type' => 'integer','minimum' => 1,'maximum' => 32768]], ['name','path'])
		];
	}

	/**
	 * Describe the existing personal skill catalog, instructions and file range
	 * results, including the exact release and offset needed by dependent calls.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function getOutputSchemas(): array {
		$string = ['type' => 'string'];
		$release = ['type' => 'string', 'minLength' => 1, 'maxLength' => 512];
		$summary = [
			'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64, 'pattern' => '^[a-z0-9]+(?:-[a-z0-9]+)*$'],
			'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
			'release' => $release,
			'digest' => ['type' => 'string', 'pattern' => '^[0-9a-f]{64}$']
		];
		$object = static fn(array $properties): array => [
			'type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)
		];
		return [
			'workspace_skills' => $object([
				'release' => $release, 'items' => ['type' => 'array', 'items' => $object($summary)],
				'next_cursor' => ['type' => ['string', 'null'], 'minLength' => 1, 'maxLength' => 512],
				'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200]
			]),
			'workspace_skill' => $object($summary + [
				'instructions' => ['type' => 'string', 'maxLength' => 131072],
				'license' => ['type' => ['string', 'null']], 'metadata' => ['type' => 'object']
			]),
			'workspace_skill_file' => $object([
				'release' => $release, 'next_offset' => ['type' => 'integer', 'minimum' => 0],
				'encoding' => ['type' => 'string', 'enum' => ['utf-8', 'base64']], 'data' => $string
			])
		];
	}

	public function callTool(string $name, array $arguments, IAgentContext $context): mixed {
		$allowed = match ($name) {
			'workspace_skills' => ['cursor','limit'],
			'workspace_skill' => ['name','release'],
			'workspace_skill_file' => ['name','path','release','offset','length'],
			default => throw new InvalidArgumentException('Unknown workspace skill tool.')
		};
		$this->assertArguments($arguments, $allowed);
		[$service, $workspace] = $this->access($context, 'skills');
		$sandbox = $service->getSandbox($workspace->sandbox);
		$release = $sandbox['catalog_release'] ?? null;
		if (!is_string($release) || $release === '') {
			throw new RuntimeException('Personal skill catalog release unavailable.');
		}
		if (($arguments['release'] ?? $release) !== $release) {
			throw new RuntimeException('Personal skill catalog changed; discover current release again.');
		}
		if ($name === 'workspace_skills') {
			return ['release' => $release] + $service->listSkills($workspace->sandbox, $release,
				$this->optionalString($arguments, 'cursor'), $this->integer($arguments, 'limit', 25, 1, 100));
		}
		$skill = $this->string($arguments, 'name', 64);
		WorkspaceProtocol::skill($skill);
		if ($name === 'workspace_skill') {
			return $service->getSkill($workspace->sandbox, $skill, $release);
		}
		$offset = $this->integer($arguments, 'offset', 0, 0, PHP_INT_MAX - 32768);
		$length = $this->integer($arguments, 'length', 16384, 1, 32768);
		$stream = fopen('php://temp/maxmemory:32768', 'w+b');
		if ($stream === false) {
			throw new RuntimeException('Cannot open workspace skill stream.');
		}
		try {
			$meta = $service->readSkillFile($workspace->sandbox, $skill, $release, $this->string($arguments, 'path'), $stream,
				'bytes=' . $offset . '-' . ($offset + $length - 1));
			if ($meta['bytes'] > $length || !rewind($stream)) {
				throw new RuntimeException('Invalid skill file range.');
			}
			$bytes = stream_get_contents($stream, $length);
			if ($bytes === false || strlen($bytes) !== $meta['bytes']) {
				throw new RuntimeException('Incomplete skill file range.');
			}
			return ['release' => $release, 'next_offset' => $offset + strlen($bytes)] + $this->textResult($bytes);
		} finally {
			fclose($stream);
		}
	}
}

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
use Base3\MissionBay\Workspace\WorkspaceProtocol;
use InvalidArgumentException;
use RuntimeException;

/**
 * Async execution on the isolated remote worker; no process executes on the BASE3 host.
 */
final class WorkspaceExecutionAgentTool extends AbstractWorkspaceAgentTool {

	public static function getName(): string {
		return 'workspaceexecutionagenttool';
	}

	public function getToolDefinitions(): array {
		$id = ['type' => 'string', 'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_execution_id')];
		return [
			$this->definition('workspace_execute',
				['command' => ['type' => 'array','items' => ['type' => 'string'],'minItems' => 1,'maxItems' => 256],
				'cwd' => ['type' => 'string'], 'timeout_seconds' => ['type' => 'integer','minimum' => 1], 'stdin_open' => ['type' => 'boolean'], 'catalog_release' => ['type' => 'string', 'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_release')]], ['command'], true),
			$this->definition('workspace_execution_status', ['execution_id' => $id], ['execution_id']),
			$this->definition('workspace_execution_output',
				['execution_id' => $id,'stream' => ['type' => 'string','enum' => ['stdout','stderr']], 'offset' => ['type' => 'integer','minimum' => 0],
				'limit' => ['type' => 'integer','minimum' => 1,'maximum' => 32768]], ['execution_id','stream']),
			$this->definition('workspace_execution_input',
				['execution_id' => $id,'sequence' => ['type' => 'integer','minimum' => 0], 'content' => ['type' => 'string']], ['execution_id','sequence','content'], true),
			$this->definition('workspace_execution_close_input', ['execution_id' => $id], ['execution_id'], true),
			$this->definition('workspace_execution_cancel',
				['execution_id' => $id], ['execution_id'], true, true)
		];
	}

	public function callTool(string $name, array $arguments, IAgentContext $context): mixed {
		$allowed = match ($name) {
			'workspace_execute' => ['command','cwd','timeout_seconds','stdin_open','catalog_release'],
			'workspace_execution_status','workspace_execution_close_input','workspace_execution_cancel' => ['execution_id'],
			'workspace_execution_output' => ['execution_id','stream','offset','limit'],
			'workspace_execution_input' => ['execution_id','sequence','content'],
			default => throw new InvalidArgumentException('Unknown workspace execution tool.')
		};
		$this->assertArguments($arguments, $allowed);
		[$service, $workspace] = $this->access($context, 'execute');
		if ($name === 'workspace_execute') {
			$argv = $arguments['command'] ?? null;
			if (!is_array($argv) || !array_is_list($argv) || count($argv) < 1 || count($argv) > 256 || $argv[0] === '') {
				throw new InvalidArgumentException('Invalid command argv.');
			}
			foreach ($argv as $arg) {
				if (!is_string($arg) || strlen($arg) > 8192 || str_contains($arg, "\0")) {
					throw new InvalidArgumentException('Invalid command argument.');
				}
			}
			$cwd = $arguments['cwd'] ?? '/workspace/work';
			if (!is_string($cwd) || !str_starts_with($cwd, '/workspace/')) {
				throw new InvalidArgumentException('Invalid sandbox working directory.');
			}
			$relative = substr($cwd, strlen('/workspace/'));
			WorkspaceProtocol::path($relative, false, false);
			if (!in_array(explode('/', $relative)[0], ['input','work','output','tmp'], true)) {
				throw new InvalidArgumentException('Invalid sandbox working directory.');
			}
			$stdin = $arguments['stdin_open'] ?? false;
			if (!is_bool($stdin)) {
				throw new InvalidArgumentException('Invalid stdin flag.');
			}
			$sandbox = $service->getSandbox($workspace->sandbox);
			$release = $sandbox['catalog_release'] ?? null;
			if (!is_string($release) || $release === '') {
				throw new RuntimeException('Personal skill catalog release unavailable.');
			}
			if (($arguments['catalog_release'] ?? $release) !== $release) {
				throw new RuntimeException('Personal skill catalog changed; discover current release again.');
			}
			return $service->startExecution($workspace, ['command' => $argv, 'cwd' => $cwd, 'timeout_seconds' => $this->integer($arguments, 'timeout_seconds', 120, 1, 86400),
				'stdin_open' => $stdin, 'catalog_release' => $release], WorkspaceProtocol::uuid());
		}
		$id = WorkspaceProtocol::id($this->string($arguments, 'execution_id'));
		if ($name === 'workspace_execution_close_input') {
			$service->closeInput($workspace, $id);
			return ['closed' => true];
		}
		if ($name === 'workspace_execution_output') {
			$result = $service->readOutput($workspace, $id, $this->string($arguments, 'stream'),
				$this->integer($arguments, 'offset', 0, 0, PHP_INT_MAX), $this->integer($arguments, 'limit', 16384, 1, 32768));
			return $this->textResult($result['data']) + ['next_offset' => $result['next_offset'], 'complete' => $result['complete'], 'truncated' => $result['truncated']];
		}
		return match ($name) {
			'workspace_execution_status' => $service->getExecution($workspace, $id),
			'workspace_execution_input' => $service->sendInput($workspace, $id, $this->integer($arguments, 'sequence', -1, 0, PHP_INT_MAX), $this->string($arguments, 'content', 32768, true)),
			'workspace_execution_cancel' => $service->cancelExecution($workspace, $id),
			default => throw new InvalidArgumentException('Unknown workspace execution tool.')
		};
	}
}

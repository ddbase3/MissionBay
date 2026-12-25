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
use Base3\AssistantFoundation\Api\IAgentEventSink;
use Base3\AssistantFoundation\Dto\AgentExecutionStatus;
use Base3\CoreFoundation\Api\IOutputSchemaProvider;
use Base3\MissionBay\Orchestrator\Service\AgentBudgetGuardService;
use Base3\MissionBay\Orchestrator\Stage\AgentToolLoopContextKeys;
use Base3\MissionBay\Workspace\WorkspaceProtocol;
use InvalidArgumentException;
use RuntimeException;

/**
 * Async execution on the isolated remote worker; no process executes on the BASE3 host.
 */
final class WorkspaceExecutionAgentTool extends AbstractWorkspaceAgentTool implements IOutputSchemaProvider {

	private const WORKSPACE_PREFIX = '/workspace/';
	private const DEFAULT_CWD = '/workspace/work';
	private const DEFAULT_WAIT_SECONDS = 15;
	private const MAX_WAIT_SECONDS = 15;
	private const POLL_INTERVAL_US = 500000;
	private const MAX_POLL_REQUEST_MS = 5000;

	public static function getName(): string {
		return 'workspaceexecutionagenttool';
	}

	public function getToolDefinitions(): array {
		$id = ['type' => 'string', 'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_execution_id')];
		$cwd = [
			'type' => 'string',
			'default' => self::DEFAULT_CWD,
			'maxLength' => strlen(self::WORKSPACE_PREFIX) + 4096,
			'pattern' => '^' . self::WORKSPACE_PREFIX . '(?:' . implode('|', WorkspaceProtocol::WORKSPACE_ROOTS)
				. ')(?:/(?!\.{1,2}(?:/|$))[^/\x00-\x1f\x7f\\\\]{1,255}){0,63}(?![\s\S])',
			'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_cwd')
		];
		return [
			$this->definition('workspace_execute',
				['command' => ['type' => 'array','items' => ['type' => 'string', 'maxLength' => 8192],'minItems' => 1,'maxItems' => 256],
				'cwd' => $cwd, 'timeout_seconds' => ['type' => 'integer','minimum' => 1], 'stdin_open' => ['type' => 'boolean'], 'catalog_release' => ['type' => 'string', 'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_release')]], ['command'], true),
			$this->definition('workspace_execution_status', ['execution_id' => $id,
				'wait_seconds' => ['type' => 'integer', 'minimum' => 0, 'maximum' => self::MAX_WAIT_SECONDS, 'default' => self::DEFAULT_WAIT_SECONDS,
					'description' => $this->translation->translate('WorkspaceTools', 'tools', 'param_wait_seconds')]], ['execution_id'], volatileResult: true),
			$this->definition('workspace_execution_output',
				['execution_id' => $id,'stream' => ['type' => 'string','enum' => ['stdout','stderr']], 'offset' => ['type' => 'integer','minimum' => 0],
				'limit' => ['type' => 'integer','minimum' => 1,'maximum' => 32768]], ['execution_id','stream'], volatileResult: true),
			$this->definition('workspace_execution_input',
				['execution_id' => $id,'sequence' => ['type' => 'integer','minimum' => 0], 'content' => ['type' => 'string']], ['execution_id','sequence','content'], true),
			$this->definition('workspace_execution_close_input', ['execution_id' => $id], ['execution_id'], true),
			$this->definition('workspace_execution_cancel',
				['execution_id' => $id], ['execution_id'], true, true)
		];
	}

	/**
	 * Describe actual Execution, InputReceipt and stream-chunk results from the
	 * existing Workspace API. Both native and program calls use these contracts.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function getOutputSchemas(): array {
		$string = ['type' => 'string'];
		$nullableString = ['type' => ['string', 'null']];
		$count = ['type' => 'integer', 'minimum' => 0];
		$boolean = ['type' => 'boolean'];
		$object = static fn(array $properties): array => [
			'type' => 'object', 'properties' => $properties, 'required' => array_keys($properties)
		];
		$limits = $object(array_fill_keys([
			'cpu_millis', 'memory_bytes', 'disk_bytes', 'max_processes', 'max_execution_seconds',
			'max_upload_bytes', 'max_file_bytes', 'max_output_bytes', 'max_parallel_executions',
			'max_workspaces', 'max_workspace_ttl_seconds', 'max_chunk_bytes', 'max_inodes',
			'max_archive_entries', 'max_archive_unpacked_bytes'
		], ['type' => 'integer', 'minimum' => 1]));
		$execution = $object([
			'execution_id' => $string, 'workspace_id' => $string, 'sandbox_id' => $string,
			'status' => ['type' => 'string', 'enum' => ['queued','running','cancelling','completed','failed','cancelled','timed_out','lost']],
			'created_at' => $string, 'started_at' => $nullableString, 'finished_at' => $nullableString,
			'exit_code' => ['type' => ['integer', 'null']], 'reason' => $nullableString,
			'duration_ms' => ['type' => ['integer', 'null'], 'minimum' => 0],
			'stdout_bytes' => $count, 'stderr_bytes' => $count, 'output_complete' => $boolean,
			'output_truncated' => $boolean, 'effective_limits' => $limits, 'revision' => $string,
			'catalog_release' => $string, 'catalog_digest' => $string
		]);
		return [
			'workspace_execute' => $execution,
			'workspace_execution_status' => $execution,
			'workspace_execution_cancel' => $execution,
			'workspace_execution_output' => $object([
				'encoding' => ['type' => 'string', 'enum' => ['utf-8', 'base64']], 'data' => $string,
				'next_offset' => $count, 'complete' => $boolean, 'truncated' => $boolean
			]),
			'workspace_execution_input' => $object([
				'execution_id' => $string, 'sequence' => $count, 'accepted_bytes' => $count,
				'next_sequence' => $count, 'stdin_open' => $boolean
			]),
			'workspace_execution_close_input' => $object(['closed' => $boolean])
		];
	}

	public function callTool(string $name, array $arguments, IAgentContext $context): mixed {
		$allowed = match ($name) {
			'workspace_execute' => ['command','cwd','timeout_seconds','stdin_open','catalog_release'],
			'workspace_execution_status' => ['execution_id','wait_seconds'],
			'workspace_execution_close_input','workspace_execution_cancel' => ['execution_id'],
			'workspace_execution_output' => ['execution_id','stream','offset','limit'],
			'workspace_execution_input' => ['execution_id','sequence','content'],
			default => throw new InvalidArgumentException('Unknown workspace execution tool.')
		};
		$this->assertArguments($arguments, $allowed);
		if ($name === 'workspace_execution_status') {
			return $this->waitForStatus($context, WorkspaceProtocol::id($this->string($arguments, 'execution_id')),
				$this->integer($arguments, 'wait_seconds', self::DEFAULT_WAIT_SECONDS, 0, self::MAX_WAIT_SECONDS));
		}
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
			$cwd = array_key_exists('cwd', $arguments) ? $arguments['cwd'] : self::DEFAULT_CWD;
			try {
				if (!is_string($cwd) || !str_starts_with($cwd, self::WORKSPACE_PREFIX)) {
					throw new InvalidArgumentException('Invalid workspace path.');
				}
				// Reuse the same persistent-root and path rules as the provider.
				// The provider still verifies NFC, existence and safe directory resolution.
				WorkspaceProtocol::path(substr($cwd, strlen(self::WORKSPACE_PREFIX)));
			} catch (InvalidArgumentException $e) {
				throw new InvalidArgumentException(
					$this->translation->translate('WorkspaceTools', 'tools', 'error_cwd') . ' '
					. $this->translation->translate('WorkspaceTools', 'tools', 'param_cwd'),
					0, $e
				);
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
			'workspace_execution_input' => $service->sendInput($workspace, $id, $this->integer($arguments, 'sequence', -1, 0, PHP_INT_MAX), $this->string($arguments, 'content', 32768, true)),
			'workspace_execution_cancel' => $service->cancelExecution($workspace, $id),
			default => throw new InvalidArgumentException('Unknown workspace execution tool.')
		};
	}

	/**
	 * Read the existing execution, then poll only while its state is active.
	 * A wait deadline is not a process timeout: return the latest real status.
	 * Authorization, provider binding and cancellation are rechecked per poll.
	 * Each HTTP request is capped to the remaining window and run budget, at
	 * millisecond precision, without extending configured transport limits.
	 *
	 * @param IAgentContext $context The trusted execution context.
	 * @param string $id Existing execution UUID.
	 * @param int $waitSeconds Zero for a single immediate status read, otherwise 1..15.
	 * @return array The unmodified provider ExecutionInfo.
	 * @throws RuntimeException Cancellation, exhausted time before any observation, or access failure.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider or transport failure; never converted into a stale successful observation.
	 */
	private function waitForStatus(IAgentContext $context, string $id, int $waitSeconds): array {
		$deadline = $waitSeconds === 0 ? null : hrtime(true) + $waitSeconds * 1000000000;
		$result = null;
		while (true) {
			$this->assertWaitNotCancelled($context);
			$remainingMs = $this->remainingWaitMs($context, $deadline);
			if ($remainingMs === 0) {
				if ($result !== null) {
					return $result;
				}
				throw new RuntimeException('Workspace status wait or agent elapsed-time budget expired before status could be read.');
			}
			[$service, $workspace] = $this->access($context, 'execute');
			$this->assertWaitNotCancelled($context);
			// Authorization and provider resolution also use the existing time budget.
			$remainingMs = $this->remainingWaitMs($context, $deadline);
			if ($remainingMs === 0) {
				if ($result !== null) {
					return $result;
				}
				throw new RuntimeException('Workspace status wait or agent elapsed-time budget expired before status could be read.');
			}
			$timeout = $remainingMs === null ? null : min(self::MAX_POLL_REQUEST_MS, $remainingMs);
			$result = $service->getExecution($workspace, $id, $timeout);
			$this->assertWaitNotCancelled($context);
			if ($waitSeconds === 0 || !in_array($result['status'], ['queued', 'running', 'cancelling'], true)) {
				return $result;
			}
			$remainingMs = $this->remainingWaitMs($context, $deadline);
			if ($remainingMs === 0) {
				return $result;
			}
			usleep(min(self::POLL_INTERVAL_US, $remainingMs * 1000));
		}
	}

	private function remainingWaitMs(IAgentContext $context, ?int $deadline): ?int {
		$remainingMs = $deadline === null ? null : max(0.0, ($deadline - hrtime(true)) / 1000000);
		$budgetMs = AgentBudgetGuardService::getRemainingElapsedMs($context);
		if ($budgetMs !== null) {
			$remainingMs = min($remainingMs ?? $budgetMs, $budgetMs);
		}
		return $remainingMs === null ? null : (int)floor($remainingMs);
	}

	private function assertWaitNotCancelled(IAgentContext $context): void {
		$sink = $context->getVar(IAgentEventSink::CONTEXT_KEY);
		if ($context->getVar(AgentToolLoopContextKeys::EXECUTION_STATUS) === AgentExecutionStatus::CANCELLED
			|| ($sink instanceof IAgentEventSink && $sink->isCancelled())) {
			throw new RuntimeException('Workspace status wait cancelled.');
		}
	}
}

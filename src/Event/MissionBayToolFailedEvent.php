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

namespace Base3\MissionBay\Event;

use Base3\CoreFoundation\Event\BaseEvent;

/**
 * MissionBayToolFailedEvent
 *
 * Fired after a tool call has failed.
 */
class MissionBayToolFailedEvent extends BaseEvent {

	/**
	 * @param array<string,mixed> $arguments
	 * @param array<string,mixed> $trace
	 */
	public function __construct(
		private string $nodeId,
		private string $callId,
		private string $toolName,
		private string $label,
		private array $arguments,
		private string $errorMessage,
		private string $errorType,
		private int|string $errorCode,
		private int $iteration,
		private string $timestamp = '',
		private int $callIndex = 0,
		private array $trace = [],
		private mixed $result = null
	) {
		if ($this->timestamp === '') {
			$this->timestamp = gmdate('c');
		}
	}

	public function getNodeId(): string {
		return $this->nodeId;
	}

	public function getCallId(): string {
		return $this->callId;
	}

	public function getToolName(): string {
		return $this->toolName;
	}

	public function getLabel(): string {
		return $this->label;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getArguments(): array {
		return $this->arguments;
	}

	/**
	 * Optional structured partial result for failed executions.
	 */
	public function getResult(): mixed {
		return $this->result;
	}

	public function getErrorMessage(): string {
		return $this->errorMessage;
	}

	public function getErrorType(): string {
		return $this->errorType;
	}

	public function getErrorCode(): int|string {
		return $this->errorCode;
	}

	public function getIteration(): int {
		return $this->iteration;
	}

	public function getTimestamp(): string {
		return $this->timestamp;
	}

	public function getCallIndex(): int {
		return $this->callIndex;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getTrace(): array {
		return $this->trace;
	}
}

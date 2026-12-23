<?php declare(strict_types=1);

namespace Base3\MissionBay\Exception;

use RuntimeException;

/** Sanitized transport/protocol/provider failure, never leaks response text, secrets or host paths. */
final class WorkspaceApiException extends RuntimeException {

	public function __construct(
		public readonly int $status,
		public readonly string $problemCode,
		public readonly bool $retryable = false
	) {
		parent::__construct('Workspace API: ' . $problemCode . ($status > 0 ? ' (HTTP ' . $status . ')' : ''));
	}
}

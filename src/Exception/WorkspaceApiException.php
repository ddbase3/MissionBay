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


namespace Base3\MissionBay\Exception;

use RuntimeException;

/**
 * Sanitized transport/protocol/provider failure, never leaks response text, secrets or host paths.
 */
final class WorkspaceApiException extends RuntimeException {

	public function __construct(
		public readonly int $status,
		public readonly string $problemCode,
		public readonly bool $retryable = false
	) {
		parent::__construct('Workspace API: ' . $problemCode . ($status > 0 ? ' (HTTP ' . $status . ')' : ''));
	}
}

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


namespace Base3\MissionBay\Api;

use Base3\MissionBay\Dto\WorkspaceHttpResponse;

/**
 * Single internal HTTPS transport for the AgentSandbox driver.
 */
interface IWorkspaceHttpTransport {

	/**
	 * Sends one request, without redirects or automatic retries.
	 *
	 * @param string $url Fully formed trusted HTTPS URL.
	 * @param array<string,string> $headers Request headers, including credentials.
	 * @param string $method HTTP method.
	 * @param string|null $body Bounded JSON body; mutually exclusive with source.
	 * @param resource|null $source Caller-owned readable binary stream.
	 * @param int|null $length Exact source bytes to transfer if streaming.
	 * @param resource|null $target Caller-owned writable binary stream.
	 * @param int[] $successStatuses HTTP statuses accepted for writing binary response into target.
	 * @param int $maxBytes Hard limit applied while receiving body.
	 * @param int $timeoutSeconds HTTP request timeout, not execution duration.
	 * @param int $connectTimeoutSeconds Connection timeout.
	 * @param int|null $timeoutMilliseconds Optional positive cap for the entire request, including connection; never extends configured timeouts.
	 * @return WorkspaceHttpResponse Bounded metadata; failure bodies never written to target.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Transport, size or protocol failure. A partial target must be discarded.
	 * @throws \InvalidArgumentException An invalid stream, endpoint, or timeout cap.
	 */
	public function request(string $url, array $headers, string $method, ?string $body, mixed $source, ?int $length, mixed $target, array $successStatuses, int $maxBytes, int $timeoutSeconds, int $connectTimeoutSeconds, ?int $timeoutMilliseconds = null): WorkspaceHttpResponse;
}

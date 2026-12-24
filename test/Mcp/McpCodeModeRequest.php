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


namespace Base3\MissionBay\Test\Mcp;

use Base3\Core\Request;

/**
 * Request fixture for the actual inbound HTTP output and authorization boundary.
 */
final class McpCodeModeRequest extends Request {

	public function __construct(private readonly array $payload, string $token, array $headers = []) {
		parent::__construct();
		$this->get = ['profile' => 'profile-1'];
		$this->server = array_merge([
			'REQUEST_METHOD' => 'POST',
			'HTTP_ACCEPT' => 'application/json, text/event-stream',
			'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
			'HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25',
			'CONTENT_LENGTH' => (string)strlen(json_encode($payload, JSON_THROW_ON_ERROR))
		], $headers);
	}

	public function getJsonBody(): array {
		return $this->payload;
	}
}

<?php declare(strict_types=1);

namespace Base3\MissionBay\Test\Mcp;

use Base3\Core\Request;

/** Request fixture for the actual inbound HTTP output and authorization boundary. */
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

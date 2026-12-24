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

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IOutput;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MissionBay\Api\IAgentComponentPresetMaterializer;
use Base3\MissionBay\Dto\Mcp\McpProfileAuthorizationResult;

/**
 * Host-independent MCP HTTP endpoint for MissionBay tool profiles.
 */
final class Mcp implements IOutput {

	private const LOG_SCOPE = 'missionbay_mcp';

	public function __construct(
		private readonly IRequest $request,
		private readonly IClassMap $classMap,
		private readonly McpToolProfileRepository $profileRepository,
		private readonly McpProfileAuthorizer $profileAuthorizer,
		private readonly IAgentComponentPresetMaterializer $presetMaterializer,
		private readonly ILogger $logger
	) {}

	public static function getName(): string {
		return 'mcp';
	}

	public function getOutput(string $out = 'json', bool $final = false): string {
		if($final) {
			header('Content-Type: application/json; charset=utf-8');
		}

		$guard = $this->createHttpGuard();
		$guardError = $guard->checkBeforePayload();

		if($guardError !== null) {
			return $this->guardErrorResponse($guardError, $final);
		}

		$profileId = trim((string)$this->request->get('profile', ''));

		if($profileId === '') {
			if($final) {
				http_response_code(400);
			}

			return $this->encode([
				'jsonrpc' => '2.0',
				'id' => null,
				'error' => [
					'code' => -32602,
					'message' => 'Missing MCP profile parameter.'
				]
			]);
		}

		try {
			$profile = $this->profileRepository->getEnabledMcpProfile($profileId);
		}
		catch(\Throwable $e) {
			if($final) {
				http_response_code(404);
			}

			return $this->encode([
				'jsonrpc' => '2.0',
				'id' => null,
				'error' => [
					'code' => -32004,
					'message' => $e->getMessage()
				]
			]);
		}

		$authorization = $this->profileAuthorizer->authorize($profile);
		if(!$authorization->isAuthorized()) {
			return $this->authorizationErrorResponse($authorization, $final);
		}

		try {
			$payload = $this->readJsonPayload();
		}
		catch(\Throwable $e) {
			if($final) {
				http_response_code(400);
			}

			return $this->encode([
				'jsonrpc' => '2.0',
				'id' => null,
				'error' => [
					'code' => -32700,
					'message' => $e->getMessage()
				]
			]);
		}

		$guardError = $guard->checkAfterPayload($payload);

		if($guardError !== null) {
			return $this->guardErrorResponse($guardError, $final);
		}

		$handler = $this->createHandler();
		$responses = [];

		if($this->isList($payload)) {
			if($payload === []) {
				if($final) {
					http_response_code(400);
				}

				return $this->encode($this->jsonRpcError(null, -32600, 'Invalid Request: empty batch.'));
			}

			foreach($payload as $entry) {
				if(!is_array($entry)) {
					$responses[] = $this->jsonRpcError(null, -32600, 'Invalid Request.');
					continue;
				}

				$response = $handler->handle($entry, $profileId);

				if($response !== null) {
					$responses[] = $response;
				}
			}

			if($responses === []) {
				if($final) {
					http_response_code(202);
					header('Content-Length: 0');
				}

				return '';
			}

			return $this->encode($responses);
		}

		if(!is_array($payload)) {
			if($final) {
				http_response_code(400);
			}

			return $this->encode($this->jsonRpcError(null, -32600, 'Invalid Request.'));
		}

		$response = $handler->handle($payload, $profileId);

		if($response === null) {
			if($final) {
				http_response_code(202);
				header('Content-Length: 0');
			}

			return '';
		}

		return $this->encode($response);
	}

	/**
	 * @param array<string,mixed> $error
	 */
	private function guardErrorResponse(array $error, bool $final): string {
		$body = $error['body'] ?? [
			'jsonrpc' => '2.0',
			'id' => null,
			'error' => [
				'code' => -32000,
				'message' => 'MCP HTTP request rejected.'
			]
		];

		$response = $this->encode($body);

		if($final) {
			http_response_code((int)($error['status'] ?? 400));

			foreach(($error['headers'] ?? []) as $name => $value) {
				header((string)$name . ': ' . (string)$value);
			}

			header('Content-Length: ' . strlen($response));
		}

		return $response;
	}

	private function authorizationErrorResponse(
		McpProfileAuthorizationResult $authorization,
		bool $final
	): string {
		$statusCode = $authorization->getStatusCode() === 403 ? 403 : 401;
		$message = $statusCode === 403 ? 'Forbidden' : 'Unauthorized';
		$response = $this->encode([
			'jsonrpc' => '2.0',
			'id' => null,
			'error' => [
				'code' => $statusCode === 403 ? -32003 : -32001,
				'message' => $message
			]
		]);

		if($final) {
			http_response_code($statusCode);
			if($statusCode === 401) {
				header('WWW-Authenticate: Bearer');
			}
			header('Content-Length: ' . strlen($response));
		}

		return $response;
	}

	private function createHttpGuard(): McpHttpGuard {
		return new McpHttpGuard($this->request, $this->logger);
	}

	private function createHandler(): McpJsonRpcHandler {
		$definitionMapper = new McpToolDefinitionMapper();
		$resultMapper = new McpToolResultMapper();
		$materializer = new McpToolPresetMaterializer(
			$this->presetMaterializer,
			$this->logger
		);

		return new McpJsonRpcHandler(
			$this->profileRepository,
			$materializer,
			$definitionMapper,
			$resultMapper,
			$this->classMap,
			$this->logger
		);
	}

	private function readJsonPayload(): mixed {
		$payload = $this->request->getJsonBody();

		if($payload !== []) {
			return $payload;
		}

		$raw = file_get_contents('php://input');

		if(!is_string($raw) || trim($raw) === '') {
			throw new \RuntimeException('Empty JSON-RPC request body.');
		}

		return $this->decodeJsonPayload($raw);
	}

	private function decodeJsonPayload(string $raw): mixed {
		$decoded = json_decode($raw, true);

		if(json_last_error() !== JSON_ERROR_NONE) {
			throw new \RuntimeException('Parse error: ' . json_last_error_msg());
		}

		return $decoded;
	}

	private function isList(mixed $value): bool {
		if(!is_array($value)) {
			return false;
		}

		if(function_exists('array_is_list')) {
			return array_is_list($value);
		}

		return array_keys($value) === range(0, count($value) - 1);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function jsonRpcError(mixed $id, int $code, string $message): array {
		return [
			'jsonrpc' => '2.0',
			'id' => $id,
			'error' => [
				'code' => $code,
				'message' => $message
			]
		];
	}

	private function encode(mixed $data): string {
		$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		if(!is_string($json)) {
			$this->logger->logLevel(ILogger::ERROR, 'Failed to encode MCP response.', [
				'scope' => self::LOG_SCOPE,
				'error' => json_last_error_msg()
			]);

			return '{"error":"Failed to encode MCP response."}';
		}

		return $json;
	}
}

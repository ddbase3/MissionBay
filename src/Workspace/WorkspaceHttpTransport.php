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


namespace Base3\MissionBay\Workspace;

use Base3\MissionBay\Api\IWorkspaceHttpTransport;
use Base3\MissionBay\Dto\WorkspaceHttpResponse;
use Base3\MissionBay\Exception\WorkspaceApiException;

/**
 * Bounded, binary-safe HTTPS transport. No alternate transport or credential forwarding.
 */
final class WorkspaceHttpTransport implements IWorkspaceHttpTransport {

	public function request(string $url, array $headers, string $method, ?string $body, mixed $source, ?int $length, mixed $target, array $successStatuses, int $maxBytes, int $timeoutSeconds, int $connectTimeoutSeconds, ?int $timeoutMilliseconds = null): WorkspaceHttpResponse {
		if (!extension_loaded('curl')) {
			throw new WorkspaceApiException(0, 'curl_unavailable');
		}
		if ($maxBytes < 0 || ($source !== null && (!is_resource($source) || $length === null || $length < 0 || $body !== null))
			|| ($target !== null && !is_resource($target))) {
			throw new \InvalidArgumentException('Invalid workspace stream.');
		}
		if ($timeoutMilliseconds !== null && $timeoutMilliseconds < 1) {
			throw new \InvalidArgumentException('Invalid workspace HTTP request timeout cap.');
		}
		$parsed = parse_url($url);
		if ($parsed === false || ($parsed['scheme'] ?? '') !== 'https' || empty($parsed['host'])
			|| isset($parsed['user'], $parsed['pass']) || isset($parsed['user']) || isset($parsed['fragment'])) {
			throw new \InvalidArgumentException('Workspace HTTPS endpoint is invalid.');
		}
		$wireHeaders = [];
		foreach ($headers as $key => $value) {
			if (!preg_match('/^[A-Za-z0-9-]+$/D', $key) || preg_match('/[\r\n\x00]/', $value)) {
				throw new \InvalidArgumentException('Invalid workspace HTTP header.');
			}
			$wireHeaders[] = $key . ': ' . $value;
		}

		$ch = curl_init($url);
		if ($ch === false) {
			throw new WorkspaceApiException(0, 'transport_init_failed');
		}
		$status = 0;
		$responseHeaders = [];
		$responseBody = '';
		$received = 0;
		$sent = 0;
		$failure = null;
		$expectedInstance = $headers['X-Provider-Instance-ID'] ?? null;
		$options = [
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_RETURNTRANSFER => false,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_CONNECTTIMEOUT => $connectTimeoutSeconds,
			CURLOPT_TIMEOUT => $timeoutSeconds,
			CURLOPT_HTTPHEADER => $wireHeaders,
			CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$status, &$responseHeaders): int {
				if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $match)) {
					$status = (int)$match[1];
					$responseHeaders = [];
				} elseif (($colon = strpos($line, ':')) !== false) {
					$name = strtolower(trim(substr($line, 0, $colon)));
					$responseHeaders[$name] = trim(substr($line, $colon + 1));
				}
				return strlen($line);
			},
			CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$status, &$responseHeaders, &$responseBody, &$received, &$failure, $target, $successStatuses, $maxBytes, $expectedInstance): int {
				$size = strlen($chunk);
				if ($target !== null && in_array($status, $successStatuses, true)) {
					// Before emitting any binary bytes to caller, verify the authenticated provider identity.
					if ($expectedInstance !== null && ($responseHeaders['x-provider-instance-id'] ?? '') !== $expectedInstance) {
						$failure = 'provider_instance_mismatch';
						return 0;
					}
					$type = strtolower(trim(explode(';', $responseHeaders['content-type'] ?? '')[0]));
					if (!in_array($type, ['application/octet-stream', 'application/zip'], true)) {
						$failure = 'invalid_binary_content_type';
						return 0;
					}
					if ($received > $maxBytes - $size) {
						$failure = 'response_size_limit';
						return 0;
					}
					$written = fwrite($target, $chunk);
					if ($written !== $size) {
						$failure = 'stream_write_failed';
						return 0;
					}
					$received += $size;
				} else {
					// Errors and JSON are always bounded, never written to a binary target.
					$cap = $target !== null ? 1048576 : $maxBytes;
					if (strlen($responseBody) > $cap - $size) {
						$failure = 'response_size_limit';
						return 0;
					}
					$responseBody .= $chunk;
				}
				return $size;
			}
		];
		if ($timeoutMilliseconds !== null) {
			// These options use millisecond precision and replace the seconds options.
			unset($options[CURLOPT_TIMEOUT], $options[CURLOPT_CONNECTTIMEOUT]);
			$options[CURLOPT_TIMEOUT_MS] = min($timeoutSeconds * 1000, $timeoutMilliseconds);
			$options[CURLOPT_CONNECTTIMEOUT_MS] = min($connectTimeoutSeconds * 1000, $options[CURLOPT_TIMEOUT_MS]);
		}
		if ($method === 'HEAD') {
			$options[CURLOPT_NOBODY] = true;
		}
		if ($body !== null) {
			$options[CURLOPT_POSTFIELDS] = $body;
		}
		if ($source !== null) {
			$options[CURLOPT_UPLOAD] = true;
			$options[CURLOPT_INFILESIZE] = $length;
			$options[CURLOPT_READFUNCTION] = static function ($ch, $fd, int $requested) use ($source, $length, &$sent, &$failure): string {
				$remaining = $length - $sent;
				if ($remaining === 0) {
					return '';
				}
				$data = fread($source, min($requested, $remaining));
				if ($data === false || $data === '') {
					$failure = 'stream_read_failed';
					return '';
				}
				$sent += strlen($data);
				return $data;
			};
		}
		try {
			if (!curl_setopt_array($ch, $options) || curl_exec($ch) === false || $failure !== null) {
				throw new WorkspaceApiException($status, $failure ?? 'transport_failed', $failure === null);
			}
			$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
			if ($source !== null && in_array($status, $successStatuses, true) && $sent !== $length) {
				throw new WorkspaceApiException($status, 'incomplete_upload');
			}
			if ($target !== null && in_array($status, $successStatuses, true)) {
				if ($expectedInstance !== null && ($responseHeaders['x-provider-instance-id'] ?? '') !== $expectedInstance) {
					throw new WorkspaceApiException($status, 'provider_instance_mismatch');
				}
				$type = strtolower(trim(explode(';', $responseHeaders['content-type'] ?? '')[0]));
				if (!in_array($type, ['application/octet-stream', 'application/zip'], true)) {
					throw new WorkspaceApiException($status, 'invalid_binary_content_type');
				}
				if (isset($responseHeaders['content-length']) && (!ctype_digit($responseHeaders['content-length'])
					|| (int)$responseHeaders['content-length'] !== $received)) {
					throw new WorkspaceApiException($status, 'incomplete_download');
				}
			}
			return new WorkspaceHttpResponse($status, $responseHeaders, $responseBody, $received);
		} finally {
			curl_close($ch);
		}
	}
}

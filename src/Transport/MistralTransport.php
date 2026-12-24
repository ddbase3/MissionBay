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

namespace Base3\MissionBay\Transport;

use Base3\AssistantFoundation\Api\IAiFileProvider;
use Base3\AssistantFoundation\Dto\AiFileResource;
use Base3\AssistantFoundation\Exception\AiProviderRequestException;

class MistralTransport implements IAiFileProvider {

	/**
	 * @var array<string,mixed>
	 */
	protected array $options = [];

	public static function getName(): string {
		return 'mistraltransport';
	}

	/**
	 * @param array<string,mixed> $options
	 */
	public function setOptions(array $options): void {
		$this->options = array_merge($this->options, $options);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getOptions(): array {
		return $this->options;
	}

	public function request(string $path, array $payload, array $options = []): array {
		$url = $this->buildUrl($path);
		$method = strtoupper(trim((string)($options['method'] ?? 'POST')));

		if($method === 'GET' && count($payload) > 0) {
			$query = http_build_query($payload);

			if($query !== '') {
				$url .= (str_contains($url, '?') ? '&' : '?') . $query;
			}
		}

		$jsonPayload = null;

		if($method !== 'GET') {
			$jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

			if($jsonPayload === false) {
				throw new \RuntimeException('Failed to encode Mistral transport request payload.');
			}
		}

		$headers = $this->buildHeaders($options);
		$timeout = $this->resolveTimeout($options);
		$connectTimeout = $this->resolveConnectTimeout($options);

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);

		$this->applyRequestMethod($ch, $method, $jsonPayload);

		$result = curl_exec($ch);

		if($result === false) {
			$error = curl_error($ch);
			curl_close($ch);
			throw new \RuntimeException('Mistral transport request failed: ' . $error);
		}

		$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if($httpCode < 200 || $httpCode >= 300) {
			throw new AiProviderRequestException(
				'Mistral transport request failed with status ' . $httpCode . ': ' . (string)$result,
				$httpCode,
				(string)$result
			);
		}

		if(trim((string)$result) === '') {
			return [];
		}

		$data = json_decode((string)$result, true);

		if(!is_array($data)) {
			throw new \RuntimeException('Invalid JSON response from Mistral transport: ' . substr((string)$result, 0, 200));
		}

		return $data;
	}

	public function stream(string $path, array $payload, callable $onChunk, array $options = []): void {
		$url = $this->buildUrl($path);
		$method = strtoupper(trim((string)($options['method'] ?? 'POST')));

		if($method === 'GET' && count($payload) > 0) {
			$query = http_build_query($payload);

			if($query !== '') {
				$url .= (str_contains($url, '?') ? '&' : '?') . $query;
			}
		}

		$jsonPayload = null;

		if($method !== 'GET') {
			$jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

			if($jsonPayload === false) {
				throw new \RuntimeException('Failed to encode Mistral transport stream payload.');
			}
		}

		$headers = $this->buildHeaders($options);
		$connectTimeout = $this->resolveConnectTimeout($options);
		$responseBuffer = '';

		$ch = curl_init($url);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_TIMEOUT, 0);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);

		$this->applyRequestMethod($ch, $method, $jsonPayload);

		curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $chunk) use ($onChunk, &$responseBuffer) {
			$chunk = (string)$chunk;
			$responseBuffer .= $chunk;
			$onChunk($chunk);

			return strlen($chunk);
		});

		$result = curl_exec($ch);

		if($result === false) {
			$error = curl_error($ch);
			curl_close($ch);
			throw new \RuntimeException('Mistral transport streaming request failed: ' . $error);
		}

		$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if($httpCode < 200 || $httpCode >= 300) {
			throw new AiProviderRequestException(
				'Mistral transport streaming request failed with status ' . $httpCode . ': ' . substr($responseBuffer, 0, 500),
				$httpCode,
				$responseBuffer
			);
		}
	}

	public function uploadFile(
		string $path,
		AiFileResource $file,
		array $fields = [],
		array $options = []
	): array {
		$url = $this->buildUrl($path);
		$headers = $this->buildHeaders($options, false);
		$timeout = $this->resolveTimeout($options);
		$connectTimeout = $this->resolveConnectTimeout($options);
		$postFields = [];

		foreach($fields as $key => $value) {
			if(!is_scalar($value)) {
				throw new \InvalidArgumentException('Mistral multipart field must be scalar: ' . (string)$key);
			}
			$postFields[(string)$key] = (string)$value;
		}

		$tempPath = tempnam(sys_get_temp_dir(), 'base3_mistral_');
		if(!is_string($tempPath) || $tempPath === '') {
			throw new \RuntimeException('Could not create temporary file for Mistral upload.');
		}

		try {
			if(file_put_contents($tempPath, $file->getContent()) === false) {
				throw new \RuntimeException('Could not write temporary file for Mistral upload.');
			}

			$postFields['file'] = new \CURLFile(
				$tempPath,
				$file->getMimeType(),
				$file->getName()
			);

			$ch = curl_init($url);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $connectTimeout);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);

			$result = curl_exec($ch);

			if($result === false) {
				$error = curl_error($ch);
				curl_close($ch);
				throw new \RuntimeException('Mistral file upload failed: ' . $error);
			}

			$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
		}
		finally {
			if(is_file($tempPath)) {
				unlink($tempPath);
			}
		}

		if($httpCode < 200 || $httpCode >= 300) {
			throw new AiProviderRequestException(
				'Mistral file upload failed with status ' . $httpCode . ': ' . (string)$result,
				$httpCode,
				(string)$result
			);
		}

		$data = json_decode((string)$result, true);
		if(!is_array($data)) {
			throw new \RuntimeException('Invalid JSON response from Mistral file upload.');
		}

		return $data;
	}

	private function buildUrl(string $path): string {
		$endpoint = trim((string)($this->options['endpoint'] ?? ''));
		$path = trim($path);

		if($path !== '' && preg_match('#^https?://#i', $path) === 1) {
			return $path;
		}

		if($endpoint === '') {
			throw new \RuntimeException('Missing Mistral transport endpoint.');
		}

		if($path === '') {
			return $endpoint;
		}

		$normalizedPath = '/' . ltrim($path, '/');
		$endpointPath = (string)(parse_url($endpoint, PHP_URL_PATH) ?? '');

		if($endpointPath !== '') {
			$normalizedEndpointPath = '/' . trim($endpointPath, '/');

			if(rtrim($normalizedEndpointPath, '/') === rtrim($normalizedPath, '/')) {
				return $endpoint;
			}

			if(
				$normalizedEndpointPath !== '/'
				&& str_starts_with($normalizedPath . '/', rtrim($normalizedEndpointPath, '/') . '/')
			) {
				$suffix = substr($normalizedPath, strlen(rtrim($normalizedEndpointPath, '/')));

				if($suffix === false || $suffix === '') {
					return $endpoint;
				}

				$normalizedPath = '/' . ltrim($suffix, '/');
			}
		}

		return rtrim($endpoint, '/') . $normalizedPath;
	}

	/**
	 * @param array<string,mixed> $options
	 * @return array<int,string>
	 */
	private function buildHeaders(array $options, bool $includeJsonContentType = true): array {
		$apiKey = trim((string)($options['apikey'] ?? $this->options['apikey'] ?? ''));

		if($apiKey === '') {
			throw new \RuntimeException('Missing API key for Mistral transport.');
		}

		$headers = $includeJsonContentType ? ['Content-Type: application/json'] : [];
		$headers[] = 'Authorization: Bearer ' . $apiKey;

		foreach(($options['headers'] ?? []) as $header) {
			if(is_string($header) && trim($header) !== '') {
				$headers[] = $header;
			}
		}

		return $headers;
	}

	/**
	 * @param resource $ch
	 */
	private function applyRequestMethod($ch, string $method, ?string $jsonPayload): void {
		if($method === 'GET') {
			curl_setopt($ch, CURLOPT_HTTPGET, true);
			return;
		}

		if($method === 'POST') {
			curl_setopt($ch, CURLOPT_POST, true);
		}
		else {
			curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
		}

		if($jsonPayload !== null) {
			curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
		}
	}

	/**
	 * @param array<string,mixed> $options
	 */
	private function resolveTimeout(array $options): int {
		$timeout = (int)($options['timeout'] ?? $this->options['timeout'] ?? 60);

		return $timeout > 0 ? $timeout : 60;
	}

	/**
	 * @param array<string,mixed> $options
	 */
	private function resolveConnectTimeout(array $options): int {
		$timeout = (int)($options['connect_timeout'] ?? $this->options['connect_timeout'] ?? 15);

		return $timeout > 0 ? $timeout : 15;
	}
}

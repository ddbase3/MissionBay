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

use Base3\MissionBay\Dto\SandboxReference;
use Base3\MissionBay\Exception\WorkspaceApiException;

/**
 * Shared path and bounded parameter validation, not a second file service or authorization mechanism.
 */
final class WorkspaceProtocol {

	/** Persistent logical workspace roots accepted by the provider path validator. */
	public const WORKSPACE_ROOTS = ['input', 'work', 'output'];

	public static function uuid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}

	public static function path(string $path, bool $root = false, bool $workspace = true): string {
		if ($path === '' && $root) {
			return '';
		}
		if ($path === '' || strlen($path) > 4096 || !preg_match('//u', $path) || preg_match('/[\x00-\x1f\x7f\\\\]/', $path)) {
			throw new \InvalidArgumentException('Invalid workspace path.');
		}
		$parts = explode('/', $path);
		if (count($parts) > 64 || in_array('', $parts, true) || in_array('.', $parts, true) || in_array('..', $parts, true)
			|| ($workspace && !in_array($parts[0], self::WORKSPACE_ROOTS, true))) {
			throw new \InvalidArgumentException('Invalid workspace path.');
		}
		foreach ($parts as $part) {
			if (strlen($part) > 255) {
				throw new \InvalidArgumentException('Invalid workspace path segment.');
			}
		}
		// Exact UTF-8 bytes preserved; authoritative NFC and filesystem checks belong to the server.
		return $path;
	}

	public static function file(string $path): string {
		self::path($path);
		if (!str_contains($path, '/')) {
			throw new \InvalidArgumentException('Workspace root cannot be changed.');
		}
		return $path;
	}

	public static function skill(string $name): string {
		if (strlen($name) > 64 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $name)) {
			throw new \InvalidArgumentException('Invalid skill name.');
		}
		return rawurlencode($name);
	}

	public static function id(string $id): string {
		SandboxReference::assertUuid($id);
		return $id;
	}

	public static function etag(string $value): string {
		if (!preg_match('/^"[\x21\x23-\x7e\x80-\xff]+"$/D', $value)) {
			throw new \InvalidArgumentException('Invalid workspace revision.');
		}
		return $value;
	}

	public static function page(?string $cursor, int $limit): array {
		if ($limit < 1 || $limit > 200 || ($cursor !== null && ($cursor === '' || strlen($cursor) > 512))) {
			throw new \InvalidArgumentException('Invalid workspace page.');
		}
		return array_filter(['cursor' => $cursor, 'limit' => $limit], static fn($v) => $v !== null);
	}

	public static function checkPage(array $data): array {
		if (!isset($data['items'], $data['limit']) || !is_array($data['items']) || !array_is_list($data['items'])
			|| !is_int($data['limit']) || $data['limit'] < 1 || $data['limit'] > 200
			|| !array_key_exists('next_cursor', $data) || ($data['next_cursor'] !== null && (!is_string($data['next_cursor']) || $data['next_cursor'] === ''))
			|| count($data['items']) > $data['limit']) {
			throw new WorkspaceApiException(0, 'invalid_page');
		}
		return $data;
	}

	public static function range(?string $range, ?string $etag = null): array {
		$headers = [];
		if ($range !== null) {
			if (!preg_match('/^bytes=(?:[0-9]+-[0-9]*|-[0-9]+)$/D', $range)) {
				throw new \InvalidArgumentException('Invalid byte range.');
			}
			$headers['Range'] = $range;
		}
		if ($etag !== null) {
			// Strong If-Match prevents a bounded range request returning a different full file.
			$headers['If-Match'] = self::etag($etag);
		}
		return $headers;
	}
}

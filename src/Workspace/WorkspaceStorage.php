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

use Base3\MissionBay\Api\IWorkspaceStorage;
use Base3\MissionBay\Dto\WorkspaceReference;
use Base3\MissionBay\Exception\WorkspaceApiException;
use InvalidArgumentException;

/**
 * Existing ResourceFoundation file contract backed by a single remote workspace.
 */
final class WorkspaceStorage implements IWorkspaceStorage {

	private const MAX_STRING_BYTES = 8388608;
	private const MAX_LIST_ITEMS = 10000;

	public function __construct(
		private readonly Base3WorkspaceService $service,
		private readonly WorkspaceReference $workspace
	) {}

	public function listPage(string $path = '', ?string $cursor = null, int $limit = 50, bool $recursive = false): array {
		$path = WorkspaceProtocol::path($path, true);
		$page = WorkspaceProtocol::checkPage($this->service->workspaceJson($this->workspace, 'GET', '/files',
			['path' => $path, 'recursive' => $recursive ? 'true' : 'false'] + WorkspaceProtocol::page($cursor, $limit)));
		foreach ($page['items'] as $item) {
			$this->checkFileInfo($item);
		}
		return $page;
	}

	public function list(string $path = ''): array {
		$cursor = null;
		$seen = [];
		$items = [];
		for ($i = 0; $i < 100; ++$i) {
			$page = $this->listPage($path, $cursor, 200);
			foreach ($page['items'] as $item) {
				$items[] = $this->legacyInfo($item);
				if (count($items) > self::MAX_LIST_ITEMS) {
					throw new WorkspaceApiException(0, 'file_list_limit');
				}
			}
			$cursor = $page['next_cursor'];
			if ($cursor === null) {
				return $items;
			}
			if (isset($seen[$cursor])) {
				throw new WorkspaceApiException(0, 'invalid_page_cursor');
			}
			$seen[$cursor] = true;
		}
		throw new WorkspaceApiException(0, 'file_list_limit');
	}

	public function stat(string $path): ?array {
		$path = WorkspaceProtocol::path($path, true);
		try {
			$data = $this->service->workspaceJson($this->workspace, 'GET', '/files/stat', ['path' => $path]);
		} catch (WorkspaceApiException $error) {
			if ($error->status === 404 && $error->problemCode === 'file_not_found') {
				return null;
			}
			throw $error;
		}
		$this->checkFileInfo($data);
		if ($data['path'] !== $path) {
			throw new WorkspaceApiException(0, 'invalid_file_response');
		}
		return $this->legacyInfo($data);
	}

	public function exists(string $path): bool {
		return $this->stat($path) !== null;
	}

	public function readToStream(string $path, mixed $target, ?int $offset = null, ?int $length = null, ?string $etag = null): array {
		if (($offset === null) !== ($length === null) || ($offset !== null && ($offset < 0 || $length < 1 || $offset > PHP_INT_MAX - $length))) {
			throw new InvalidArgumentException('Invalid workspace file range.');
		}
		$range = $offset === null ? null : 'bytes=' . $offset . '-' . ($offset + $length - 1);
		return $this->service->workspaceDownload($this->workspace, WorkspaceProtocol::file($path), $target, $range, $etag);
	}

	public function writeFromStream(string $path, mixed $source, int $length, ?string $etag = null): array {
		$path = WorkspaceProtocol::file($path);
		$result = $this->service->workspaceUpload($this->workspace, $path, $source, $length, $etag);
		$this->checkFileInfo($result);
		if ($result['path'] !== $path || $result['type'] !== 'file' || $result['size_bytes'] !== $length) {
			throw new WorkspaceApiException(0, 'invalid_upload_response');
		}
		return $result;
	}

	public function read(string $path): string {
		$info = $this->stat($path);
		if ($info === null || $info['type'] !== 'file') {
			throw new WorkspaceApiException(404, 'file_not_found');
		}
		$size = $info['size_bytes'];
		if ($size > self::MAX_STRING_BYTES) {
			throw new WorkspaceApiException(413, 'file_string_limit');
		}
		$stream = fopen('php://temp/maxmemory:1048576', 'w+b');
		if ($stream === false) {
			throw new WorkspaceApiException(0, 'stream_open_failed');
		}
		try {
			$result = $this->readToStream($path, $stream, $size === 0 ? null : 0, $size === 0 ? null : $size, $info['etag']);
			if ($result['bytes'] !== $size || !rewind($stream)) {
				throw new WorkspaceApiException(0, 'incomplete_download');
			}
			$content = stream_get_contents($stream, self::MAX_STRING_BYTES + 1);
			if ($content === false || strlen($content) !== $size) {
				throw new WorkspaceApiException(0, 'stream_read_failed');
			}
			return $content;
		} finally {
			fclose($stream);
		}
	}

	public function write(string $path, string $content): bool {
		WorkspaceProtocol::file($path);
		if (strlen($content) > self::MAX_STRING_BYTES) {
			throw new WorkspaceApiException(413, 'file_string_limit');
		}
		$info = $this->stat($path);
		if ($info !== null && $info['type'] !== 'file') {
			return false;
		}
		$stream = fopen('php://temp/maxmemory:1048576', 'w+b');
		if ($stream === false) {
			throw new WorkspaceApiException(0, 'stream_open_failed');
		}
		try {
			if (fwrite($stream, $content) !== strlen($content) || !rewind($stream)) {
				throw new WorkspaceApiException(0, 'stream_write_failed');
			}
			$this->writeFromStream($path, $stream, strlen($content), $info['etag'] ?? null);
			return true;
		} finally {
			fclose($stream);
		}
	}

	public function copy(string $source, string $target): bool {
		return $this->copyMove('copy', $source, $target);
	}

	public function move(string $source, string $target): bool {
		return $this->copyMove('move', $source, $target);
	}

	private function copyMove(string $operation, string $source, string $target): bool {
		WorkspaceProtocol::file($source);
		WorkspaceProtocol::file($target);
		if ($source === $target) {
			throw new InvalidArgumentException('Source and target must differ.');
		}
		$from = $this->stat($source);
		$to = $this->stat($target);
		if ($from === null || $from['type'] !== 'file' || ($to !== null && $to['type'] !== 'file')) {
			return false;
		}
		$this->transferFile($source, $target, $from['etag'], $to['etag'] ?? null, $operation === 'move');
		return true;
	}

	public function transferFile(string $source, string $target, string $sourceEtag, ?string $targetEtag, bool $move): array {
		WorkspaceProtocol::file($source);
		WorkspaceProtocol::file($target);
		if ($source === $target) {
			throw new InvalidArgumentException('Source and target must differ.');
		}
		$request = ['source' => $source, 'target' => $target, 'source_etag' => WorkspaceProtocol::etag($sourceEtag)];
		$request += $targetEtag === null ? ['create_only' => true] : ['target_etag' => WorkspaceProtocol::etag($targetEtag)];
		$result = $this->service->workspaceJson($this->workspace, 'POST', $move ? '/move' : '/copy', [], $request, [], [200, 201]);
		$this->checkFileInfo($result);
		if ($result['path'] !== $target) {
			throw new WorkspaceApiException(0, 'invalid_file_response');
		}
		return $result;
	}

	public function deleteWithRevision(string $path, string $etag, bool $recursive = false): void {
		$path = WorkspaceProtocol::file($path);
		$etag = WorkspaceProtocol::etag($etag);
		if ($recursive) {
			$this->service->workspaceJson($this->workspace, 'POST', '/rmdir', [],
				['path' => $path, 'recursive' => true, 'expected_etag' => $etag], [], [204]);
		} else {
			$this->service->workspaceJson($this->workspace, 'DELETE', '/files/content', ['path' => $path], null, ['If-Match' => $etag], [204]);
		}
	}

	public function delete(string $path): bool {
		$path = WorkspaceProtocol::file($path);
		$info = $this->stat($path);
		if ($info === null || $info['type'] !== 'file') {
			return false;
		}
		$this->deleteWithRevision($path, $info['etag']);
		return true;
	}

	public function mkdir(string $path): bool {
		$path = WorkspaceProtocol::file($path);
		$result = $this->service->workspaceJson($this->workspace, 'POST', '/mkdir', [], ['path' => $path, 'parents' => true], [], [200, 201]);
		$this->checkFileInfo($result);
		if ($result['path'] !== $path || $result['type'] !== 'directory') {
			throw new WorkspaceApiException(0, 'invalid_file_response');
		}
		return true;
	}

	public function rmdir(string $path): bool {
		$path = WorkspaceProtocol::file($path);
		$info = $this->stat($path);
		if ($info === null || $info['type'] !== 'dir') {
			return false;
		}
		$this->deleteWithRevision($path, $info['etag'], true);
		return true;
	}

	public function search(string $path, string $query, string $kind, ?string $cursor = null, int $limit = 50): array {
		if ($query === '' || strlen($query) > 1024 || !in_array($kind, ['name','content'], true)) {
			throw new InvalidArgumentException('Invalid file search.');
		}
		return WorkspaceProtocol::checkPage($this->service->workspaceJson($this->workspace, 'POST', '/search', [],
			['path' => WorkspaceProtocol::path($path, true), 'query' => $query, 'kind' => $kind] + WorkspaceProtocol::page($cursor, $limit)));
	}

	private function checkFileInfo(array $data): void {
		if (!isset($data['path'], $data['name'], $data['type'], $data['etag'], $data['modified_at']) || !is_string($data['path'])
			|| !is_string($data['name']) || !in_array($data['type'], ['file', 'directory'], true)
			|| !is_string($data['etag']) || !array_key_exists('size_bytes', $data)
			|| ($data['type'] === 'file' && (!is_int($data['size_bytes']) || $data['size_bytes'] < 0))) {
			throw new WorkspaceApiException(0, 'invalid_file_response');
		}
		WorkspaceProtocol::path($data['path'], true);
		WorkspaceProtocol::etag($data['etag']);
	}

	private function legacyInfo(array $data): array {
		$data['size'] = $data['size_bytes'] ?? 0;
		$data['modified'] = $data['modified_at'];
		if ($data['type'] === 'directory') {
			$data['type'] = 'dir';
		}
		return $data;
	}
}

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

use Base3\ResourceFoundation\Api\IFileStorage;

/**
 * Byte-stream and paginated access to exactly one authorized remote workspace.
 */
interface IWorkspaceStorage extends IFileStorage {

	/**
	 * @param string $path Canonical relative directory (empty for root).
	 * @param string|null $cursor Opaque continuation token, bound to search/revision.
	 * @param int $limit Max page items (1..200).
	 * @param bool $recursive Explicit recursive listing.
	 * @return array{items:array,next_cursor:?string,limit:int} Complete page, never masked errors.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException
	 */
	public function listPage(string $path = '', ?string $cursor = null, int $limit = 50, bool $recursive = false): array;

	/**
	 * @param resource $target Writable stream at current offset, remains open.
	 * @param string $path Canonical file path.
	 * @param int|null $offset Optional byte range start.
	 * @param int|null $length Optional range length.
	 * @param string|null $etag Expected revision for a range or complete download.
	 * @return array{bytes:int,etag:?string,status:int} Successfully transferred bytes and revision.
	 * @throws \Throwable On failure; caller must discard partial transfer.
	 */
	public function readToStream(string $path, mixed $target, ?int $offset = null, ?int $length = null, ?string $etag = null): array;

	/**
	 * @param string $path Canonical file path.
	 * @param resource $source Readable stream, remains open; reads exactly length bytes.
	 * @param int $length Exact stream length, including zero.
	 * @param string|null $etag Null means create-only; otherwise replace exact revision.
	 * @return array FileInfo of committed complete file.
	 * @throws \Throwable Failure leaves previous target unchanged on server; uncertain transport must be reconciled.
	 */
	public function writeFromStream(string $path, mixed $source, int $length, ?string $etag = null): array;

	/**
	 * @return array Target file metadata; expected source and target revisions are checked atomically. Null target revision means create-only.
	 */
	public function transferFile(string $source, string $target, string $sourceEtag, ?string $targetEtag, bool $move): array;

	/**
	 * @return void Explicit revision-bound deletion; recursive only for directory. Fixed roots cannot be removed.
	 */
	public function deleteWithRevision(string $path, string $etag, bool $recursive = false): void;

	/**
	 * @return array Paginated bounded name or literal-content hits.
	 */
	public function search(string $path, string $query, string $kind, ?string $cursor = null, int $limit = 50): array;
}

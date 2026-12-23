<?php declare(strict_types=1);

namespace Base3\MissionBay\Dto;

/** Internal bounded response metadata; binary streams are owned by the caller. */
final readonly class WorkspaceHttpResponse {

	/** @param array<string,string> $headers Lowercase response header names. */
	public function __construct(
		public int $status,
		public array $headers,
		public string $body,
		public int $bytes
	) {}
}

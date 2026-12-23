<?php declare(strict_types=1);

namespace Base3\MissionBay\Dto;

/** Exact workspace in a personal sandbox, resolved and authorized by the calling application. */
final readonly class WorkspaceReference {

	public function __construct(
		public SandboxReference $sandbox,
		public string $workspaceId
	) {
		SandboxReference::assertUuid($workspaceId);
	}
}

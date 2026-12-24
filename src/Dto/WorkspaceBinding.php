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


namespace Base3\MissionBay\Dto;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use RuntimeException;

/**
 * In-process delegation from the host which owns the conversation or job.
 * Never deserialize from browser/model input. Does not itself grant any rights.
 */
final readonly class WorkspaceBinding {

	public const CONTEXT_KEY = 'missionbay_workspace_binding';

	/**
	 * @param WorkspaceReference $workspace Host-resolved, owner-scoped workspace identity.
	 * @param array<string,AuthorizationRequest> $authorizationRequests Host's current actor/resource questions for read, write, execute, publish and skills.
	 */
	public function __construct(
		public WorkspaceReference $workspace,
		private array $authorizationRequests,
		private ?\Base3\CoreFoundation\Usermanager\Api\IUsermanager $users = null,
		private ?string $ownerId = null
	) {}

	/**
	 * Re-evaluates the native authorization decision for the specific operation on every call.
	 */
	public function requireAllowed(string $operation, IAuthorizationService $authorization): void {
		if ($this->users !== null) {
			$user = $this->users->getUser();
			if ($user === null || (!is_string($user->id) && !is_int($user->id)) || (string)$user->id !== $this->ownerId) {
				throw new RuntimeException('Workspace operation denied.');
			}
		}
		$request = $this->authorizationRequests[$operation] ?? null;
		if (!$request instanceof AuthorizationRequest || !$authorization->decide($request)->isAllowed()) {
			throw new RuntimeException('Workspace operation denied.');
		}
	}
}

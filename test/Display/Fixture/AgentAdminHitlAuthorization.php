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


namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;

final class AgentAdminHitlAuthorization implements IAuthorizationService {

	public ?AuthorizationDecision $decision = null;
	public ?string $deniedOperation = null;
	/**
	 * @var array<int,AuthorizationRequest>
	 */
	public array $requests = [];

	public function getDefaultAuthority(): string {
		return 'test-xrm';
	}

	public function decide(AuthorizationRequest $request): AuthorizationDecision {
		$this->requests[] = $request;
		if ($this->decision === null) {
			throw new \LogicException('Explicit authorization decision required for public AgentAdmin requests.');
		}
		if ($this->deniedOperation !== null && ($request->parameters['operation'] ?? null) === $this->deniedOperation) {
			return AuthorizationDecision::deny();
		}
		return $this->decision;
	}

	public function decideMany(array $requests): array {
		throw new \LogicException('AgentAdmin requires a single authoritative feature decision.');
	}
}

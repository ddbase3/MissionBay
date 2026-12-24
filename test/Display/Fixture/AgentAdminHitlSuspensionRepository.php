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

use Base3\AssistantFoundation\Api\IAgentSuspensionRepository;
use Base3\AssistantFoundation\Dto\AgentSuspension;
use Base3\AssistantFoundation\Dto\AgentSuspensionClaim;
use Base3\AssistantFoundation\Dto\AgentSuspensionResolution;
use Base3\AssistantFoundation\Dto\AgentSuspensionState;
use LogicException;

final class AgentAdminHitlSuspensionRepository implements IAgentSuspensionRepository {
	public ?AgentSuspensionState $pending = null;
	public string $scope = '';
	public string $lastScope = '';
	public function create(AgentSuspension $suspension, int $ttlSeconds): string { throw new LogicException('Review owner persists suspensions.'); }
	public function findPending(string $scopeId): ?AgentSuspensionState {
		$this->lastScope = $scopeId;
		return $scopeId === $this->scope ? $this->pending : null;
	}
	public function findAll(string $scopeId): array { return []; }
	public function claim(string $resumeHandle): AgentSuspensionClaim { throw new LogicException('Resume owner claims suspensions.'); }
	public function release(AgentSuspensionClaim $claim): void { throw new LogicException('Resume owner releases claims.'); }
	public function consume(AgentSuspensionClaim $claim, ?AgentSuspensionResolution $resolution = null): void { throw new LogicException('Resume owner consumes claims.'); }
}

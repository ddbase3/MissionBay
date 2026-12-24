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


namespace Base3\MissionBay\Test\Diagnostics;

use Base3\CoreFoundation\Diagnostics\Dto\DiagnosticCheckResult;
use Base3\MissionBay\Diagnostics\AgentApprovalContractDiagnosticCheck;
use Base3\MissionBay\Diagnostics\Scope\AgentExecutionDiagnosticScope;
use PHPUnit\Framework\TestCase;

final class AgentApprovalContractDiagnosticCheckTest extends TestCase {

	public function testNewCheckUsesExistingAgentExecutionScopeWithoutAnyDependencies(): void {
		$check = new AgentApprovalContractDiagnosticCheck();
		$this->assertSame('agentapprovalcontractdiagnosticcheck', $check::getName());
		$this->assertSame(AgentExecutionDiagnosticScope::getName(), $check->getScope());
		foreach (range(1, 3) as $attempt) {
			$result = $check->run();
			$this->assertSame(DiagnosticCheckResult::PASSED, $result->status);
			$this->assertSame(['checked' => 8], $result->details);
			$this->assertSame('', $result->remediationKey);
		}
	}
}

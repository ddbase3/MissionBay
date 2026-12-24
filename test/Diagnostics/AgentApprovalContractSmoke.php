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


/**
 * Dependency-free, read-only diagnostic check smoke.
 */

use Base3\CoreFoundation\Diagnostics\Dto\DiagnosticCheckResult;
use Base3\MissionBay\Diagnostics\AgentApprovalContractDiagnosticCheck;
use Base3\MissionBay\Diagnostics\Scope\AgentExecutionDiagnosticScope;

$root = dirname(__DIR__, 4);
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/'] as $name => $value) {
	if (!defined($name)) define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

$check = new AgentApprovalContractDiagnosticCheck();
if ($check->getScope() !== AgentExecutionDiagnosticScope::getName()) {
	throw new RuntimeException('HITL contract check is outside the existing Agent Execution diagnostic scope.');
}
foreach (range(1, 3) as $iteration) {
	$result = $check->run();
	if ($result->status !== DiagnosticCheckResult::PASSED
		|| ($result->details['checked'] ?? 0) !== 8
		|| $result->remediationKey !== '') {
		throw new RuntimeException('Read-only HITL DTO contract diagnostic failed.');
	}
}
echo "HITL approval contract diagnostics: 8 checks, repeatable and read-only: OK\n";

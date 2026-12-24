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

namespace Base3\MissionBay\Reporting\Definition;

use Base3\ResourceFoundation\Api\IReportingScopeDefinitionProvider;
use Base3\ResourceFoundation\Dto\ReportingScopeDefinition;

final class MissionBayAiUsageReportingScopeDefinitionProvider implements IReportingScopeDefinitionProvider {

	public static function getName(): string {
		return 'missionbayaiusagereportingscopedefinitionprovider';
	}

	public function getReportingScopeDefinition(): ReportingScopeDefinition {
		return new ReportingScopeDefinition(
			id: 'missionbay_ai',
			label: 'MissionBay AI',
			querySchemaScopes: [
				'missionbay_ai',
			],
			materializationScopes: [],
			reportScopes: [
				'missionbay_ai',
			],
		);
	}
}

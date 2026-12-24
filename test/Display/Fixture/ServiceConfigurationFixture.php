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

use Base3\AssistantFoundation\Api\IConnectionConfigurationService;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\MissionBay\Service\ServiceConfigurationService;

/**
 * Constructs the real service settings owner with the test's connection catalog.
 */
final class ServiceConfigurationFixture {

	public static function create(ISettingsStore $store, IConnectionConfigurationService $connections, ?IClassMap $definitions = null): ServiceConfigurationService {
		return new ServiceConfigurationService($store, $definitions ?? new ConnectionConfigTestClassMap([]), new FixedSettingsDefinitionAvailability(), $connections);
	}
}

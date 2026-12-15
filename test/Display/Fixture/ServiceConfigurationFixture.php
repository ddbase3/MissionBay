<?php declare(strict_types=1);

namespace Base3\MissionBay\Test\Display\Fixture;

use Base3\AssistantFoundation\Api\IConnectionConfigurationService;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\MissionBay\Service\ServiceConfigurationService;

/** Constructs the real service settings owner with the test's connection catalog. */
final class ServiceConfigurationFixture {

	public static function create(ISettingsStore $store, IConnectionConfigurationService $connections, ?IClassMap $definitions = null): ServiceConfigurationService {
		return new ServiceConfigurationService($store, $definitions ?? new ConnectionConfigTestClassMap([]), new FixedSettingsDefinitionAvailability(), $connections);
	}
}

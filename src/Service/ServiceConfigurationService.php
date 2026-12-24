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


namespace Base3\MissionBay\Service;

use Base3\AssistantFoundation\Api\IConnectionConfigurationService;
use Base3\AssistantFoundation\Api\IServiceConfigurationService;
use Base3\AssistantFoundation\Api\IServiceDefinition;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\MissionBay\Connection\ConnectionConfig;
use InvalidArgumentException;
use LogicException;

/**
 * Owns stored and class-defined provider service settings, not runtime construction.
 */
final class ServiceConfigurationService implements IServiceConfigurationService {

	public function __construct(
		private readonly ISettingsStore $settingsStore,
		private readonly IClassMap $classMap,
		private readonly FixedSettingsDefinitionAvailability $availability,
		private readonly IConnectionConfigurationService $connections
	) {}

	public function getServices(string $group): array {
		$records = $this->settingsStore->getGroup($group);
		foreach ($records as $id => $settings) {
			if (is_array($settings)) $records[$id] = $this->customSettings($settings);
		}
		foreach ($this->getDefinitions($group) as $id => $definition) {
			if (!$this->availability->isAvailable($definition)) {
				unset($records[$id]);
				continue;
			}
			if (array_key_exists($id, $records) && !is_array($records[$id])) {
				throw new LogicException('Invalid stored fixed service: ' . $group . '/' . $id);
			}
			$records[$id] = $this->effectiveSettings($definition, $records[$id] ?? []);
		}
		return $records;
	}

	public function getService(string $group, string $id): ?array {
		$definition = $this->getDefinitions($group)[$id] ?? null;
		if ($definition !== null) {
			if (!$this->availability->isAvailable($definition)) return null;
			return $this->effectiveSettings($definition, $this->settingsStore->get($group, $id, []));
		}
		$settings = $this->settingsStore->get($group, $id, []);
		return $settings === [] && !$this->settingsStore->has($group, $id)
			? null : $this->customSettings($settings);
	}

	public function isFixed(string $group, string $id): bool {
		return isset($this->getDefinitions($group)[$id]);
	}

	public function isEnabled(array $settings): bool {
		$config = ServiceConfig::fromSettings((string)($settings['id'] ?? ''), $settings);
		if (!$config->isEnabled() || $config->getConnectionId() === '') return false;
		$connection = $this->connections->getConnection($config->getConnectionId());
		return $connection !== null && ConnectionConfig::fromSettings($config->getConnectionId(), $connection)->isEnabled();
	}

	public function saveService(string $group, string $id, array $settings, ?bool $creating = null): void {
		$this->assertId($id);
		$definition = $this->getDefinitions($group)[$id] ?? null;
		$occupied = $definition !== null || $this->settingsStore->has($group, $id);
		if ($creating !== null && $creating === $occupied) {
			throw new InvalidArgumentException('service_id_conflict');
		}
		if ($definition !== null) {
			if (!$this->availability->isAvailable($definition) || !$definition->isEditable()) {
				throw new InvalidArgumentException('configuration_fixed_readonly');
			}
			if (($settings['id'] ?? $id) !== $id || ($settings['name'] ?? null) !== $definition->getLabel()
				|| ($settings['serviceType'] ?? null) !== $definition->getServiceType()) {
				throw new InvalidArgumentException('service_id_conflict');
			}
			$settings = $this->effectiveSettings($definition, $settings);
		}
		$this->settingsStore->set($group, $id, $this->customSettings($settings));
		$this->settingsStore->save();
	}

	public function deleteService(string $group, string $id): void {
		if ($this->isFixed($group, $id)) {
			throw new InvalidArgumentException('configuration_fixed_readonly');
		}
		$this->settingsStore->remove($group, $id);
		$this->settingsStore->save();
	}

	/**
	 * @return array<string,IServiceDefinition>
	 */
	private function getDefinitions(string $group): array {
		$groups = [];
		foreach ($this->classMap->getInstancesByInterface(IServiceDefinition::class) as $definition) {
			if (!$definition instanceof IServiceDefinition) {
				throw new LogicException('Discovered service definition does not implement IServiceDefinition.');
			}
			$id = $definition->getId();
			$type = $definition->getServiceType();
			$this->assertId($id);
			$this->assertId($type);
			$key = 'service-' . $type;
			if (trim($definition->getLabel()) === '' || isset($groups[$key][$id])) {
				throw new LogicException('Invalid or duplicate fixed service identity: ' . $key . '/' . $id);
			}
			$groups[$key][$id] = $definition;
		}
		return $groups[$group] ?? [];
	}

	private function effectiveSettings(IServiceDefinition $definition, array $stored): array {
		return array_replace($definition->getDefaultSettings(), $definition->isEditable() ? $stored : [], [
			'id' => $definition->getId(),
			'name' => $definition->getLabel(),
			'serviceType' => $definition->getServiceType(),
			'fixed' => true,
			'editable' => $definition->isEditable()
		]);
	}

	private function customSettings(array $settings): array {
		unset($settings['fixed'], $settings['editable']);
		return $settings;
	}

	private function assertId(string $id): void {
		if ($id === '' || preg_match('/^[a-z0-9._-]+$/D', $id) !== 1) {
			throw new InvalidArgumentException('service_id_conflict');
		}
	}
}

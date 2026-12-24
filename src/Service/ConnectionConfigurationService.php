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
use Base3\AssistantFoundation\Api\IConnectionDefinition;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\MissionBay\Connection\ConnectionConfig;
use InvalidArgumentException;
use LogicException;

/**
 * The one owner of stored and class-defined MissionBay connections.
 */
final class ConnectionConfigurationService implements IConnectionConfigurationService {

	private const GROUP = 'connection';

	public function __construct(
		private readonly ISettingsStore $settingsStore,
		private readonly IClassMap $classMap,
		private readonly FixedSettingsDefinitionAvailability $availability
	) {}

	public function getConnections(): array {
		$records = $this->settingsStore->getGroup(self::GROUP);
		foreach ($records as $id => $settings) {
			if (is_array($settings)) $records[$id] = $this->customSettings($settings);
		}
		foreach ($this->getDefinitions() as $id => $definition) {
			if (!$this->availability->isAvailable($definition)) {
				unset($records[$id]);
				continue;
			}
			if (array_key_exists($id, $records) && !is_array($records[$id])) {
				throw new LogicException('Invalid stored fixed connection: ' . $id);
			}
			$records[$id] = $this->effectiveSettings($definition, $records[$id] ?? []);
		}
		return $records;
	}

	public function getConnection(string $id): ?array {
		$definition = $this->getDefinitions()[$id] ?? null;
		if ($definition !== null) {
			if (!$this->availability->isAvailable($definition)) return null;
			return $this->effectiveSettings($definition, $this->settingsStore->get(self::GROUP, $id, []));
		}
		$settings = $this->settingsStore->get(self::GROUP, $id, []);
		return $settings === [] && !$this->settingsStore->has(self::GROUP, $id)
			? null : $this->customSettings($settings);
	}

	public function isFixed(string $id): bool {
		return isset($this->getDefinitions()[$id]);
	}

	public function saveConnection(string $id, array $settings, ?bool $creating = null): void {
		$this->assertId($id);
		$definition = $this->getDefinitions()[$id] ?? null;
		$occupied = $definition !== null || $this->settingsStore->has(self::GROUP, $id);
		if ($creating !== null && $creating === $occupied) {
			throw new InvalidArgumentException('connection_id_conflict');
		}
		if ($definition !== null) {
			if (!$this->availability->isAvailable($definition) || !$definition->isEditable()) {
				throw new InvalidArgumentException('configuration_fixed_readonly');
			}
			if (($settings['id'] ?? $id) !== $id || ($settings['name'] ?? null) !== $definition->getLabel()) {
				throw new InvalidArgumentException('connection_id_conflict');
			}
			$settings = $this->effectiveSettings($definition, $settings);
			$config = ConnectionConfig::fromSettings($id, $settings);
			if ($config->isEnabled() && $config->getAuthType() !== 'none' && !$config->hasAuthSecret()) {
				throw new InvalidArgumentException('connection_secret_required');
			}
		}
		$this->settingsStore->set(self::GROUP, $id, $this->customSettings($settings));
		$this->settingsStore->save();
	}

	public function deleteConnection(string $id): void {
		if ($this->isFixed($id)) {
			throw new InvalidArgumentException('configuration_fixed_readonly');
		}
		$this->settingsStore->remove(self::GROUP, $id);
		$this->settingsStore->save();
	}

	/**
	 * @return array<string,IConnectionDefinition>
	 */
	private function getDefinitions(): array {
		$definitions = [];
		foreach ($this->classMap->getInstancesByInterface(IConnectionDefinition::class) as $definition) {
			if (!$definition instanceof IConnectionDefinition) {
				throw new LogicException('Discovered connection definition does not implement IConnectionDefinition.');
			}
			$id = $definition->getId();
			$this->assertId($id);
			if (trim($definition->getLabel()) === '' || isset($definitions[$id])) {
				throw new LogicException('Invalid or duplicate fixed connection identity: ' . $id);
			}
			$definitions[$id] = $definition;
		}
		return $definitions;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function effectiveSettings(IConnectionDefinition $definition, array $stored): array {
		return array_replace($definition->getDefaultSettings(), $definition->isEditable() ? $stored : [], [
			'id' => $definition->getId(),
			'name' => $definition->getLabel(),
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
			throw new InvalidArgumentException('connection_id_name_driver_and_type_are_required');
		}
	}
}

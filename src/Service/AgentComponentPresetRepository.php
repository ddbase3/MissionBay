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

use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Api\IAgentComponentPresetDefinition;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use DomainException;
use LogicException;

/**
 * Resolves code-defined and operator-managed presets in the existing settings group.
 */
class AgentComponentPresetRepository implements IAgentComponentPresetRepository {

	private const GROUP = 'agent-component-preset';

	public function __construct(
		private readonly ISettingsStore $settingsStore,
		private readonly IClassMap $classMap,
		private readonly FixedSettingsDefinitionAvailability $availability
	) {}

	public static function getName(): string {
		return 'agentcomponentpresetrepository';
	}

	public function getPresets(): array {
		$presets = $this->settingsStore->getGroup(self::GROUP);
		$result = [];
		foreach ($presets as $id => $preset) {
			if (!is_string($id) || !is_array($preset)) continue;
			$result[$id] = $this->customSettings($id, $preset);
		}
		foreach ($this->getDefinitions() as $id => $definition) {
			if (!$this->availability->isAvailable($definition)) {
				unset($result[$id]);
				continue;
			}
			if (array_key_exists($id, $presets) && !is_array($presets[$id])) {
				throw new LogicException('Invalid stored fixed component preset: ' . $id);
			}
			$result[$id] = $this->effectiveSettings($definition, $presets[$id] ?? []);
		}
		ksort($result);
		return $result;
	}

	public function getPreset(string $id, array $default = []): array {
		$definition = $this->getDefinitions()[$id] ?? null;
		if ($definition !== null) {
			if (!$this->availability->isAvailable($definition)) return $default;
			return $this->effectiveSettings($definition, $this->settingsStore->get(self::GROUP, $id, []));
		}
		$preset = $this->settingsStore->get(self::GROUP, $id, $default);
		return $preset === $default ? $default : $this->customSettings($id, $preset);
	}

	public function hasPreset(string $id): bool {
		return isset($this->getDefinitions()[$id]) || $this->settingsStore->has(self::GROUP, $id);
	}

	public function savePreset(string $id, array $preset, ?string $oldId = null): void {
		$definitions = $this->getDefinitions();
		$isRename = $oldId !== null && $oldId !== '' && $oldId !== $id;
		if ($isRename && (isset($definitions[$oldId]) || isset($definitions[$id]))) {
			throw new DomainException('Fixed component preset identity cannot be renamed or replaced.');
		}
		if ($isRename && $this->settingsStore->has(self::GROUP, $id)) {
			throw new DomainException('Target component preset already exists: ' . $id);
		}
		$definition = $definitions[$id] ?? null;
		if ($definition !== null) {
			if (!$this->availability->isAvailable($definition) || !$definition->isEditable() || $oldId === '') {
				throw new DomainException('Fixed component preset cannot be overwritten: ' . $id);
			}
			$this->effectiveSettings($definition, $this->settingsStore->get(self::GROUP, $id, []));
			if (($preset['id'] ?? $id) !== $id || ($preset['label'] ?? null) !== $definition->getLabel()
				|| ($preset['type'] ?? null) !== $definition->getType()) {
				throw new DomainException('Fixed component preset identity cannot be changed: ' . $id);
			}
			$preset['capabilities'] = $definition->getDefaultSettings()['capabilities'] ?? [];
		}
		$preset = $this->customSettings($id, $preset);
		$this->settingsStore->set(self::GROUP, $id, $preset);
		if ($isRename) $this->settingsStore->remove(self::GROUP, $oldId);
		$this->settingsStore->save();
	}

	public function removePreset(string $id): void {
		if (isset($this->getDefinitions()[$id])) {
			throw new DomainException('Fixed component preset cannot be deleted: ' . $id);
		}
		$this->settingsStore->remove(self::GROUP, $id);
		$this->settingsStore->save();
	}

	/**
	 * @return array<string,IAgentComponentPresetDefinition>
	 */
	private function getDefinitions(): array {
		$definitions = [];
		foreach ($this->classMap->getInstancesByInterface(IAgentComponentPresetDefinition::class) as $definition) {
			if (!$definition instanceof IAgentComponentPresetDefinition) {
				throw new LogicException('Invalid component preset definition.');
			}
			$id = $definition->getId();
			if (!preg_match('/^[a-z0-9._-]+$/D', $id) || trim($definition->getLabel()) === ''
				|| !preg_match('/^[a-z0-9._-]+$/D', $definition->getType())) {
				throw new LogicException('Invalid fixed component preset identity: ' . $id);
			}
			if (isset($definitions[$id])) throw new LogicException('Duplicate fixed component preset id: ' . $id);
			$definitions[$id] = $definition;
		}
		return $definitions;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function effectiveSettings(IAgentComponentPresetDefinition $definition, array $stored): array {
		$id = $definition->getId();
		$defaults = $definition->getDefaultSettings();
		if ($stored !== [] && ($stored['type'] ?? '') !== $definition->getType()) {
			throw new LogicException('Stored component preset conflicts with fixed resource type: ' . $id);
		}
		// A previously disabled, manually configured preset must not be silently activated.
		if (!$definition->isEditable() && $stored !== []) {
			$storedEnabled = filter_var($stored['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
			$defaultEnabled = filter_var($defaults['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
			if ($storedEnabled !== $defaultEnabled) {
				throw new LogicException('Stored component preset conflicts with fixed activation: ' . $id);
			}
		}
		return array_replace($defaults, $definition->isEditable() ? $stored : [], [
			'id' => $id,
			'label' => $definition->getLabel(),
			'type' => $definition->getType(),
			'capabilities' => $defaults['capabilities'] ?? [],
			'fixed' => true,
			'editable' => $definition->isEditable()
		]);
	}

	/**
	 * Ownership metadata is never trusted from or written to the SettingsStore.
	 */
	private function customSettings(string $id, array $preset): array {
		unset($preset['fixed'], $preset['editable']);
		$preset['id'] = (string)($preset['id'] ?? $id);
		return $preset;
	}
}

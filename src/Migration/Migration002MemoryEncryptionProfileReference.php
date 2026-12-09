<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/

namespace Base3\MissionBay\Migration;

use Base3\CoreFoundation\Migration\Api\IDatabaseMigration;
use Base3\CoreFoundation\Migration\Exception\MigrationException;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use Base3\MissionBay\Resource\AgentMemory\Database\DatabaseMemoryAgentResource;
use Base3\MissionBay\Service\AgentComponentPresetFlowExpander;

/** Moves legacy KeyHarbor memory assignments into their owning component presets. */
final class Migration002MemoryEncryptionProfileReference implements IDatabaseMigration {

	private const TARGET_GROUP = 'keyharbor_encryption_targets';
	private const PROFILE_GROUP = 'keyharbor_encryption_profiles';
	private const FIELD = 'encryptionprofile';

	public function __construct(
		private readonly ISettingsStore $settings,
		private readonly IAgentComponentPresetRepository $presets
	) {}

	public static function getName(): string {
		return 'migration002memoryencryptionprofilereference';
	}

	public function getVersion(): string {
		return '002';
	}

	public function getDescription(): string {
		return 'Move existing memory encryption profile assignments into component preset configuration.';
	}

	/**
	 * Validate the complete mapping first. Persist and verify every destination
	 * before removing any legacy assignment. An interrupted step is restartable;
	 * identical already-copied values are accepted, conflicts stop the migration.
	 * No key definitions or ciphertext records are changed.
	 */
	public function up(): void {
		$assignments = $this->settings->getGroup(self::TARGET_GROUP);
		if ($assignments === []) return;
		$targets = $this->getPresetTargets();
		$updates = [];
		foreach ($assignments as $targetId => $assignment) {
			$targetId = (string)$targetId;
			if (!isset($targets[$targetId])) {
				throw new MigrationException('Cannot migrate encryption assignment without a matching memory preset: ' . $targetId);
			}
			if (!is_array($assignment) || count($assignment) !== 1 || !array_key_exists('profile_id', $assignment)) {
				throw new MigrationException('Invalid legacy encryption assignment: ' . $targetId);
			}
			$profileId = $this->requireProfileId($assignment['profile_id']);
			$id = $targets[$targetId];
			$preset = $this->presets->getPreset($id);
			$config = $this->getConfig($preset, $id);
			if (array_key_exists(self::FIELD, $config) && $config[self::FIELD] !== $profileId) {
				throw new MigrationException('Conflicting encryption profile in memory preset: ' . $id);
			}
			$config[self::FIELD] = $profileId;
			$preset['config'] = $config;
			$updates[$id] = $preset;
		}

		foreach ($updates as $id => $preset) {
			if ($this->presets->getPreset($id) !== $preset) {
				$this->presets->savePreset($id, $preset);
			}
		}
		$this->settings->reload();
		foreach ($updates as $id => $preset) {
			if ($this->presets->getPreset($id) !== $preset) {
				throw new MigrationException('Memory preset encryption profile was not persisted: ' . $id);
			}
		}
		// Reject concurrent legacy edits rather than discarding them.
		if ($this->settings->getGroup(self::TARGET_GROUP) !== $assignments) {
			throw new MigrationException('Legacy encryption assignments changed during migration.');
		}
		foreach (array_keys($assignments) as $targetId) {
			$this->settings->remove(self::TARGET_GROUP, (string)$targetId);
		}
		$this->settings->save();
		$this->settings->reload();
		if ($this->settings->getGroup(self::TARGET_GROUP) !== []) {
			throw new MigrationException('Legacy encryption assignments were not completely removed.');
		}
	}

	/**
	 * Explicit offline downgrade: transfer current selected profile IDs back to
	 * the legacy representation before removing the new fields. Not called by
	 * the normal migration runner. Use a pre-upgrade backup for exact restoration
	 * of the original settings and migration journal. Never run with live writers.
	 */
	public function down(): void {
		$assignments = $this->settings->getGroup(self::TARGET_GROUP);
		$updates = [];
		$restore = [];
		foreach ($this->getPresetTargets() as $targetId => $id) {
			$preset = $this->presets->getPreset($id);
			$config = $this->getConfig($preset, $id);
			if (!array_key_exists(self::FIELD, $config)) continue;
			$profileId = $config[self::FIELD];
			if (is_array($profileId) && ($profileId['mode'] ?? null) === 'fixed') $profileId = $profileId['value'] ?? null;
			if ($profileId !== '') {
				$profileId = $this->requireProfileId($profileId);
				$restore[$targetId] = ['profile_id' => $profileId];
			} else {
				$restore[$targetId] = null;
			}
			if (isset($assignments[$targetId]) && $assignments[$targetId] !== $restore[$targetId]) {
				throw new MigrationException('Conflicting legacy encryption assignment: ' . $targetId);
			}
			unset($config[self::FIELD]);
			$preset['config'] = $config;
			$updates[$id] = $preset;
		}
		foreach ($restore as $targetId => $assignment) {
			if ($assignment !== null) $this->settings->set(self::TARGET_GROUP, $targetId, $assignment);
		}
		$this->settings->save();
		$this->settings->reload();
		foreach ($restore as $targetId => $assignment) {
			if ($this->settings->get(self::TARGET_GROUP, $targetId) !== ($assignment ?? [])) {
				throw new MigrationException('Legacy encryption assignment was not persisted: ' . $targetId);
			}
		}
		foreach ($updates as $id => $preset) $this->presets->savePreset($id, $preset);
		$this->settings->reload();
		foreach ($updates as $id => $preset) {
			if ($this->presets->getPreset($id) !== $preset) {
				throw new MigrationException('Could not remove migrated field from preset: ' . $id);
			}
		}
	}

	/** @return array<string,string> Legacy target ID to current preset ID */
	private function getPresetTargets(): array {
		$targets = [];
		foreach ($this->presets->getPresets() as $id => $preset) {
			if (($preset['type'] ?? null) !== DatabaseMemoryAgentResource::getName()) continue;
			$id = (string)$id;
			// This is the exact historical target ID construction, only used by migration.
			$targetId = 'missionbay:' . AgentComponentPresetFlowExpander::getResourceIdForPreset($id);
			if (isset($targets[$targetId])) {
				throw new MigrationException('Conflicting memory preset IDs for legacy encryption target: ' . $targetId);
			}
			$targets[$targetId] = $id;
		}
		return $targets;
	}

	private function getConfig(array $preset, string $id): array {
		if (($preset['type'] ?? null) !== DatabaseMemoryAgentResource::getName() || !is_array($preset['config'] ?? [])) {
			throw new MigrationException('Invalid memory preset: ' . $id);
		}
		return $preset['config'] ?? [];
	}

	private function requireProfileId(mixed $id): string {
		if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9._:-]{0,127}$/D', $id)) {
			throw new MigrationException('Invalid legacy encryption profile identifier.');
		}
		if ($this->settings->get(self::PROFILE_GROUP, $id) === []) {
			throw new MigrationException('Missing encryption profile: ' . $id);
		}
		return $id;
	}
}

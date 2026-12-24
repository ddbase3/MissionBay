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

namespace Base3\MissionBay\Profile;

use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;

/**
 * Resolves operator-facing tool profiles into AgentComponentFlowBuilder input.
 * Selected tool presets automatically retain every declared runtime capability.
 */
final class AgentToolProfileResolver {

	public const SETTINGS_GROUP = 'tool-profile';

	public function __construct(
		private readonly ISettingsStore $settingsStore,
		private readonly IAgentComponentPresetRepository $presetRepository
	) {}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public function getOptions(): array {
		$rows = [];
		$group = $this->settingsStore->getGroup(self::SETTINGS_GROUP);
		if (!is_array($group)) {
			return [];
		}

		foreach ($group as $id => $settings) {
			if (!is_string($id) || !is_array($settings)) {
				continue;
			}
			$profile = $this->normalizeProfile($id, $settings);
			if (!$profile['enabled'] || !$profile['internal_enabled']) {
				continue;
			}
			$rows[] = [
				'id' => $profile['id'],
				'label' => $profile['label'],
				'description' => $profile['description'],
				'tool_count' => count($profile['tools']),
				'mcp_enabled' => $profile['mcp_enabled']
			];
		}

		usort($rows, static function(array $a, array $b): int {
			$cmp = strcasecmp((string)$a['label'], (string)$b['label']);
			return $cmp !== 0 ? $cmp : strcmp((string)$a['id'], (string)$b['id']);
		});

		return $rows;
	}

	/**
	 * @param array<int,string> $profileIds
	 * @param bool $toolsEnabled Whether to include callable tool roles. When false,
	 *     unavailable tool-profile selections are ignored and available memory/context
	 *     roles retain their normal configuration.
	 * @return array<int,array<string,mixed>>
	 * @throws \RuntimeException If an active tool selection is invalid.
	 */
	public function resolveComponents(array $profileIds, bool $toolsEnabled = true): array {
		$resolved = [];
		$order = 10;

		foreach ($this->normalizeIds($profileIds) as $profileId) {
			$settings = $this->settingsStore->get(self::SETTINGS_GROUP, $profileId, []);
			if (!is_array($settings) || $settings === []) {
				if (!$toolsEnabled) {
					continue;
				}
				throw new \RuntimeException('Tool profile not found: ' . $profileId);
			}
			$profile = $this->normalizeProfile($profileId, $settings);
			if (!$profile['enabled']) {
				if (!$toolsEnabled) {
					continue;
				}
				throw new \RuntimeException('Tool profile is disabled: ' . $profileId);
			}
			if (!$profile['internal_enabled']) {
				if (!$toolsEnabled) {
					continue;
				}
				throw new \RuntimeException('Tool profile is not enabled for internal agents: ' . $profileId);
			}

			foreach ($profile['tools'] as $presetId) {
				$preset = $this->presetRepository->getPreset($presetId, []);
				if ($preset === []) {
					if (!$toolsEnabled) {
						continue;
					}
					throw new \RuntimeException('Tool profile references an unknown component preset: ' . $presetId);
				}
				if (!$this->toBool($preset['enabled'] ?? true)) {
					if (!$toolsEnabled) {
						continue;
					}
					throw new \RuntimeException('Tool profile references a disabled component preset: ' . $presetId);
				}

				$capabilities = $this->normalizeCapabilities($preset['capabilities'] ?? []);
				if (!in_array('tool', $capabilities, true)) {
					if (!$toolsEnabled) {
						continue;
					}
					throw new \RuntimeException('Tool profile preset does not expose the tool capability: ' . $presetId);
				}

				$attachAs = $capabilities;

				if (!isset($resolved[$presetId])) {
					$resolved[$presetId] = [
						'preset' => $presetId,
						'attach_as' => $attachAs,
						'enabled' => true,
						'order' => $order
					];
					$order += 10;
					continue;
				}

				$resolved[$presetId]['attach_as'] = array_values(array_unique(array_merge(
					(array)$resolved[$presetId]['attach_as'],
					$attachAs
				)));
			}
		}

		if (!$toolsEnabled) {
			foreach ($resolved as $presetId => &$component) {
				$component['attach_as'] = array_values(array_diff($component['attach_as'], ['tool']));
				if ($component['attach_as'] === []) {
					unset($resolved[$presetId]);
				}
			}
			unset($component);
		}
		return array_values($resolved);
	}

	/**
	 * @param array<string,mixed> $settings @return array<string,mixed>
	 */
	private function normalizeProfile(string $id, array $settings): array {
		$type = strtolower(trim((string)($settings['type'] ?? 'mcp')));
		$internalEnabled = array_key_exists('internal_enabled', $settings)
			? $this->toBool($settings['internal_enabled'])
			: true;
		$mcpEnabled = array_key_exists('mcp_enabled', $settings)
			? $this->toBool($settings['mcp_enabled'])
			: in_array($type, ['mcp', 'hybrid'], true);
		$label = trim((string)($settings['label'] ?? ''));

		return [
			'id' => $id,
			'label' => $label !== '' ? $label : $id,
			'description' => trim((string)($settings['description'] ?? '')),
			'enabled' => $this->toBool($settings['enabled'] ?? true),
			'internal_enabled' => $internalEnabled,
			'mcp_enabled' => $mcpEnabled,
			'tools' => $this->normalizeIds(is_array($settings['tools'] ?? null) ? $settings['tools'] : [])
		];
	}

	/**
	 * @return array<int,string>
	 */
	private function normalizeCapabilities(mixed $value): array {
		if (is_string($value)) {
			$value = explode(',', $value);
		}
		if (!is_array($value)) {
			return ['tool'];
		}
		$result = [];
		foreach ($value as $capability) {
			$capability = strtolower(trim((string)$capability));
			if (in_array($capability, ['tool', 'memory', 'context'], true)) {
				$result[] = $capability;
			}
		}
		return array_values(array_unique($result));
	}

	/**
	 * @param array<int,mixed> $ids @return array<int,string>
	 */
	private function normalizeIds(array $ids): array {
		$result = [];
		foreach ($ids as $id) {
			$id = strtolower(trim((string)$id));
			$id = preg_replace('/[^a-z0-9._-]+/', '', $id) ?? '';
			if ($id !== '') {
				$result[$id] = $id;
			}
		}
		return array_values($result);
	}

	private function toBool(mixed $value): bool {
		if (is_bool($value)) return $value;
		if (is_int($value)) return $value !== 0;
		return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
	}
}

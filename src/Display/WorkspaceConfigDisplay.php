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


namespace Base3\MissionBay\Display;

use Base3\MissionBay\SettingsTab\WorkspaceconfigSettingsTab;
use RuntimeException;

/**
 * Standard Provider workspace configuration, using the existing shared service grid.
 */
final class WorkspaceConfigDisplay extends AbstractServiceConfigGridDisplay {

	public static function getName(): string {
		return 'workspaceconfigdisplay';
	}

	protected function settingsTabFeatureName(): string {
		return WorkspaceconfigSettingsTab::getName();
	}

	public function getHelp(): string {
		return $this->workspaceText('workspace_description');
	}

	protected function getSettingsGroup(): string { return 'service-workspace'; }
	protected function getConnectionGroup(): string { return 'connection'; }
	protected function getServiceType(): string { return 'workspace'; }
	protected function getTemplate(): string { return 'Display/WorkspaceConfigDisplay.php'; }
	protected function getInstancePrefix(): string { return 'workspacecfg'; }
	protected function getListDataKey(): string { return 'workspaces'; }
	protected function getSingleDataKey(): string { return 'workspace'; }

	protected function getMissingIdMessage(): string { return $this->workspaceText('workspace_required_fields'); }
	protected function getMissingNameMessage(): string { return $this->workspaceText('workspace_required_fields'); }
	protected function getMissingDriverMessage(): string { return $this->workspaceText('workspace_required_fields'); }
	protected function getUnknownDriverMessage(string $driver): string { return $this->workspaceText('workspace_invalid_driver') . ' ' . $driver; }
	protected function getMissingModelMessage(): string { return $this->workspaceText('workspace_invalid_driver'); }

	protected function getGridNumericFields(): array {
		return ['timeoutSeconds', 'connectTimeoutSeconds', 'maxTransferBytes'];
	}

	protected function readSpecificOptions(array $options): array {
		if (strtolower(trim((string)$this->request->request('driver', ''))) === 'agentsandbox-http' && array_diff(array_keys($options), $this->getGridNumericFields()) !== []) {
			throw new RuntimeException($this->workspaceText('workspace_invalid_options'));
		}
		foreach (['timeoutSeconds' => 3600, 'connectTimeoutSeconds' => 300, 'maxTransferBytes' => PHP_INT_MAX] as $key => $max) {
			$raw = $this->request->request($key, '');
			if ($raw === '' || $raw === null) {
				unset($options[$key]);
				continue;
			}
			if ((!is_int($raw) && !is_string($raw)) || filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]) === false) {
				throw new RuntimeException($this->workspaceText('workspace_invalid_limit'));
			}
			$options[$key] = (int)$raw;
		}
		return $options;
	}

	protected function expandSpecificDisplayOptions(array $row): array {
		$options = is_array($row['options'] ?? null) ? $row['options'] : [];
		foreach ($this->getGridNumericFields() as $key) {
			$row[$key] = $this->normalizeNullableNumber($options[$key] ?? null);
		}
		return $row;
	}

	protected function testService(): array {
		$result = parent::testService();
		$result['message'] = $this->workspaceText(($result['ok'] ?? false) ? 'workspace_test_succeeded' : 'workspace_test_failed');
		return $result;
	}

	private function workspaceText(string $key): string {
		return $this->translation->translate('Administration', 'missionbay_admin', $key);
	}
}

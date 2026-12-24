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

namespace Base3\MissionBay\SettingsTab;

use Base3\UiFoundation\Settings\AbstractFeatureSettingsTab;

final class AiUsageOverviewSettingsTab extends AbstractFeatureSettingsTab {

	public function getParentTabName(): ?string {
		return 'aiusagesettingstab';
	}

	public function getDisplayName(): ?string {
		return 'compositedisplay';
	}

	public function getOrder(): int {
		return 10;
	}

	public function getDisplayData(): mixed {
		return ['columns' => 2, 'items' => [['id' => 'metrics', 'display' => 'generalreportdisplay', 'data' => 'missionbay_ai_usage_metrics', 'span' => 2], ['id' => 'tokens', 'display' => 'generalreportdisplay', 'data' => 'missionbay_ai_usage_tokens_timeline'], ['id' => 'operations', 'display' => 'generalreportdisplay', 'data' => 'missionbay_ai_usage_operations'], ['id' => 'models', 'display' => 'generalreportdisplay', 'title' => $this->translation->translate('Settings', static::getName(), 'models_title'), 'data' => 'missionbay_ai_usage_models', 'span' => 2]]];
	}
}

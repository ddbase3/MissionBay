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

use Base3\AssistantFoundation\Api\IAgentConfigFormService;
use Base3\CoreFoundation\Api\IMvcView;

final class AgentAdminHitlConfigForm implements IAgentConfigFormService {
	public function getDefaultSettings(): array { return []; }
	public function normalizeSettings(array $settings): array { return $settings; }
	public function getPostedSettings(array &$errors, ?string $runtimeId = null): array { return []; }
	public function getPostedViewValues(?string $runtimeId = null): array { return []; }
	public function settingsToViewValues(array $settings): array { return $settings; }
	public function assignViewData(IMvcView $view, array $settings, array $options = []): void {}
}

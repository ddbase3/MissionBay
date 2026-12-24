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


namespace Base3\MissionBay\Preset;

use Base3\CoreFoundation\Settings\Base\AbstractFixedSettingsDefinition;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Api\IAgentComponentPresetDefinition;
use Base3\MissionBay\Resource\AgentMemory\Time\TimeMemoryAgentResource;

/**
 * Permanent, configuration-free date and time context preset.
 */
final class TimeContextComponentPresetDefinition extends AbstractFixedSettingsDefinition implements IAgentComponentPresetDefinition {

	public function __construct(private readonly ITranslation $translation) {}

	public static function getName(): string { return 'timecontextcomponentpresetdefinition'; }
	public function getId(): string { return 'time_context'; }
	public function getType(): string { return TimeMemoryAgentResource::getName(); }
	public function getLabel(): string { return $this->translation->translate('AgentResourceTypes', $this->getType(), 'preset_label'); }
	public function isEditable(): bool { return false; }

	public function getDefaultSettings(): array {
		return [
			'enabled' => true,
			'capabilities' => ['context'],
			'config' => [],
			'docks' => [],
			'meta' => ['description' => $this->translation->translate('AgentResourceTypes', $this->getType(), 'description')]
		];
	}
}

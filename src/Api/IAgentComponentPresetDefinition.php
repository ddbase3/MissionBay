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


namespace Base3\MissionBay\Api;

use Base3\CoreFoundation\Settings\Api\IFixedSettingsDefinition;

/**
 * A permanent component preset discovered through IClassMap. Definitions own
 * their identity and defaults; they do not write settings or attach resources
 * to agents. Use the existing preset repository for all effective records.
 */
interface IAgentComponentPresetDefinition extends IFixedSettingsDefinition {

	/**
	 * @return string Stable unique preset ID (lowercase a-z, 0-9, dot, underscore, hyphen).
	 */
	public function getId(): string;

	/**
	 * @return string Nonempty code-owned display label, which may be localized.
	 */
	public function getLabel(): string;

	/**
	 * @return string Existing classmap name of the resource type.
	 */
	public function getType(): string;

	/**
	 * @return bool Whether operators may change settings, never identity or type.
	 */
	public function isEditable(): bool;

	/**
	 * Returns the default preset settings (enabled, capabilities, config, docks,
	 * meta and any domain extensions). Must be side-effect free, contain no
	 * credentials and use the existing preset schema. Stored settings replace
	 * top-level defaults only for editable definitions; identity and capabilities
	 * remain code-owned. An empty config/docks value explicitly means none.
	 *
	 * @return array<string,mixed>
	 */
	public function getDefaultSettings(): array;
}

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

namespace Base3\MissionBay\Api;

/**
 * IAgentComponentPresetRepository
 *
 * Resolves reusable class-defined and stored component presets. Fixed records
 * are available without persistence; reads never seed the settings store.
 */
interface IAgentComponentPresetRepository {

	/**
	 * Returns all effective component presets indexed by preset id, including fixed
	 * definitions. Fixed entries carry authoritative fixed=true and editable flags;
	 * absent flags denote an operator-managed record. Duplicate definitions and
	 * incompatible stored collisions are explicit errors.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function getPresets(): array;

	/**
	 * Returns one effective component preset, or the supplied default when absent.
	 * Fixed records use code-owned identity and type; only editable definitions
	 * receive stored overrides of their default settings.
	 *
	 * @param string $id
	 * @param array<string,mixed> $default
	 * @return array<string,mixed>
	 */
	public function getPreset(string $id, array $default = []): array;

	/**
	 * Checks whether a preset exists in source or storage.
	 *
	 * @param string $id
	 */
	public function hasPreset(string $id): bool;

	/**
	 * Stores one editable component preset, optionally renaming a custom record.
	 * A fixed identity, type and label cannot change, read-only definitions
	 * cannot be saved, and ownership metadata is never persisted.
	 * A rename checks both identities before writing and persists once.
	 *
	 * @param string $id
	 * @param array<string,mixed> $preset
	 * @param string|null $oldId Null for direct save, empty for creation, or existing ID for editor save/rename.
	 * @throws \DomainException For a protected mutation or occupied rename target.
	 * @return void
	 */
	public function savePreset(string $id, array $preset, ?string $oldId = null): void;

	/**
	 * Removes an operator-managed component preset and persists. Fixed definitions
	 * cannot be removed, including their editable settings.
	 *
	 * @param string $id
	 * @throws \DomainException If the ID is fixed.
	 * @return void
	 */
	public function removePreset(string $id): void;
}

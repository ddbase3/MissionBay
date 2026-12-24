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


namespace Base3\MissionBay\Orchestrator\Program;

/**
 * A compiled, fully parsed program. No host code is executed.
 */
final class ToolProgram {

	public const VERSION = 2;
	public const MAX_SOURCE_BYTES = 65536;
	public const MAX_DEPTH = 16;
	public const MAX_STEPS = 10000;
	public const MAX_CALLS = 100;
	public const MAX_CATALOG_OPERATIONS = 20;
	public const MAX_STATE_BYTES = 2097152;
	public const MAX_RESULT_BYTES = 65536;
	public const MAX_WORK_BYTES = 268435456;
	public const MAX_TOOL_RESULT_BYTES = 8388608;

	/**
	 * @param array<int,array<int,mixed>> $instructions
	 * @param array<int,string> $toolNames
	 * @param array<int,string> $catalogOperations
	 */
	public function __construct(
		public readonly array $instructions,
		public readonly array $toolNames,
		public readonly array $catalogOperations = []
	) {}
}

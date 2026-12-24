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


/***********************************************************************
 * This legacy script path is intentionally disabled.
 *
 * Remote MCP connections are tested through the Agent Component Preset test
 * service. Loading this file from Composer or another PHP file has no side
 * effects.
 **********************************************************************/

if(realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
	if(defined('STDERR')) {
		fwrite(STDERR, "This MissionBay script entry point is disabled. Use the preset test action instead.\n");
	}
	exit(126);
}

return;

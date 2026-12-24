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

namespace Base3\MissionBay\Cache;

use Base3\AssistantFoundation\Api\IAgentToolResultCache;
use Base3\AssistantFoundation\Dto\AgentToolCacheEntry;

/**
 * No-op fallback used when the runtime has no state-store backend.
 */
final class NullAgentToolResultCache implements IAgentToolResultCache {

	public function isAvailable(): bool {
		return false;
	}


	public function get(string $key): ?AgentToolCacheEntry {
		return null;
	}

	public function put(string $key, AgentToolCacheEntry $entry, int $ttlSeconds): void {
	}

	public function delete(string $key): bool {
		return false;
	}
}

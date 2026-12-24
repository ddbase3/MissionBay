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

use Base3\AssistantFoundation\Api\IAgentContext;

/**
 * IAgentProfileSelector
 *
 * Returns profile plans for the current request.
 * Multi-profile: return multiple plans if multiple profiles should be active at the same time
 * (e.g. RAG + sendmail). The host will merge them into one effective plan.
 *
 * @return \Base3\MissionBay\Profile\ProfilePlan[]
 */
interface IAgentProfileSelector {

	public function selectPlans(string $userPrompt, string $systemPrompt, IAgentContext $context): array;
}

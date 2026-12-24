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

use Base3\Core\Request;

/**
 * In-memory HTTP request for the existing AgentAdmin JSON endpoint.
 */
final class AgentAdminHitlRequest extends Request {

	/**
	 * @var array<string,mixed>
	 */
	public array $body = [];

	public function getJsonBody(): array {
		return $this->body;
	}
}

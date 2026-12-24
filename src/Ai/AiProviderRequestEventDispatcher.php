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

namespace Base3\MissionBay\Ai;

use Base3\AssistantFoundation\Dto\AiResultMetadata;
use Base3\AssistantFoundation\Event\AiProviderRequestCompletedEvent;
use Base3\CoreFoundation\Event\Api\IEventManager;

final class AiProviderRequestEventDispatcher {

	public function __construct(
		private readonly IEventManager $eventManager
	) {}

	public function dispatch(AiResultMetadata $metadata, string $sourceName): void {
		$this->eventManager->fire(new AiProviderRequestCompletedEvent(
			$metadata,
			$sourceName,
			time()
		));
	}
}

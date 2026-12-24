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


namespace Base3\MissionBay\Dto;

use InvalidArgumentException;

/**
 * Immutable host-owned reference. An ID is not a permission or a credential.
 */
final readonly class SandboxReference {

	/**
	 * @param string $serviceId Configured workspace provider service ID.
	 * @param string $providerInstanceId Immutable identity returned by authenticated provider info.
	 * @param string $sandboxId Personal sandbox allocated by that provider.
	 * @throws InvalidArgumentException Invalid identifiers.
	 */
	public function __construct(
		public string $serviceId,
		public string $providerInstanceId,
		public string $sandboxId
	) {
		if (!preg_match('/^[a-z0-9._-]+$/D', $serviceId)) {
			throw new InvalidArgumentException('Invalid workspace service ID.');
		}
		self::assertUuid($providerInstanceId);
		self::assertUuid($sandboxId);
	}

	public static function assertUuid(string $value): void {
		if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $value)) {
			throw new InvalidArgumentException('Invalid workspace identifier.');
		}
	}
}

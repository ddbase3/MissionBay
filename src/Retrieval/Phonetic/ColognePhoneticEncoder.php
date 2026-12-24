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

namespace Base3\MissionBay\Retrieval\Phonetic;

use Base3\AssistantFoundation\Api\IPhoneticEncoder;
use Base3\PhpStack\Text\Phonetic\ColognePhonetic;

final class ColognePhoneticEncoder implements IPhoneticEncoder {

	public static function getName(): string {
		return 'colognephoneticencoder';
	}

	public function getAlgorithm(): string {
		return 'cologne';
	}

	public function getVersion(): string {
		return 'v1';
	}

	public function encode(string $token): string {
		return ColognePhonetic::encode($token);
	}
}

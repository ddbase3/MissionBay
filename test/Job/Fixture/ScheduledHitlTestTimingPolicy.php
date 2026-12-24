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


namespace Base3\MissionBay\Test\Job\Fixture;

use Base3\CoreFoundation\Worker\Api\IJobExecutionPolicy;

final class ScheduledHitlTestTimingPolicy implements IJobExecutionPolicy {

	public int $marked = 0;
	public bool $due = true;

	public static function getName(): string { return 'scheduledhitltesttimingpolicy'; }
	public function getSchema(): array { return ['type' => 'object']; }
	public function setData(array $data) {}
	public function shouldRun(string $jobName) { return $this->due; }
	public function markRun(string $jobName) { $this->marked++; }
	public function getReason() { return 'Not due'; }
}

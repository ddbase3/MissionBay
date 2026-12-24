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

namespace Base3\MissionBay\Test\Job;

use Base3\CoreFoundation\Configuration\Api\IConfiguration;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Job\EmbeddingCacheCleanupJob;
use Base3\MissionBay\Job\EmbeddingQueueCleanupJob;
use PHPUnit\Framework\TestCase;

final class EmbeddingJobConfigurationTest extends TestCase {

	public function testAllJobsAreInactiveByDefaultAndKeepTheirOwnPriorities(): void {
		foreach ($this->jobs([]) as $name => [$job, $priority]) {
			self::assertFalse($job->isActive(), $name);
			self::assertSame($priority, $job->getPriority(), $name);
		}
	}

	public function testEachJobReadsOnlyItsOwnActivationAndPriorityKeys(): void {
		foreach ($this->jobs([
			'embeddingqueuecleanupjob.active' => true, 'embeddingqueuecleanupjob.priority' => 4,
			'embeddingcachecleanupjob.active' => 1, 'embeddingcachecleanupjob.priority' => 7
		]) as $name => [$job]) {
			self::assertTrue($job->isActive(), $name);
		}
		self::assertSame(4, $this->jobs(['embeddingqueuecleanupjob.priority' => 4])['queue_cleanup'][0]->getPriority());
		self::assertSame(7, $this->jobs(['embeddingcachecleanupjob.priority' => 7])['cache_cleanup'][0]->getPriority());
	}

	public function testNoJobAttemptsDatabaseOperationsWhenConnectionFailed(): void {
		$db = $this->createMock(IDatabase::class);
		$db->expects(self::exactly(2))->method('connect');
		$db->method('connected')->willReturn(false);
		$db->expects(self::never())->method('nonQuery');
		$db->expects(self::never())->method('multiQuery');
		$db->expects(self::never())->method('singleQuery');
		foreach ($this->jobs([], $db) as [$job]) {
			self::assertSame('DB not connected', $job->go());
		}
	}

	private function jobs(array $settings, ?IDatabase $database = null): array {
		$db = $database ?? $this->createMock(IDatabase::class);
		$config = $this->jobConfiguration($settings);
		$state = $this->createMock(IStateStore::class);
		return [
			'queue_cleanup' => [new EmbeddingQueueCleanupJob($db, $config, $state), 1],
			'cache_cleanup' => [new EmbeddingCacheCleanupJob($db, $config, $state), 1]
		];
	}

	private function jobConfiguration(array $settings): IConfiguration {
		$config = $this->createMock(IConfiguration::class);
		$config->method('get')->with('job')->willReturn($settings);
		return $config;
	}

}

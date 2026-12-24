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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class EmbeddingCleanupSchedulingTest extends TestCase {

	public static function cleanupClasses(): array {
		return [
			'cache cleanup' => [EmbeddingCacheCleanupJob::class],
			'queue cleanup' => [EmbeddingQueueCleanupJob::class]
		];
	}

	#[DataProvider('cleanupClasses')]
	public function testCleanupJobsNeverRunTwiceOnTheSameDay(string $type): void {
		$job = $this->job($type);
		self::assertFalse($this->invokeCleanupInternals($job, 'shouldRun', [['last_run_at' => date('Y-m-d H:i:s')]]));
	}

	#[DataProvider('cleanupClasses')]
	public function testOldAndInvalidCheckpointsCanRunOnlyInsideNightWindow(string $type): void {
		$job = $this->job($type);
		$withinWindow = date('H:i') >= '02:00' && date('H:i') < '04:00';
		self::assertSame($withinWindow, $this->invokeCleanupInternals($job, 'shouldRun', [['last_run_at' => '1970-01-01 00:00:00']]));
		self::assertSame($withinWindow, $this->invokeCleanupInternals($job, 'shouldRun', [['last_run_at' => 'not a date']]));
	}

	public static function boundedSettings(): array {
		return [
			'negative' => [-5],
			'zero' => [0],
			'blank' => [''],
			'non-numeric' => ['broken']
		];
	}

	#[DataProvider('boundedSettings')]
	public function testCacheRetentionAndBatchNeverFallBelowDefaults(mixed $raw): void {
		$job = $this->job(EmbeddingCacheCleanupJob::class, ['retention_hours' => $raw, 'delete_batch' => $raw]);
		self::assertSame(168, $this->invokeCleanupInternals($job, 'getRetentionHours'));
		self::assertSame(20000, $this->invokeCleanupInternals($job, 'getDeleteBatch'));
	}

	#[DataProvider('boundedSettings')]
	public function testQueueRetentionAndBatchNeverFallBelowDefaults(mixed $raw): void {
		$job = $this->job(EmbeddingQueueCleanupJob::class, ['ttl_hours' => $raw, 'delete_batch' => $raw]);
		self::assertSame(48, $this->invokeCleanupInternals($job, 'getTtlHours'));
		self::assertSame(20000, $this->invokeCleanupInternals($job, 'getDeleteBatch'));
	}

	public function testPositiveStateSettingsAreUsedForRetentionAndDeletionLimits(): void {
		$cache = $this->job(EmbeddingCacheCleanupJob::class, ['retention_hours' => '36', 'delete_batch' => 71]);
		$queue = $this->job(EmbeddingQueueCleanupJob::class, ['ttl_hours' => '60', 'delete_batch' => 13]);
		self::assertSame(36, $this->invokeCleanupInternals($cache, 'getRetentionHours'));
		self::assertSame(71, $this->invokeCleanupInternals($cache, 'getDeleteBatch'));
		self::assertSame(60, $this->invokeCleanupInternals($queue, 'getTtlHours'));
		self::assertSame(13, $this->invokeCleanupInternals($queue, 'getDeleteBatch'));
	}

	public static function deletionMarkerSettings(): array {
		return [
			'not set' => [null, false],
			'zero' => [0, false],
			'one' => [1, true],
			'string one' => ['1', true],
			'true' => [true, true],
			'false' => [false, false],
			'unsupported label' => ['yes', false]
		];
	}

	#[DataProvider('deletionMarkerSettings')]
	public function testSeenDeleteCleanupRequiresExplicitOptIn(mixed $value, bool $expected): void {
		$job = $this->job(EmbeddingQueueCleanupJob::class, ['cleanup_seen_deletes' => $value]);
		self::assertSame($expected, $this->invokeCleanupInternals($job, 'shouldCleanupSeenDeletes'));
	}

	public function testCacheTableNameUsesStateAndFallsBackWhenEmpty(): void {
		self::assertSame('base3_embedding_cache',
			$this->invokeCleanupInternals($this->job(EmbeddingCacheCleanupJob::class, ['table' => '  ']), 'getTableName'));
		self::assertSame('my_embedding_cache',
			$this->invokeCleanupInternals($this->job(EmbeddingCacheCleanupJob::class, ['table' => ' my_embedding_cache ']), 'getTableName'));
	}

	public function testCacheTableExistenceChecksOnlyTheConfiguredTable(): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnCallback(static fn(string $value): string => addslashes($value));
		$db->expects(self::exactly(2))->method('singleQuery')
			->with("SHOW TABLES LIKE 'base3_embedding_cache'")
			->willReturnOnConsecutiveCalls(null, ['Tables_in_db' => 'base3_embedding_cache']);
		$job = $this->job(EmbeddingCacheCleanupJob::class, [], $db);
		self::assertFalse($this->invokeCleanupInternals($job, 'tableExists', ['base3_embedding_cache']));
		self::assertTrue($this->invokeCleanupInternals($job, 'tableExists', ['base3_embedding_cache']));
	}

	public function testQueueCleanupDoesNotReadOrDeleteMissingTables(): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnCallback(static fn(string $value): string => addslashes($value));
		$db->expects(self::once())->method('singleQuery')
			->with("SHOW TABLES LIKE 'base3_embedding_job'")->willReturn(null);
		$db->expects(self::never())->method('nonQuery');
		self::assertFalse($this->invokeCleanupInternals($this->job(EmbeddingQueueCleanupJob::class, [], $db),
			'tableExists', ['base3_embedding_job']));
	}

	public function testMissingQueueCountIsZeroRatherThanAnUntrustedDeletionCount(): void {
		$db = $this->createMock(IDatabase::class);
		$db->expects(self::once())->method('singleQuery')->willReturn(null);
		self::assertSame(0, $this->invokeCleanupInternals($this->job(EmbeddingQueueCleanupJob::class, [], $db),
			'countRows', ['base3_embedding_job', "state = 'superseded'"]));
	}

	private function job(string $type, array $settings = [], ?IDatabase $db = null): object {
		$prefix = $type === EmbeddingCacheCleanupJob::class
			? 'missionbay.job.embeddingcachecleanup.' : 'missionbay.job.embeddingqueuecleanup.';
		$state = $this->createMock(IStateStore::class);
		$state->method('get')->willReturnCallback(static function(string $key, mixed $default = null) use ($settings, $prefix): mixed {
			return array_key_exists(substr($key, strlen($prefix)), $settings)
				? $settings[substr($key, strlen($prefix))] : $default;
		});
		return new $type($db ?? $this->createMock(IDatabase::class),
			$this->createMock(IConfiguration::class), $state);
	}

	private function invokeCleanupInternals(object $target, string $method, array $arguments = []): mixed {
		return (new ReflectionMethod($target, $method))->invoke($target, ...$arguments);
	}
}

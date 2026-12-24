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

final class EmbeddingCleanupStateAndSqlTest extends TestCase {

	public static function stateValues(): array {
		return [
			'cache table name' => [EmbeddingCacheCleanupJob::class, 'table', ' custom_cache ', 'getTableName', 'custom_cache'],
			'cache table blank uses default' => [EmbeddingCacheCleanupJob::class, 'table', ' ', 'getTableName', 'base3_embedding_cache'],
			'cache retention valid' => [EmbeddingCacheCleanupJob::class, 'retention_hours', 12, 'getRetentionHours', 12],
			'cache retention zero uses default' => [EmbeddingCacheCleanupJob::class, 'retention_hours', 0, 'getRetentionHours', 168],
			'cache retention negative uses default' => [EmbeddingCacheCleanupJob::class, 'retention_hours', -3, 'getRetentionHours', 168],
			'cache batch valid' => [EmbeddingCacheCleanupJob::class, 'delete_batch', 50, 'getDeleteBatch', 50],
			'cache batch zero uses default' => [EmbeddingCacheCleanupJob::class, 'delete_batch', 0, 'getDeleteBatch', 20000],
			'queue ttl valid' => [EmbeddingQueueCleanupJob::class, 'ttl_hours', 3, 'getTtlHours', 3],
			'queue ttl invalid' => [EmbeddingQueueCleanupJob::class, 'ttl_hours', -100, 'getTtlHours', 48],
			'queue delete batch valid' => [EmbeddingQueueCleanupJob::class, 'delete_batch', 28, 'getDeleteBatch', 28],
			'queue delete batch invalid' => [EmbeddingQueueCleanupJob::class, 'delete_batch', 0, 'getDeleteBatch', 20000],
			'seen deletes disabled' => [EmbeddingQueueCleanupJob::class, 'cleanup_seen_deletes', 0, 'shouldCleanupSeenDeletes', false],
			'seen deletes explicitly enabled' => [EmbeddingQueueCleanupJob::class, 'cleanup_seen_deletes', 1, 'shouldCleanupSeenDeletes', true],
			'seen deletes rejected for other values' => [EmbeddingQueueCleanupJob::class, 'cleanup_seen_deletes', 2, 'shouldCleanupSeenDeletes', false]
		];
	}

	#[DataProvider('stateValues')]
	public function testCleanupUsesExistingStateStoreOptions(
		string $jobClass,
		string $suffix,
		mixed $value,
		string $method,
		mixed $expected
	): void {
		$state = $this->createMock(IStateStore::class);
		$prefix = $jobClass === EmbeddingCacheCleanupJob::class
			? 'missionbay.job.embeddingcachecleanup.'
			: 'missionbay.job.embeddingqueuecleanup.';
		$state->expects(self::once())->method('get')
			->with($prefix . $suffix, self::anything())->willReturn($value);
		$job = $this->job($jobClass, $this->createMock(IDatabase::class), $state);
		self::assertSame($expected, $this->invoke($job, $method));
	}

	public function testCacheCleanupOnlyDeletesOldRowsWithBoundedLimit(): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnCallback(static fn(string $value): string => $value);
		$db->expects(self::once())->method('nonQuery')->with(self::callback(static function(string $sql): bool {
			return str_contains($sql, 'DELETE FROM `cache_1`')
				&& str_contains($sql, "COALESCE(last_accessed_at, created_at) < '2026-01-01 00:00:00'")
				&& str_contains($sql, 'ORDER BY COALESCE(last_accessed_at, created_at) ASC')
				&& str_contains($sql, 'LIMIT 7');
		}));
		$job = $this->job(EmbeddingCacheCleanupJob::class, $db);
		$this->invoke($job, 'deleteOldRows', ['cache_1', '2026-01-01 00:00:00', 7]);
	}

	public function testCacheTableIdentifierEscapesNonIdentifierCharacters(): void {
		$job = $this->job(EmbeddingCacheCleanupJob::class, $this->createMock(IDatabase::class));
		self::assertSame('`tablename`', $this->invoke($job, 'escapeIdent', ['table-name!']));
		self::assertSame('`base3_embedding_cache`', $this->invoke($job, 'escapeIdent', ['!!']));
	}

	public static function cleanupCounts(): array {
		return [
			'two rows removed' => [6, 4, 2],
			'all rows removed' => [5, 0, 5],
			'no matching rows' => [0, 0, 0],
			'negative delta is clamped' => [3, 5, 0]
		];
	}

	#[DataProvider('cleanupCounts')]
	public function testQueueCleanupCountsOnlySupersededJobs(int $before, int $after, int $expected): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnCallback(static fn(string $s): string => $s);
		$db->expects(self::exactly(2))->method('singleQuery')
			->with(self::callback(static fn(string $sql): bool =>
				str_contains($sql, "state = 'superseded'") && str_contains($sql, '`base3_embedding_job`')))
			->willReturnOnConsecutiveCalls(['cnt' => $before], ['cnt' => $after]);
		$db->expects(self::once())->method('nonQuery')->with(self::callback(static fn(string $sql): bool =>
			str_contains($sql, "state = 'superseded'")
			&& str_contains($sql, 'ORDER BY updated_at ASC, job_id ASC')
			&& str_contains($sql, 'LIMIT 8')));
		$job = $this->job(EmbeddingQueueCleanupJob::class, $db);
		self::assertSame($expected, $this->invoke($job, 'cleanupSupersededJobs', ['2026-01-01 00:00:00', 8]));
	}

	public function testQueueCleanupNeverDeletesSeenRowsWithoutDeletionMarkers(): void {
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnCallback(static fn(string $s): string => $s);
		$db->expects(self::exactly(2))->method('singleQuery')->willReturnOnConsecutiveCalls(['cnt' => 3], ['cnt' => 1]);
		$db->expects(self::once())->method('nonQuery')->with(self::callback(static fn(string $sql): bool =>
			str_contains($sql, '`base3_embedding_seen`')
			&& str_contains($sql, 'delete_job_id IS NOT NULL')
			&& str_contains($sql, 'deleted_at IS NOT NULL')
			&& str_contains($sql, 'ORDER BY deleted_at ASC, orchestrator_id ASC, content_id ASC')
			&& str_contains($sql, 'LIMIT 9')));
		$job = $this->job(EmbeddingQueueCleanupJob::class, $db);
		self::assertSame(2, $this->invoke($job, 'cleanupSeenDeletes', ['2026-01-01 00:00:00', 9]));
	}

	public function testZeroLimitCannotPerformQueueDeletes(): void {
		$db = $this->createMock(IDatabase::class);
		$db->expects(self::never())->method('nonQuery');
		$db->expects(self::never())->method('singleQuery');
		$job = $this->job(EmbeddingQueueCleanupJob::class, $db);
		self::assertSame(0, $this->invoke($job, 'cleanupSupersededJobs', ['2026-01-01 00:00:00', 0]));
		self::assertSame(0, $this->invoke($job, 'cleanupSeenDeletes', ['2026-01-01 00:00:00', 0]));
	}

	public function testEmptyCheckpointUsesHistoricalDefault(): void {
		foreach ([EmbeddingCacheCleanupJob::class, EmbeddingQueueCleanupJob::class] as $type) {
			$state = $this->createMock(IStateStore::class);
			$state->method('get')->willReturn(' ');
			self::assertSame(['last_run_at' => '1970-01-01 00:00:00'],
				$this->invoke($this->job($type, $this->createMock(IDatabase::class), $state), 'loadCheckpointFromState'));
		}
	}

	private function job(string $jobClass, IDatabase $db, ?IStateStore $state = null): object {
		return new $jobClass($db, $this->createMock(IConfiguration::class), $state ?? $this->createMock(IStateStore::class));
	}

	private function invoke(object $target, string $name, array $arguments = []): mixed {
		return (new \ReflectionMethod($target, $name))->invoke($target, ...$arguments);
	}
}

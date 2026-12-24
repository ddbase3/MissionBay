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

namespace Base3\MissionBay\Test\Migration;

use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\MissionBay\Migration\EmbeddingQueueMigrationProvider;
use Base3\MissionBay\Migration\Migration001EmbeddingQueueSchema;
use Base3\MissionBay\Migration\Migration002EmbeddingCleanupState;
use Base3\MissionBay\Migration\Migration003EmbeddingRefreshRequests;
use Base3\CoreFoundation\State\Api\IStateStore;
use PHPUnit\Framework\TestCase;

final class EmbeddingQueueMigrationProviderTest extends TestCase {

	public function testInactiveWithoutDatabase(): void {
		$container = $this->createMock(IContainer::class);
		$container->expects(self::once())->method('has')->with(IDatabase::class)->willReturn(false);
		$container->expects(self::never())->method('get');
		self::assertFalse((new EmbeddingQueueMigrationProvider($container))->isActive());
	}

	public function testProviderUsesTheConfiguredDatabase(): void {
		$db = new EmbeddingQueueSchemaDatabaseStub();
		$db->tables = [];
		$container = $this->createMock(IContainer::class);
		$container->expects(self::once())->method('has')->with(IDatabase::class)->willReturn(true);
		$state = $this->createStub(IStateStore::class);
		$container->expects(self::exactly(2))->method('get')->willReturnMap([[IDatabase::class, $db], [IStateStore::class, $state]]);
		$provider = new EmbeddingQueueMigrationProvider($container);
		self::assertTrue($provider->isActive());
		self::assertSame('embeddingqueuemigrationprovider', $provider::getName());
		$steps = $provider->getMigrations();
		self::assertCount(3, $steps);
		self::assertInstanceOf(Migration002EmbeddingCleanupState::class, $steps[1]);
		self::assertInstanceOf(Migration003EmbeddingRefreshRequests::class, $steps[2]);
		self::assertSame('20261208003', $steps[1]->getVersion());
		self::assertInstanceOf(Migration001EmbeddingQueueSchema::class, $steps[0]);
		self::assertSame('20261208002', $steps[0]->getVersion());
		$steps[0]->up();
		self::assertCount(2, $db->writes);
	}

	public function testCleanupStateIsTransferredOnceAndExistingNewValuesArePreserved(): void {
		$old = 'missionbayilias.job.embeddingqueuecleanup.';
		$new = 'missionbay.job.embeddingqueuecleanup.';
		$values = [$old . 'last_run_at' => '2026-12-08 02:10:00', $old . 'ttl_hours' => 48, $new . 'ttl_hours' => 72, 'unrelated' => 123];
		$state = $this->createMock(IStateStore::class);
		$state->method('has')->willReturnCallback(static function(string $key) use (&$values): bool { return array_key_exists($key, $values); });
		$state->method('get')->willReturnCallback(static function(string $key) use (&$values): mixed { return $values[$key] ?? null; });
		$state->method('set')->willReturnCallback(static function(string $key, mixed $value) use (&$values): void { $values[$key] = $value; });
		$state->method('delete')->willReturnCallback(static function(string $key) use (&$values): bool { unset($values[$key]); return true; });
		$migration = new Migration002EmbeddingCleanupState($state);
		$migration->up();
		self::assertSame([$new . 'ttl_hours' => 72, 'unrelated' => 123, $new . 'last_run_at' => '2026-12-08 02:10:00'], $values);
		$migration->up();
		self::assertCount(3, $values);
	}
}

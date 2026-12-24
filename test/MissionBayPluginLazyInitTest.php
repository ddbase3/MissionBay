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

namespace Base3\MissionBay\Test;

use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\CoreFoundation\Dto\ComponentDefinition;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\MissionBayPlugin;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;
use Base3\MissionBay\Service\EmbeddingOrchestratorStatusService;
use PHPUnit\Framework\TestCase;

final class MissionBayPluginLazyInitTest extends TestCase {

	public function testInitDoesNotResolveContainerServices(): void {
		$container = new LazyInitContainer();
		$plugin = new MissionBayPlugin($container);

		$plugin->init();

		$this->assertSame(0, $container->getGetCalls());
	}

	public function testInitRegistersRuntimeServicesOnlyAsLazyFactories(): void {
		$container = new LazyInitContainer();
		$plugin = new MissionBayPlugin($container);

		$plugin->init();

		foreach ($container->getRegistrations() as $name => $registration) {
			$definition = $registration['definition'];
			$flags = $registration['flags'];

			if ($name === MissionBayPlugin::getName()) {
				$this->assertSame($plugin, $definition);
				continue;
			}

			if (($flags & IContainer::PARAMETER) === IContainer::PARAMETER) {
				if ($definition instanceof ComponentDefinition) {
					$this->assertDeclarativeValue($definition->arguments, $name . ' arguments');
					$this->assertDeclarativeValue($definition->config, $name . ' config');
					$this->assertDeclarativeValue($definition->metadata, $name . ' metadata');
				}
				else {
					$this->assertDeclarativeValue($definition, $name);
				}
				continue;
			}

			if (($flags & IContainer::ALIAS) === IContainer::ALIAS) {
				$this->assertIsString($definition, 'MissionBay aliases must reference another service lazily.');
				continue;
			}

			$this->assertInstanceOf(\Closure::class, $definition, 'MissionBay runtime service ' . $name . ' must be registered lazily.');
		}
	}

	public function testGenericEmbeddingServicesAreRegisteredInMissionBayOnly(): void {
		$container = new LazyInitContainer();
		(new MissionBayPlugin($container))->init();
		foreach ([\Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory::class, \Base3\MissionBay\Api\IEmbeddingIndexingRunner::class, \Base3\MissionBay\Service\EmbeddingOrchestratorStatusService::class] as $contract) {
			self::assertArrayHasKey($contract, $container->getRegistrations());
			self::assertSame(IContainer::SHARED | IContainer::NOOVERWRITE, $container->getRegistrations()[$contract]['flags']);
		}
	}

	public function testMonitoringUsesRegisteredRuntimeDependencies(): void {
		$config = [
			'embedding_preset' => 'embedding',
			'vector_store_preset' => 'vectors',
			'collection_key' => 'ilias',
			'filters' => [],
			'enabled' => true
		];
		$selection = EmbeddingFilterEvaluator::selectionHash($config);
		$settings = $this->createMock(ISettingsStore::class);
		$settings->expects(self::exactly(2))->method('getGroup')->with('embedding-orchestrator')->willReturn(['default' => $config]);
		$settings->expects(self::never())->method('set');
		$settings->expects(self::never())->method('save');
		$state = $this->createMock(IStateStore::class);
		$state->method('get')->willReturnCallback(static fn(string $key, mixed $default = null): mixed =>
			in_array($key, ['missionbay.embedding.enqueue.default.completed_selection', 'missionbay.embedding.enqueue.default.scan_selection'], true) ? $selection : $default);
		$state->expects(self::never())->method('set');
		$metrics = array_fill_keys(explode(' ', 'pending_total pending_upsert pending_delete pending_refresh pending_high_prio oldest_pending_age running_total locked_active locked_expired claimed_15m avg_attempts_running oldest_running_age done_15m done_24h created_15m superseded_24h error_total error_24h pending_retries error_max_attempts'), 0);
		$metrics['error_total'] = 1;
		$db = $this->createMock(IDatabase::class);
		$db->method('escape')->willReturnArgument(0);
		$db->expects(self::exactly(2))->method('connect');
		$db->expects(self::never())->method('nonQuery');
		$db->expects(self::exactly(5))->method('multiQuery')->willReturnCallback(static function (string $sql) use ($metrics): array {
			if (str_contains($sql, 'WITH latest_job AS')) {
				self::assertStringContainsString("IN ('default')", $sql);
				return [['orchestrator_id' => 'default', 'bucket' => 'done', 'cnt' => 95], ['orchestrator_id' => 'default', 'bucket' => 'error', 'cnt' => 1]];
			}
			self::assertStringContainsString("orchestrator_id='default'", $sql);
			if (str_contains($sql, 'AS pending_total')) return [$metrics];
			if (str_contains($sql, 'AS missing_total')) return [['missing_total' => 0, 'missing_with_delete_job' => 0]];
			if (str_contains($sql, 'LIMIT 10')) return [['job_id' => '1', 'attempts' => '1', 'priority' => '2']];
			self::assertStringContainsString('LIMIT 1', $sql);
			return [['updated_at' => '2026-12-08 00:00:00', 'error_message' => 'test error']];
		});
		$container = new ServiceLocator();
		$container
			->set(IDatabase::class, $db, IContainer::SHARED)
			->set(IStateStore::class, $state, IContainer::SHARED)
			->set(ISettingsStore::class, $settings, IContainer::SHARED);
		(new MissionBayPlugin($container))->init();

		$service = $container->get(EmbeddingOrchestratorStatusService::class);
		self::assertInstanceOf(EmbeddingOrchestratorStatusService::class, $service);
		self::assertSame($service, $container->get(EmbeddingOrchestratorStatusService::class));
		$repository = $container->get(IEmbeddingOrchestratorConfigRepository::class);
		$progress = $service->getProgress($repository->getConfigs());
		self::assertSame(96, $progress['default']['total']);
		self::assertFalse($progress['default']['inventory_pending']);
		$queue = $service->getQueue('default');
		self::assertSame(1, $queue['jobs']['error_total']);
		self::assertSame(1, $queue['recent_jobs'][0]['job_id']);
	}

	private function assertDeclarativeValue(mixed $value, string $path): void {
		if (is_array($value)) {
			foreach ($value as $key => $item) {
				$this->assertDeclarativeValue($item, $path . '[' . (string)$key . ']');
			}
			return;
		}

		$this->assertTrue(
			$value === null || is_scalar($value),
			$path . ' must contain only scalar, null, or array values.'
		);
	}
}

require_once __DIR__ . '/LazyInitContainer.php';

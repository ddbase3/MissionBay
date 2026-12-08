<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 * https://base3.de
 ***********************************************************************/

namespace Base3\MissionBay\Test\Service;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\CoreFoundation\State\Api\IStateStore;
use Base3\MissionBay\Api\IAgentContextFactory;
use Base3\MissionBay\Api\IAgentFlow;
use Base3\MissionBay\Api\IAgentFlowFactory;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;
use Base3\MissionBay\Service\EmbeddingIndexingRunner;
use PHPUnit\Framework\TestCase;

final class EmbeddingIndexingRunnerTest extends TestCase {

	public function testRunnerReadsTheExplicitRecordOnceAndUsesItsOwnReconciliation(): void {
		$config = ['embedding_preset' => 'cache', 'vector_store_preset' => 'vectors', 'collection_key' => 'collection-b', 'filters' => [], 'enabled' => true];
		$repository = $this->createMock(IEmbeddingOrchestratorConfigRepository::class);
		$repository->expects(self::once())->method('getConfig')->with('scope-b')->willReturn($config);
		$definition = $this->createMock(IEmbeddingFlowDefinitionFactory::class);
		$definition->expects(self::once())->method('create')->with('scope-b', 'system-b', $config)->willReturn(['nodes' => [['id' => 'indexing']]]);
		$context = $this->createStub(IAgentContext::class);
		$contextFactory = $this->createStub(IAgentContextFactory::class);
		$contextFactory->method('createContext')->willReturn($context);
		$flow = $this->createMock(IAgentFlow::class);
		$flow->expects(self::once())->method('run')->with([])->willReturn(['indexing' => ['stats' => ['num_items_done' => 3, 'num_items_failed' => 1, 'num_chunks' => 6, 'num_vectors' => 5]]]);
		$flowFactory = $this->createMock(IAgentFlowFactory::class);
		$flowFactory->expects(self::once())->method('createFromArray')->with('strictflow', ['nodes' => [['id' => 'indexing']]], $context)->willReturn($flow);
		$state = $this->createMock(IStateStore::class);
		$keys = [];
		$state->method('get')->willReturnCallback(static function(string $key) use (&$keys, $config): string {
			$keys[] = $key;
			return EmbeddingFilterEvaluator::selectionHash($config);
		});
		$runner = new EmbeddingIndexingRunner($contextFactory, $flowFactory, $definition, $repository, $state);
		self::assertSame('Worker done - items: 3, failed: 1, chunks: 6, vectors: 5', $runner->run('scope-b', 'system-b'));
		self::assertSame(['missionbay.embedding.enqueue.scope-b.completed_selection', 'missionbay.embedding.enqueue.scope-b.scan_selection'], $keys);
	}

	public function testAnotherScopesCompletedSelectionDoesNotAuthorizeExecution(): void {
		$repository = $this->createStub(IEmbeddingOrchestratorConfigRepository::class);
		$repository->method('getConfig')->willReturn(['filters' => [], 'enabled' => true]);
		$definition = $this->createStub(IEmbeddingFlowDefinitionFactory::class);
		$context = $this->createMock(IAgentContextFactory::class);
		$context->expects(self::never())->method('createContext');
		$flowFactory = $this->createMock(IAgentFlowFactory::class);
		$flowFactory->expects(self::never())->method('createFromArray');
		$state = $this->createStub(IStateStore::class);
		$state->method('get')->willReturnCallback(static fn(string $key, mixed $default = null): mixed =>
			str_contains($key, '.scope-a.') ? hash('sha256', '[]') : $default);
		$runner = new EmbeddingIndexingRunner($context, $flowFactory, $definition, $repository, $state);
		self::assertSame('Waiting for inventory reconciliation after embedding filter change', $runner->run('scope-b', 'system-b'));
	}

	public function testDisabledOrchestratorDoesNotBuildOrExecuteFlow(): void {
		$repository = $this->createStub(IEmbeddingOrchestratorConfigRepository::class);
		$repository->method('getConfig')->willReturn(['enabled' => false]);
		$definition = $this->createMock(IEmbeddingFlowDefinitionFactory::class);
		$definition->expects(self::never())->method('create');
		$context = $this->createMock(IAgentContextFactory::class);
		$context->expects(self::never())->method('createContext');
		$flow = $this->createMock(IAgentFlowFactory::class);
		$flow->expects(self::never())->method('createFromArray');
		$runner = new EmbeddingIndexingRunner($context, $flow, $definition, $repository, $this->createStub(IStateStore::class));
		self::assertSame('Skip (orchestrator disabled)', $runner->run('scope', 'system'));
	}
}

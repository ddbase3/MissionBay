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

namespace Base3\MissionBay\Test\Service;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\MissionBay\Api\IAgentContextFactory;
use Base3\MissionBay\Api\IAgentFlow;
use Base3\MissionBay\Api\IAgentFlowFactory;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Service\EmbeddingIndexingRunner;
use PHPUnit\Framework\TestCase;

final class EmbeddingIndexingRunnerTest extends TestCase {

	public function testRunnerExecutesTheExplicitScopeWithoutBlockingTheWholeScan(): void {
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
		$runner = new EmbeddingIndexingRunner($contextFactory, $flowFactory, $definition, $repository);
		self::assertSame('Worker done - items: 3, failed: 1, chunks: 6, vectors: 5', $runner->run('scope-b', 'system-b'));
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
		$runner = new EmbeddingIndexingRunner($context, $flow, $definition, $repository);
		self::assertSame('Skip (orchestrator disabled)', $runner->run('scope', 'system'));
	}
}

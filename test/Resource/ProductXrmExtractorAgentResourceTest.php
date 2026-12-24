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

namespace Base3\MissionBay\Test\Resource;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Base3\MissionBay\Resource\Extractor\ProductXrm\ProductXrmExtractorAgentResource;
use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\MissionBay\Dto\AgentContentItem;
use Base3\ResourceFoundation\Api\IEntityDataService;

#[CoversClass(\Base3\MissionBay\Resource\Extractor\ProductXrm\ProductXrmExtractorAgentResource::class)]
class ProductXrmExtractorAgentResourceTest extends TestCase {

	private function makeContextStub(): IAgentContext {
		// ProductXrmExtractorAgentResource does not use the context.
		return $this->createStub(IAgentContext::class);
	}

	public function testGetName(): void {
		$this->assertSame('productxrmextractoragentresource', ProductXrmExtractorAgentResource::getName());
	}

	public function testGetDescription(): void {
		$svc = $this->createStub(IEntityDataService::class);
		$r = new ProductXrmExtractorAgentResource($svc, 'x1');

		$this->assertSame(
			'Extracts product entries from XRM and converts them into normalized content items.',
			$r->getDescription()
		);
	}

	public function testLoadEntriesCallsEntityDataServiceWithExpectedOptions(): void {
		$entries = [
			[
				'id' => 11,
				'uuid' => 'u-11',
				'name' => 'Product A',
				'data' => [
					'price' => 123,
					'weight' => 9,
					'color' => 'red'
				]
			]
		];

		$svc = $this->createMock(IEntityDataService::class);
		$svc->expects($this->once())
			->method('getEntries')
			->with([
				'type' => 'product',
				'loadname' => true,
				'loaddata' => true,
				'loadaccess' => false,
				'archive' => 'all'
			])
			->willReturn($entries);

		$r = new ProductXrmExtractorAgentResourceTestDouble1($svc, 'x2');

		$out = $r->loadEntriesPublic();

		$this->assertSame($entries, $out);
	}

	public function testMapEntriesToItemsCurrentlyThrowsBecauseAgentContentItemRequiresActionAndCollectionKey(): void {
		$entries = [
			[
				'id' => 11,
				'uuid' => 'u-11',
				'name' => 'Product A',
				'data' => [
					'price' => 123,
					'weight' => 9,
					'color' => 'red'
				]
			]
		];

		$svc = $this->createStub(IEntityDataService::class);

		$r = new ProductXrmExtractorAgentResourceTestDouble2($svc, 'x3');

		$this->expectException(\ArgumentCountError::class);
		$r->mapEntriesToItemsPublic($entries);
	}

	/**
	 * extract() delegates to loadEntries() and mapEntriesToItems().
	 * We stub loadEntries() to return an entry so we guarantee the mapping path runs.
	 */
	public function testExtractCurrentlyThrowsBecauseAgentContentItemRequiresActionAndCollectionKey(): void {
		$entries = [
			[
				'id' => 11,
				'uuid' => 'u-11',
				'name' => 'Product A',
				'data' => [
					'price' => 123,
					'weight' => 9,
					'color' => 'red'
				]
			]
		];

		$svc = $this->createStub(IEntityDataService::class);

		$r = new ProductXrmExtractorAgentResourceTestDouble3($svc, 'x4', $entries);

		$this->expectException(\ArgumentCountError::class);
		$r->extract($this->makeContextStub());
	}

	public function testAckAndFailAreNoOps(): void {
		$svc = $this->createStub(IEntityDataService::class);
		$r = new ProductXrmExtractorAgentResource($svc, 'x5');

		$item = new AgentContentItem(
			action: 'upsert',
			collectionKey: 'product',
			id: 'id1',
			hash: 'h1',
			contentType: 'application/x-crm-json',
			content: ['id' => 1],
			isBinary: false,
			size: 10,
			metadata: []
		);

		// Ensure methods are callable and do not throw.
		$r->ack($item, ['ok' => true]);
		$r->fail($item, 'err', true);

		$this->assertTrue(true);
	}
}

require_once __DIR__ . '/ProductXrmExtractorAgentResourceTestDouble1.php';

require_once __DIR__ . '/ProductXrmExtractorAgentResourceTestDouble2.php';

require_once __DIR__ . '/ProductXrmExtractorAgentResourceTestDouble3.php';

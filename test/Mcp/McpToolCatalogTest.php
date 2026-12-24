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

namespace Base3\MissionBay\Test\Mcp;

use Base3\AssistantFoundation\Dto\AiToolCall;
use Base3\MissionBay\Context\AgentContext;
use Base3\CoreFoundation\Logger\Api\ILogger;
use InvalidArgumentException;
use Base3\MissionBay\Mcp\McpToolCatalog;
use Base3\MissionBay\Mcp\McpToolDefinitionMapper;
use PHPUnit\Framework\TestCase;

final class McpToolCatalogTest extends TestCase {

	public function testCatalogMapsToolDefinitionsAndRoutesCallsToTheirOwners(): void {
		$tool = new ClientAuthorizedToolTestDouble();
		$catalog = new McpToolCatalog([$tool], new McpToolDefinitionMapper(), $this->createStub(ILogger::class));
		$this->assertSame(['list_plugins', 'set_plugin_state'], array_column($catalog->search([])['tools'], 'name'));
		$this->assertSame('list_plugins', $catalog->getDefinition('list_plugins')['function']['name']);
		$this->assertSame($tool, $catalog->getTool('list_plugins'));
		$this->assertSame(['plugins' => ['one', 'two']], $catalog->call(new AiToolCall('test', 'list_plugins', []), new AgentContext(), hrtime(true) + 1000000000));
	}

	public function testDuplicateFunctionNamesAreRejected(): void {
		$first = new ClientAuthorizedToolTestDouble();
		$second = new ClientAuthorizedToolTestDouble();
		$this->expectException(\RuntimeException::class);
		new McpToolCatalog([$first, $second], new McpToolDefinitionMapper(), $this->createStub(ILogger::class));
	}

	public function testUnknownToolIsNotExecuted(): void {
		$catalog = new McpToolCatalog([], new McpToolDefinitionMapper(), $this->createStub(ILogger::class));
		$this->assertSame([], $catalog->search([])['tools']);
		$this->expectException(InvalidArgumentException::class);
		$catalog->getTool('unregistered');
	}
}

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

namespace Base3\MissionBay\Test\Listener;

use Base3\AssistantFoundation\Dto\AiResultMetadata;
use Base3\AssistantFoundation\Dto\AiUsage;
use Base3\AssistantFoundation\Event\AiProviderRequestCompletedEvent;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Database\Api\IDatabase;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\MissionBay\Listener\MissionBayAiUsageLogListener;
use PHPUnit\Framework\TestCase;

final class MissionBayAiUsageLogListenerTest extends TestCase {

	public function testStoresOneAppendOnlyUsageRecordWithoutTransactionsOrInsertId(): void {
		$queries = [];
		$database = $this->createMock(IDatabase::class);
		$logger = $this->createMock(ILogger::class);
		$request = $this->createMock(IRequest::class);

		$database->expects($this->once())->method('connect');
		$database->expects($this->never())->method('beginTransaction');
		$database->expects($this->never())->method('commit');
		$database->expects($this->never())->method('rollback');
		$database->expects($this->never())->method('insertId');
		$database->expects($this->exactly(2))
			->method('nonQuery')
			->willReturnCallback(static function(string $query) use (&$queries): void {
				$queries[] = $query;
			});
		$database->expects($this->exactly(2))->method('isError')->willReturn(false);
		$database->method('escape')->willReturnCallback(
			static fn(string $value): string => addslashes($value)
		);
		$logger->expects($this->never())->method('error');
		$request->expects($this->once())->method('getContext')->willReturn(IRequest::CONTEXT_WEB_API);

		$listener = new MissionBayAiUsageLogListener($database, $logger, $request);
		$listener->onProviderRequestCompleted(new AiProviderRequestCompletedEvent(
			new AiResultMetadata(
				'chat',
				'openai',
				'gpt-test',
				'request-1',
				1700000000,
				125.5,
				'stop',
				new AiUsage(10, 4, 14, 2, 1, ['requests' => 1], ['tier' => 'standard']),
				['adapter' => 'openaichatmodel']
			),
			'openaichatmodel',
			1700000001
		));

		$this->assertCount(2, $queries);
		$this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `base3_missionbay_ai_usage`', $queries[0]);
		$this->assertStringContainsString('`user_id` INT NOT NULL DEFAULT 0', $queries[0]);
		$this->assertStringNotContainsString('user_login', $queries[0]);
		$this->assertStringContainsString('`request_context` VARCHAR(32) NOT NULL DEFAULT \'unknown\'', $queries[0]);
		$this->assertStringContainsString('KEY `idx_ai_usage_user_time` (`user_id`, `occurred_at`)', $queries[0]);
		$this->assertStringContainsString('INSERT INTO `base3_missionbay_ai_usage`', $queries[1]);
		$this->assertStringContainsString("'openai'", $queries[1]);
		$this->assertStringContainsString("'gpt-test'", $queries[1]);
		$this->assertStringContainsString("'request-1'", $queries[1]);
		$this->assertStringContainsString("\n\t\t\t\t0,\n\t\t\t\t'web_api',\n", $queries[1]);
		$this->assertStringNotContainsString('user_login', $queries[1]);
		$this->assertStringContainsString("\n\t\t\t\t10,\n\t\t\t\t4,\n\t\t\t\t14,\n", $queries[1]);
	}

	public function testStoresImageTokenUsageInTheSameAiUsageTable(): void {
		$queries = [];
		$database = $this->createMock(IDatabase::class);
		$logger = $this->createMock(ILogger::class);
		$request = $this->createStub(IRequest::class);

		$database->expects($this->once())->method('connect');
		$database->expects($this->exactly(2))
			->method('nonQuery')
			->willReturnCallback(static function(string $query) use (&$queries): void {
				$queries[] = $query;
			});
		$database->expects($this->exactly(2))->method('isError')->willReturn(false);
		$database->method('escape')->willReturnCallback(
			static fn(string $value): string => addslashes($value)
		);
		$logger->expects($this->never())->method('error');
		$request->method('getContext')->willReturn(IRequest::CONTEXT_CRON);

		$listener = new MissionBayAiUsageLogListener($database, $logger, $request);
		$listener->onProviderRequestCompleted(new AiProviderRequestCompletedEvent(
			new AiResultMetadata(
				'image',
				'mistraltransport',
				'mistral-small-latest',
				'image-request-1',
				1700000000,
				850.0,
				'stop',
				new AiUsage(21, 9, 30, null, null, [
					'input_prompts' => 1,
					'output_images' => 1
				]),
				['adapter' => 'mistralimagemodel']
			),
			'mistralimagemodel',
			1700000001
		));

		$this->assertCount(2, $queries);
		$this->assertStringContainsString('CREATE TABLE IF NOT EXISTS `base3_missionbay_ai_usage`', $queries[0]);
		$this->assertStringContainsString('INSERT INTO `base3_missionbay_ai_usage`', $queries[1]);
		$this->assertStringContainsString("'image'", $queries[1]);
		$this->assertStringContainsString("'mistraltransport'", $queries[1]);
		$this->assertStringContainsString("'mistral-small-latest'", $queries[1]);
		$this->assertStringContainsString("\n\t\t\t\t21,\n\t\t\t\t9,\n\t\t\t\t30,\n", $queries[1]);
		$this->assertStringContainsString('output_images', $queries[1]);
	}

}

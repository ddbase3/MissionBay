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

use Base3\AssistantFoundation\Dto\AgentConversation;
use Base3\AssistantFoundation\Dto\AgentConversationScope;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Context\AgentContext;
use Base3\MissionBay\Resource\AgentMemory\Session\SessionMemoryAgentResource;
use PHPUnit\Framework\TestCase;

final class SessionMemoryAgentResourceTest extends TestCase {

	public function testConversationRoundTripUsesSingleSessionValue(): void {
		$session = new SessionMemorySessionStub('test-session');
		$first = $this->resource($session, 'preset-main');
		$first->init([], $this->context('chatbot-main', 'conversation-one'));
		$first->appendNodeHistory('assistant', ['id' => 'u1', 'role' => 'user', 'content' => 'First question']);
		$first->appendNodeHistory('assistant', ['id' => 'a1', 'role' => 'assistant', 'content' => 'First answer']);

		$second = $this->resource($session, 'preset-main');
		$second->init([], $this->context('chatbot-main', 'conversation-one'));

		$this->assertSame([
			['id' => 'u1', 'role' => 'user', 'content' => 'First question'],
			['id' => 'a1', 'role' => 'assistant', 'content' => 'First answer']
		], $second->loadNodeHistory('assistant'));
		$this->assertSame(['base3_missionbay_conversation_memory'], array_keys($session->values));
		$this->assertIsArray($session->values['base3_missionbay_conversation_memory']);
	}

	public function testReleasedMemoryDoesNotRecreateConversationDeletedByAnotherRequest(): void {
		$session = new SessionMemorySessionStub('test-session');
		$running = $this->resource($session, 'preset-main');
		$running->init([], $this->context('chatbot-main', 'conversation-one'));
		$running->appendNodeHistory('assistant', ['id' => 'u1', 'role' => 'user', 'content' => 'Question']);
		$this->assertFalse($session->started());
		$other = $this->resource($session, 'preset-main');
		$other->init([], $this->context('chatbot-main', 'conversation-one'));
		$other->deleteConversation('conversation-one');
		try {
			$running->appendNodeHistory('assistant', ['id' => 'a1', 'role' => 'assistant', 'content' => 'Late result']);
			$this->fail('Deleted conversation was recreated.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('Conversation not found', $e->getMessage());
		}
		$this->assertNull($other->getConversation('conversation-one'));
		$this->assertFalse($session->started());
	}

	public function testMessageMetadataCanBeUpdatedWithoutChangingMessageContent(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main', 'conversation-one'));
		$resource->appendNodeHistory('assistant', [
			'id' => 'u1',
			'role' => 'user',
			'content' => 'Cancelled question'
		]);

		$this->assertTrue($resource->updateNodeHistoryMessageMetadata(
			'assistant',
			'u1',
			['status' => 'cancelled', 'content' => 'must not replace']
		));
		$this->assertSame([[
			'id' => 'u1',
			'role' => 'user',
			'content' => 'Cancelled question',
			'status' => 'cancelled'
		]], $resource->loadNodeHistory('assistant'));
	}

	public function testDifferentChannelsAndConversationsAreIsolated(): void {
		$session = new SessionMemorySessionStub('test-session');
		$main = $this->resource($session, 'preset-main');
		$main->init([], $this->context('chatbot-main', 'conversation-one'));
		$main->appendNodeHistory('assistant', ['id' => 'main-1', 'role' => 'user', 'content' => 'Main conversation']);

		$otherConversation = $this->resource($session, 'preset-main');
		$otherConversation->init([], $this->context('chatbot-main', 'conversation-two'));
		$this->assertSame([], $otherConversation->loadNodeHistory('assistant'));

		$otherChannel = $this->resource($session, 'preset-main');
		$otherChannel->init([], $this->context('chatbot-secondary', 'conversation-one'));
		$this->assertSame([], $otherChannel->loadNodeHistory('assistant'));

		$this->assertSame([[
			'id' => 'main-1',
			'role' => 'user',
			'content' => 'Main conversation'
		]], $main->loadNodeHistory('assistant'));
	}

	public function testSameNamespaceSharesConversationsAcrossResourceIds(): void {
		$session = new SessionMemorySessionStub('test-session');
		$first = $this->resource($session, 'preset-main');
		$first->init([], $this->context('chatbot-main', 'conversation-one'));
		$first->appendNodeHistory('assistant', ['id' => 'u1', 'role' => 'user', 'content' => 'Shared']);

		$second = $this->resource($session, 'preset-secondary');
		$second->init([], $this->context('chatbot-main', 'conversation-one'));

		$this->assertSame([[
			'id' => 'u1',
			'role' => 'user',
			'content' => 'Shared'
		]], $second->loadNodeHistory('assistant'));
	}

	public function testDifferentNamespacesRemainIsolated(): void {
		$session = new SessionMemorySessionStub('test-session');
		$first = $this->resource($session, 'preset-main', ['namespace' => 'chatbot-a']);
		$first->init([], $this->context('chatbot-main', 'conversation-one'));
		$first->appendNodeHistory('assistant', ['id' => 'u1', 'role' => 'user', 'content' => 'Only A']);

		$second = $this->resource($session, 'preset-main', ['namespace' => 'chatbot-b']);
		$second->init([], $this->context('chatbot-main', 'conversation-one'));

		$this->assertSame([], $second->loadNodeHistory('assistant'));
	}

	public function testConversationMetadataCanBeListedRenamedActivatedAndDeleted(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main'));

		$first = $resource->createConversation('conversation-one', 'Temporary', openingMessage: 'Hello');
		$second = $resource->createConversation('conversation-two', 'Second');
		$this->assertCount(2, $resource->listConversations());
		$this->assertSame($second->getId(), $resource->getActiveConversation()?->getId());
		$this->assertSame('Hello', $first->getOpeningMessage());

		$manual = $resource->renameConversation('conversation-one', 'Manual title');
		$this->assertSame(AgentConversation::TITLE_SOURCE_MANUAL, $manual->getTitleSource());
		$unchanged = $resource->renameConversation('conversation-one', 'Automatic title', AgentConversation::TITLE_SOURCE_AUTOMATIC);
		$this->assertSame('Manual title', $unchanged->getTitle());

		$resource->activateConversation($first->getId());
		$this->assertSame($first->getId(), $resource->getActiveConversation()?->getId());
		$resource->deleteConversation($first->getId());
		$this->assertNull($resource->getConversation($first->getId()));
		$this->assertSame($second->getId(), $resource->getActiveConversation()?->getId());
	}

	public function testBulkDeleteByChannelKeepsOtherChannels(): void {
		$session = new SessionMemorySessionStub('test-session');
		$main = $this->resource($session, 'preset-main');
		$main->init([], $this->context('chatbot-main'));
		$main->createConversation('conversation-main');

		$secondary = $this->resource($session, 'preset-main');
		$secondary->init([], $this->context('chatbot-secondary'));
		$secondary->createConversation('conversation-secondary');

		$main->deleteConversationsByChannel('chatbot-main');

		$mainCheck = $this->resource($session, 'preset-main');
		$mainCheck->init([], $this->context('chatbot-main'));
		$secondaryCheck = $this->resource($session, 'preset-main');
		$secondaryCheck->init([], $this->context('chatbot-secondary'));

		$this->assertSame([], $mainCheck->listConversations());
		$this->assertCount(1, $secondaryCheck->listConversations());
	}

	public function testBulkDeleteByOwnerRemovesAllOwnedChannels(): void {
		$session = new SessionMemorySessionStub('test-session');
		$main = $this->resource($session, 'preset-main');
		$main->init([], $this->context('chatbot-main'));
		$main->createConversation('conversation-main');

		$secondary = $this->resource($session, 'preset-main');
		$secondary->init([], $this->context('chatbot-secondary'));
		$secondary->createConversation('conversation-secondary');

		$main->deleteConversationsByOwner('session', AgentConversationScope::ownerIdForSession('test-session'));

		$mainCheck = $this->resource($session, 'preset-main');
		$mainCheck->init([], $this->context('chatbot-main'));
		$secondaryCheck = $this->resource($session, 'preset-main');
		$secondaryCheck->init([], $this->context('chatbot-secondary'));

		$this->assertSame([], $mainCheck->listConversations());
		$this->assertSame([], $secondaryCheck->listConversations());
	}

	public function testDeletionOfAnotherSessionIsRejectedExplicitly(): void {
		$session = new SessionMemorySessionStub('current-session');
		$memory = $this->resource($session, 'preset-main');
		$memory->init([], $this->context('chatbot-main'));
		$this->expectException(\RuntimeException::class);
		$memory->deleteConversationsByOwner('session', AgentConversationScope::ownerIdForSession('other-session'));
	}

	public function testInvalidRenameDoesNotPersistInvalidConversationState(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main'));
		$resource->createConversation('conversation-one', 'Valid title');

		try {
			$resource->renameConversation('conversation-one', 'Invalid title', 'invalid-source');
			$this->fail('Expected invalid title source error.');
		}
		catch (\InvalidArgumentException) {
			$conversation = $resource->getConversation('conversation-one');
			$this->assertSame('Valid title', $conversation?->getTitle());
			$this->assertSame(AgentConversation::TITLE_SOURCE_TEMPORARY, $conversation?->getTitleSource());
		}
	}

	public function testHistoryIsNotTrimmedByDefault(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main', ['max' => 2]);
		$resource->init([], $this->context('chatbot-main', 'conversation-one'));
		$resource->appendNodeHistory('assistant', ['id' => '1']);
		$resource->appendNodeHistory('assistant', ['id' => '2']);
		$resource->appendNodeHistory('assistant', ['id' => '3']);

		$this->assertSame(['1', '2', '3'], array_column($resource->loadNodeHistory('assistant'), 'id'));
	}

	public function testHistoryCanBeTrimmedExplicitlyAndReset(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main', ['max' => 2, 'trim' => true]);
		$resource->init([], $this->context('chatbot-main', 'conversation-one'));
		$resource->appendNodeHistory('assistant', ['id' => '1']);
		$resource->appendNodeHistory('assistant', ['id' => '2']);
		$resource->appendNodeHistory('assistant', ['id' => '3']);

		$this->assertSame(['2', '3'], array_column($resource->loadNodeHistory('assistant'), 'id'));
		$resource->resetNodeHistory('assistant');
		$this->assertSame([], $resource->loadNodeHistory('assistant'));
	}

	public function testMissingMessageIdIsGeneratedAndMessageShapeMatchesDatabaseMemory(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main', 'conversation-one'));
		$resource->appendNodeHistory('assistant', ['timestamp' => '2026-09-15T13:00:00+02:00']);

		$history = $resource->loadNodeHistory('assistant');
		$this->assertCount(1, $history);
		$this->assertMatchesRegularExpression('/^message-[a-f0-9]{40}$/', (string)$history[0]['id']);
		$this->assertSame('', $history[0]['role']);
		$this->assertSame('', $history[0]['content']);
		$this->assertSame('2026-09-15T13:00:00+02:00', $history[0]['timestamp']);
	}

	public function testDuplicateMessageIdsAreRejectedWithoutChangingHistory(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main', 'conversation-one'));
		$resource->appendNodeHistory('assistant', ['id' => 'u1', 'role' => 'user', 'content' => 'First']);

		try {
			$resource->appendNodeHistory('assistant', ['id' => 'u1', 'role' => 'user', 'content' => 'Duplicate']);
			$this->fail('Expected duplicate message id error.');
		}
		catch (\RuntimeException) {
			$this->assertSame([[
				'id' => 'u1',
				'role' => 'user',
				'content' => 'First'
			]], $resource->loadNodeHistory('assistant'));
		}
	}

	public function testMetadataAndResetDoNotChangeConversationUpdatedAt(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main', 'conversation-one'));
		$resource->appendNodeHistory('assistant', ['id' => 'u1', 'role' => 'user', 'content' => 'Question']);
		$updatedAt = $resource->getConversation('conversation-one')?->getUpdatedAt();

		usleep(1000);
		$this->assertTrue($resource->setFeedback('assistant', 'u1', 'good'));
		$this->assertSame($updatedAt, $resource->getConversation('conversation-one')?->getUpdatedAt());

		usleep(1000);
		$resource->resetNodeHistory('assistant');
		$this->assertSame($updatedAt, $resource->getConversation('conversation-one')?->getUpdatedAt());
	}

	public function testConversationCountIsNotArtificiallyLimited(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main'));

		for ($index = 0; $index < 55; $index++) {
			$resource->createConversation('conversation-' . $index);
		}

		$this->assertCount(55, $resource->listConversations());
	}

	public function testCorruptSessionStoreFailsExplicitly(): void {
		$session = new SessionMemorySessionStub('test-session');
		$resource = $this->resource($session, 'preset-main');
		$resource->init([], $this->context('chatbot-main'));
		$resource->createConversation('conversation-one');
		$session->set('base3_missionbay_conversation_memory', 'invalid-store');

		$this->expectException(\RuntimeException::class);
		$resource->listConversations();
	}

	public function testSessionDestroyRemovesConversationStore(): void {
		$session = new SessionMemorySessionStub('test-session');
		$first = $this->resource($session, 'preset-main');
		$first->init([], $this->context('chatbot-main'));
		$first->createConversation('conversation-one');
		$this->assertCount(1, $first->listConversations());

		$session->destroy();
		$second = $this->resource($session, 'preset-main');
		$second->init([], $this->context('chatbot-main'));
		$this->assertSame([], $second->listConversations());
	}

	public function testSchemaUsesDatabaseCompatibleHistoryRetentionOptions(): void {
		$resource = $this->resource(new SessionMemorySessionStub('test-session'), 'preset-main');
		$properties = $resource->getSchema()['properties'] ?? [];

		$this->assertArrayHasKey('max', $properties);
		$this->assertArrayHasKey('trim', $properties);
		$this->assertFalse($properties['trim']['default'] ?? true);
		$this->assertArrayNotHasKey('max_conversations', $properties);
	}

	public function testConversationScopeRequiresStableChannelId(): void {
		$resource = $this->resource(new SessionMemorySessionStub('test-session'), 'preset-main');

		$this->expectException(\RuntimeException::class);
		$resource->init([], new AgentContext());
		$resource->listConversations();
	}

	public function testConversationScopeRequiresStableSessionIdentity(): void {
		$resource = $this->resource(new SessionMemorySessionStub(''), 'preset-main');

		$this->expectException(\RuntimeException::class);
		$resource->init([], $this->context('chatbot-main'));
		$resource->listConversations();
	}

	/**
	 * @param array<string,mixed> $config
	 */
	private function resource(SessionMemorySessionStub $session, string $id, array $config = []): SessionMemoryAgentResource {
		$resource = new SessionMemoryAgentResource($session, new SessionMemoryConfigResolverStub(), $id);
		$resource->setConfig(array_merge(['namespace' => 'chatbot', 'max' => 4], $config));
		return $resource;
	}

	private function context(string $channelId, string $conversationId = ''): AgentContext {
		$context = new AgentContext();
		$context->setVar('conversation_channel_id', $channelId);
		if ($conversationId !== '') {
			$context->setVar('conversation_id', $conversationId);
		}
		return $context;
	}
}

require_once __DIR__ . '/SessionMemorySessionStub.php';
require_once __DIR__ . '/SessionMemoryConfigResolverStub.php';

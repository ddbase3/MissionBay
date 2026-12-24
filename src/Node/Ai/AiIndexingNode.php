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

namespace Base3\MissionBay\Node\Ai;

use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\AssistantFoundation\Api\IRetrievalCollectionDefinition;
use Base3\AssistantFoundation\Api\IRetrievalIndex;
use Base3\AssistantFoundation\Dto\RetrievalIndexItem;
use Base3\MissionBay\Retrieval\PhoneticTextMaterializer;
use Base3\MissionBay\Api\IAgentContentExtractor;
use Base3\MissionBay\Api\IAgentContentParser;
use Base3\MissionBay\Api\IAgentChunker;
use Base3\AssistantFoundation\Api\IAiEmbeddingModel;
use Base3\MissionBay\Agent\AgentNodeDock;
use Base3\MissionBay\Agent\AgentNodePort;
use Base3\MissionBay\Dto\AgentContentItem;
use Base3\MissionBay\Dto\AgentParsedContent;
use Base3\MissionBay\Node\AbstractAgentNode;

final class AiIndexingNode extends AbstractAgentNode {

	protected ?ILogger $logger = null;

	private bool $debugEnabled = false;
	private int $debugMaxTextPreview = 180;
	private int $debugMaxMetaKeys = 60;

	public function __construct(
		private readonly PhoneticTextMaterializer $phoneticTextMaterializer,
		private readonly IRetrievalCollectionDefinition $collectionDefinition,
		?string $id = null
	) {
		parent::__construct($id);
	}

	public static function getName(): string {
		return 'aiindexingnode';
	}

	public function getDescription(): string {
		return 'Extraction → parsing → chunking → search representation materialization → embedding → retrieval index.';
	}

	public function getInputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'mode',
				description: 'Upsert policy for action=upsert: skip | append | replace. Delete is driven by item.action=delete.',
				type: 'string',
				default: 'skip',
				required: false
			),
			new AgentNodePort(
				name: 'on_empty_chunks',
				description: 'Policy when chunking yields 0 chunks: skip | fail.',
				type: 'string',
				default: 'skip',
				required: false
			),
			new AgentNodePort(
				name: 'debug',
				description: 'Enable verbose CLI output (echo inside log()).',
				type: 'bool',
				default: false,
				required: false
			),
			new AgentNodePort(
				name: 'debug_preview_len',
				description: 'Max characters for text previews in debug output.',
				type: 'int',
				default: 180,
				required: false
			)
		];
	}

	public function getOutputDefinitions(): array {
		return [
			new AgentNodePort(
				name: 'stats',
				description: 'Execution statistics.',
				type: 'array',
				default: [],
				required: false
			),
			new AgentNodePort(
				name: 'error',
				description: 'Error message.',
				type: 'string',
				default: null,
				required: false
			)
		];
	}

	public function getDockDefinitions(): array {
		return [
			new AgentNodeDock(
				name: 'extractor',
				description: 'Extractors producing AgentContentItem (queue owner implements ack/fail).',
				interface: IAgentContentExtractor::class,
				maxConnections: 99,
				required: true
			),
			new AgentNodeDock(
				name: 'parser',
				description: 'Parsers producing AgentParsedContent.',
				interface: IAgentContentParser::class,
				maxConnections: 99,
				required: true
			),
			new AgentNodeDock(
				name: 'chunker',
				description: 'Chunkers producing semantic chunks.',
				interface: IAgentChunker::class,
				maxConnections: 99,
				required: true
			),
			new AgentNodeDock(
				name: 'embedder',
				description: 'Embedding model.',
				interface: IAiEmbeddingModel::class,
				maxConnections: 1,
				required: true
			),
			new AgentNodeDock(
				name: 'vectordb',
				description: 'Retrieval-index back-end.',
				interface: IRetrievalIndex::class,
				maxConnections: 1,
				required: true
			),
			new AgentNodeDock(
				name: 'logger',
				description: 'Optional logger.',
				interface: ILogger::class,
				maxConnections: 1,
				required: false
			)
		];
	}

	public function execute(array $inputs, array $resources, IAgentContext $context): array {
		$this->logger = $resources['logger'][0] ?? null;

		$this->debugEnabled = (bool)($inputs['debug'] ?? false);
		$this->debugMaxTextPreview = max(20, (int)($inputs['debug_preview_len'] ?? $this->debugMaxTextPreview));

		$extractors = $resources['extractor'] ?? [];
		$parsers = $resources['parser'] ?? [];
		$chunkers = $resources['chunker'] ?? [];

		usort($parsers, fn($a, $b) => $a->getPriority() <=> $b->getPriority());
		usort($chunkers, fn($a, $b) => $a->getPriority() <=> $b->getPriority());

		$embedder = $resources['embedder'][0] ?? null;
		$store = $resources['vectordb'][0] ?? null;

		if (!$embedder || !$store) {
			$this->log('ERROR Missing embedder or vector store.');
			return ['error' => 'Missing embedder or vector store.'];
		}

		$mode = strtolower((string)($inputs['mode'] ?? 'skip'));
		if (!in_array($mode, ['skip', 'append', 'replace'], true)) {
			$this->log('ERROR Unsupported mode: ' . $mode);
			return ['error' => "Unsupported mode: $mode"];
		}

		$onEmptyChunks = strtolower((string)($inputs['on_empty_chunks'] ?? 'skip'));
		if (!in_array($onEmptyChunks, ['skip', 'fail'], true)) {
			$this->log('ERROR Unsupported on_empty_chunks: ' . $onEmptyChunks);
			return ['error' => "Unsupported on_empty_chunks: $onEmptyChunks"];
		}

		$stats = [
			'mode' => $mode,
			'on_empty_chunks' => $onEmptyChunks,
			'num_extractors' => count($extractors),

			'num_items' => 0,
			'num_items_done' => 0,
			'num_items_failed' => 0,

			'num_skipped' => 0,
			'num_deleted' => 0,

			'num_parsed' => 0,
			'num_chunks' => 0,

			'num_vectors' => 0,

			'num_store_upserts' => 0,
			'num_store_errors' => 0,

			'num_embed_errors' => 0,
			'num_parser_errors' => 0,
			'num_chunker_errors' => 0,
			'num_extractor_errors' => 0,

			'num_ack_errors' => 0,
			'num_fail_errors' => 0
		];

		$this->log('Start mode=' . $mode . ' on_empty_chunks=' . $onEmptyChunks . ' extractors=' . count($extractors) . ' parsers=' . count($parsers) . ' chunkers=' . count($chunkers));

		$itemsWithOwner = $this->stepExtractWithOwners($extractors, $context, $stats);
		$stats['num_items'] = count($itemsWithOwner);

		$this->log('Extract items=' . $stats['num_items']);

		$idx = 0;
		foreach ($itemsWithOwner as $bundle) {
			$idx++;
			$item = $bundle['item'];
			$owner = $bundle['owner'];

			$this->log('Item #' . $idx . ' id=' . (string)$item->id . ' action=' . (string)$item->action . ' col=' . (string)$item->collectionKey . ' hash=' . (string)$item->hash);

			try {
				$resultMeta = $this->processItem($item, $mode, $onEmptyChunks, $parsers, $chunkers, $embedder, $store, $stats);

				$this->assertItemSuccessOrThrow($item, $resultMeta);

				$this->safeAck($owner, $item, $resultMeta, $stats);
				$stats['num_items_done']++;

				$this->log('Item #' . $idx . ' ok action=' . (string)($resultMeta['action'] ?? '') . ' stored=' . (string)($resultMeta['stored'] ?? '') . ' deleted=' . (string)($resultMeta['deleted'] ?? '') . ' status=' . (string)($resultMeta['status'] ?? ''));
			} catch (\Throwable $e) {
				$stats['num_items_failed']++;
				$this->log('Item #' . $idx . ' FAIL ' . $e->getMessage());
				$this->safeFail($owner, $item, $e->getMessage(), true, $stats);
			}
		}

		$this->log('Done ' . $this->safeJson($stats));

		return ['stats' => $stats];
	}

	/**
	 * Hard rule:
	 * - Only ACK if the item was actually processed successfully.
	 * - For upsert, success means stored > 0.
	 * - For delete, success means the delete call did not throw.
	 * - For skip, success means it was intentionally skipped.
	 *
	 * @param array<string,mixed> $resultMeta
	 */
	private function assertItemSuccessOrThrow(AgentContentItem $item, array $resultMeta): void {
		$action = (string)($resultMeta['action'] ?? '');
		if ($action === 'delete' || $action === 'skip') {
			return;
		}

		$stored = (int)($resultMeta['stored'] ?? 0);
		if ($stored > 0) {
			return;
		}

		$status = (string)($resultMeta['status'] ?? '');
		$id = (string)($item->id ?? '(no-id)');
		$col = (string)($item->collectionKey ?? '');
		$hash = (string)($item->hash ?? '');

		$msg = 'Upsert failed (stored=0)';
		if ($status !== '') {
			$msg .= ' status=' . $status;
		}
		$msg .= ' id=' . $id . ' col=' . $col . ' hash=' . $hash;

		throw new \RuntimeException($msg);
	}

	/**
	 * @return array<int,array{owner:IAgentContentExtractor,item:AgentContentItem}>
	 */
	protected function stepExtractWithOwners(array $extractors, IAgentContext $ctx, array &$stats): array {
		$out = [];
		$extIdx = 0;

		foreach ($extractors as $ext) {
			$extIdx++;

			try {
				$list = $ext->extract($ctx);
				$count = is_array($list) ? count($list) : 0;

				$this->log('Extractor #' . $extIdx . ' ' . get_class($ext) . ' items=' . $count);

				foreach ($list as $it) {
					if ($it instanceof AgentContentItem) {
						$out[] = ['owner' => $ext, 'item' => $it];
					}
				}
			} catch (\Throwable $e) {
				$stats['num_extractor_errors']++;
				$this->log('Extractor #' . $extIdx . ' ERROR ' . $e->getMessage());
			}
		}

		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function processItem(
		AgentContentItem $item,
		string $mode,
		string $onEmptyChunks,
		array $parsers,
		array $chunkers,
		IAiEmbeddingModel $embedder,
		IRetrievalIndex $store,
		array &$stats
	): array {
		$action = strtolower(trim((string)$item->action));
		$collectionKey = trim((string)$item->collectionKey);

		if ($action === '') {
			$action = 'upsert';
		}
		if ($collectionKey === '') {
			$id = $item->id ?? '(no-id)';
			throw new \RuntimeException("Missing required item.collectionKey for item $id");
		}

		if ($action === 'delete') {
			return $this->processDeleteItem($item, $collectionKey, $store, $stats);
		}

		return $this->processUpsertItem($item, $collectionKey, $mode, $onEmptyChunks, $parsers, $chunkers, $embedder, $store, $stats);
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function processDeleteItem(
		AgentContentItem $item,
		string $collectionKey,
		IRetrievalIndex $store,
		array &$stats
	): array {
		[$identityField, $identityValue] = $this->requireLifecycleIdentity($item, $collectionKey);

		$deleted = $store->deleteByFilter($collectionKey, [
			$identityField => $identityValue
		]);

		$stats['num_deleted'] += (int)$deleted;

		$this->log(
			'Delete ok col=' . $collectionKey
			. ' identity_field=' . $identityField
			. ' identity=' . (string)$identityValue
			. ' deleted=' . (string)$deleted
		);

		return [
			'action' => 'delete',
			'collection_key' => $collectionKey,
			'deleted' => (int)$deleted
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function processUpsertItem(
		AgentContentItem $item,
		string $collectionKey,
		string $mode,
		string $onEmptyChunks,
		array $parsers,
		array $chunkers,
		IAiEmbeddingModel $embedder,
		IRetrievalIndex $store,
		array &$stats
	): array {
		$hash = trim((string)$item->hash);

		if ($mode === 'skip' && $hash !== '') {
			if ($store->existsByHash($collectionKey, $hash)) {
				$stats['num_skipped']++;
				$this->log('Skip duplicate col=' . $collectionKey . ' hash=' . $hash);

				return [
					'action' => 'skip',
					'collection_key' => $collectionKey,
					'hash' => $hash
				];
			}
		}

		if ($mode === 'replace') {
			[$identityField, $identityValue] = $this->requireLifecycleIdentity($item, $collectionKey);

			$deleted = $store->deleteByFilter($collectionKey, [
				$identityField => $identityValue
			]);

			$stats['num_deleted'] += (int)$deleted;
			$this->log(
				'Replace delete ok col=' . $collectionKey
				. ' identity_field=' . $identityField
				. ' identity=' . (string)$identityValue
				. ' deleted=' . (string)$deleted
			);
		}

		$parsed = $this->stepParse($parsers, $item, $stats);
		if (!$parsed) {
			return ['action' => 'upsert', 'collection_key' => $collectionKey, 'stored' => 0, 'status' => 'no-parse'];
		}

		$rawChunks = $this->stepChunk($chunkers, $parsed, $stats);
		if (!$rawChunks) {
			if ($onEmptyChunks === 'skip') {
				$stats['num_skipped']++;
				$this->log('Skip empty chunks col=' . $collectionKey . ' reason=no-chunks');

				return [
					'action' => 'skip',
					'collection_key' => $collectionKey,
					'status' => 'no-chunks'
				];
			}

			return ['action' => 'upsert', 'collection_key' => $collectionKey, 'stored' => 0, 'status' => 'no-chunks'];
		}

		$chunks = $this->buildIndexItems($item, $parsed, $rawChunks, $collectionKey, $hash);
		if (!$chunks) {
			return ['action' => 'upsert', 'collection_key' => $collectionKey, 'stored' => 0, 'status' => 'no-chunks'];
		}

		$this->stepEmbedAssign($embedder, $chunks, $stats);

		$stored = $this->stepStoreChunks($store, $chunks, $stats);

		return [
			'action' => 'upsert',
			'collection_key' => $collectionKey,
			'chunks' => count($chunks),
			'stored' => $stored,
			'status' => $stored > 0 ? 'ok' : 'store-failed'
		];
	}

	/**
	 * @return array{0:string,1:string|int|float|bool}
	 */
	protected function requireLifecycleIdentity(AgentContentItem $item, string $collectionKey): array {
		$contextSchema = $this->collectionDefinition->getContextSchema($collectionKey);
		$field = trim((string)($contextSchema['group_field'] ?? ''));
		if ($field === '') {
			throw new \RuntimeException("Collection '$collectionKey' does not define a lifecycle group field.");
		}

		$value = $item->metadata[$field] ?? null;
		if (!is_string($value) && !is_int($value) && !is_float($value) && !is_bool($value)) {
			$id = $item->id ?? '(no-id)';
			throw new \RuntimeException("Missing scalar item metadata '$field' for item $id");
		}

		if (is_string($value)) {
			$value = trim($value);
			if ($value === '') {
				$id = $item->id ?? '(no-id)';
				throw new \RuntimeException("Empty required item metadata '$field' for item $id");
			}
		}

		return [$field, $value];
	}

	protected function stepParse(array $parsers, AgentContentItem $item, array &$stats): ?AgentParsedContent {
		foreach ($parsers as $parser) {
			try {
				if (!$parser->supports($item)) {
					continue;
				}
			} catch (\Throwable $e) {
				$stats['num_parser_errors']++;
				$msg = 'Parse supports ERROR ' . get_class($parser) . ': ' . $e->getMessage();
				$this->log($msg);
				throw new \RuntimeException($msg, 0, $e);
			}

			try {
				$parsed = $parser->parse($item);
				$stats['num_parsed']++;
				$this->log('Parse ok parser=' . get_class($parser));
				return $parsed;
			} catch (\Throwable $e) {
				$stats['num_parser_errors']++;
				$msg = 'Parse ERROR ' . get_class($parser) . ': ' . $e->getMessage();
				$this->log($msg);
				throw new \RuntimeException($msg, 0, $e);
			}
		}

		$this->log('Parse none');
		return null;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	protected function stepChunk(array $chunkers, AgentParsedContent $parsed, array &$stats): array {
		foreach ($chunkers as $chunker) {
			try {
				if (!$chunker->supports($parsed)) {
					continue;
				}
			} catch (\Throwable $e) {
				$stats['num_chunker_errors']++;
				$msg = 'Chunk supports ERROR ' . get_class($chunker) . ': ' . $e->getMessage();
				$this->log($msg);
				throw new \RuntimeException($msg, 0, $e);
			}

			try {
				$chunks = $chunker->chunk($parsed);
				$chunks = is_array($chunks) ? $chunks : [];
				$stats['num_chunks'] += count($chunks);

				$this->log('Chunk ok chunker=' . get_class($chunker) . ' chunks=' . count($chunks));
				return $chunks;
			} catch (\Throwable $e) {
				$stats['num_chunker_errors']++;
				$msg = 'Chunk ERROR ' . get_class($chunker) . ': ' . $e->getMessage();
				$this->log($msg);
				throw new \RuntimeException($msg, 0, $e);
			}
		}

		$this->log('Chunk none');
		return [];
	}

	/**
	 * @param array<int,array<string,mixed>> $rawChunks
	 * @return RetrievalIndexItem[]
	 */
	protected function buildIndexItems(
		AgentContentItem $item,
		AgentParsedContent $parsed,
		array $rawChunks,
		string $collectionKey,
		string $hash
	): array {
		$baseMeta = is_array($item->metadata) ? $item->metadata : [];
		$parsedMeta = is_array($parsed->metadata ?? null) ? $parsed->metadata : [];
		if ($parsedMeta) {
			$baseMeta = array_merge($baseMeta, $parsedMeta);
		}

		$normalized = [];

		foreach ($rawChunks as $raw) {
			$text = trim((string)($raw['text'] ?? ''));
			if ($text === '') {
				continue;
			}

			$chunkMeta = $raw['meta'] ?? null;
			$normalized[] = [
				'text' => $text,
				'meta' => is_array($chunkMeta) ? $chunkMeta : []
			];
		}

		$numChunks = count($normalized);
		if ($numChunks === 0) {
			$this->log('Chunks built=0');
			return [];
		}

		$out = [];
		$chunkIndex = 0;

		foreach ($normalized as $n) {
			$meta = $baseMeta;

			if (!empty($n['meta'])) {
				$meta = array_merge($meta, $n['meta']);
			}

			$meta['num_chunks'] = $numChunks;
			$phonetic = $this->phoneticTextMaterializer->materialize($collectionKey, $n['text'], $meta);
			$phoneticPhrase = $this->phoneticTextMaterializer->materialize($collectionKey, $n['text']);

			$out[] = new RetrievalIndexItem(
				collectionKey: $collectionKey,
				chunkIndex: $chunkIndex,
				text: $n['text'],
				hash: $hash,
				metadata: $meta,
				denseVector: [],
				representations: [
					'phonetic' => $phonetic,
					'phonetic_phrase' => $phoneticPhrase
				]
			);

			$chunkIndex++;
		}

		$this->log('Chunks built=' . count($out));

		return $out;
	}

	/**
	 * @param RetrievalIndexItem[] $chunks
	 */
	protected function stepEmbedAssign(IAiEmbeddingModel $embedder, array &$chunks, array &$stats): void {
		$texts = [];
		$posToChunkIndex = [];

		foreach ($chunks as $i => $chunk) {
			$text = trim($chunk->text);
			if ($text === '') {
				continue;
			}
			$posToChunkIndex[] = $i;
			$texts[] = $text;
		}

		if (!$texts) {
			return;
		}

		try {
			$options = $embedder->getOptions();
			$model = trim((string)($options['model'] ?? ''));
			$serviceId = trim((string)($options['embedding_id'] ?? ''));
			$serviceDriver = trim((string)($options['service_driver'] ?? ''));
			$configuredDimensions = isset($options['dimensions']) && is_numeric($options['dimensions'])
				? (int)$options['dimensions']
				: null;

			$msg = 'Embed texts=' . count($texts)
				. ' embedder=' . get_class($embedder);
			if ($serviceId !== '') {
				$msg .= ' service=' . $serviceId;
			}
			if ($serviceDriver !== '') {
				$msg .= ' driver=' . $serviceDriver;
			}
			if ($model !== '') {
				$msg .= ' model=' . $model;
			}
			if ($configuredDimensions !== null) {
				$msg .= ' configured_dimensions=' . $configuredDimensions;
			}
			$this->log($msg);

			$embeddings = $embedder->embed($texts);
		}
		catch (\Throwable $e) {
			$stats['num_embed_errors']++;
			$msg = 'Embedding failed: ' . $e->getMessage();
			$this->log('Embed ERROR exception=' . get_class($e) . ' message=' . $e->getMessage());
			throw new \RuntimeException($msg, 0, $e);
		}

		if(!is_array($embeddings) || count($embeddings) !== count($texts)) {
			$stats['num_embed_errors']++;
			throw new \RuntimeException(
				'Embedding failed: expected ' . count($texts) . ' vectors, got ' . (is_array($embeddings) ? count($embeddings) : 0) . '.'
			);
		}

		$dimensions = [];
		foreach ($embeddings as $vector) {
			if (!is_array($vector) || $vector === []) {
				$stats['num_embed_errors']++;
				throw new \RuntimeException('Embedding failed: provider returned an empty or invalid vector.');
			}

			$dimensions[count($vector)] = true;
		}

		$dimensionList = array_keys($dimensions);
		sort($dimensionList);
		$this->log(
			'Embed vectors=' . count($embeddings)
			. ' dimensions=' . ($dimensionList ? implode(',', $dimensionList) : 'none')
		);

		foreach ($posToChunkIndex as $pos => $chunkIndex) {
			$chunks[$chunkIndex]->denseVector = $embeddings[$pos];
			$stats['num_vectors']++;
		}
	}

	/**
	 * @param RetrievalIndexItem[] $chunks
	 */
	protected function stepStoreChunks(IRetrievalIndex $store, array $chunks, array &$stats): int {
		$stored = 0;

		foreach ($chunks as $chunk) {
			if (trim($chunk->text) === '' || !$chunk->hasDenseVector()) {
				throw new \RuntimeException('Index item reached storage without text or dense vector.');
			}

			try {
				$store->upsert($chunk);
				$stats['num_store_upserts']++;
				$stored++;
			}
			catch (\Throwable $e) {
				$stats['num_store_errors']++;
				$this->log(
					'Store ERROR col=' . $chunk->collectionKey
					. ' chunk=' . $chunk->chunkIndex
					. ' dimensions=' . count($chunk->denseVector)
					. ' hash=' . $chunk->hash
					. ' exception=' . get_class($e)
					. ' message=' . $e->getMessage()
				);

				throw new \RuntimeException('Retrieval index upsert failed: ' . $e->getMessage(), 0, $e);
			}
		}

		$this->log('Store stored=' . $stored . ' attempted=' . count($chunks) . ' errors=0');
		return $stored;
	}

	protected function safeAck(IAgentContentExtractor $ext, AgentContentItem $item, array $resultMeta, array &$stats): void {
		try {
			$ext->ack($item, $resultMeta);
		} catch (\Throwable $e) {
			$stats['num_ack_errors']++;
			$this->log('ACK ERROR ' . $e->getMessage());
		}
	}

	protected function safeFail(IAgentContentExtractor $ext, AgentContentItem $item, string $msg, bool $retryHint, array &$stats): void {
		try {
			$ext->fail($item, $msg, $retryHint);
		} catch (\Throwable $e) {
			$stats['num_fail_errors']++;
			$this->log('FAIL ERROR ' . $e->getMessage());
		}
	}

	protected function log(string $msg): void {
		if ($this->logger) {
			$this->logger->log('AiIndexingNode', '[' . $this->getName() . '|' . $this->getId() . '] ' . $msg);
		}

		if ($this->debugEnabled) {
			echo '- ' . $msg . "\n";
		}
	}

	private function safeJson($value): string {
		try {
			$json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
			return is_string($json) ? $json : '(json-encode-failed)';
		} catch (\Throwable) {
			return '(json-encode-error)';
		}
	}
}

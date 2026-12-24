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

namespace Base3\MissionBay\ChatModel;

use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\AssistantFoundation\Api\IAiProvider;
use Base3\CoreFoundation\Api\IBase;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\MissionBay\Ai\AiProviderRequestEventDispatcher;

abstract class AbstractChatCompletionModel implements IAiChatModel, IBase {

	use NormalizedChatModelTrait;

	/**
	 * @var array<string,mixed>
	 */
	protected array $options = [];

	protected ?IAiProvider $provider = null;

	private bool $streamReasoningActive = false;
	private int $streamReasoningBytes = 0;

	public function __construct(
		protected readonly IClassMap $classMap,
		AiProviderRequestEventDispatcher $providerRequestEvents
	) {
		$this->initializeProviderRequestEvents($providerRequestEvents);
	}

	abstract public static function getName(): string;

	abstract protected function getProviderName(): string;

	protected function getDefaultEndpoint(): string {
		return '';
	}

	protected function getDefaultChatCompletionPath(): string {
		return '/v1/chat/completions';
	}

	protected function getChatCompletionPath(): string {
		$path = trim((string)($this->options['chat_completion_path'] ?? ($this->options['path'] ?? '')));

		if($path !== '') {
			return $path;
		}

		return $this->getDefaultChatCompletionPath();
	}

	protected function getDefaultModel(): string {
		return '';
	}

	protected function supportsTools(): bool {
		return true;
	}

	protected function supportsMultipleSystemMessages(): bool {
		return false;
	}

	/**
	 * Returns the provider request field used for the normalized max_tokens option.
	 */
	protected function getMaxTokensPayloadKey(): string {
		return 'max_tokens';
	}

	public function setOptions(array $options): void {
		$this->options = array_merge($this->options, $options);

		if($this->provider instanceof IAiProvider) {
			$this->configureProvider($this->provider);
		}
	}

	public function getOptions(): array {
		return $this->options;
	}

	public function chat(array $messages): string {
		return $this->complete($messages)->getContent();
	}

	public function raw(array $messages, array $tools = []): mixed {
		$payload = $this->buildPayload($messages, $tools, false);

		return $this->getProvider()->request(
			$this->getChatCompletionPath(),
			$payload,
			$this->buildRequestOptions(false)
		);
	}

	public function stream(array $messages, array $tools, callable $onData, ?callable $onMeta = null): void {
		$payload = $this->buildPayload($messages, $tools, true);
		$sseBuffer = '';
		$this->resetReasoningStream();

		$this->getProvider()->stream(
			$this->getChatCompletionPath(),
			$payload,
			function(string $chunk) use (&$sseBuffer, $onData, $onMeta) {
				$sseBuffer .= $chunk;
				$this->processSseBuffer($sseBuffer, $onData, $onMeta);
			},
			$this->buildRequestOptions(true)
		);

		$this->flushSseBuffer($sseBuffer, $onData, $onMeta);
		$this->finishReasoningStream($onMeta);
	}

	protected function getProvider(): IAiProvider {
		if($this->provider instanceof IAiProvider) {
			return $this->provider;
		}

		$provider = $this->classMap->getInstanceByInterfaceName(IAiProvider::class, $this->getProviderName());

		if(!$provider instanceof IAiProvider) {
			throw new \RuntimeException(
				'Unable to resolve provider "' . $this->getProviderName() . '" for interface ' . IAiProvider::class . '.'
			);
		}

		$this->configureProvider($provider);
		$this->provider = $provider;

		return $this->provider;
	}

	protected function configureProvider(IAiProvider $provider): void {
		$provider->setOptions([
			'endpoint' => $this->getEndpoint(),
			'apikey' => $this->getApiKey(),
			'auth_type' => (string)($this->options['auth_type'] ?? 'bearer'),
			'auth_header_name' => (string)($this->options['auth_header_name'] ?? ''),
			'timeout' => $this->getIntOption('timeout_seconds', 60),
			'connect_timeout' => $this->getIntOption('connect_timeout_seconds', 15),
		]);
	}

	/**
	 * @param array<int,array<string,mixed>> $messages
	 * @param array<int,array<string,mixed>> $tools
	 * @return array<string,mixed>
	 */
	protected function buildPayload(array $messages, array $tools, bool $stream): array {
		$model = $this->getModel();

		if($model === '') {
			throw new \RuntimeException('Missing model name for chat completion model.');
		}

		$payload = [
			'model' => $model,
			'messages' => $this->normalizeMessages($messages),
		];

		$temperature = $this->getNullableFloatOption('temperature');
		if($temperature !== null) {
			$payload['temperature'] = $temperature;
		}

		$maxTokens = $this->getNullableIntOption('max_tokens');
		if($maxTokens !== null) {
			$payload[$this->getMaxTokensPayloadKey()] = $maxTokens;
		}

		$topP = $this->getNullableFloatOption('top_p');
		if($topP !== null) {
			$payload['top_p'] = $topP;
		}

		if(array_key_exists('chat_template_kwargs', $this->options)) {
			$chatTemplateKwargs = $this->options['chat_template_kwargs'];

			if(!is_array($chatTemplateKwargs)) {
				throw new \RuntimeException('Chat template kwargs must be a JSON object.');
			}

			$payload['chat_template_kwargs'] = $chatTemplateKwargs;
		}

		if($stream) {
			$payload['stream'] = true;
		}

		if($this->supportsTools() && !empty($tools)) {
			$cleanTools = $this->sanitizeTools($tools);

			if(count($cleanTools) > 0) {
				$payload['tools'] = $cleanTools;
				$payload['tool_choice'] = $this->options['tool_choice'] ?? 'auto';
			}
		}

		return $payload;
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function buildRequestOptions(bool $stream): array {
		$options = [
			'timeout' => $this->getIntOption('timeout_seconds', 60),
			'connect_timeout' => $this->getIntOption('connect_timeout_seconds', 15),
		];

		if(isset($this->options['headers']) && is_array($this->options['headers'])) {
			$options['headers'] = $this->options['headers'];
		}

		return $options;
	}

	protected function getModel(): string {
		$model = trim((string)($this->options['model'] ?? ''));

		if($model !== '') {
			return $model;
		}

		return $this->getDefaultModel();
	}

	protected function getEndpoint(): string {
		$endpoint = trim((string)($this->options['endpoint'] ?? ''));

		if($endpoint !== '') {
			return $endpoint;
		}

		return $this->getDefaultEndpoint();
	}

	protected function getApiKey(): string {
		$apiKey = trim((string)($this->options['apikey'] ?? ''));
		$authType = strtolower(trim((string)($this->options['auth_type'] ?? 'bearer')));

		if($apiKey === '' && $authType !== 'none') {
			throw new \RuntimeException('Missing API key for chat completion model.');
		}

		return $apiKey;
	}

	protected function getNullableFloatOption(string $key): ?float {
		if(!array_key_exists($key, $this->options)) {
			return null;
		}

		$value = $this->options[$key];

		if($value === null || $value === '') {
			return null;
		}

		if(!is_numeric($value)) {
			return null;
		}

		return (float)$value;
	}

	protected function getNullableIntOption(string $key): ?int {
		if(!array_key_exists($key, $this->options)) {
			return null;
		}

		$value = $this->options[$key];

		if($value === null || $value === '') {
			return null;
		}

		if(!is_numeric($value)) {
			return null;
		}

		return (int)$value;
	}

	protected function getIntOption(string $key, int $default): int {
		$value = $this->options[$key] ?? null;

		if($value === null || $value === '' || !is_numeric($value)) {
			return $default;
		}

		$value = (int)$value;

		return $value > 0 ? $value : $default;
	}

	/**
	 * @param array<int,array<string,mixed>> $messages
	 * @return array<int,array<string,mixed>>
	 */
	protected function normalizeMessages(array $messages): array {
		$messages = $this->normalizeSystemMessages($messages);
		$out = [];
		$validToolCallIds = [];

		foreach($messages as $message) {
			if(!is_array($message) || !isset($message['role'])) {
				continue;
			}

			$role = (string)$message['role'];
			$content = $message['content'] ?? '';

			if($role === 'assistant' && !empty($message['tool_calls']) && is_array($message['tool_calls'])) {
				$toolCalls = $this->normalizeToolCalls($message['tool_calls']);

				foreach($toolCalls as $toolCall) {
					$validToolCallIds[(string)$toolCall['id']] = true;
				}

				if(count($toolCalls) > 0) {
					$out[] = [
						'role' => 'assistant',
						'content' => $this->normalizeMessageContent($content),
						'tool_calls' => $toolCalls,
					];

					continue;
				}
			}

			if($role === 'tool') {
				$toolCallId = (string)($message['tool_call_id'] ?? '');

				if($toolCallId === '' || empty($validToolCallIds[$toolCallId])) {
					continue;
				}

				$out[] = [
					'role' => 'tool',
					'tool_call_id' => $toolCallId,
					'content' => $this->normalizeMessageContent($content),
				];

				unset($validToolCallIds[$toolCallId]);

				continue;
			}

			$out[] = [
				'role' => $role,
				'content' => $this->normalizeMessageContent($content),
			];

			if(!empty($message['feedback']) && is_string($message['feedback'])) {
				$feedback = trim($message['feedback']);

				if($feedback !== '') {
					$out[] = [
						'role' => 'user',
						'content' => $feedback,
					];
				}
			}
		}

		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $messages
	 * @return array<int,array<string,mixed>>
	 */
	protected function normalizeSystemMessages(array $messages): array {
		if($this->supportsMultipleSystemMessages()) {
			return $messages;
		}

		$firstSystemIndex = null;
		$systemContents = [];

		foreach($messages as $index => $message) {
			if(!is_array($message) || (string)($message['role'] ?? '') !== 'system') {
				continue;
			}

			if($firstSystemIndex === null) {
				$firstSystemIndex = $index;
			}

			$content = $this->normalizeMessageContent($message['content'] ?? '');

			if(trim($content) !== '') {
				$systemContents[] = $content;
			}
		}

		if($firstSystemIndex === null) {
			return $messages;
		}

		$out = [];

		foreach($messages as $index => $message) {
			if(!is_array($message) || (string)($message['role'] ?? '') !== 'system') {
				$out[] = $message;
				continue;
			}

			if($index !== $firstSystemIndex) {
				continue;
			}

			$message['content'] = implode("\n\n", $systemContents);
			$out[] = $message;
		}

		return $out;
	}

	/**
	 * @param array<int,mixed> $toolCalls
	 * @return array<int,array<string,mixed>>
	 */
	protected function normalizeToolCalls(array $toolCalls): array {
		$out = [];

		foreach($toolCalls as $call) {
			if(!is_array($call)) {
				continue;
			}

			if(!isset($call['id'], $call['function']['name'])) {
				continue;
			}

			$out[] = [
				'id' => (string)$call['id'],
				'type' => 'function',
				'function' => [
					'name' => (string)$call['function']['name'],
					'arguments' => $this->normalizeToolArguments($call['function']['arguments'] ?? '{}'),
				],
			];
		}

		return $out;
	}

	protected function normalizeToolArguments(mixed $arguments): string {
		if(is_string($arguments)) {
			return $arguments;
		}

		$json = json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		if($json === false) {
			return '{}';
		}

		return $json;
	}

	protected function normalizeMessageContent(mixed $content): string {
		if($content === null) {
			return '';
		}

		if(is_string($content)) {
			return $content;
		}

		if(is_bool($content)) {
			return $content ? 'true' : 'false';
		}

		if(is_int($content) || is_float($content)) {
			return (string)$content;
		}

		$json = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		if($json === false || $json === 'null') {
			return '';
		}

		return $json;
	}

	/**
	 * @param array<int,mixed> $tools
	 * @return array<int,array<string,mixed>>
	 */
	protected function sanitizeTools(array $tools): array {
		$out = [];

		foreach($tools as $tool) {
			if(!is_array($tool)) {
				continue;
			}

			if(($tool['type'] ?? null) !== 'function') {
				continue;
			}

			$function = $tool['function'] ?? null;

			if(!is_array($function)) {
				continue;
			}

			$name = $function['name'] ?? null;

			if(!is_string($name) || $name === '') {
				continue;
			}

			$cleanFunction = [
				'name' => $name,
			];

			if(isset($function['description']) && is_string($function['description'])) {
				$cleanFunction['description'] = $function['description'];
			}

			$cleanFunction['parameters'] = $this->sanitizeParametersSchema($function['parameters'] ?? []);

			$out[] = [
				'type' => 'function',
				'function' => $cleanFunction,
			];
		}

		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function sanitizeParametersSchema(mixed $schema): array {
		$schema = is_array($schema) ? $schema : [];

		if(($schema['type'] ?? null) !== 'object') {
			$schema['type'] = 'object';
		}

		$properties = $schema['properties'] ?? null;
		if(!is_array($properties) || $properties === []) {
			$schema['properties'] = new \stdClass();
		}

		if(isset($schema['required']) && !is_array($schema['required'])) {
			unset($schema['required']);
		}

		return $schema;
	}

	protected function processSseBuffer(string &$buffer, callable $onData, ?callable $onMeta): void {
		while(true) {
			$eventBlock = $this->extractNextSseEventBlock($buffer);

			if($eventBlock === null) {
				return;
			}

			$this->handleSseEventBlock($eventBlock, $onData, $onMeta);
		}
	}

	protected function flushSseBuffer(string &$buffer, callable $onData, ?callable $onMeta): void {
		$remaining = trim($buffer);
		$buffer = '';

		if($remaining === '') {
			return;
		}

		$this->handleSseEventBlock($remaining, $onData, $onMeta);
	}

	protected function extractNextSseEventBlock(string &$buffer): ?string {
		$separatorPos = null;
		$separatorLen = 0;

		foreach(["\r\n\r\n", "\n\n", "\r\r"] as $separator) {
			$pos = strpos($buffer, $separator);

			if($pos === false) {
				continue;
			}

			if($separatorPos === null || $pos < $separatorPos) {
				$separatorPos = $pos;
				$separatorLen = strlen($separator);
			}
		}

		if($separatorPos === null) {
			return null;
		}

		$eventBlock = substr($buffer, 0, $separatorPos);
		$buffer = substr($buffer, $separatorPos + $separatorLen);

		return $eventBlock;
	}

	protected function handleSseEventBlock(string $eventBlock, callable $onData, ?callable $onMeta): void {
		$data = $this->extractSseDataPayload($eventBlock);

		if($data === null) {
			return;
		}

		if($data === '[DONE]') {
			$this->finishReasoningStream($onMeta);

			if($onMeta !== null) {
				$onMeta(['event' => 'done']);
			}

			return;
		}

		$json = json_decode($data, true);

		if(!is_array($json)) {
			return;
		}

		$choice = $json['choices'][0] ?? [];
		$reasoningDelta = $choice['delta']['reasoning'] ?? ($choice['delta']['reasoning_content'] ?? null);

		if(is_string($reasoningDelta) && $reasoningDelta !== '') {
			$this->observeReasoningDelta($reasoningDelta, $onMeta);
		}

		if($onMeta !== null && isset($choice['finish_reason']) && $choice['finish_reason'] !== null) {
			$this->finishReasoningStream($onMeta);
			$onMeta([
				'event' => 'meta',
				'finish_reason' => $choice['finish_reason'],
				'full' => $json,
			]);
		}

		if(!empty($choice['delta']['tool_calls']) && $onMeta !== null) {
			$this->finishReasoningStream($onMeta);
			$onMeta([
				'event' => 'toolcall',
				'tool_calls' => $choice['delta']['tool_calls'],
			]);
		}

		$delta = $choice['delta']['content'] ?? null;

		if($delta === null) {
			$delta = $choice['delta']['text'] ?? ($json['delta']['content'] ?? null);
		}

		if(is_string($delta) && $delta !== '') {
			$this->finishReasoningStream($onMeta);
			$onData($delta);
		}
	}

	private function resetReasoningStream(): void {
		$this->streamReasoningActive = false;
		$this->streamReasoningBytes = 0;
	}

	private function observeReasoningDelta(string $delta, ?callable $onMeta): void {
		$this->streamReasoningBytes += strlen($delta);

		if($this->streamReasoningActive) {
			return;
		}

		$this->streamReasoningActive = true;

		if($onMeta !== null) {
			$onMeta([
				'event' => 'reasoning_start',
				'visible' => false,
			]);
		}
	}

	private function finishReasoningStream(?callable $onMeta): void {
		if(!$this->streamReasoningActive) {
			return;
		}

		$bytes = $this->streamReasoningBytes;
		$this->resetReasoningStream();

		if($onMeta !== null) {
			$onMeta([
				'event' => 'reasoning_end',
				'visible' => false,
				'bytes' => $bytes,
			]);
		}
	}

	protected function extractSseDataPayload(string $eventBlock): ?string {
		$lines = preg_split("/\r\n|\n|\r/", $eventBlock);
		$dataLines = [];

		foreach($lines as $line) {
			if($line === '' || str_starts_with($line, ':')) {
				continue;
			}

			if(!str_starts_with($line, 'data:')) {
				continue;
			}

			$dataLines[] = ltrim(substr($line, 5), ' ');
		}

		if(count($dataLines) === 0) {
			return null;
		}

		return implode("\n", $dataLines);
	}
}

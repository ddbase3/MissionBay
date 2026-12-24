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

namespace Base3\MissionBay\Resource\Logger\Logger;

use Base3\CoreFoundation\Api\ISchemaProvider;
use Base3\CoreFoundation\Logger\Api\ILogger;
use Base3\CoreFoundation\Logger\LoggerBridgeTrait;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Resource\AbstractAgentResource;

/**
 * LoggerResource
 *
 * Wraps an existing ILogger as a dockable resource.
 * Resolves scope from config (if present) and forwards to the underlying logger.
 */
class LoggerResource extends AbstractAgentResource implements ILogger, ISchemaProvider {

	use LoggerBridgeTrait;

	protected ILogger $logger;
	protected IAgentConfigValueResolver $resolver;
	protected array|string|null $scopeConfig = null;

	public function __construct(ILogger $logger, IAgentConfigValueResolver $resolver, ?string $id = null) {
		parent::__construct($id);
		$this->logger = $logger;
		$this->resolver = $resolver;
	}

	// IBase
	public static function getName(): string {
		return 'loggerresource';
	}

	// IAgentResource
	public function setConfig(array $config): void {
		parent::setConfig($config);
		$this->scopeConfig = $config['scope'] ?? null;
	}

	public function getDescription(): string {
		return 'Provides structured logging functionality to nodes and other resources.';
	}

	// ISchemaProvider
	public function getSchema(): array {
		return [
			'$schema' => 'https://json-schema.org/draft-2020-12/schema',
			'type' => 'object',
			'properties' => [
				'scope' => [
					'type' => 'string',
					'description' => 'Optional logging scope. The stored config value may be a ConfigValue definition and is resolved at runtime.',
					'default' => 'base3ilias-chatbot'
				]
			],
			'required' => []
		];
	}

	// ILogger (core): resolve scope, then delegate
	public function logLevel(string $level, string|\Stringable $message, array $context = []): void {
		$resolvedScope = $this->resolver->resolveValue($this->scopeConfig);
		if (is_string($resolvedScope) && $resolvedScope !== '') {
			$context['scope'] = $resolvedScope;
		}
		if (!isset($context['timestamp'])) {
			$context['timestamp'] = time();
		}
		$this->logger->logLevel($level, $message, $context);
	}

	// Optional: proxy read methods to underlying logger
	public function getScopes(): array {
		return method_exists($this->logger, 'getScopes') ? $this->logger->getScopes() : [];
	}

	public function getNumOfScopes() {
		return method_exists($this->logger, 'getNumOfScopes') ? $this->logger->getNumOfScopes() : 0;
	}

	public function getLogs(string $scope, int $num = 50, bool $reverse = true): array {
		return method_exists($this->logger, 'getLogs') ? $this->logger->getLogs($scope, $num, $reverse) : [];
	}
}

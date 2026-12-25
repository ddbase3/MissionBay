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


namespace Base3\MissionBay\Resource\AgentTool\Workspace;

use Base3\AssistantFoundation\Api\IAgentContext;
use Base3\CoreFoundation\Api\ISchemaProvider;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Api\IWorkspaceService;
use Base3\MissionBay\Dto\WorkspaceBinding;
use Base3\MissionBay\Resource\AbstractAgentResource;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use InvalidArgumentException;
use RuntimeException;

/**
 * Single resource-side boundary for explicit host binding and current authorization/provider resolution.
 */
abstract class AbstractWorkspaceAgentTool extends AbstractAgentResource implements IAgentTool, ISchemaProvider {

	public function __construct(
		private readonly IAgentConfigValueResolver $resolver,
		private readonly ConfiguredServiceRuntimeResolver $runtimeResolver,
		private readonly IAuthorizationService $authorization,
		protected readonly ITranslation $translation,
		?string $id = null
	) {
		parent::__construct($id);
	}

	public function getDescription(): string {
		return $this->translation->translate('AgentResourceTypes', static::getName(), 'description');
	}

	public function getSchema(): array {
		$property = [
			'type' => 'string',
			'description' => $this->translation->translate('AgentResourceTypes', static::getName(), 'service')
		];
		$ids = $this->runtimeResolver->listServiceIds('service-workspace', 'workspace');
		if ($ids !== []) {
			$property['enum'] = $ids;
		}
		return ['type' => 'object', 'properties' => ['service' => $property], 'required' => ['service']];
	}

	/**
	 * @return array{0:IWorkspaceService,1:\Base3\MissionBay\Dto\WorkspaceReference}
	 */
	protected function access(IAgentContext $context, string $operation): array {
		$binding = $context->getVar(WorkspaceBinding::CONTEXT_KEY);
		if (!$binding instanceof WorkspaceBinding) {
			throw new RuntimeException('An authorized workspace binding is required.');
		}
		$binding->requireAllowed($operation, $this->authorization);
		$serviceId = $this->resolver->resolveValue($this->config['service'] ?? null);
		if (!is_string($serviceId) || $serviceId !== $binding->workspace->sandbox->serviceId) {
			throw new RuntimeException('Configured workspace service does not match the host binding.');
		}
		// Resolve afresh per tool call: disabled services and connections must fail immediately.
		$service = $this->runtimeResolver->resolve('service-workspace', $serviceId, 'workspace', 'workspace_service', IWorkspaceService::class);
		if (!$service instanceof IWorkspaceService) {
			throw new RuntimeException('Workspace service resolution failed.');
		}
		return [$service, $binding->workspace];
	}

	protected function definition(string $name, array $properties, array $required, bool $mutation = false, bool $destructive = false, bool $volatileResult = false): array {
		return [
			'type' => 'function',
			'label' => $this->translation->translate('WorkspaceTools', 'tools', $name),
			'category' => 'workspace',
			'readOnlyHint' => !$mutation,
			'volatileResult' => $volatileResult,
			'preserveExactResult' => true,
			'mutation' => $mutation,
			'requiresApproval' => false,
			'commitGuardRequired' => false,
			'sideEffectHint' => $mutation,
			'destructiveHint' => $destructive,
			'function' => [
				'name' => $name,
				'description' => $this->translation->translate('WorkspaceTools', 'tools', $name . '_description'),
				'parameters' => ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false]
			]
		];
	}

	protected function string(array $args, string $key, int $max = 4096, bool $allowEmpty = false): string {
		$value = $args[$key] ?? null;
		if (!is_string($value) || (!$allowEmpty && $value === '') || strlen($value) > $max || !preg_match('//u', $value)) {
			throw new InvalidArgumentException('Invalid workspace argument: ' . $key);
		}
		return $value;
	}

	protected function optionalString(array $args, string $key, int $max = 4096): ?string {
		return array_key_exists($key, $args) && $args[$key] !== null ? $this->string($args, $key, $max) : null;
	}

	protected function integer(array $args, string $key, int $default, int $min, int $max): int {
		$value = $args[$key] ?? $default;
		if (!is_int($value) || $value < $min || $value > $max) {
			throw new InvalidArgumentException('Invalid workspace argument: ' . $key);
		}
		return $value;
	}

	protected function assertArguments(array $args, array $allowed): void {
		if (array_diff(array_keys($args), $allowed) !== []) {
			throw new InvalidArgumentException('Unexpected workspace tool argument.');
		}
	}

	protected function textResult(string $bytes): array {
		return preg_match('//u', $bytes) === 1
			? ['encoding' => 'utf-8', 'data' => $bytes]
			: ['encoding' => 'base64', 'data' => base64_encode($bytes)];
	}
}

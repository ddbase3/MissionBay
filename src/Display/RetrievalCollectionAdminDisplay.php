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

namespace Base3\MissionBay\Display;

use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\AssistantFoundation\Api\IRetrievalCollectionDefinition;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Api\IVectorStoreService;
use Base3\MissionBay\Api\IRetrievalCollectionSchema;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use Base3\MissionBay\Api\IAgentConfigValueResolver;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Api\IRetrievalCollectionConfigRepository;

/**
 * Manages logical retrieval collection keys and their physical backend collections.
 */
final class RetrievalCollectionAdminDisplay implements IDisplay {

	public function __construct(
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IRetrievalCollectionConfigRepository $collectionRepository,
		private readonly IEmbeddingOrchestratorConfigRepository $orchestratorConfigRepository,
		private readonly ConfiguredServiceRuntimeResolver $runtimeResolver,
		private readonly IClassMap $classMap,
		private readonly IAssetResolver $assetResolver,
		private readonly IAgentComponentPresetRepository $presetRepository,
		private readonly IAgentConfigValueResolver $configResolver,
		private readonly IRetrievalCollectionDefinition $collectionDefinition,
		private readonly IAuthorizationService $settingsAuthorization,
		private readonly ITranslation $translation
	) {}

	public static function getName(): string {
		return 'retrievalcollectionadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getHelp(): string {
		return 'Manages logical retrieval collection keys, backend collection names and backend lifecycle.';
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\MissionBay\SettingsTab\RetrievalcollectionadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		if(strtolower($out) === 'json') {
			return $this->handleJson($final);
		}

		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/RetrievalCollectionAdminDisplay.php');
		$this->view->assign('service', $this->linkTargetService->getLink([
			'name' => self::getName(),
			'out' => 'json'
		]));

		$this->view->assign('resolve', fn($src) => $this->assetResolver->resolve((string)$src));
		return $this->view->loadTemplate();
	}

	private function handleJson(bool $final): string {
		try {
			$payload = $this->request->getJsonBody();
			$payload = is_array($payload) ? $payload : [];
			$action = strtolower(trim((string)($payload['action'] ?? 'bootstrap')));

			$response = match($action) {
				'save' => $this->save($payload),
				'remove' => $this->remove($payload),
				'info' => $this->info($payload),
				'create' => $this->createBackend($payload),
				'delete' => $this->deleteBackend($payload),
				default => $this->bootstrap()
			};
		}
		catch(\Throwable $e) {
			$response = [
				'ok' => false,
				'error' => $e->getMessage()
			];
		}

		if($final && !headers_sent()) {
			header('Content-Type: application/json; charset=utf-8');
		}

		return (string)json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function bootstrap(): array {
		return [
			'ok' => true,
			'collections' => $this->collectionRows(),
			'embedding_services' => $this->runtimeResolver->listServiceOptions('service-embedding', 'embedding'),
			'vector_store_services' => $this->runtimeResolver->listServiceOptions('service-vectorstore', 'vectorstore'),
			'definitions' => $this->definitionOptions()
		];
	}

	/**
	 * @param array<string,mixed> $payload @return array<string,mixed>
	 */
	private function save(array $payload): array {
		$oldKey = trim((string)($payload['old_key'] ?? ''));
		$collectionKey = trim((string)($payload['collection_key'] ?? ''));
		$backendCollection = trim((string)($payload['backend_collection'] ?? ''));

		if(!preg_match('/^[a-z0-9._-]+$/D', $collectionKey)) {
			throw new \InvalidArgumentException('Invalid collection key.');
		}
		if($oldKey !== $collectionKey && $this->collectionRepository->hasCollection($collectionKey)) {
			throw new \InvalidArgumentException('Collection key already exists: ' . $collectionKey);
		}
		$embedding = trim((string)($payload['embedding_service'] ?? ''));
		$store = trim((string)($payload['vector_store_service'] ?? ''));
		$definition = trim((string)($payload['definition'] ?? ''));
		if($oldKey !== '' && $oldKey !== $collectionKey) {
			// Logical keys identify stored points and references. Do not silently rename them.
			throw new \InvalidArgumentException('Collection key is immutable.');
		}
		if($oldKey !== '') {
			$before = $this->collectionRepository->getCollections()[$oldKey] ?? null;
			if($before === null) {
				throw new \InvalidArgumentException('Unknown retrieval collection: ' . $oldKey);
			}
			$after = ['backend_collection' => $backendCollection, 'embedding_service' => $embedding, 'vector_store_service' => $store, 'definition' => $definition];
			foreach($before as $field => $value) {
				if($value !== '' && $value !== $after[$field]) {
					$this->assertUnused($oldKey, 'change');
					break;
				}
			}
		}
		$this->collectionRepository->saveCollection($collectionKey, $backendCollection, $embedding, $store, $definition);

		return ['ok' => true];
	}

	/**
	 * @param array<string,mixed> $payload @return array<string,mixed>
	 */
	private function remove(array $payload): array {
		$collectionKey = $this->requireCollectionKey($payload);
		$this->assertUnused($collectionKey, 'remove');
		$this->collectionRepository->removeCollection($collectionKey);

		return ['ok' => true];
	}

	/**
	 * @param array<string,mixed> $payload @return array<string,mixed>
	 */
	private function info(array $payload): array {
		$collectionKey = $this->requireCollectionKey($payload);
		$store = $this->loadVectorStore($collectionKey);

		$info = $store->getInfo($collectionKey);

		return [
			'ok' => true,
			'exists' => $info['exists'],
			'collection_key' => $collectionKey,
			'backend_collection' => $this->collectionDefinition->getBackendCollectionName($collectionKey),
			'info' => $info
		];
	}

	/**
	 * @param array<string,mixed> $payload @return array<string,mixed>
	 */
	private function createBackend(array $payload): array {
		$collectionKey = $this->requireCollectionKey($payload);
		$store = $this->loadVectorStore($collectionKey);
		$store->createCollection($collectionKey);
		$info = $store->getInfo($collectionKey);

		return [
			'ok' => true,
			'exists' => $info['exists'],
			'collection_key' => $collectionKey,
			'backend_collection' => $this->collectionDefinition->getBackendCollectionName($collectionKey),
			'info' => $info
		];
	}

	/**
	 * @param array<string,mixed> $payload @return array<string,mixed>
	 */
	private function deleteBackend(array $payload): array {
		$collectionKey = $this->requireCollectionKey($payload);
		if(($payload['confirm'] ?? false) !== true) {
			throw new \InvalidArgumentException('Explicit confirmation required.');
		}
		$store = $this->loadVectorStore($collectionKey);
		$store->deleteCollection($collectionKey);

		return [
			'ok' => true,
			'exists' => false,
			'collection_key' => $collectionKey,
			'backend_collection' => $this->collectionDefinition->getBackendCollectionName($collectionKey)
		];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function collectionRows(): array {
		$rows = [];
		foreach($this->collectionRepository->getCollections() as $collectionKey => $settings) {
			$dimensions = null;
			$state = 'incomplete';
			$backendState = 'not_checked';
			$info = [];
			$pointsCount = null;
			try {
				$dimensions = $this->collectionRepository->getDimensions($collectionKey);
				$this->runtimeResolver->loadServiceConfig('service-vectorstore', $settings['vector_store_service'], 'vectorstore');
				if($this->classMap->getClassByInterfaceName(IRetrievalCollectionSchema::class, $settings['definition']) !== null) {
					$info = [
						'index_schema' => $this->collectionDefinition->getIndexSchema($collectionKey),
						'expected_payload_schema' => $this->collectionDefinition->getPayloadSchema($collectionKey)
					];
					$state = 'configured';
				}
			}
			catch(\InvalidArgumentException|\RuntimeException $e) {
				// Incomplete stored configuration remains editable. Never choose another provider.
			}
			if($state === 'configured') {
				try {
					$info = $this->loadVectorStore($collectionKey)->getInfo($collectionKey);
					$backendState = match($info['exists'] ?? null) {
						true => 'exists',
						false => 'missing',
						default => 'unavailable'
					};
					$count = $info['points_count'] ?? null;
					if($backendState === 'exists' && is_int($count) && $count >= 0) $pointsCount = $count;
				}
				catch(\Throwable $e) {
					// A backend failure does not change the local definition or establish absence.
					$backendState = 'unavailable';
				}
			}
			$rows[] = [
				'key' => $collectionKey,
				'dimensions' => $dimensions,
				'configuration_state' => $state,
				'backend_state' => $backendState,
				'points_count' => $pointsCount,
				'backend_info' => $info
			] + $settings;
		}
		return $rows;
	}

	/**
	 * @return array<int,array{id:string,name:string}>
	 */
	private function definitionOptions(): array {
		$options = [];
		foreach($this->classMap->getInstancesByInterface(IRetrievalCollectionSchema::class) as $definition) {
			if($definition instanceof IRetrievalCollectionSchema) {
				$id = $definition::getName();
				$options[] = [
					'id' => $id,
					'name' => $this->translation->translate('RetrievalCollectionDefinitions', $id, 'label')
				];
			}
		}
		usort($options, static fn(array $a, array $b): int => strcmp($a['id'], $b['id']));
		return $options;
	}

	/**
	 * @param array<string,mixed> $payload
	 */
	private function requireCollectionKey(array $payload): string {
		$collectionKey = trim((string)($payload['collection_key'] ?? ''));
		if(!isset($this->collectionRepository->getCollections()[$collectionKey])) {
			throw new \InvalidArgumentException('Unknown collection key: ' . $collectionKey);
		}
		return $collectionKey;
	}

	private function assertUnused(string $collectionKey, string $operation): void {
		foreach($this->orchestratorConfigRepository->getConfigs() as $config) {
			if((string)($config['collection_key'] ?? '') === $collectionKey) {
				throw new \RuntimeException('Cannot ' . $operation . ' the collection mapping while it is selected by the embedding orchestrator. Select another collection first.');
			}
		}
		foreach($this->presetRepository->getPresets() as $id => $preset) {
			if(($preset['type'] ?? '') !== 'retrievalagenttool') {
				continue;
			}
			if($this->configResolver->resolveValue($preset['config']['collectionkey'] ?? 'default') === $collectionKey) {
				throw new \RuntimeException('Collection is referenced by retrieval preset: ' . $id);
			}
		}
	}

	private function loadVectorStore(string $collectionKey): IVectorStoreService {
		$serviceId = $this->collectionRepository->getCollection($collectionKey)['vector_store_service'];
		$store = $this->runtimeResolver->resolve('service-vectorstore', $serviceId, 'vectorstore', 'vectorstore', IVectorStoreService::class);
		if(!$store instanceof IVectorStoreService) {
			throw new \RuntimeException('Configured vector store does not expose IVectorStoreService: ' . $serviceId);
		}
		return $store;
	}
}

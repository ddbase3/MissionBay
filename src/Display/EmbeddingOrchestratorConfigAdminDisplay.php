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

use Base3\AssistantFoundation\Api\IAiEmbeddingModel;
use Base3\AssistantFoundation\Api\IRetrievalCollectionDefinition;
use Base3\AssistantFoundation\Api\IRetrievalIndex;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Session\Api\ISession;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Api\IAgentComponentPresetCatalog;
use Base3\MissionBay\Api\IEmbeddingFlowDefinitionFactory;
use Base3\MissionBay\Api\IEmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Service\EmbeddingFilterEvaluator;
use Base3\MissionBay\Service\EmbeddingOrchestratorStatusService;
use Base3\MissionBay\SettingsTab\EmbeddingorchestratorconfigadminSettingsTab;
use Base3\UiFoundation\Settings\SettingsAdministrationAccess;

/**
 * Configures and monitors the existing generic embedding orchestrators.
 */
final class EmbeddingOrchestratorConfigAdminDisplay implements IDisplay {

	private const CSRF_KEY = 'missionbay.embedding.orchestrator.csrf';

	public function __construct(
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IEmbeddingOrchestratorConfigRepository $configRepository,
		private readonly IAgentComponentPresetCatalog $presetCatalog,
		private readonly IRetrievalCollectionDefinition $collectionDefinition,
		private readonly IAuthorizationService $settingsAuthorization,
		private readonly EmbeddingFilterEvaluator $filterEvaluator,
		private readonly ITranslation $translation,
		private readonly ISession $session,
		private readonly IAssetResolver $assetResolver,
		private readonly IEmbeddingFlowDefinitionFactory $flowFactory,
		private readonly EmbeddingOrchestratorStatusService $statusService
	) {}

	public static function getName(): string {
		return 'embeddingorchestratorconfigadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getHelp(): string {
		return 'Configures and monitors the generic embedding orchestrators.';
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		// The merged view contains the previously protected queue and progress data.
		if (!SettingsAdministrationAccess::isAllowed($this->settingsAuthorization, EmbeddingorchestratorconfigadminSettingsTab::getName())) {
			http_response_code(403);
			return '';
		}
		if (strtolower($out) === 'json') return $this->handleJson($final);
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/EmbeddingOrchestratorConfigAdminDisplay.php');
		$this->view->assign('service', $this->linkTargetService->getLink(['name' => self::getName(), 'out' => 'json']));
		$this->view->assign('resolve', fn($src) => $this->assetResolver->resolve((string)$src));
		return $this->view->loadTemplate();
	}

	private function handleJson(bool $final): string {
		try {
			$payload = $this->request->getJsonBody();
			$payload = is_array($payload) ? $payload : [];
			$response = match ($payload['action'] ?? 'bootstrap') {
				'bootstrap' => $this->bootstrap(),
				'queue' => ['ok' => true, 'queue' => $this->statusService->getQueue($this->readId($payload))],
				'save' => $this->save($payload),
				default => throw new \InvalidArgumentException($this->text('embedding_filter_invalid_request'))
			};
		} catch (\Throwable $e) {
			// Do not expose database errors or provider credentials to the browser.
			error_log('MissionBay embedding administration: ' . $e->getMessage());
			$response = ['ok' => false, 'error' => $e instanceof \InvalidArgumentException ? $this->text('embedding_filter_invalid_request') : $this->text('the_request_failed_please_try_again')];
		}
		if ($final && !headers_sent()) header('Content-Type: application/json; charset=utf-8');
		return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function bootstrap(): array {
		$configs = $this->configRepository->getConfigs();
		$collections = [];
		foreach ($this->collectionDefinition->getCollectionKeys() as $key) {
			try {
				$source = $this->flowFactory->resolveSourceForCollection($key);
				$collections[] = [
					'key' => $key,
					'backend_collection' => $this->collectionDefinition->getBackendCollectionName($key),
					'source_system' => $source->getSourceSystem()
				];
			} catch (\InvalidArgumentException | \RuntimeException $e) {
				// A collection without an unambiguous installed source is not selectable.
				continue;
			}
		}
		$criteria = [];
		foreach ($this->filterEvaluator->getCriteria() as $id => $criterion) {
			$schema = $criterion->getSchema();
			if (array_keys($schema['properties'] ?? []) !== ['values']
				|| ($schema['properties']['values']['type'] ?? '') !== 'array'
				|| ($schema['properties']['values']['items']['type'] ?? '') !== 'string') continue;
			$criteria[] = [
				'id' => $id,
				'label' => $this->translation->translate('EmbeddingFilterCriteria', $id, 'label', $id),
				'source_system' => $criterion->getSourceSystem(),
				'schema' => $schema
			];
		}
		$csrf = $this->session->get(self::CSRF_KEY, '');
		if (!is_string($csrf) || strlen($csrf) !== 64) {
			$csrf = bin2hex(random_bytes(32));
			$this->session->set(self::CSRF_KEY, $csrf);
		}
		// Configuration remains editable if monitoring is unavailable; never report an empty successful inventory instead.
		$progressError = false;
		try {
			$progress = $this->statusService->getProgress($configs);
		} catch (\Throwable $e) {
			error_log('MissionBay embedding progress: ' . $e->getMessage());
			$progress = [];
			$progressError = true;
		}
		$rows = [];
		foreach ($configs as $id => $config) {
			$rows[] = ['id' => (string)$id, ...$config, 'progress' => $progress[$id] ?? null];
		}
		return [
			'ok' => true,
			'csrf' => $csrf,
			'criteria' => $criteria,
			'rows' => $rows,
			'progress_error' => $progressError,
			'embedding_presets' => $this->presetCatalog->getPresetOptionsByInterface(IAiEmbeddingModel::class),
			'vector_store_presets' => $this->presetCatalog->getPresetOptionsByInterface(IRetrievalIndex::class),
			'collections' => $collections
		];
	}

	private function readId(array $payload): string {
		$id = $payload['id'] ?? null;
		if (!is_string($id) || !preg_match('/^[a-z0-9._-]{1,190}$/D', $id)) throw new \InvalidArgumentException('Invalid orchestrator id.');
		return $id;
	}

	private function save(array $payload): array {
		$csrf = $this->session->get(self::CSRF_KEY, '');
		if (strtoupper((string)$this->request->server('REQUEST_METHOD', '')) !== 'POST'
			|| !is_string($csrf) || strlen($csrf) !== 64 || !is_string($payload['csrf'] ?? null)
			|| !hash_equals($csrf, $payload['csrf'])) {
			http_response_code(403);
			return ['ok' => false, 'error' => $this->text('embedding_filter_invalid_request')];
		}
		$id = $this->readId($payload);
		$configs = $this->configRepository->getConfigs();
		$existing = $configs[$id] ?? null;
		if (!is_bool($payload['creating'] ?? null) || $payload['creating'] === ($existing !== null)) {
			return ['ok' => false, 'error' => $this->text('embedding_orchestrator_id_conflict')];
		}
		if (!is_bool($payload['enabled'] ?? null) || !is_string($payload['label'] ?? null) || strlen($payload['label']) > 760) {
			throw new \InvalidArgumentException('Invalid orchestrator properties.');
		}
		foreach (['embedding_preset', 'vector_store_preset', 'collection_key'] as $key) {
			if (!is_string($payload[$key] ?? null) || !preg_match('/^[a-z0-9._-]{1,190}$/D', $payload[$key])) {
				return ['ok' => false, 'error' => $this->text('embedding_orchestrator_references_invalid')];
			}
		}
		$embeddingPreset = $payload['embedding_preset'];
		$vectorStorePreset = $payload['vector_store_preset'];
		$collectionKey = $payload['collection_key'];
		if (!$this->presetCatalog->presetImplements($embeddingPreset, IAiEmbeddingModel::class)
			|| !$this->presetCatalog->presetImplements($vectorStorePreset, IRetrievalIndex::class)
			|| !in_array($collectionKey, $this->collectionDefinition->getCollectionKeys(), true)) {
			return ['ok' => false, 'error' => $this->text('embedding_orchestrator_references_invalid')];
		}
		try {
			$source = $this->flowFactory->resolveSourceForCollection($collectionKey);
			if (!is_array($payload['filters'] ?? null)) throw new \InvalidArgumentException('Filters required.');
			$filters = $this->filterEvaluator->normalize($payload['filters']);
			$this->filterEvaluator->compile($filters, $source->getSourceSystem());
		} catch (\InvalidArgumentException | \RuntimeException $e) {
			return ['ok' => false, 'error' => $this->text('embedding_filter_invalid')];
		}
		try {
			$this->flowFactory->create($id, $source->getSourceSystem(), [
				'embedding_preset' => $embeddingPreset, 'vector_store_preset' => $vectorStorePreset, 'collection_key' => $collectionKey
			]);
		} catch (\InvalidArgumentException | \RuntimeException $e) {
			return ['ok' => false, 'error' => $this->text('embedding_orchestrator_references_invalid')];
		}
		try {
			$this->configRepository->saveConfig($id, $embeddingPreset, $vectorStorePreset, $collectionKey, $filters, $payload['enabled'], $payload['label']);
		} catch (\InvalidArgumentException $e) {
			return ['ok' => false, 'error' => $this->text('embedding_orchestrator_target_invalid')];
		}
		return ['ok' => true, 'message' => $this->text('saved')];
	}

	private function text(string $key): string {
		return $this->translation->translate('Administration', 'missionbay_admin', $key);
	}
}

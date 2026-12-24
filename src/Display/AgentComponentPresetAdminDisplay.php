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
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IBase;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Api\ISchemaProvider;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\AssistantFoundation\Api\IAgentContextContributor;
use Base3\AssistantFoundation\Api\IAgentConversationMemory;
use Base3\AssistantFoundation\Api\IAgentMemory;
use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use Base3\MissionBay\Api\IAgentResource;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Orchestrator\Validation\JsonSchemaValidator;
use Base3\MissionBay\Service\ConfigurationRecordExport;
use Throwable;

/**
 * AgentComponentPresetAdminDisplay
 *
 * Provides a first ModularGrid based administration surface for agent
 * component presets stored in ISettingsStore.
 */
final class AgentComponentPresetAdminDisplay implements IDisplay {

	private const SETTINGS_GROUP = 'agent-component-preset';
	private const SECRET_VALUE_MARKER = '__missionbay_secret_configured__';
	private const BATCH_SIZE = 50;
	private const EXPORT_FIELDS = ['id' => 'preset_id', 'label' => 'label', 'type' => 'resource_type', 'enabled' => 'enabled', 'capabilities' => 'capabilities', 'config' => 'config', 'docks' => 'docks', 'meta' => 'preset_export_meta'];

	/**
	 * @var array<int,array<string,mixed>>|null
	 */
	private ?array $resourceOptionsCache = null;

	public function __construct(
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ISettingsStore $settingsStore,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IClassMap $classMap,
		private readonly IAuthorizationService $settingsAuthorization,
		private readonly ITranslation $translation,
		private readonly IAgentComponentPresetRepository $presetRepository
	) {}

	public static function getName(): string {
		return 'agentcomponentpresetadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\MissionBay\SettingsTab\AgentcomponentpresetadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		$out = strtolower((string)$out);

		if($out === 'export') {
			return $this->handleExport($final);
		}

		if($out === 'json') {
			return $this->handleJson($final);
		}

		return $this->handleHtml();
	}

	public function getHelp(): string {
		return 'Administrates MissionBay agent component presets.';
	}

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/AgentComponentPresetAdminDisplay.php');

		$this->view->assign(
			'service',
			$this->linkTargetService->getLink(
				[
					'name' => self::getName(),
					'out' => 'json'
				]
			)
		);

		$this->view->assign('export_url', $this->linkTargetService->getLink(['name' => self::getName(), 'out' => 'export']));
		$this->view->assign('export_options', (new ConfigurationRecordExport($this->classMap, $this->translation))->getOptions(self::EXPORT_FIELDS));

		$resourceOptions = $this->listResourceOptions();

		$this->view->assign('settings_group', self::SETTINGS_GROUP);
		$this->view->assign('secret_value_marker', self::SECRET_VALUE_MARKER);
		$this->view->assign('open_preset_id', $this->normalizeTechnicalKey((string)$this->request->get('preset', '')));
		$this->view->assign('resource_options', $resourceOptions);
		$this->view->assign('preset_options', $this->listPresetOptions($resourceOptions));
		$this->view->assign('resolve', fn($src) => $this->assetResolver->resolve((string)$src));

		return $this->view->loadTemplate();
	}

	/**
	 * Export the effective, redacted preset projection using the shared configuration serializer.
	 */
	private function handleExport(bool $final): string {
		return (new ConfigurationRecordExport($this->classMap, $this->translation))->render(
			$this->request->getJsonBody(), self::EXPORT_FIELDS, 'preset_id', 'component-presets',
			function(string $scope, array $payload): array {
				$request = $this->normalizeRequest($payload);
				$rows = $this->loadRows();
				if($scope === 'filtered') {
					$rows = $this->applySearch($rows, $request['search']);
					$rows = $this->applyFilters($rows, $request['filters']);
				}
				return $this->applySort($rows, $request['sort']);
			},
			function(array $row, array $fields): array {
				$preset = $row['preset'];
				if(in_array('config', $fields, true) && $preset['config'] !== [] && empty($this->listResourceOptionsById()[$row['type']]['schema'])) {
					throw new \InvalidArgumentException('Resource schema unavailable.');
				}
				return $preset;
			},
			$final
		);
	}

	private function handleJson(bool $final = false): string {
		try {
			$response = $this->buildJsonResponse();
		}
		catch(Throwable $e) {
			$response = [
				'ok' => false,
				'mode' => 'error',
				'error' => 'Preset admin request failed.',
				'details' => $e->getMessage()
			];
		}

		if($final && !headers_sent()) {
			header('Content-Type: application/json; charset=utf-8');
		}

		return (string)json_encode(
			$response,
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildJsonResponse(): array {
		$payload = $this->request->getJsonBody();

		if(!is_array($payload)) {
			$payload = [];
		}

		$request = $this->normalizeRequest($payload);

		if($request['mode'] === 'record') {
			return $this->buildRecordResponse($request['id']);
		}

		if($request['mode'] === 'save') {
			return $this->buildSaveResponse($payload);
		}

		if($request['mode'] === 'delete') {
			return $this->buildDeleteResponse($request['id']);
		}

		if($request['mode'] === 'reload') {
			return $this->buildReloadResponse();
		}

		return $this->buildPageResponse($request);
	}

	/**
	 * @param array<string,mixed> $payload
	 * @return array<string,mixed>
	 */
	private function normalizeRequest(array $payload): array {
		$mode = 'page';
		$allowedModes = ['page', 'record', 'save', 'delete', 'reload'];

		if(isset($payload['mode']) && is_string($payload['mode']) && in_array($payload['mode'], $allowedModes, true)) {
			$mode = $payload['mode'];
		}

		$page = isset($payload['page']) ? (int)$payload['page'] : 1;
		$page = max(1, $page);

		$pageSize = isset($payload['pageSize']) ? (int)$payload['pageSize'] : self::BATCH_SIZE;
		$pageSize = max(1, min(250, $pageSize));

		$search = '';
		if(isset($payload['search']) && is_scalar($payload['search'])) {
			$search = trim((string)$payload['search']);
		}

		$id = '';
		if(isset($payload['id']) && is_scalar($payload['id'])) {
			$id = trim((string)$payload['id']);
		}

		return [
			'mode' => $mode,
			'page' => $page,
			'pageSize' => $pageSize,
			'search' => $search,
			'id' => $id,
			'sort' => $this->normalizeSort($payload['sort'] ?? null),
			'filters' => $this->normalizeFilters($payload['filters'] ?? [])
		];
	}

	/**
	 * @param array<string,mixed> $request
	 * @return array<string,mixed>
	 */
	private function buildPageResponse(array $request): array {
		$rows = $this->loadRows();
		$rows = $this->applySearch($rows, $request['search']);
		$rows = $this->applyFilters($rows, $request['filters']);
		$rows = $this->applySort($rows, $request['sort']);

		$total = count($rows);
		$pageSize = (int)$request['pageSize'];
		$page = (int)$request['page'];
		$totalPages = $pageSize > 0 ? (int)ceil($total / $pageSize) : 0;
		$offset = max(0, ($page - 1) * $pageSize);
		$pageRows = array_slice($rows, $offset, $pageSize);
		$data = [];

		foreach($pageRows as $row) {
			$data[] = [
				'id' => $row['id'],
				'preset_id' => $row['preset_id'],
				'label' => $row['label'],
				'type' => $row['type'],
				'type_label' => $row['type_label'],
				'enabled' => $row['enabled'],
				'enabled_label' => $row['enabled_label'],
				'capabilities' => $row['capabilities'],
				'capability_text' => $row['capability_text'],
				'display_interfaces' => $row['display_interfaces'],
				'interface_text' => $row['interface_text'],
				'description' => $row['description'],
				'config_count' => $row['config_count'],
				'dock_count' => $row['dock_count'],
				'fixed' => $row['fixed'],
				'editable' => $row['editable']
			];
		}

		return [
			'ok' => true,
			'mode' => 'page',
			'data' => $data,
			'groups' => [],
			'page' => $page,
			'pageSize' => $pageSize,
			'total' => $total,
			'totalPages' => $totalPages,
			'hasMore' => ($offset + $pageSize) < $total,
			'nextCursor' => null,
			'appliedSearch' => $request['search'],
			'appliedSort' => [$request['sort']],
			'appliedFilters' => $request['filters'],
			'appliedGroup' => []
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildRecordResponse(string $id): array {
		if($id === '') {
			return $this->buildErrorResponse('Missing preset id.', 'record');
		}

		if(!$this->presetRepository->hasPreset($id)) {
			return $this->buildErrorResponse('Preset not found: ' . $id, 'record');
		}

		$settings = $this->presetRepository->getPreset($id, []);

		if($settings === []) {
			return $this->buildErrorResponse('Preset not found: ' . $id, 'record');
		}

		$row = $this->normalizeRow($id, $settings);

		return [
			'ok' => true,
			'mode' => 'record',
			'record' => $row
		];
	}

	/**
	 * @param array<string,mixed> $payload
	 * @return array<string,mixed>
	 */
	private function buildSaveResponse(array $payload): array {
		$oldId = $this->normalizeTechnicalKey((string)($payload['old_id'] ?? ''));
		$id = $this->normalizeTechnicalKey((string)($payload['id'] ?? ''));
		$label = trim((string)($payload['label'] ?? ''));
		$type = $this->normalizeTechnicalKey((string)($payload['type'] ?? ''));
		$enabled = $this->toBool($payload['enabled'] ?? true);
		$capabilities = $this->deriveCapabilitiesForType($type);

		if($capabilities === []) {
			$capabilities = $this->getStoredCapabilitiesForSaveFallback($oldId, $id, $payload);
		}

		if($id === '') {
			return $this->buildErrorResponse('Preset id must not be empty.', 'save');
		}

		if($type === '') {
			return $this->buildErrorResponse('Resource type must not be empty.', 'save');
		}

		if($label === '') {
			$label = $id;
		}

		try {
			$config = $this->decodeJsonObject((string)($payload['config_json'] ?? ''), 'Config JSON');
			$config = $this->restoreSecretConfig($type, $config, $oldId, $id);
			$docks = $this->decodeJsonObject((string)($payload['docks_json'] ?? ''), 'Docks JSON');
			$meta = $this->presetMeta($this->presetRepository->getPreset($oldId !== '' ? $oldId : $id, []));
			$meta['description'] = trim((string)($payload['description'] ?? ''));
		}
		catch(Throwable $e) {
			return $this->buildErrorResponse($e->getMessage(), 'save');
		}

		try {
			$this->validatePresetDefinition($id, $oldId, $type, $config, $docks);
		}
		catch(Throwable $e) {
			return $this->buildErrorResponse($e->getMessage(), 'save');
		}

		$isRename = $oldId !== '' && $oldId !== $id;

		if($isRename && $this->presetRepository->hasPreset($id)) {
			return $this->buildErrorResponse('Target preset already exists: ' . $id, 'save');
		}

		$preset = [
			'id' => $id,
			'label' => $label,
			'type' => $type,
			'enabled' => $enabled,
			'capabilities' => $capabilities,
			'config' => $config,
			'docks' => $docks,
			'meta' => $meta
		];

		try {
			$this->presetRepository->savePreset($id, $preset, $oldId);
		}
		catch(\DomainException) {
			return $this->buildErrorResponse($this->translation->translate('Administration', 'missionbay_admin', 'preset_mutation_protected'), 'save');
		}
		catch(Throwable $e) {
			return $this->buildErrorResponse('Preset could not be saved: ' . $e->getMessage(), 'save');
		}

		return [
			'ok' => true,
			'mode' => 'save',
			'action' => $isRename ? 'renamed and saved' : 'saved',
			'record' => $this->normalizeRow($id, $this->presetRepository->getPreset($id))
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildDeleteResponse(string $id): array {
		$id = $this->normalizeTechnicalKey($id);

		if($id === '') {
			return $this->buildErrorResponse('Missing preset id.', 'delete');
		}

		if(!$this->presetRepository->hasPreset($id)) {
			return $this->buildErrorResponse('Preset not found: ' . $id, 'delete');
		}

		try {
			$this->presetRepository->removePreset($id);
		}
		catch(\DomainException) {
			return $this->buildErrorResponse($this->translation->translate('Administration', 'missionbay_admin', 'preset_mutation_protected'), 'delete');
		}
		catch(Throwable $e) {
			return $this->buildErrorResponse('Preset could not be deleted: ' . $e->getMessage(), 'delete');
		}

		return [
			'ok' => true,
			'mode' => 'delete',
			'action' => 'deleted',
			'id' => $id
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildReloadResponse(): array {
		try {
			$this->settingsStore->reload();
		}
		catch(Throwable $e) {
			return $this->buildErrorResponse('Preset store could not be reloaded: ' . $e->getMessage(), 'reload');
		}

		return [
			'ok' => true,
			'mode' => 'reload',
			'action' => 'reloaded',
			'preset_options' => $this->listPresetOptions($this->listResourceOptions())
		];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function loadRows(): array {
		$group = $this->presetRepository->getPresets();

		if(!is_array($group)) {
			return [];
		}

		$rows = [];

		foreach($group as $id => $settings) {
			if(!is_string($id) && !is_int($id)) {
				continue;
			}

			if(!is_array($settings)) {
				$settings = [];
			}

			$rows[] = $this->normalizeRow((string)$id, $settings);
		}

		return $rows;
	}

	/**
	 * @param array<string,mixed> $settings
	 * @return array<string,mixed>
	 */
	private function normalizeRow(string $id, array $settings): array {
		$id = $this->normalizeTechnicalKey((string)($settings['id'] ?? $id));
		$label = trim((string)($settings['label'] ?? ''));
		$type = $this->normalizeTechnicalKey((string)($settings['type'] ?? ''));
		$enabled = $this->toBool($settings['enabled'] ?? true);
		$storedCapabilities = $this->normalizeStringArray($settings['capabilities'] ?? []);
		$derivedCapabilities = $this->deriveCapabilitiesForType($type);
		$capabilities = $derivedCapabilities !== [] ? $derivedCapabilities : $storedCapabilities;
		$displayInterfaces = $this->deriveDisplayInterfacesForType($type);
		$config = is_array($settings['config'] ?? null) ? $settings['config'] : [];
		$publicConfig = $this->redactSecretConfig($type, $config);
		$docks = is_array($settings['docks'] ?? null) ? $settings['docks'] : [];
		$meta = $this->presetMeta($settings);

		if($label === '') {
			$label = $id;
		}

		$description = trim((string)($meta['description'] ?? ''));

		$preset = [
			'id' => $id,
			'label' => $label,
			'type' => $type,
			'enabled' => $enabled,
			'capabilities' => $capabilities,
			'display_interfaces' => $displayInterfaces,
			'config' => $publicConfig,
			'docks' => $docks,
			'meta' => $meta
		];

		return [
			'id' => $id,
			'preset_id' => $id,
			'old_id' => $id,
			'fixed' => ($settings['fixed'] ?? false) === true,
			'editable' => ($settings['editable'] ?? true) === true,
			'label' => $label,
			'type' => $type,
			'type_label' => $this->resourceTypeLabel($type),
			'enabled' => $enabled,
			'enabled_label' => $enabled ? 'enabled' : 'disabled',
			'capabilities' => $capabilities,
			'capability_text' => implode(', ', $capabilities),
			'display_interfaces' => $displayInterfaces,
			'interface_text' => implode(', ', $displayInterfaces),
			'description' => $description,
			'config' => $publicConfig,
			'docks' => $docks,
			'meta' => $meta,
			'config_count' => count($config),
			'dock_count' => count($docks),
			'capabilities_edit' => implode(', ', $capabilities),
			'config_json' => $this->encodePrettyJsonObject($publicConfig),
			'docks_json' => $this->encodePrettyJsonObject($docks),
			'preset_json' => $this->encodePrettyJson($preset),
			'preset' => $preset
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function presetMeta(array $settings): array {
		$meta = is_array($settings['meta'] ?? null) ? $settings['meta'] : [];
		unset($meta['category'], $meta['status'], $meta['risk'], $meta['version']);
		return $meta;
	}

	/**
	 * @param mixed $sortPayload
	 * @return array<string,string>
	 */
	private function normalizeSort(mixed $sortPayload): array {
		$allowedKeys = [
			'preset_id',
			'label',
			'fixed',
			'type',
			'type_label',
			'enabled',
			'enabled_label',
			'capability_text',
			'description',
			'config_count',
			'dock_count'
		];

		$sort = [
			'key' => 'preset_id',
			'dir' => 'asc',
			'type' => 'string'
		];

		if(!is_array($sortPayload) || count($sortPayload) === 0) {
			return $sort;
		}

		$first = reset($sortPayload);

		if(!is_array($first)) {
			return $sort;
		}

		$key = isset($first['key']) ? (string)$first['key'] : 'preset_id';
		if(!in_array($key, $allowedKeys, true)) {
			$key = 'preset_id';
		}

		$dir = isset($first['dir']) ? strtolower((string)$first['dir']) : 'asc';
		$dir = $dir === 'desc' ? 'desc' : 'asc';
		$type = in_array($key, ['fixed', 'enabled', 'config_count', 'dock_count'], true) ? 'int' : 'string';

		return [
			'key' => $key,
			'dir' => $dir,
			'type' => $type
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function normalizeFilters(mixed $filters): array {
		if(!is_array($filters)) {
			return [];
		}

		$out = [];

		foreach(['fixed', 'enabled', 'capability', 'type'] as $key) {
			if(!array_key_exists($key, $filters) || $filters[$key] === null || $filters[$key] === '') {
				continue;
			}

			if($key === 'fixed' && (!is_scalar($filters[$key]) || !in_array((string)$filters[$key], ['0', '1'], true))) {
				continue;
			}

			$out[$key] = trim((string)$filters[$key]);
		}

		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 * @return array<int,array<string,mixed>>
	 */
	private function applySearch(array $rows, string $search): array {
		if($search === '') {
			return $rows;
		}

		$needle = $this->toLower($search);
		$result = [];

		foreach($rows as $row) {
			$haystack = implode("\n", [
				(string)($row['preset_id'] ?? ''),
				(string)($row['label'] ?? ''),
				(string)($row['type'] ?? ''),
				(string)($row['type_label'] ?? ''),
				(string)($row['capability_text'] ?? ''),
				(string)($row['description'] ?? ''),
				(string)($row['preset_json'] ?? '')
			]);

			if(str_contains($this->toLower($haystack), $needle)) {
				$result[] = $row;
			}
		}

		return $result;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 * @param array<string,mixed> $filters
	 * @return array<int,array<string,mixed>>
	 */
	private function applyFilters(array $rows, array $filters): array {
		if($filters === []) {
			return $rows;
		}

		$result = [];

		foreach($rows as $row) {
			if(!$this->rowMatchesFilters($row, $filters)) {
				continue;
			}

			$result[] = $row;
		}

		return $result;
	}

	/**
	 * @param array<string,mixed> $row
	 * @param array<string,mixed> $filters
	 */
	private function rowMatchesFilters(array $row, array $filters): bool {
		if(isset($filters['fixed']) && ($row['fixed'] ? '1' : '0') !== $filters['fixed']) {
			return false;
		}

		if(isset($filters['enabled'])) {
			$enabled = $this->toBool($row['enabled'] ?? false) ? '1' : '0';

			if($enabled !== (string)$filters['enabled']) {
				return false;
			}
		}

		if(isset($filters['capability']) && !in_array((string)$filters['capability'], $row['capabilities'] ?? [], true)) {
			return false;
		}

		if(isset($filters['type'])) {
			$value = $this->toLower((string)($row['type'] ?? ''));
			$needle = $this->toLower((string)$filters['type']);

			if($needle !== '' && !str_contains($value, $needle)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 * @param array<string,string> $sort
	 * @return array<int,array<string,mixed>>
	 */
	private function applySort(array $rows, array $sort): array {
		$key = $sort['key'] ?? 'preset_id';
		$dir = $sort['dir'] ?? 'asc';

		usort($rows, function(array $left, array $right) use ($key, $dir): int {
			if(in_array($key, ['fixed', 'enabled', 'config_count', 'dock_count'], true)) {
				$result = ((int)($left[$key] ?? 0)) <=> ((int)($right[$key] ?? 0));
			}
			else {
				$result = strcmp($this->toLower((string)($left[$key] ?? '')), $this->toLower((string)($right[$key] ?? '')));
			}

			if($result === 0) {
				$result = strcmp($this->toLower((string)($left['preset_id'] ?? '')), $this->toLower((string)($right['preset_id'] ?? '')));
			}

			return $dir === 'desc' ? -$result : $result;
		});

		return $rows;
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	private function listResourceOptions(): array {
		if($this->resourceOptionsCache !== null) {
			return $this->resourceOptionsCache;
		}

		$options = [];

		try {
			if(method_exists($this->classMap, 'getInstancesByInterface')) {
				$resources = $this->classMap->getInstancesByInterface(IAgentResource::class);
			}
			else {
				$resources = $this->classMap->getInstances(['interface' => IAgentResource::class]);
			}
		}
		catch(Throwable) {
			$this->resourceOptionsCache = [];

			return [];
		}

		foreach($resources as $resource) {
			if(!$resource instanceof IAgentResource) {
				continue;
			}

			$id = $this->normalizeTechnicalKey((string)$resource::getName());

			if($id === '') {
				continue;
			}

			$options[$id] = $this->normalizeResourceOption($id, $resource);
		}

		uasort($options, function(array $left, array $right): int {
			$result = strcmp($this->toLower($left['label']), $this->toLower($right['label']));
			return $result !== 0 ? $result : strcmp($left['id'], $right['id']);
		});
		$this->resourceOptionsCache = array_values($options);

		return $this->resourceOptionsCache;
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function listResourceOptionsById(): array {
		$map = [];

		foreach($this->listResourceOptions() as $option) {
			$id = (string)($option['id'] ?? '');

			if($id !== '') {
				$map[$id] = $option;
			}
		}

		return $map;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function normalizeResourceOption(string $id, IAgentResource $resource): array {
		$interfaces = $this->normalizeInterfaceArray(array_values(class_implements($resource) ?: []));
		$displayInterfaces = $this->normalizeDisplayInterfaceArray($interfaces);
		$class = $resource::class;
		$capabilities = [];

		if($resource instanceof IAgentConversationMemory
			|| ($resource instanceof IAgentMemory && !($resource instanceof IAgentContextContributor))) {
			$capabilities[] = 'memory';
		}

		if($resource instanceof IAgentContextContributor) {
			$capabilities[] = 'context';
		}

		if($resource instanceof IAgentTool) {
			$capabilities[] = 'tool';
		}

		if($resource instanceof IAiChatModel) {
			$capabilities[] = 'chatmodel';
		}

		$capabilities = array_values(array_unique($capabilities));
		sort($capabilities);

		return [
			'id' => $id,
			'label' => $this->resourceTypeLabel($id),
			'class' => $class,
			'description' => $this->safeResourceDescription($resource),
			'capabilities' => $capabilities,
			'capability_text' => implode(', ', $capabilities),
			'display_interfaces' => $displayInterfaces,
			'interface_text' => implode(', ', $displayInterfaces),
			'interfaces' => $interfaces,
			'schema' => $this->safeResourceSchema($resource),
			'docks' => $this->safeResourceDocks($resource)
		];
	}

	private function resourceTypeLabel(string $type): string {
		return $this->translation->translate('AgentResourceTypes', $type, 'label', $type);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function listPresetOptions(array $resourceOptions): array {
		$resourcesById = [];

		foreach($resourceOptions as $resourceOption) {
			$type = (string)($resourceOption['id'] ?? '');

			if($type !== '') {
				$resourcesById[$type] = $resourceOption;
			}
		}

		$rows = [];

		foreach($this->loadRows() as $row) {
			$type = (string)($row['type'] ?? '');
			$resourceOption = $resourcesById[$type] ?? [];
			$interfaces = is_array($resourceOption['interfaces'] ?? null) ? $resourceOption['interfaces'] : [];
			$capabilities = is_array($resourceOption['capabilities'] ?? null) && $resourceOption['capabilities'] !== []
				? $resourceOption['capabilities']
				: (is_array($row['capabilities'] ?? null) ? $row['capabilities'] : []);
			$displayInterfaces = is_array($resourceOption['display_interfaces'] ?? null) ? $resourceOption['display_interfaces'] : [];

			$rows[] = [
				'id' => (string)($row['preset_id'] ?? $row['id'] ?? ''),
				'label' => (string)($row['label'] ?? ''),
				'type' => $type,
				'type_label' => $row['type_label'],
				'enabled' => $this->toBool($row['enabled'] ?? true),
				'capabilities' => array_values($capabilities),
				'capability_text' => implode(', ', array_values($capabilities)),
				'interfaces' => array_values($interfaces),
				'display_interfaces' => array_values($displayInterfaces),
				'interface_text' => implode(', ', array_values($displayInterfaces)),
				'class' => (string)($resourceOption['class'] ?? '')
			];
		}

		usort($rows, function(array $left, array $right): int {
			$result = strcmp($this->toLower((string)($left['label'] ?? '')), $this->toLower((string)($right['label'] ?? '')));

			if($result !== 0) {
				return $result;
			}

			return strcmp($this->toLower((string)($left['id'] ?? '')), $this->toLower((string)($right['id'] ?? '')));
		});

		return $rows;
	}

	private function safeResourceDescription(IAgentResource $resource): string {
		try {
			return trim((string)$resource->getDescription());
		}
		catch(Throwable) {
			return '';
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	private function safeResourceSchema(IAgentResource $resource): array {
		if(!$resource instanceof ISchemaProvider) {
			return [];
		}

		try {
			$schema = $resource->getSchema();
		}
		catch(Throwable) {
			return [];
		}

		return is_array($schema) ? $schema : [];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function safeResourceDocks(IAgentResource $resource): array {
		try {
			$docks = $resource->getDockDefinitions();
		}
		catch(Throwable) {
			return [];
		}

		$result = [];

		foreach($docks as $dock) {
			if(is_object($dock) && method_exists($dock, 'toArray')) {
				$value = $dock->toArray();
			}
			elseif(is_array($dock)) {
				$value = $dock;
			}
			else {
				$value = [
					'name' => (string)($dock->name ?? ''),
					'description' => (string)($dock->description ?? ''),
					'interface' => (string)($dock->interface ?? ''),
					'maxConnections' => $dock->maxConnections ?? null,
					'required' => (bool)($dock->required ?? false)
				];
			}

			$name = trim((string)($value['name'] ?? ''));

			if($name === '') {
				continue;
			}

			$result[] = [
				'name' => $name,
				'description' => trim((string)($value['description'] ?? '')),
				'interface' => trim((string)($value['interface'] ?? '')),
				'maxConnections' => isset($value['maxConnections']) ? (int)$value['maxConnections'] : null,
				'required' => $this->toBool($value['required'] ?? false)
			];
		}

		return $result;
	}


	/**
	 * @return array<int,string>
	 */
	private function normalizeInterfaceArray(mixed $value): array {
		if(!is_array($value)) {
			return [];
		}

		$result = [];

		foreach($value as $item) {
			if(!is_scalar($item) && $item !== null) {
				continue;
			}

			$item = trim((string)$item);

			if($item === '') {
				continue;
			}

			$result[] = $item;
		}

		$result = array_values(array_unique($result));
		sort($result);

		return $result;
	}

	/**
	 * @param array<int,string> $interfaces
	 * @return array<int,string>
	 */
	private function normalizeDisplayInterfaceArray(array $interfaces): array {
		$excludedInterfaces = [
			IBase::class,
			IAgentResource::class,
			IAgentMemory::class,
			IAgentTool::class,
			ISchemaProvider::class
		];

		$result = [];

		foreach($interfaces as $interface) {
			$interface = trim((string)$interface);

			if($interface === '' || in_array($interface, $excludedInterfaces, true)) {
				continue;
			}

			$result[] = $this->shortClassName($interface);
		}

		$result = array_values(array_unique($result));
		sort($result);

		return $result;
	}

	private function shortClassName(string $className): string {
		$className = trim($className, '\\');

		if($className === '') {
			return '';
		}

		$pos = strrpos($className, '\\');

		return $pos === false ? $className : substr($className, $pos + 1);
	}

	/**
	 * @return array<int,string>
	 */
	private function deriveDisplayInterfacesForType(string $type): array {
		$type = $this->normalizeTechnicalKey($type);
		$options = $this->listResourceOptionsById();
		$interfaces = $options[$type]['display_interfaces'] ?? [];

		return $this->normalizeStringArray($interfaces);
	}

	/**
	 * @return array<int,string>
	 */
	private function deriveCapabilitiesForType(string $type): array {
		$type = $this->normalizeTechnicalKey($type);
		$options = $this->listResourceOptionsById();
		$capabilities = $options[$type]['capabilities'] ?? [];

		return $this->normalizeStringArray($capabilities);
	}

	/**
	 * @param array<string,mixed> $payload
	 * @return array<int,string>
	 */
	private function getStoredCapabilitiesForSaveFallback(string $oldId, string $id, array $payload): array {
		foreach([$oldId, $id] as $candidateId) {
			$candidateId = $this->normalizeTechnicalKey($candidateId);

			if($candidateId === '' || !$this->presetRepository->hasPreset($candidateId)) {
				continue;
			}

			$settings = $this->presetRepository->getPreset($candidateId, []);

			if(is_array($settings)) {
				$capabilities = $this->normalizeStringArray($settings['capabilities'] ?? []);

				if($capabilities !== []) {
					return $capabilities;
				}
			}
		}

		return $this->normalizeStringArray($payload['capabilities'] ?? []);
	}

	/**
	 * @param array<string,mixed> $config
	 * @return array<string,mixed>
	 */
	private function redactSecretConfig(string $type, array $config): array {
		foreach($this->getSecretConfigKeys($type) as $key) {
			if(!array_key_exists($key, $config) || !$this->isConfiguredSecretValue($config[$key])) {
				continue;
			}

			$config[$key] = self::SECRET_VALUE_MARKER;
		}

		return $config;
	}

	/**
	 * @param array<string,mixed> $config
	 * @return array<string,mixed>
	 */
	private function restoreSecretConfig(string $type, array $config, string $oldId, string $id): array {
		$secretKeys = $this->getSecretConfigKeys($type);
		$markerKeys = [];

		foreach($config as $key => $value) {
			if($value !== self::SECRET_VALUE_MARKER) {
				continue;
			}

			$key = (string)$key;

			if(!in_array($key, $secretKeys, true)) {
				throw new \InvalidArgumentException('Invalid secret config marker for field: ' . $key);
			}

			$markerKeys[] = $key;
		}

		if($markerKeys === []) {
			return $config;
		}

		$storedConfig = $this->loadStoredConfig($type, $oldId, $id);

		foreach($markerKeys as $key) {

			if(!array_key_exists($key, $storedConfig) || !$this->isConfiguredSecretValue($storedConfig[$key])) {
				throw new \InvalidArgumentException('Secret config field must be entered: ' . $key);
			}

			$config[$key] = $storedConfig[$key];
		}

		return $config;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function loadStoredConfig(string $type, string $oldId, string $id): array {
		foreach([$oldId, $id] as $candidateId) {
			$candidateId = $this->normalizeTechnicalKey($candidateId);

			if($candidateId === '' || !$this->presetRepository->hasPreset($candidateId)) {
				continue;
			}

			$settings = $this->presetRepository->getPreset($candidateId, []);

			if(!is_array($settings) || $this->normalizeTechnicalKey((string)($settings['type'] ?? '')) !== $type) {
				continue;
			}

			if(is_array($settings['config'] ?? null)) {
				return $settings['config'];
			}
		}

		return [];
	}

	/**
	 * @param array<string,mixed> $config
	 * @param array<string,mixed> $docks
	 */
	private function validatePresetDefinition(string $id, string $oldId, string $type, array $config, array $docks): void {
		$options = $this->listResourceOptionsById();
		$resource = $options[$type] ?? null;

		if(!is_array($resource)) {
			throw new \InvalidArgumentException('Unknown resource type: ' . $type);
		}

		$this->validatePresetConfig($config, is_array($resource['schema'] ?? null) ? $resource['schema'] : []);
		$this->validatePresetDocks($id, $oldId, $docks, is_array($resource['docks'] ?? null) ? $resource['docks'] : []);
	}

	/**
	 * @param array<string,mixed> $config
	 * @param array<string,mixed> $schema
	 */
	private function validatePresetConfig(array $config, array $schema): void {
		$properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
		$required = $this->normalizeStringArray($schema['required'] ?? []);
		$validator = new JsonSchemaValidator();

		foreach($required as $key) {
			if(!array_key_exists($key, $config) || !$this->hasConfiguredValue($config[$key])) {
				throw new \InvalidArgumentException('Missing required config field: ' . $key);
			}
		}

		foreach($properties as $key => $propertySchema) {
			$key = (string)$key;

			if(!array_key_exists($key, $config) || !is_array($propertySchema)) {
				continue;
			}

			$value = $config[$key];
			$resolved = $this->getLiteralConfigValueForValidation($value);

			if(!$resolved['literal']) {
				continue;
			}

			$result = $validator->validate($resolved['value'], $propertySchema);

			if($result['valid']) {
				continue;
			}

			$issue = is_array($result['issues'][0] ?? null) ? $result['issues'][0] : [];
			$message = trim((string)($issue['message'] ?? 'Value does not match the resource schema.'));
			throw new \InvalidArgumentException('Invalid config field "' . $key . '": ' . $message);
		}
	}

	private function hasConfiguredValue(mixed $value): bool {
		if(is_array($value) && array_key_exists('mode', $value)) {
			$mode = trim((string)($value['mode'] ?? ''));

			if($mode === '') {
				return false;
			}

			if($mode !== 'fixed') {
				return count($value) > 1;
			}

			$value = $value['value'] ?? null;
		}

		if(is_string($value)) {
			return trim($value) !== '';
		}

		if(is_array($value)) {
			return $value !== [];
		}

		return $value !== null;
	}

	/**
	 * @return array{literal:bool,value:mixed}
	 */
	private function getLiteralConfigValueForValidation(mixed $value): array {
		if(!is_array($value) || !array_key_exists('mode', $value)) {
			return ['literal' => true, 'value' => $value];
		}

		$mode = trim((string)($value['mode'] ?? ''));

		if($mode !== 'fixed') {
			return ['literal' => false, 'value' => null];
		}

		return ['literal' => true, 'value' => $value['value'] ?? null];
	}

	/**
	 * @param array<string,mixed> $docks
	 * @param array<int,array<string,mixed>> $definitions
	 */
	private function validatePresetDocks(string $id, string $oldId, array $docks, array $definitions): void {
		$definitionsByName = [];

		foreach($definitions as $definition) {
			if(!is_array($definition)) {
				continue;
			}

			$name = trim((string)($definition['name'] ?? ''));

			if($name !== '') {
				$definitionsByName[$name] = $definition;
			}
		}

		foreach($docks as $name => $targets) {
			$name = trim((string)$name);

			if($name === '' || !isset($definitionsByName[$name])) {
				throw new \InvalidArgumentException('Unknown dock for selected resource type: ' . $name);
			}
		}

		foreach($definitionsByName as $name => $definition) {
			$targets = $this->normalizeDockTargets($docks[$name] ?? []);
			$required = $this->toBool($definition['required'] ?? false);
			$maxConnections = isset($definition['maxConnections']) ? (int)$definition['maxConnections'] : null;

			if($required && $targets === []) {
				throw new \InvalidArgumentException('Required dock has no target: ' . $name);
			}

			if($maxConnections !== null && count($targets) > $maxConnections) {
				throw new \InvalidArgumentException('Dock "' . $name . '" allows at most ' . $maxConnections . ' target(s).');
			}

			$requiredInterface = trim((string)($definition['interface'] ?? ''));

			foreach($targets as $targetId) {
				$this->validateDockTarget($id, $oldId, $name, $targetId, $requiredInterface);
			}
		}
	}

	/**
	 * @return array<int,string>
	 */
	private function normalizeDockTargets(mixed $value): array {
		if(is_string($value)) {
			$value = [$value];
		}

		if(!is_array($value)) {
			throw new \InvalidArgumentException('Dock targets must be a string or array.');
		}

		$result = [];

		foreach($value as $targetId) {
			if(!is_scalar($targetId) && $targetId !== null) {
				throw new \InvalidArgumentException('Dock target ids must be scalar values.');
			}

			$targetId = $this->normalizeTechnicalKey((string)$targetId);

			if($targetId !== '') {
				$result[$targetId] = $targetId;
			}
		}

		return array_values($result);
	}

	private function validateDockTarget(string $presetId, string $oldId, string $dockName, string $targetId, string $requiredInterface): void {
		if($targetId === $presetId || ($oldId !== '' && $targetId === $oldId)) {
			throw new \InvalidArgumentException('Preset cannot dock itself: ' . $presetId);
		}

		if(!$this->presetRepository->hasPreset($targetId)) {
			throw new \InvalidArgumentException('Dock target preset does not exist: ' . $targetId);
		}

		$settings = $this->presetRepository->getPreset($targetId, []);

		if($settings === [] || !$this->toBool($settings['enabled'] ?? true)) {
			throw new \InvalidArgumentException('Dock target preset is disabled or invalid: ' . $targetId);
		}

		$type = $this->normalizeTechnicalKey((string)($settings['type'] ?? ''));
		$options = $this->listResourceOptionsById();
		$interfaces = is_array($options[$type]['interfaces'] ?? null) ? $options[$type]['interfaces'] : [];

		if($requiredInterface !== '' && !in_array($requiredInterface, $interfaces, true)) {
			throw new \InvalidArgumentException(
				'Dock target "' . $targetId . '" does not implement ' . $requiredInterface . ' required by dock "' . $dockName . '".'
			);
		}
	}

	/**
	 * @return array<int,string>
	 */
	private function getSecretConfigKeys(string $type): array {
		$options = $this->listResourceOptionsById();
		$schema = is_array($options[$type]['schema'] ?? null) ? $options[$type]['schema'] : [];
		$properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
		$result = [];

		foreach($properties as $key => $property) {
			if(!is_array($property)) {
				continue;
			}

			$ui = is_array($property['x-ui'] ?? null) ? $property['x-ui'] : [];
			$control = strtolower(trim((string)($ui['control'] ?? '')));
			$sensitive = $this->toBool($ui['sensitive'] ?? false);

			if($control === 'password' || $sensitive) {
				$result[] = (string)$key;
			}
		}

		return $result;
	}

	private function isConfiguredSecretValue(mixed $value): bool {
		if(is_string($value)) {
			return $value !== '';
		}

		if(is_array($value)) {
			return $value !== [];
		}

		return $value !== null;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildErrorResponse(string $message, string $mode): array {
		return [
			'ok' => false,
			'mode' => $mode,
			'error' => $message
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function decodeJsonObject(string $raw, string $label): array {
		$raw = trim($raw);

		if($raw === '') {
			return [];
		}

		$decoded = json_decode($raw, true);

		if(json_last_error() !== JSON_ERROR_NONE) {
			throw new \InvalidArgumentException($label . ' must be valid JSON: ' . json_last_error_msg());
		}

		if(!is_array($decoded)) {
			throw new \InvalidArgumentException($label . ' must decode to a JSON object or array.');
		}

		return $decoded;
	}

	/**
	 * @return array<int,string>
	 */
	private function normalizeStringArray(mixed $value): array {
		if(is_string($value)) {
			$value = explode(',', $value);
		}

		if(!is_array($value)) {
			return [];
		}

		$result = [];

		foreach($value as $item) {
			if(!is_scalar($item) && $item !== null) {
				continue;
			}

			$item = $this->normalizeTechnicalKey((string)$item);

			if($item === '') {
				continue;
			}

			$result[] = $item;
		}

		$result = array_values(array_unique($result));
		sort($result);

		return $result;
	}

	private function normalizeTechnicalKey(string $value): string {
		$value = strtolower(trim($value));

		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}

	private function toBool(mixed $value): bool {
		if(is_bool($value)) {
			return $value;
		}

		if(is_int($value)) {
			return $value === 1;
		}

		$value = strtolower(trim((string)$value));

		return in_array($value, ['1', 'true', 'yes', 'on'], true);
	}

	private function encodePrettyJson(mixed $value): string {
		$json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

		return is_string($json) ? $json : '{}';
	}

	/**
	 * Encodes associative setting payloads as JSON objects for the editor contract.
	 * Empty PHP arrays would otherwise become [], which breaks object-based editor controls.
	 */
	private function encodePrettyJsonObject(mixed $value): string {
		if(is_array($value) && $value === []) {
			return '{}';
		}

		return $this->encodePrettyJson($value);
	}

	private function toLower(string $value): string {
		if(function_exists('mb_strtolower')) {
			return mb_strtolower($value);
		}

		return strtolower($value);
	}
}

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
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\MissionBay\Mcp\McpToolProfileRepository;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use Base3\MissionBay\Service\ConfigurationRecordExport;
use Throwable;

/**
 * ToolProfileAdminDisplay
 *
 * Administrates simple tool profiles stored in ISettingsStore.
 * A tool profile only references already configured agent component presets.
 */
final class ToolProfileAdminDisplay implements IDisplay {

	private const SETTINGS_GROUP = 'tool-profile';
	private const BATCH_SIZE = 50;
	private const EXPORT_FIELDS = ['id' => 'profile_id', 'label' => 'label', 'description' => 'description', 'type' => 'type', 'enabled' => 'enabled', 'internal_enabled' => 'internal', 'mcp_enabled' => 'mcp', 'mcp_fixed_bearer_enabled' => 'export_fixed_bearer_enabled', 'mcp_credential_enabled' => 'export_credential_enabled', 'token_configured' => 'export_token_configured', 'tools' => 'tools'];

	public function __construct(
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ISettingsStore $settingsStore,
		private readonly ILinkTargetService $linkTargetService,
		private readonly McpToolProfileRepository $profileRepository,
		private readonly IAuthorizationService $settingsAuthorization,
		private readonly IAgentComponentPresetRepository $presetRepository,
		private readonly IClassMap $classMap,
		private readonly ITranslation $translation
	) {}

	public static function getName(): string {
		return 'toolprofileadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\MissionBay\SettingsTab\ToolprofileadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		$out = strtolower((string)$out);

		if (strtolower($out) === 'export') {
			return $this->handleExport($final);
		}

		if($out === 'json') {
			return $this->handleJson($final);
		}

		return $this->handleHtml();
	}

	public function getHelp(): string {
		return 'Administrates MissionBay tool profiles.';
	}

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/ToolProfileAdminDisplay.php');

		$this->view->assign(
			'service',
			$this->linkTargetService->getLink(
				[
					'name' => self::getName(),
					'out' => 'json'
				]
			)
		);

		$this->view->assign('settings_group', self::SETTINGS_GROUP);
		$this->view->assign('tool_preset_options', $this->listToolPresetOptions());
		$this->view->assign('exportOptions', (new ConfigurationRecordExport($this->classMap, $this->translation))->getOptions(self::EXPORT_FIELDS));
		$this->view->assign('exportEndpoint', $this->linkTargetService->getLink(['name' => static::getName(), 'out' => 'export']));
		$this->view->assign('exportFilename', 'tool-profiles');
		$this->view->assign('resolve', fn($src) => $this->assetResolver->resolve((string)$src));

		return $this->view->loadTemplate();
	}

	/**
	 * Read-only transfer through the existing authorized display and shared report exporters.
	 */
	private function handleExport(bool $final): string {
		if(!ConfigurationRecordExport::isSameOriginPost($this->request)) {
			http_response_code(403);
			return $this->translation->translate('Administration', 'missionbay_admin', 'service_request_denied');
		}
		return (new ConfigurationRecordExport($this->classMap, $this->translation))->render(
			$this->request->getJsonBody(), self::EXPORT_FIELDS, 'id', 'tool-profiles',
			function(string $scope, array $payload): array {
				if($scope !== 'filtered') unset($payload['search'], $payload['filters']);
				return $this->filterAndSortRows($this->normalizeRequest($payload));
			},
			static function(array $row, array $fields): array {
				$record = $row['profile'];
				// The actual shared bearer credential is never transferable.
				unset($record['token']);
				$record['token_configured'] = $row['token_configured'];
				return $record;
			},
			$final
		);
	}

	/**
	 * Apply the same predicates and order for the page and the complete authorized export.
	 */
	private function filterAndSortRows(array $request): array {
		$rows = $this->loadRows();
		$rows = $this->applySearch($rows, $request['search']);
		$rows = $this->applyFilters($rows, $request['filters']);
		return $this->applySort($rows, $request['sort']);
	}

	private function handleJson(bool $final = false): string {
		try {
			$response = $this->buildJsonResponse();
		}
		catch(Throwable $e) {
			$response = [
				'ok' => false,
				'mode' => 'error',
				'error' => 'Tool profile admin request failed.',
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
		$rows = $this->filterAndSortRows($request);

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
				'profile_id' => $row['profile_id'],
				'label' => $row['label'],
				'description' => $row['description'],
				'type' => $row['type'],
				'internal_enabled' => $row['internal_enabled'],
				'mcp_enabled' => $row['mcp_enabled'],
				'usage_text' => $row['usage_text'],
				'enabled' => $row['enabled'],
				'enabled_label' => $row['enabled_label'],
				'tools' => $row['tools'],
				'fixed_bearer_enabled' => $row['fixed_bearer_enabled'],
				'credential_enabled' => $row['credential_enabled'],
				'authentication_text' => $row['authentication_text'],
				'credential_service_id' => $row['credential_service_id'],
				'token_configured' => $row['token_configured'],
				'token_configured_label' => $row['token_configured_label'],
				'tool_count' => $row['tool_count'],
				'tool_text' => $row['tool_text']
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
			return $this->buildErrorResponse('Missing profile id.', 'record');
		}

		$id = $this->normalizeTechnicalKey($id);

		if(!$this->settingsStore->has(self::SETTINGS_GROUP, $id)) {
			return $this->buildErrorResponse('Profile not found: ' . $id, 'record');
		}

		$settings = $this->settingsStore->get(self::SETTINGS_GROUP, $id, []);

		if(!is_array($settings)) {
			$settings = [];
		}

		$row = $this->normalizeRow($id, $settings);

		return [
			'ok' => true,
			'mode' => 'record',
			'record' => $row,
			'tool_preset_options' => $this->listToolPresetOptions()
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
		$description = trim((string)($payload['description'] ?? ''));
		$enabled = $this->toBool($payload['enabled'] ?? true);
		$internalEnabled = $this->toBool($payload['internal_enabled'] ?? true);
		$mcpEnabled = $this->toBool($payload['mcp_enabled'] ?? false);
		$fixedBearerEnabled = $this->toBool($payload['mcp_fixed_bearer_enabled'] ?? false);
		$credentialEnabled = $this->toBool($payload['mcp_credential_enabled'] ?? false);
		$type = $this->deriveProfileType($internalEnabled, $mcpEnabled);
		$token = trim((string)($payload['token'] ?? ''));
		$tools = $this->normalizeToolList($payload['tools'] ?? []);

		if($id === '') {
			return $this->buildErrorResponse('Profile id must not be empty.', 'save');
		}

		if(!$internalEnabled && !$mcpEnabled) {
			return $this->buildErrorResponse('Enable the profile for internal agents, MCP exposure, or both.', 'save');
		}

		if($label === '') {
			$label = $id;
		}

		$toolOptions = $this->listToolPresetOptionsById();

		foreach($tools as $toolId) {
			if(!isset($toolOptions[$toolId])) {
				return $this->buildErrorResponse('Selected tool preset is not available: ' . $toolId, 'save');
			}
		}

		$isExisting = $oldId !== '';

		if($isExisting && $oldId !== $id) {
			return $this->buildErrorResponse('Profile ids are immutable. Duplicate or delete the profile instead.', 'save');
		}

		if(!$isExisting && $this->settingsStore->has(self::SETTINGS_GROUP, $id)) {
			return $this->buildErrorResponse('Profile already exists: ' . $id, 'save');
		}

		if($mcpEnabled && !$fixedBearerEnabled && !$credentialEnabled) {
			return $this->buildErrorResponse('Enable fixed bearer or personal credentials for MCP exposure.', 'save');
		}

		if($mcpEnabled && $fixedBearerEnabled && $token === '') {
			return $this->buildErrorResponse('A bearer token is required when fixed bearer access is enabled.', 'save');
		}

		$profile = [
			'id' => $id,
			'label' => $label,
			'description' => $description,
			'type' => $type,
			'internal_enabled' => $internalEnabled,
			'mcp_enabled' => $mcpEnabled,
			'mcp_fixed_bearer_enabled' => $fixedBearerEnabled,
			'mcp_credential_enabled' => $credentialEnabled,
			'enabled' => $enabled,
			'token' => $token,
			'tools' => $tools
		];

		try {
			$this->settingsStore->set(self::SETTINGS_GROUP, $id, $profile);


			$this->settingsStore->save();
		}
		catch(Throwable $e) {
			return $this->buildErrorResponse('Profile could not be saved: ' . $e->getMessage(), 'save');
		}

		return [
			'ok' => true,
			'mode' => 'save',
			'action' => 'saved',
			'record' => $this->normalizeRow($id, $profile)
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildDeleteResponse(string $id): array {
		$id = $this->normalizeTechnicalKey($id);

		if($id === '') {
			return $this->buildErrorResponse('Missing profile id.', 'delete');
		}

		if(!$this->settingsStore->has(self::SETTINGS_GROUP, $id)) {
			return $this->buildErrorResponse('Profile not found: ' . $id, 'delete');
		}

		try {
			$this->settingsStore->remove(self::SETTINGS_GROUP, $id);
			$this->settingsStore->save();
		}
		catch(Throwable $e) {
			return $this->buildErrorResponse('Profile could not be deleted: ' . $e->getMessage(), 'delete');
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
			return $this->buildErrorResponse('Profile store could not be reloaded: ' . $e->getMessage(), 'reload');
		}

		return [
			'ok' => true,
			'mode' => 'reload',
			'action' => 'reloaded',
			'tool_preset_options' => $this->listToolPresetOptions()
		];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function loadRows(): array {
		try {
			$group = $this->settingsStore->getGroup(self::SETTINGS_GROUP);
		}
		catch(Throwable) {
			return [];
		}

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
		$description = trim((string)($settings['description'] ?? ''));
		$type = $this->normalizeTechnicalKey((string)($settings['type'] ?? 'mcp'));
		$enabled = $this->toBool($settings['enabled'] ?? true);
		$internalEnabled = array_key_exists('internal_enabled', $settings)
			? $this->toBool($settings['internal_enabled'])
			: true;
		$mcpEnabled = array_key_exists('mcp_enabled', $settings)
			? $this->toBool($settings['mcp_enabled'])
			: in_array($type, ['mcp', 'hybrid'], true);
		$type = $this->deriveProfileType($internalEnabled, $mcpEnabled);
		$token = trim((string)($settings['token'] ?? ''));
		$fixedBearerEnabled = array_key_exists('mcp_fixed_bearer_enabled', $settings)
			? $this->toBool($settings['mcp_fixed_bearer_enabled'])
			: $token !== '';
		$credentialEnabled = array_key_exists('mcp_credential_enabled', $settings)
			&& $this->toBool($settings['mcp_credential_enabled']);
		$tools = $this->normalizeToolList($settings['tools'] ?? []);
		$toolText = $this->buildToolText($tools);

		if($label === '') {
			$label = $id;
		}

		$profile = [
			'id' => $id,
			'label' => $label,
			'description' => $description,
			'type' => $type,
			'enabled' => $enabled,
			'internal_enabled' => $internalEnabled,
			'mcp_enabled' => $mcpEnabled,
			'mcp_fixed_bearer_enabled' => $fixedBearerEnabled,
			'mcp_credential_enabled' => $credentialEnabled,
			'token' => $token,
			'tools' => $tools
		];

		$usage = [];
		$authentication = [];
		if($internalEnabled) $usage[] = 'internal';
		if($mcpEnabled) $usage[] = 'MCP';
		if($fixedBearerEnabled) $authentication[] = 'fixed bearer';
		if($credentialEnabled) $authentication[] = 'personal credentials';

		return [
			'id' => $id,
			'profile_id' => $id,
			'old_id' => $id,
			'label' => $label,
			'description' => $description,
			'type' => $type,
			'internal_enabled' => $internalEnabled,
			'mcp_enabled' => $mcpEnabled,
			'fixed_bearer_enabled' => $fixedBearerEnabled,
			'credential_enabled' => $credentialEnabled,
			'authentication_text' => implode(' + ', $authentication),
			'credential_service_id' => $credentialEnabled
				? $this->profileRepository->getCredentialServiceId($id)
				: '',
			'usage_text' => implode(' + ', $usage),
			'enabled' => $enabled,
			'enabled_label' => $enabled ? 'enabled' : 'disabled',
			'token' => $token,
			'token_configured' => $token !== '',
			'token_configured_label' => $token !== '' ? 'configured' : 'missing',
			'tools' => $tools,
			'tool_count' => count($tools),
			'tool_text' => $toolText,
			'profile_json' => $this->encodePrettyJson($profile),
			'profile' => $profile
		];
	}

	/**
	 * @param mixed $sortPayload
	 * @return array<string,string>
	 */
	private function normalizeSort(mixed $sortPayload): array {
		$allowedKeys = [
			'profile_id',
			'label',
			'description',
			'type',
			'usage_text',
			'enabled_label',
			'token_configured_label',
			'tool_count',
			'tool_text'
		];

		$sort = [
			'key' => 'profile_id',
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

		$key = isset($first['key']) ? (string)$first['key'] : 'profile_id';
		if(!in_array($key, $allowedKeys, true)) {
			$key = 'profile_id';
		}

		$dir = isset($first['dir']) ? strtolower((string)$first['dir']) : 'asc';
		$dir = $dir === 'desc' ? 'desc' : 'asc';
		$type = $key === 'tool_count' ? 'int' : 'string';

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

		foreach(['enabled', 'internal_enabled', 'mcp_enabled'] as $key) {
			if(!array_key_exists($key, $filters) || $filters[$key] === null || $filters[$key] === '') {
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
				(string)($row['profile_id'] ?? ''),
				(string)($row['label'] ?? ''),
				(string)($row['description'] ?? ''),
				(string)($row['type'] ?? ''),
				(string)($row['usage_text'] ?? ''),
				(string)($row['enabled_label'] ?? ''),
				(string)($row['token_configured_label'] ?? ''),
				(string)($row['tool_text'] ?? ''),
				(string)($row['profile_json'] ?? '')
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
		if(isset($filters['enabled'])) {
			$enabled = $this->toBool($row['enabled'] ?? false) ? '1' : '0';

			if($enabled !== (string)$filters['enabled']) {
				return false;
			}
		}

		foreach(['internal_enabled', 'mcp_enabled'] as $key) {
			if(!isset($filters[$key])) continue;
			$value = $this->toBool($row[$key] ?? false) ? '1' : '0';
			if($value !== (string)$filters[$key]) return false;
		}

		return true;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows
	 * @param array<string,string> $sort
	 * @return array<int,array<string,mixed>>
	 */
	private function applySort(array $rows, array $sort): array {
		$key = $sort['key'] ?? 'profile_id';
		$dir = $sort['dir'] ?? 'asc';

		usort($rows, function(array $left, array $right) use ($key, $dir): int {
			if($key === 'tool_count') {
				$result = ((int)($left[$key] ?? 0)) <=> ((int)($right[$key] ?? 0));
			}
			else {
				$result = strcmp($this->toLower((string)($left[$key] ?? '')), $this->toLower((string)($right[$key] ?? '')));
			}

			if($result === 0) {
				$result = strcmp($this->toLower((string)($left['profile_id'] ?? '')), $this->toLower((string)($right['profile_id'] ?? '')));
			}

			return $dir === 'desc' ? -$result : $result;
		});

		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function listToolPresetOptions(): array {
		$group = $this->presetRepository->getPresets();

		if(!is_array($group)) {
			return [];
		}

		$options = [];

		foreach($group as $id => $settings) {
			if(!is_string($id) && !is_int($id)) {
				continue;
			}

			if(!is_array($settings)) {
				$settings = [];
			}

			$optionId = $this->normalizeTechnicalKey((string)($settings['id'] ?? $id));
			$capabilities = $this->normalizeStringArray($settings['capabilities'] ?? []);

			if($optionId === '' || !in_array('tool', $capabilities, true)) {
				continue;
			}

			$label = trim((string)($settings['label'] ?? ''));
			$type = $this->normalizeTechnicalKey((string)($settings['type'] ?? ''));
			$enabled = $this->toBool($settings['enabled'] ?? true);

			if($label === '') {
				$label = $optionId;
			}

			$options[] = [
				'id' => $optionId,
				'label' => $label,
				'type' => $type,
				'capabilities' => $capabilities,
				'capability_text' => implode(' + ', $capabilities),
				'enabled' => $enabled,
				'enabled_label' => $enabled ? 'enabled' : 'disabled'
			];
		}

		usort($options, function(array $left, array $right): int {
			$result = strcmp($this->toLower((string)($left['label'] ?? '')), $this->toLower((string)($right['label'] ?? '')));

			if($result !== 0) {
				return $result;
			}

			return strcmp($this->toLower((string)($left['id'] ?? '')), $this->toLower((string)($right['id'] ?? '')));
		});

		return $options;
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function listToolPresetOptionsById(): array {
		$map = [];

		foreach($this->listToolPresetOptions() as $option) {
			$id = (string)($option['id'] ?? '');

			if($id !== '') {
				$map[$id] = $option;
			}
		}

		return $map;
	}

	/**
	 * @param array<int,string> $tools
	 */
	private function buildToolText(array $tools): string {
		if($tools === []) {
			return '';
		}

		$options = $this->listToolPresetOptionsById();
		$labels = [];

		foreach($tools as $toolId) {
			$label = (string)($options[$toolId]['label'] ?? $toolId);

			if($label !== $toolId) {
				$labels[] = $label . ' (' . $toolId . ')';
			}
			else {
				$labels[] = $toolId;
			}
		}

		return implode(', ', $labels);
	}

	private function deriveProfileType(bool $internalEnabled, bool $mcpEnabled): string {
		if($internalEnabled && $mcpEnabled) return 'hybrid';
		if($mcpEnabled) return 'mcp';
		return 'internal';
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
	 * @return array<int,string>
	 */
	private function normalizeToolList(mixed $value): array {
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

			if($item === '' || in_array($item, $result, true)) {
				continue;
			}

			$result[] = $item;
		}

		return $result;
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

	private function toLower(string $value): string {
		if(function_exists('mb_strtolower')) {
			return mb_strtolower($value);
		}

		return strtolower($value);
	}
}

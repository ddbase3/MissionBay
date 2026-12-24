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
use Base3\CoreFoundation\ConfigValue\Api\IConfigValueResolver;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\AssistantFoundation\Api\IConnectionConfigurationService;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Connection\ConnectionConfig;
use Base3\MissionBay\Service\ConfigurationRecordExport;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\AssistantFoundation\Api\IConnectionDriverDefinition;
use InvalidArgumentException;
use RuntimeException;

final class ConnectionConfigDisplay implements IDisplay {

	private const SETTINGS_GROUP = 'connection';
	private const EXPORT_FIELDS = ['id' => 'id', 'name' => 'name', 'type' => 'type', 'driver' => 'driver', 'baseUrl' => 'base_url', 'auth' => 'auth', 'timeoutSeconds' => 'timeout_seconds', 'scope' => 'scope', 'enabled' => 'enabled', 'options' => 'options_json'];

	public function __construct(
		private readonly IMvcView $view,
		private readonly IRequest $request,
		private readonly ILinkTargetService $linkTargetService,
		private readonly IConnectionConfigurationService $connections,
		private readonly IAssetResolver $assetResolver,
		private readonly IClassMap $classMap,
		private readonly ITranslation $translation,
		private readonly IConfigValueResolver $configValueResolver,
		private readonly IAuthorizationService $settingsAuthorization
	) {}

	public static function getName(): string {
		return 'connectionconfigdisplay';
	}

	public function getHelp(): string {
		return 'Configure reusable technical connections for MissionBay services.';
	}

	public function setData($data) {
		// no-op
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\MissionBay\SettingsTab\ConnectionconfigSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		$out = strtolower((string)$out);

		if($out === 'export') {
			return $this->handleExport($final);
		}

		if($out === 'json') {
			if($final && !headers_sent()) {
				header('Content-Type: application/json; charset=utf-8');
				header('Cache-Control: no-store');
			}
			return $this->handleJson();
		}

		return $this->handleHtml();
	}

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/ConnectionConfigDisplay.php');

		$this->view->assign('instanceId', 'connectioncfg-' . uniqid());
		$this->view->assign('endpoint', $this->buildEndpointBase());
		$this->view->assign('resolve', fn(string $src): string => $this->assetResolver->resolve($src));
		$this->view->assign('drivers', $this->listDriverDefinitions());
		$this->view->assign('exportOptions', (new ConfigurationRecordExport($this->classMap, $this->translation))->getOptions(self::EXPORT_FIELDS));
		$this->view->assign('exportEndpoint', $this->linkTargetService->getLink(['name' => self::getName(), 'out' => 'export']));
		$this->view->assign('exportFilename', self::SETTINGS_GROUP);

		return $this->view->loadTemplate();
	}

	private function handleJson(): string {
		try {
			// The existing form-encoded API and the grid's JSON requests share one handler.
			$payload = array_replace($this->request->allRequest(), $this->request->getJsonBody());
			$action = strtolower(trim((string)($payload['action'] ?? '')));

			// Browser writes require a non-simple same-origin AJAX POST.
			// The host must not grant cross-origin access to this administration endpoint.
			if(in_array($action, ['save', 'remove'], true) && !$this->isSameOriginPost()) {
				http_response_code(403);
				return $this->jsonError($this->text('connection_request_denied'));
			}

			return match($action) {
				'list' => $this->jsonSuccess($this->buildListResponse($payload)),
				'save' => $this->jsonSuccess([
					'group' => self::SETTINGS_GROUP,
					'connection' => $this->saveConnection($payload)
				]),
				'remove' => $this->jsonSuccess([
					'group' => self::SETTINGS_GROUP,
					'id' => $this->removeConnection($payload)
				]),
				default => $this->jsonError($this->text('connection_invalid_request'))
			};
		}
		catch(InvalidArgumentException $e) {
			// Only explicitly defined validation messages are sent to the browser.
			return $this->jsonError($this->validationMessage($e->getMessage()));
		}
		catch(\Throwable $e) {
			// Resolver, provider and storage exceptions may contain secrets.
			return $this->jsonError($this->text('the_request_failed_please_try_again'));
		}
	}

	/**
	 * Lists the existing connection dataset. Infinite scroll requests a bounded
	 * slice of the complete filtered and sorted SettingsStore snapshot.
	 * Without page parameters the original complete list is returned.
	 *
	 * @param array<string,mixed> $payload
	 * @return array<string,mixed>
	 */
	private function buildListResponse(array $payload): array {
		$drivers = $this->listDriverDefinitionsByDriver();
		$rows = $this->listConnections($drivers);
		$rows = $this->filterAndSortConnections($rows, $payload);
		$total = count($rows);
		if(isset($payload['page'])) {
			$page = max(1, (int)$payload['page']);
			$pageSize = max(1, min(250, (int)($payload['pageSize'] ?? 50)));
			$rows = $page > (int)ceil($total / $pageSize) ? [] : array_slice($rows, ($page - 1) * $pageSize, $pageSize);
		}
		return [
			'group' => self::SETTINGS_GROUP,
			'drivers' => array_values($drivers),
			'connections' => $rows,
			'total' => $total,
			'configValueModes' => $this->configValueResolver->getModes(),
			'configValueModeSchemas' => $this->configValueResolver->getModeSchemas(),
			'configValueModeResolverNames' => $this->configValueResolver->getModeResolverNames()
		];
	}

	/**
	 * The same predicates and order are used for list and export.
	 */
	private function filterAndSortConnections(array $rows, array $payload): array {
		$search = trim((string)($payload['search'] ?? ''));
		$filters = is_array($payload['filters'] ?? null) ? $payload['filters'] : [];
		$searchKeys = ['name', 'id', 'driverLabel', 'driver', 'type', 'baseUrl', 'authType', 'authHeaderName', 'authSecretMode', 'authSecretSummary', 'scope', 'timeoutSeconds'];
		$rows = array_values(array_filter($rows, function(array $row) use ($search, $filters, $searchKeys): bool {
			foreach(['driver', 'authType'] as $field) {
				if(isset($filters[$field]) && $filters[$field] !== '' && (string)$row[$field] !== (string)$filters[$field]) return false;
			}
			if(isset($filters['enabled']) && $filters['enabled'] !== '' && $row['enabled'] !== $this->normalizeBool($filters['enabled'])) return false;
			if(isset($filters['fixed']) && $filters['fixed'] !== '' && $row['fixed'] !== $this->normalizeBool($filters['fixed'])) return false;
			if($search === '') return true;
			foreach($searchKeys as $key) {
				if(stripos((string)$row[$key], $search) !== false) return true;
			}
			return false;
		}));
		$sortKey = (string)($payload['sort'] ?? 'name');
		if(!in_array($sortKey, [...$searchKeys, 'enabled', 'fixed'], true)) $sortKey = 'name';
		$direction = ($payload['direction'] ?? 'asc') === 'desc' ? -1 : 1;
		usort($rows, static function(array $a, array $b) use ($sortKey, $direction): int {
			$cmp = in_array($sortKey, ['timeoutSeconds', 'enabled', 'fixed'], true)
				? ((int)$a[$sortKey] <=> (int)$b[$sortKey])
				: strcasecmp((string)$a[$sortKey], (string)$b[$sortKey]);
			return $direction * ($cmp ?: strcmp((string)$a['id'], (string)$b['id']));
		});
		return $rows;
	}

	private function isSameOriginPost(): bool {
		return ConfigurationRecordExport::isSameOriginPost($this->request);
	}

	/**
	 * Export the authorized connection inventory with its own safe authentication projection.
	 */
	private function handleExport(bool $final): string {
		if(!$this->isSameOriginPost()) {
			http_response_code(403);
			return $this->text('connection_request_denied');
		}
		$drivers = [];
		return (new ConfigurationRecordExport($this->classMap, $this->translation))->render(
			$this->request->getJsonBody(), self::EXPORT_FIELDS, 'id', self::SETTINGS_GROUP,
			function(string $scope, array $payload) use (&$drivers): array {
				$drivers = $this->listDriverDefinitionsByDriver();
				if($scope !== 'filtered') unset($payload['search'], $payload['filters']);
				return $this->filterAndSortConnections($this->listConnections($drivers), $payload);
			},
			static function(array $row, array $fields) use (&$drivers): array {
				$record = array_intersect_key($row, self::EXPORT_FIELDS);
				$auth = ['type' => $row['authType']];
				if($row['authHeaderName'] !== '') $auth['headerName'] = $row['authHeaderName'];
				$mode = $row['authSecretMode'];
				if($row['authType'] !== 'none' && $mode !== '') {
					// Only verified reference fields may leave this boundary. Never resolve a reference.
					$referenceFields = match($mode) {
						'env' => ['name'],
						'configuration', 'config' => ['group', 'section', 'key'],
						'file' => ['path', 'trim'],
						default => []
					};
					$secret = ['mode' => $mode] + array_intersect_key($row['authSecretConfig'], array_fill_keys($referenceFields, true));
					if($referenceFields === []) $secret['configured'] = $row['authSecretConfigured'];
					$auth['secret'] = $secret;
				}
				$record['auth'] = $auth;
				// A connection URL must not export embedded authentication or query parameters.
				if(str_contains($row['baseUrl'], '@') || str_contains($row['baseUrl'], '?') || str_contains($row['baseUrl'], '#')) $record['baseUrl'] = '***REDACTED***';
				if(in_array('options', $fields, true)) {
					$schema = $drivers[$row['driver']]['configSchema'] ?? [];
					if($row['options'] !== [] && $schema === []) throw new InvalidArgumentException('Connection driver schema unavailable.');
					$record['options'] = ConfigurationRecordExport::redactOptions($row['options'], $schema);
				}
				return $record;
			},
			$final
		);
	}

	/**
	 * @param array<string,array<string,mixed>> $drivers
	 * @return array<int,array<string,mixed>>
	 */
	private function listConnections(array $drivers): array {
		$group = $this->connections->getConnections();
		$rows = [];

		foreach($group as $id => $settings) {
			if(!is_string($id) || $id === '' || !is_array($settings)) {
				continue;
			}

			$config = ConnectionConfig::fromSettings($id, $settings);
			$row = $config->toDisplayArray();
			$row['fixed'] = ($settings['fixed'] ?? false) === true;
			$row['editable'] = !$row['fixed'] || ($settings['editable'] ?? false) === true;

			$row['driverLabel'] = (string)($drivers[$config->getDriver()]['label'] ?? $config->getDriver());
			$row['driverType'] = (string)($drivers[$config->getDriver()]['type'] ?? $row['type']);

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function listDriverDefinitions(): array {
		return array_values($this->listDriverDefinitionsByDriver());
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function listDriverDefinitionsByDriver(): array {
		$instances = $this->classMap->getInstancesByInterface(IConnectionDriverDefinition::class);
		$rows = [];

		foreach($instances as $instance) {
			if(!$instance instanceof IConnectionDriverDefinition) {
				continue;
			}

			$driver = $this->normalizeKey($instance->getDriver());

			if($driver === '') {
				continue;
			}

			if(isset($rows[$driver])) throw new RuntimeException('Duplicate connection driver definition: ' . $driver);

			$rows[$driver] = [
				'name' => $instance::getName(),
				'driver' => $driver,
				'label' => $instance->getLabel(),
				'type' => $instance->getConnectionType(),
				'configSchema' => $instance->getConfigSchema(),
				'defaultConfig' => $instance->getDefaultConfig(),
				'healthCheckSchema' => $instance->getHealthCheckSchema()
			];
		}

		uasort($rows, static fn(array $a, array $b): int => strcasecmp($a['label'], $b['label']));
		return $rows;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function saveConnection(array $payload): array {
		$id = $this->normalizeKey((string)($payload['id'] ?? ''));
		$name = trim((string)($payload['name'] ?? ''));
		$driver = $this->normalizeKey((string)($payload['driver'] ?? ''));
		$type = $this->normalizeKey((string)($payload['type'] ?? ''));
		$baseUrl = trim((string)($payload['baseUrl'] ?? ''));
		$authType = $this->normalizeAuthType((string)($payload['authType'] ?? 'none'));
		$authHeaderName = trim((string)($payload['authHeaderName'] ?? ''));
		$timeoutSeconds = $this->readPositiveInt($payload, 'timeoutSeconds', 60);
		$scope = $this->normalizeKey((string)($payload['scope'] ?? 'global'));
		$enabled = $this->normalizeBool(($payload['enabled'] ?? 0));
		$options = $this->readOptions($payload);

		if($id === '') {
			throw new InvalidArgumentException('connection_id_name_driver_and_type_are_required');
		}

		if($name === '') {
			throw new InvalidArgumentException('connection_id_name_driver_and_type_are_required');
		}

		if($driver === '') {
			throw new InvalidArgumentException('connection_id_name_driver_and_type_are_required');
		}

		$driverDefinition = $this->listDriverDefinitionsByDriver()[$driver] ?? null;

		if(is_array($driverDefinition)) {
			$type = $this->normalizeKey((string)($driverDefinition['type'] ?? $type));
		}

		if($type === '') {
			throw new InvalidArgumentException('connection_id_name_driver_and_type_are_required');
		}

		if($baseUrl === '' && $type === 'http') {
			throw new InvalidArgumentException('base_url_is_required_for_http_connections');
		}

		if($authType === 'none') {
			$authHeaderName = '';
		}

		if($scope === '') {
			$scope = 'global';
		}

		$authSecretConfig = $this->readAuthSecretConfig($payload, $id, $authType);

		$config = ConnectionConfig::createWithAuthSecretConfig(
			$id,
			$name,
			$type,
			$driver,
			$baseUrl,
			$authType,
			$authSecretConfig,
			$timeoutSeconds,
			$scope,
			$enabled,
			$options,
			$authHeaderName
		);

		$this->connections->saveConnection($id, $config->toSettings(), isset($payload['creating']) ? $this->normalizeBool($payload['creating']) : null);
		$settings = $this->connections->getConnection($id);
		$row = ConnectionConfig::fromSettings($id, $settings)->toDisplayArray();
		$row['fixed'] = ($settings['fixed'] ?? false) === true;
		$row['editable'] = !$row['fixed'] || ($settings['editable'] ?? false) === true;
		return $row;
	}

	private function removeConnection(array $payload): string {
		$id = $this->normalizeKey((string)($payload['id'] ?? ''));

		if($id === '') {
			throw new InvalidArgumentException('connection_id_name_driver_and_type_are_required');
		}

		$this->connections->deleteConnection($id);

		return $id;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function readOptions(array $payload): array {
		$raw = trim((string)($payload['options'] ?? ''));

		if($raw === '') {
			return [];
		}

		$decoded = json_decode($raw, true);

		if(!is_array($decoded)) {
			throw new InvalidArgumentException('options_must_be_a_json_object');
		}

		return $decoded;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function readAuthSecretConfig(array $payload, string $id, string $authType): array {
		if($authType === 'none') {
			return [];
		}

		$secretConfig = $this->readAuthSecretConfigJson($payload);

		if($secretConfig !== null) {
			if($this->shouldKeepExistingSecret($payload, $secretConfig)) {
				return $this->readExistingAuthSecretConfig($id, 'fixed');
			}

			$this->assertAuthSecretConfig($secretConfig);

			return $secretConfig;
		}

		if($this->normalizeBool(($payload['keepSecret'] ?? 0))) {
			return $this->readExistingAuthSecretConfig($id);
		}

		$legacySecretMode = $this->normalizeSecretMode((string)($payload['secretMode'] ?? 'fixed'));
		$legacySecretValue = trim((string)($payload['secretValue'] ?? ''));

		if($legacySecretValue === '') {
			throw new InvalidArgumentException('connection_secret_required');
		}

		if($legacySecretMode === 'env') {
			return [
				'mode' => 'env',
				'name' => $legacySecretValue
			];
		}

		return [
			'mode' => 'fixed',
			'value' => $legacySecretValue
		];
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private function readAuthSecretConfigJson(array $payload): ?array {
		$raw = ($payload['secretConfig'] ?? null);

		if($raw === null || $raw === '') {
			return null;
		}

		if(is_array($raw)) {
			return $raw;
		}

		$raw = trim((string)$raw);

		if($raw === '') {
			return null;
		}

		$decoded = json_decode($raw, true);

		if(!is_array($decoded)) {
			throw new InvalidArgumentException('secret_payload_must_be_a_json_object');
		}

		return $decoded;
	}

	/**
	 * @param array<string,mixed> $secretConfig
	 */
	private function shouldKeepExistingSecret(array $payload, array $secretConfig): bool {
		$mode = $this->normalizeKey((string)($secretConfig['mode'] ?? ''));
		if($mode !== 'fixed' || trim((string)($secretConfig['value'] ?? '')) !== '') return false;
		return $this->normalizeBool($payload['keepSecret'] ?? 0) || $this->normalizeBool($secretConfig['configured'] ?? false);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function readExistingAuthSecretConfig(string $id, ?string $mode = null): array {
		$settings = $this->connections->getConnection($id) ?? [];

		if($settings === [] || !is_array($settings)) {
			throw new InvalidArgumentException('connection_keep_secret_unavailable');
		}

		$config = ConnectionConfig::fromSettings($id, $settings);
		$secretConfig = $config->getAuthSecretConfig();

		if(!$config->hasAuthSecret() || ($mode !== null && $config->getAuthSecretMode() !== $mode)) {
			throw new InvalidArgumentException('connection_keep_secret_unavailable');
		}

		return $secretConfig;
	}

	/**
	 * @param array<string,mixed> $secretConfig
	 */
	private function assertAuthSecretConfig(array $secretConfig): void {
		$mode = $this->normalizeKey((string)($secretConfig['mode'] ?? ''));

		if($mode === '') {
			throw new InvalidArgumentException('connection_secret_required');
		}

		$schema = $this->configValueResolver->getModeSchema($mode);

		if(is_array($schema)) {
			$this->assertRequiredSecretFields($secretConfig, $schema);
			return;
		}

		if(count($secretConfig) <= 1) {
			throw new InvalidArgumentException('connection_secret_required');
		}
	}

	/**
	 * @param array<string,mixed> $secretConfig
	 * @param array<string,mixed> $schema
	 */
	private function assertRequiredSecretFields(array $secretConfig, array $schema): void {
		$required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

		foreach($required as $field) {
			if(!is_string($field) || trim($field) === '') {
				continue;
			}

			if(!array_key_exists($field, $secretConfig) || $secretConfig[$field] === null || (is_string($secretConfig[$field]) && trim($secretConfig[$field]) === '')) {
				throw new InvalidArgumentException('connection_secret_required');
			}
		}
	}

	private function readPositiveInt(array $payload, string $key, int $default): int {
		$value = trim((string)($payload[$key] ?? ''));

		if($value === '') {
			return $default;
		}

		if(!ctype_digit($value)) {
			throw new InvalidArgumentException('connection_timeout_invalid');
		}

		$value = (int)$value;

		return $value > 0 ? $value : $default;
	}

	private function normalizeKey(string $value): string {
		$value = strtolower(trim($value));
		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}

	private function normalizeAuthType(string $value): string {
		$value = $this->normalizeKey($value);

		if(in_array($value, ['none', 'bearer', 'api-key', 'basic'], true)) {
			return $value;
		}

		return 'none';
	}

	private function normalizeSecretMode(string $value): string {
		$value = $this->normalizeKey($value);

		if(in_array($value, ['fixed', 'env'], true)) {
			return $value;
		}

		return 'fixed';
	}

	private function normalizeBool(mixed $value): bool {
		if(is_bool($value)) {
			return $value;
		}

		if(is_int($value)) {
			return $value !== 0;
		}

		$value = strtolower(trim((string)$value));

		return in_array($value, ['1', 'true', 'yes', 'on'], true);
	}

	private function text(string $key): string {
		return $this->translation->translate('Administration', 'missionbay_admin', $key);
	}

	private function validationMessage(string $key): string {
		return $this->text(in_array($key, [
			'connection_id_name_driver_and_type_are_required', 'base_url_is_required_for_http_connections',
			'options_must_be_a_json_object', 'secret_payload_must_be_a_json_object', 'connection_secret_required',
			'connection_keep_secret_unavailable', 'connection_timeout_invalid', 'connection_id_conflict', 'configuration_fixed_readonly'
		], true) ? $key : 'the_request_failed_please_try_again');
	}

	private function buildEndpointBase(): string {
		return $this->linkTargetService->getLink(
			[
				'name' => self::getName()
			],
			[
				'out' => 'json'
			]
		);
	}

	/**
	 * @param array<string,mixed> $data
	 */
	private function jsonSuccess(array $data): string {
		return (string)json_encode([
			'status' => 'ok',
			'timestamp' => gmdate('c'),
			'data' => $data
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	private function jsonError(string $message): string {
		return (string)json_encode([
			'status' => 'error',
			'timestamp' => gmdate('c'),
			'message' => $message
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}
}

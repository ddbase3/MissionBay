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

use Base3\AssistantFoundation\Api\IConnectionConfigurationService;
use Base3\CoreFoundation\Usermanager\Permission;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\AssistantFoundation\Api\IAiServiceTester;
use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\AssistantFoundation\Api\IServiceConfigurationService;
use Base3\MissionBay\Connection\ConnectionConfig;
use Base3\MissionBay\Service\ConfiguredServiceTestService;
use Base3\MissionBay\Service\ServiceConfig;
use RuntimeException;

abstract class AbstractServiceConfigDisplay implements IDisplay {

	public function __construct(
		protected readonly IMvcView $view,
		protected readonly IRequest $request,
		protected readonly ILinkTargetService $linkTargetService,
		protected readonly IServiceConfigurationService $services,
		protected readonly IClassMap $classMap,
		private readonly IAuthorizationService $settingsAuthorization,
		protected readonly IConnectionConfigurationService $connections
	) {}

	abstract public static function getName(): string;

	/**
	 * Returns the feature owned by the concrete settings entry.
	 */
	abstract protected function settingsTabFeatureName(): string;

	abstract protected function getSettingsGroup(): string;

	abstract protected function getConnectionGroup(): string;

	abstract protected function getServiceType(): string;

	abstract protected function getTemplate(): string;

	abstract protected function getInstancePrefix(): string;

	abstract protected function getListDataKey(): string;

	abstract protected function getSingleDataKey(): string;

	abstract protected function getMissingIdMessage(): string;

	abstract protected function getMissingNameMessage(): string;

	abstract protected function getMissingDriverMessage(): string;

	abstract protected function getUnknownDriverMessage(string $driver): string;

	abstract protected function getMissingModelMessage(): string;

	/**
	 * @param array<string,mixed> $options
	 * @return array<string,mixed>
	 */
	abstract protected function readSpecificOptions(array $options): array;

	/**
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	abstract protected function expandSpecificDisplayOptions(array $row): array;

	/**
	 * Allows concrete service config displays to decide whether a model is required.
	 *
	 * Default remains strict to preserve existing behavior for all service types.
	 *
	 * @param array<string,mixed> $driverDefinition
	 */
	protected function isModelRequiredForDriver(string $driver, array $driverDefinition): bool {
		return true;
	}

	public function setData($data) {
		// no-op
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', $this->settingsTabFeatureName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		$out = strtolower((string)$out);

		if($out === 'export') {
			return $this->handleExport($final);
		}

		if($out === 'json') {
			return $this->handleJson();
		}

		return $this->handleHtml();
	}

	abstract protected function serviceErrorMessage(\Throwable $error): string;

	/**
	 * Export from this already authorized display, without list pagination.
	 */
	abstract protected function handleExport(bool $final): string;

	protected function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate($this->getTemplate());

		$this->view->assign('instanceId', $this->getInstancePrefix() . '-' . uniqid());
		$this->view->assign('endpoint', $this->buildEndpointBase());
		$this->view->assign('configGroup', $this->getSettingsGroup());
		$this->view->assign('connectionGroup', $this->getConnectionGroup());

		return $this->view->loadTemplate();
	}

	protected function handleJson(): string {
		$action = strtolower(trim((string)$this->request->request('action', '')));

		try {
			return match($action) {
				'list' => $this->jsonSuccess($this->buildListResponse()),
				'save' => $this->jsonSuccess([
					'group' => $this->getSettingsGroup(),
					$this->getSingleDataKey() => $this->saveService()
				]),
				'test' => $this->jsonSuccess([
					'group' => $this->getSettingsGroup(),
					'test' => $this->testService()
				]),
				'remove' => $this->jsonSuccess([
					'group' => $this->getSettingsGroup(),
					'id' => $this->removeService()
				]),
				default => $this->jsonError("Unknown action '$action'. Use: list|save|test|remove"),
			};
		}
		catch(\Throwable $e) {
			return $this->jsonError($this->serviceErrorMessage($e));
		}
	}

	/**
	 * Existing full-list response, with an optional bounded grid slice. Search,
	 * filters and sorting apply to the complete SettingsStore list before slicing.
	 * The original response and ordering are unchanged without a page parameter.
	 *
	 * @return array<string,mixed>
	 */
	protected function buildListResponse(): array {
		$data = [
			'group' => $this->getSettingsGroup(),
			'connectionGroup' => $this->getConnectionGroup(),
			'drivers' => $this->listDriverDefinitions(),
			'connections' => $this->listConnections(),
			$this->getListDataKey() => $this->listServices()
		];

		if($this->request->request('page', null) === null) {
			return $data;
		}

		$rows = $this->filterAndSortServices($data[$this->getListDataKey()], [
			'search' => $this->request->request('search', ''),
			'filters' => $this->request->request('filters', []),
			'sort' => $this->request->request('sort', 'name'),
			'direction' => $this->request->request('direction', 'asc')
		]);
		$total = count($rows);
		$page = max(1, (int)$this->request->request('page', 1));
		$pageSize = max(1, min(200, (int)$this->request->request('pageSize', 50)));
		$data[$this->getListDataKey()] = $page > (int)ceil($total / $pageSize) ? [] : array_slice($rows, ($page - 1) * $pageSize, $pageSize);
		$data['total'] = $total;
		return $data;
	}

	/**
	 * Apply the existing grid predicates and order to the complete service inventory.
	 */
	protected function filterAndSortServices(array $rows, array $payload): array {
		$fields = ['id', 'name', 'connection', 'connectionName', 'connectionType', 'driver', 'driverLabel', 'model'];
		$numeric = $this->getGridNumericFields();
		$searchFields = [...$fields, ...$numeric, ...$this->getGridTextFields()];
		$search = trim((string)($payload['search'] ?? ''));
		$filters = ($payload['filters'] ?? []);
		$filters = is_array($filters) ? $filters : [];
		$rows = array_values(array_filter($rows, static function(array $row) use ($filters, $search, $searchFields): bool {
			foreach(['driver', 'connection'] as $key) {
				if(isset($filters[$key]) && $filters[$key] !== '' && (string)($row[$key] ?? '') !== (string)$filters[$key]) return false;
			}
			if(isset($filters['fixed']) && $filters['fixed'] !== '' && (string)(int)$row['fixed'] !== (string)$filters['fixed']) return false;
			$status = !$row['enabled'] ? 'disabled' : (!$row['connectionEnabled'] ? 'connection_off' : 'enabled');
			if(isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== $status) return false;
			if($search === '') return true;
			foreach($searchFields as $key) {
				if(stripos((string)($row[$key] ?? ''), $search) !== false) return true;
			}
			return false;
		}));
		$sort = (string)($payload['sort'] ?? 'name');
		if(!in_array($sort, [...$searchFields, 'enabled', 'connectionEnabled', 'fixed'], true)) $sort = 'name';
		$direction = ($payload['direction'] ?? 'asc') === 'desc' ? -1 : 1;
		usort($rows, static function(array $a, array $b) use ($sort, $direction, $numeric): int {
			$left = $a[$sort] ?? '';
			$right = $b[$sort] ?? '';
			if(in_array($sort, $numeric, true)) {
				$cmp = ($left === '' || $right === '') ? (($left !== '') <=> ($right !== '')) : ((float)$left <=> (float)$right);
			} elseif(in_array($sort, ['enabled', 'connectionEnabled', 'fixed'], true)) {
				$cmp = (int)$left <=> (int)$right;
			} else {
				$cmp = strcasecmp((string)$left, (string)$right);
			}
			return $direction * ($cmp ?: strcmp((string)$a['id'], (string)$b['id']));
		});
		return $rows;
	}

	/**
	 * Numeric display fields which may be searched and sorted by the grid.
	 * Concrete displays expose only their own expanded option fields.
	 *
	 * @return list<string>
	 */
	protected function getGridNumericFields(): array {
		return [];
	}

	/**
	 * Additional textual display fields which may be searched and sorted.
	 *
	 * @return list<string>
	 */
	protected function getGridTextFields(): array {
		return [];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	protected function listServices(): array {
		$group = $this->services->getServices($this->getSettingsGroup());
		$connections = $this->listConnectionsById();
		$drivers = $this->listDriverDefinitionsByDriver();
		$rows = [];

		foreach($group as $id => $settings) {
			if(!is_string($id) || $id === '' || !is_array($settings)) {
				continue;
			}

			$config = ServiceConfig::fromSettings($id, $settings);

			if($config->getServiceType() !== $this->getServiceType()) {
				continue;
			}

			$row = $config->toDisplayArray();
			$row['fixed'] = ($settings['fixed'] ?? false) === true;
			$row['editable'] = ($settings['editable'] ?? true) === true;
			$connectionId = $config->getConnectionId();
			$driver = $config->getDriver();

			$row['connectionName'] = (string)($connections[$connectionId]['name'] ?? '');
			$row['connectionType'] = (string)($connections[$connectionId]['type'] ?? '');
			$row['connectionEnabled'] = (bool)($connections[$connectionId]['enabled'] ?? false);
			$row['driverLabel'] = (string)($drivers[$driver]['label'] ?? $driver);

			$rows[] = $this->expandSpecificDisplayOptions($row);
		}

		usort($rows, function(array $a, array $b): int {
			$aSort = trim((string)($a['name'] ?? ''));
			$bSort = trim((string)($b['name'] ?? ''));

			if($aSort === '') {
				$aSort = (string)($a['id'] ?? '');
			}

			if($bSort === '') {
				$bSort = (string)($b['id'] ?? '');
			}

			$cmp = strcasecmp($aSort, $bSort);
			if($cmp !== 0) {
				return $cmp;
			}

			return strcasecmp((string)($a['id'] ?? ''), (string)($b['id'] ?? ''));
		});

		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	protected function listConnections(): array {
		$rows = array_values($this->listConnectionsById());

		usort($rows, function(array $a, array $b): int {
			return strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
		});

		return $rows;
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function listConnectionsById(): array {
		$group = $this->connections->getConnections();
		$rows = [];

		foreach($group as $id => $settings) {
			if(!is_string($id) || $id === '' || !is_array($settings)) {
				continue;
			}

			$config = ConnectionConfig::fromSettings($id, $settings);
			$row = $config->toDisplayArray();
			$rows[(string)$row['id']] = $row;
		}

		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	protected function listDriverDefinitions(): array {
		$rows = array_values($this->listDriverDefinitionsByDriver());

		usort($rows, function(array $a, array $b): int {
			return strcasecmp((string)($a['label'] ?? ''), (string)($b['label'] ?? ''));
		});

		return $rows;
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function listDriverDefinitionsByDriver(): array {
		$instances = $this->classMap->getInstancesByInterface(IServiceDriverDefinition::class);
		$rows = [];

		foreach($instances as $instance) {
			if(!$instance instanceof IServiceDriverDefinition) {
				continue;
			}

			if($instance->getServiceType() !== $this->getServiceType()) {
				continue;
			}

			$driver = $this->normalizeKey($instance->getDriver());

			if($driver === '') {
				continue;
			}

			$rows[$driver] = [
				'name' => $instance::getName(),
				'driver' => $driver,
				'serviceType' => $instance->getServiceType(),
				'label' => $instance->getLabel(),
				'requiresConnection' => $instance->requiresConnection(),
				'supportedConnectionTypes' => $instance->getSupportedConnectionTypes(),
				'implementationInterface' => $instance->getImplementationInterface(),
				'implementationName' => $instance->getImplementationName(),
				'configSchema' => $instance->getConfigSchema(),
				'defaultConfig' => $instance->getDefaultConfig()
			];
		}

		return $rows;
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function saveService(): array {
		$config = $this->buildServiceConfigFromRequest();

		$creating = $this->request->request('creating', null);
		$this->services->saveService($this->getSettingsGroup(), $config->getId(), $config->toSettings(), $creating === null ? null : $this->normalizeBool($creating));

		return $this->expandSpecificDisplayOptions($config->toDisplayArray());
	}

	protected function buildServiceConfigFromRequest(): ServiceConfig {
		$id = $this->normalizeKey((string)$this->request->request('id', ''));
		$name = trim((string)$this->request->request('name', ''));
		$connection = $this->normalizeKey((string)$this->request->request('connection', ''));
		$driver = $this->normalizeKey((string)$this->request->request('driver', ''));
		$model = trim((string)$this->request->request('model', ''));
		$enabled = $this->normalizeBool($this->request->request('enabled', 0));
		$options = $this->readSpecificOptions($this->readOptions());

		if($id === '') {
			throw new RuntimeException($this->getMissingIdMessage());
		}

		if($name === '') {
			throw new RuntimeException($this->getMissingNameMessage());
		}

		if($connection === '') {
			throw new RuntimeException('Missing connection.');
		}

		$connectionSettings = $this->connections->getConnection($connection);
		if($connectionSettings === null) {
			throw new RuntimeException('Connection not found: ' . $connection);
		}

		if($driver === '') {
			throw new RuntimeException($this->getMissingDriverMessage());
		}

		$drivers = $this->listDriverDefinitionsByDriver();

		if(!isset($drivers[$driver])) {
			throw new RuntimeException($this->getUnknownDriverMessage($driver));
		}

		if($model === '' && $this->isModelRequiredForDriver($driver, $drivers[$driver])) {
			throw new RuntimeException($this->getMissingModelMessage());
		}

		$connectionConfig = ConnectionConfig::fromSettings(
			$connection,
			$connectionSettings
		);

		$connectionData = $connectionConfig->toDisplayArray();
		$connectionType = (string)($connectionData['type'] ?? '');
		$supportedConnectionTypes = $drivers[$driver]['supportedConnectionTypes'] ?? [];

		if(is_array($supportedConnectionTypes) && $supportedConnectionTypes !== [] && !in_array($connectionType, $supportedConnectionTypes, true)) {
			throw new RuntimeException('Connection type "' . $connectionType . '" is not supported by driver "' . $driver . '".');
		}

		return new ServiceConfig(
			$id,
			$name,
			$this->getServiceType(),
			$connection,
			$driver,
			$model,
			$enabled,
			$options
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function testService(): array {
		$config = $this->buildServiceConfigFromRequest();
		if ($this->services->isFixed($this->getSettingsGroup(), $config->getId())) {
			$stored = $this->services->getService($this->getSettingsGroup(), $config->getId());
			if ($stored === null || !($stored['editable'] ?? false)) {
				throw new \InvalidArgumentException('configuration_fixed_readonly');
			}
		}
		$testers = $this->classMap->getInstancesByInterface(IAiServiceTester::class);

		foreach($testers as $tester) {
			if(!$tester instanceof IAiServiceTester) {
				continue;
			}

			if($tester::getType() !== ConfiguredServiceTestService::getType()) {
				continue;
			}

			return $tester->test([
				'id' => $config->getId(),
				'settings' => $config->toSettings()
			]);
		}

		throw new RuntimeException('Configured service tester is not available.');
	}

	protected function removeService(): string {
		$id = $this->normalizeKey((string)$this->request->request('id', ''));

		if($id === '') {
			throw new RuntimeException($this->getMissingIdMessage());
		}

		$this->services->deleteService($this->getSettingsGroup(), $id);

		return $id;
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function readOptions(): array {
		$raw = trim((string)$this->request->request('options', ''));

		if($raw === '') {
			return [];
		}

		$decoded = json_decode($raw, true);

		if(!is_array($decoded)) {
			throw new RuntimeException('Options must be a valid JSON object.');
		}

		foreach(array_keys($decoded) as $key) {
			if(is_string($key) && ServiceConfig::isConnectionOwnedOptionKey($key)) {
				throw new RuntimeException(
					'Connection option "' . $key . '" must be configured on the referenced connection.'
				);
			}
		}

		return $decoded;
	}

	protected function readOptionalFloat(string $key, string $label): ?float {
		$value = trim((string)$this->request->request($key, ''));

		if($value === '') {
			return null;
		}

		if(!is_numeric($value)) {
			throw new RuntimeException($label . ' must be numeric.');
		}

		return (float)$value;
	}

	protected function readOptionalInt(string $key, string $label): ?int {
		$value = trim((string)$this->request->request($key, ''));

		if($value === '') {
			return null;
		}

		if(!ctype_digit($value)) {
			throw new RuntimeException($label . ' must be a positive integer.');
		}

		return (int)$value;
	}

	protected function normalizeNullableNumber(mixed $value): string {
		if($value === null || $value === '') {
			return '';
		}

		if(!is_numeric($value)) {
			return '';
		}

		return (string)$value;
	}

	protected function normalizeKey(string $value): string {
		$value = strtolower(trim($value));
		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}

	protected function normalizeBool(mixed $value): bool {
		if(is_bool($value)) {
			return $value;
		}

		$value = strtolower(trim((string)$value));

		return in_array($value, ['1', 'true', 'yes', 'on'], true);
	}

	protected function buildEndpointBase(): string {
		// Resolve the fixed GET list action through the host link service.
		// IRequest gives the existing POST actions precedence over GET.
		return $this->linkTargetService->getLink(
			[
				'name' => static::getName()
			],
			[
				'out' => 'json',
				'action' => 'list'
			]
		);
	}

	/**
	 * @param array<string,mixed> $data
	 */
	protected function jsonSuccess(array $data): string {
		return (string)json_encode([
			'status' => 'ok',
			'timestamp' => gmdate('c'),
			'data' => $data
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	protected function jsonError(string $message): string {
		return (string)json_encode([
			'status' => 'error',
			'timestamp' => gmdate('c'),
			'message' => $message
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}
}

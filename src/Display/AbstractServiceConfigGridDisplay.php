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
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\AssistantFoundation\Api\IServiceConfigurationService;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Service\ConfigurationRecordExport;
use Base3\MissionBay\Service\ServiceConfig;

/**
 * Shared presentation and request boundary for ModularGrid service editors.
 */
abstract class AbstractServiceConfigGridDisplay extends AbstractServiceConfigDisplay {

	private const EXPORT_FIELDS = ['id' => 'id', 'name' => 'name', 'serviceType' => 'type', 'connection' => 'connection', 'driver' => 'driver', 'model' => 'model', 'enabled' => 'enabled', 'options' => 'options_json'];

	public function __construct(
		IMvcView $view,
		IRequest $request,
		ILinkTargetService $linkTargetService,
		IServiceConfigurationService $services,
		IClassMap $classMap,
		IAuthorizationService $settingsAuthorization,
		private readonly IAssetResolver $assetResolver,
		protected readonly ITranslation $translation,
		IConnectionConfigurationService $connections
	) {
		parent::__construct($view, $request, $linkTargetService, $services, $classMap, $settingsAuthorization, $connections);
	}

	protected function serviceErrorMessage(\Throwable $error): string {
		return in_array($error->getMessage(), ['service_id_conflict', 'configuration_fixed_readonly'], true)
			? $this->translation->translate('Administration', 'missionbay_admin', $error->getMessage())
			: 'Exception: ' . $error->getMessage();
	}

	protected function handleHtml(): string {
		$this->view->assign('resolve', fn(string $src): string => $this->assetResolver->resolve($src));
		$this->view->assign('drivers', $this->listDriverDefinitions());
		$this->view->assign('connections', $this->listConnections());
		$this->view->assign('exportOptions', (new ConfigurationRecordExport($this->classMap, $this->translation))->getOptions(self::EXPORT_FIELDS));
		$this->view->assign('exportEndpoint', $this->linkTargetService->getLink(['name' => static::getName(), 'out' => 'export']));
		$this->view->assign('exportFilename', $this->getSettingsGroup());
		return parent::handleHtml();
	}

	protected function handleExport(bool $final): string {
		if(!$this->isSameOriginPost()) {
			http_response_code(403);
			return $this->translation->translate('Administration', 'missionbay_admin', 'service_request_denied');
		}
		$drivers = [];
		return (new ConfigurationRecordExport($this->classMap, $this->translation))->render(
			$this->request->getJsonBody(), self::EXPORT_FIELDS, 'id', $this->getSettingsGroup(),
			function(string $scope, array $payload) use (&$drivers): array {
				$drivers = $this->listDriverDefinitionsByDriver();
				if($scope !== 'filtered') {
					unset($payload['search'], $payload['filters']);
				}
				return $this->filterAndSortServices($this->listServices(), $payload);
			},
			static function(array $row, array $fields) use (&$drivers): array {
				$record = ServiceConfig::fromSettings($row['id'], $row)->toSettings();
				if(in_array('options', $fields, true)) {
					$schema = $drivers[$row['driver']]['configSchema'] ?? [];
					if($record['options'] !== [] && $schema === []) throw new \InvalidArgumentException('Driver schema unavailable.');
					$record['options'] = ConfigurationRecordExport::redactOptions($record['options'], $schema);
				}
				return $record;
			},
			$final
		);
	}

	private function isSameOriginPost(): bool {
		return ConfigurationRecordExport::isSameOriginPost($this->request);
	}

	protected function handleJson(): string {
		if(!headers_sent()) {
			header('Content-Type: application/json; charset=utf-8');
			header('Cache-Control: no-store');
		}
		$action = strtolower(trim((string)$this->request->request('action', '')));
		// Grid service editors use the same non-simple, same-origin POST contract as Connections.
		if(in_array($action, ['save', 'test', 'remove'], true) && !$this->isSameOriginPost()) {
			http_response_code(403);
			return $this->jsonError($this->translation->translate('Administration', 'missionbay_admin', 'service_request_denied'));
		}
		return parent::handleJson();
	}
}

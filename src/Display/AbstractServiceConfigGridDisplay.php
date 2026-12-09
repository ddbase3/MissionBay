<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/

namespace Base3\MissionBay\Display;

use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use Base3\CoreFoundation\Translation\Api\ITranslation;

/** Shared presentation and request boundary for ModularGrid service editors. */
abstract class AbstractServiceConfigGridDisplay extends AbstractServiceConfigDisplay {

	public function __construct(
		IMvcView $view,
		IRequest $request,
		ILinkTargetService $linkTargetService,
		ISettingsStore $settingsStore,
		IClassMap $classMap,
		IAuthorizationService $settingsAuthorization,
		private readonly IAssetResolver $assetResolver,
		private readonly ITranslation $translation
	) {
		parent::__construct($view, $request, $linkTargetService, $settingsStore, $classMap, $settingsAuthorization);
	}

	protected function handleHtml(): string {
		$this->view->assign('resolve', fn(string $src): string => $this->assetResolver->resolve($src));
		$this->view->assign('drivers', $this->listDriverDefinitions());
		$this->view->assign('connections', $this->listConnections());
		return parent::handleHtml();
	}

	protected function handleJson(): string {
		if(!headers_sent()) {
			header('Content-Type: application/json; charset=utf-8');
			header('Cache-Control: no-store');
		}
		$action = strtolower(trim((string)$this->request->request('action', '')));
		// Grid service editors use the same non-simple, same-origin POST contract as Connections.
		if(in_array($action, ['save', 'test', 'remove'], true) && (
			strtoupper((string)$this->request->server('REQUEST_METHOD', '')) !== 'POST'
			|| $this->request->server('HTTP_X_REQUESTED_WITH', '') !== 'XMLHttpRequest'
			|| in_array($this->request->server('HTTP_SEC_FETCH_SITE', ''), ['cross-site', 'same-site'], true)
		)) {
			http_response_code(403);
			return $this->jsonError($this->translation->translate('Administration', 'missionbay_admin', 'service_request_denied'));
		}
		return parent::handleJson();
	}
}

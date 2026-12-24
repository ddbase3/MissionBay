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
use Base3\AssistantFoundation\Api\IAgentConfigurationService;
use Base3\MissionBay\Api\IAgentFlowCompiler;
use Base3\MissionBay\Composition\AgentCompositionInspector;
use Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository;
use Base3\MissionBay\Profile\AgentContextProfileResolver;
use Base3\MissionBay\Profile\AgentMemoryProfileResolver;
use Base3\MissionBay\Profile\AgentToolProfileResolver;
use Base3\MissionBay\Service\ConfigurationRecordExport;
use Throwable;

/**
 * Read-only administration view for the effective configured composition of
 * MissionBay agents.
 */
final class AgentCompositionAdminDisplay implements IDisplay {

	private const SETTINGS_GROUP = 'agent';
	private const BATCH_SIZE = 50;
	private const EXPORT_FIELDS = ['agent_id' => 'agent_id', 'label' => 'label', 'enabled' => 'enabled', 'chatmodel' => 'chat_model', 'orchestrator_profile' => 'orchestrator', 'tool_profile_count' => 'tool_count', 'tool_profile_text' => 'tool_profiles', 'memory_profile' => 'memory_profile', 'context_profile' => 'context_profile', 'expert_overrides' => 'export_expert_overrides', 'status' => 'configuration_state', 'status_detail' => 'export_status_detail'];

	public function __construct(
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly IAgentConfigurationService $agentConfigurations,
		private readonly ILinkTargetService $linkTargetService,
		private readonly AgentOrchestratorProfileRepository $orchestratorProfiles,
		private readonly AgentToolProfileResolver $toolProfiles,
		private readonly AgentMemoryProfileResolver $memoryProfiles,
		private readonly AgentContextProfileResolver $contextProfiles,
		private readonly IAgentFlowCompiler $flowCompiler,
		private readonly AgentCompositionInspector $compositionInspector,
		private readonly IAuthorizationService $settingsAuthorization,
		private readonly IClassMap $classMap,
		private readonly ITranslation $translation
	) {}

	public static function getName(): string {
		return 'agentcompositionadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\MissionBay\SettingsTab\AgentcompositionadminSettingsTab::getName())
		))->isAllowed()) {
			http_response_code(403);
			return '';
		}

		if (strtolower($out) === 'export') {
			return $this->handleExport($final);
		}

		if (strtolower($out) === 'json') {
			return $this->handleJson($final);
		}

		return $this->handleHtml();
	}

	public function getHelp(): string {
		return 'Shows the effective MissionBay composition of configured agents.';
	}

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/AgentCompositionAdminDisplay.php');
		$this->view->assign('service', $this->linkTargetService->getLink([
			'name' => self::getName(),
			'out' => 'json'
		]));
		$this->view->assign('orchestrator_options', $this->orchestratorProfiles->getOptions());
		$this->view->assign('exportOptions', (new ConfigurationRecordExport($this->classMap, $this->translation))->getOptions(self::EXPORT_FIELDS));
		$this->view->assign('exportEndpoint', $this->linkTargetService->getLink(['name' => static::getName(), 'out' => 'export']));
		$this->view->assign('exportFilename', 'agent-composition');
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
			$this->request->getJsonBody(), self::EXPORT_FIELDS, 'agent_id', 'agent-composition',
			function(string $scope, array $payload): array {
				if($scope !== 'filtered') unset($payload['search'], $payload['filters']);
				return $this->filterAndSortRows($payload)[0];
			},
			static fn(array $row, array $fields): array => $row,
			$final
		);
	}

	/**
	 * Apply the same predicates and order for the page and the complete authorized export.
	 */
	private function filterAndSortRows(array $payload): array {
		$rows = $this->loadRows();
		$search = trim((string)($payload['search'] ?? ''));
		$filters = is_array($payload['filters'] ?? null) ? $payload['filters'] : [];

		if ($search !== '') {
			$needle = $this->lower($search);
			$rows = array_values(array_filter($rows, function(array $row) use ($needle): bool {
				return str_contains($this->lower(implode("\n", [
					(string)$row['agent_id'],
					(string)$row['label'],
					(string)$row['chatmodel'],
					(string)$row['orchestrator_profile'],
					(string)$row['tool_profile_text'],
					(string)$row['memory_profile'],
					(string)$row['status_detail']
				])), $needle);
			}));
		}

		if (($filters['status'] ?? '') !== '') {
			$status = strtolower(trim((string)$filters['status']));
			$rows = array_values(array_filter($rows, static fn(array $row): bool => $row['status'] === $status));
		}
		if (($filters['enabled'] ?? '') !== '') {
			$enabled = $this->toBool($filters['enabled']);
			$rows = array_values(array_filter($rows, static fn(array $row): bool => $row['enabled'] === $enabled));
		}
		if (($filters['orchestrator_profile'] ?? '') !== '') {
			$profile = strtolower(trim((string)$filters['orchestrator_profile']));
			$rows = array_values(array_filter($rows, static fn(array $row): bool => $row['orchestrator_profile'] === $profile));
		}

		$sort = $this->normalizeSort($payload['sort'] ?? null);
		usort($rows, function(array $left, array $right) use ($sort): int {
			$key = $sort['key'];
			if (in_array($key, ['tool_profile_count'], true)) {
				$result = ((int)$left[$key]) <=> ((int)$right[$key]);
			}
			else {
				$result = strcmp($this->lower((string)$left[$key]), $this->lower((string)$right[$key]));
			}
			if ($result === 0) {
				$result = strcmp((string)$left['agent_id'], (string)$right['agent_id']);
			}
			return $sort['dir'] === 'desc' ? -$result : $result;
		});
		return [$rows, $search, $filters, $sort];
	}

	private function handleJson(bool $final): string {
		try {
			$response = $this->buildJsonResponse();
		}
		catch (Throwable $e) {
			$response = [
				'ok' => false,
				'mode' => 'error',
				'error' => 'Agent composition request failed.',
				'details' => $e->getMessage()
			];
		}

		if ($final && !headers_sent()) {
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
		$payload = is_array($payload) ? $payload : [];
		$mode = strtolower(trim((string)($payload['mode'] ?? 'page')));

		return match ($mode) {
			'record' => $this->buildRecordResponse((string)($payload['id'] ?? '')),
			'reload' => $this->buildReloadResponse(),
			default => $this->buildPageResponse($payload)
		};
	}

	/**
	 * @param array<string,mixed> $payload @return array<string,mixed>
	 */
	private function buildPageResponse(array $payload): array {
		[$rows, $search, $filters, $sort] = $this->filterAndSortRows($payload);

		$page = max(1, (int)($payload['page'] ?? 1));
		$pageSize = max(1, min(250, (int)($payload['pageSize'] ?? self::BATCH_SIZE)));
		$total = count($rows);
		$offset = ($page - 1) * $pageSize;

		return [
			'ok' => true,
			'mode' => 'page',
			'data' => array_slice($rows, $offset, $pageSize),
			'groups' => [],
			'page' => $page,
			'pageSize' => $pageSize,
			'total' => $total,
			'totalPages' => (int)ceil($total / $pageSize),
			'hasMore' => ($offset + $pageSize) < $total,
			'nextCursor' => null,
			'appliedSearch' => $search,
			'appliedSort' => [$sort],
			'appliedFilters' => $filters,
			'appliedGroup' => []
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildRecordResponse(string $id): array {
		$id = $this->normalizeId($id);
		if ($id === '' || !$this->agentConfigurations->hasAgent($id)) {
			return $this->error('Agent not found: ' . $id, 'record');
		}

		$settings = $this->agentConfigurations->getAgent($id);
		if (!is_array($settings)) {
			$settings = [];
		}

		$composition = $this->compositionInspector->inspect($id, $settings);
		$composition['composition_json'] = json_encode(
			$composition,
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		);

		return [
			'ok' => true,
			'mode' => 'record',
			'record' => $composition
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildReloadResponse(): array {
		try {
			$this->agentConfigurations->reload();
		}
		catch (Throwable $e) {
			return $this->error('Settings could not be reloaded: ' . $e->getMessage(), 'reload');
		}

		return ['ok' => true, 'mode' => 'reload', 'action' => 'reloaded'];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function loadRows(): array {
		$group = $this->agentConfigurations->getAgents();
		if (!is_array($group)) {
			return [];
		}

		$availableToolProfiles = [];
		foreach ($this->toolProfiles->getOptions() as $option) {
			$availableToolProfiles[(string)($option['id'] ?? '')] = true;
		}
		$availableMemoryProfiles = [];
		foreach ($this->memoryProfiles->getOptions() as $option) {
			$availableMemoryProfiles[(string)($option['id'] ?? '')] = true;
		}
		$availableContextProfiles = [];
		foreach ($this->contextProfiles->getOptions() as $option) {
			$availableContextProfiles[(string)($option['id'] ?? '')] = true;
		}

		$rows = [];
		foreach ($group as $id => $settings) {
			if ((!is_string($id) && !is_int($id)) || !is_array($settings)) {
				continue;
			}
			$agentId = $this->normalizeId((string)$id);
			$profileId = AgentOrchestratorProfileRepository::resolveProfileId((string)($settings['orchestrator_profile'] ?? ''));
			$toolProfileIds = $this->normalizeIds($settings['tool_profiles'] ?? []);
			$memoryProfileId = $this->normalizeId((string)($settings['memory_profile'] ?? ''));
			$contextProfileId = $this->normalizeId((string)($settings['context_profile'] ?? ''));
			if ($contextProfileId === '' && $memoryProfileId !== '' && $this->contextProfiles->hasProfile($memoryProfileId)) {
				$contextProfileId = $memoryProfileId;
			}
			$problems = [];
			try {
				if ($profileId !== AgentOrchestratorProfileRepository::AUTO_PROFILE_ID) {
					$this->orchestratorProfiles->getProfile($profileId);
				}
			}
			catch (Throwable $e) {
				$problems[] = $e->getMessage();
			}
			foreach ($toolProfileIds as $toolProfileId) {
				if (!isset($availableToolProfiles[$toolProfileId])) {
					$problems[] = 'Tool profile unavailable: ' . $toolProfileId;
				}
			}
			if ($memoryProfileId !== '' && !isset($availableMemoryProfiles[$memoryProfileId])) {
				$problems[] = 'Memory profile unavailable: ' . $memoryProfileId;
			}
			if ($contextProfileId !== '' && !isset($availableContextProfiles[$contextProfileId])) {
				$problems[] = 'Context profile unavailable: ' . $contextProfileId;
			}
			try {
				$flow = $this->flowCompiler->compile($settings)->getFlow();
				foreach ($flow['nodes'] ?? [] as $node) {
					if (($node['id'] ?? '') === 'assistant') {
						$profileId = (string)($node['inputs']['orchestratorprofile'] ?? $profileId);
						break;
					}
				}
			}
			catch (Throwable $e) {
				$problems[] = 'Effective flow could not be built: ' . $e->getMessage();
			}

			$rows[] = [
				'id' => $agentId,
				'agent_id' => $agentId,
				'label' => trim((string)($settings['label'] ?? '')) ?: $agentId,
				'enabled' => $this->toBool($settings['enabled'] ?? true),
				'enabled_label' => $this->toBool($settings['enabled'] ?? true) ? 'enabled' : 'disabled',
				'chatmodel' => trim((string)($settings['chatmodel'] ?? '')),
				'orchestrator_profile' => $profileId,
				'tool_profile_count' => count($toolProfileIds),
				'tool_profile_text' => implode(', ', $toolProfileIds),
				'memory_profile' => $memoryProfileId !== '' ? $memoryProfileId : 'none',
				'context_profile' => $contextProfileId !== '' ? $contextProfileId : 'none',
				'expert_overrides' => $this->toBool($settings['expert_overrides_enabled'] ?? false),
				'status' => $problems === [] ? 'valid' : 'error',
				'status_detail' => $problems === [] ? 'Configuration references are available.' : implode(' ', $problems)
			];
		}

		return $rows;
	}

	/**
	 * @return array{key:string,dir:string}
	 */
	private function normalizeSort(mixed $sort): array {
		if (is_array($sort) && isset($sort[0]) && is_array($sort[0])) {
			$sort = $sort[0];
		}
		$sort = is_array($sort) ? $sort : [];
		$key = (string)($sort['key'] ?? 'agent_id');
		$allowed = ['agent_id', 'label', 'status', 'orchestrator_profile', 'tool_profile_count', 'chatmodel'];
		if (!in_array($key, $allowed, true)) {
			$key = 'agent_id';
		}
		$dir = strtolower((string)($sort['dir'] ?? $sort['direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
		return ['key' => $key, 'dir' => $dir];
	}

	/**
	 * @return array<int,string>
	 */
	private function normalizeIds(mixed $values): array {
		if (is_string($values)) {
			$values = preg_split('/[\r\n,]+/', $values) ?: [];
		}
		if (!is_array($values)) {
			return [];
		}
		$result = [];
		foreach ($values as $value) {
			$value = $this->normalizeId((string)$value);
			if ($value !== '') {
				$result[$value] = true;
			}
		}
		return array_keys($result);
	}

	private function normalizeId(string $value): string {
		$value = strtolower(trim($value));
		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}

	private function lower(string $value): string {
		return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
	}

	private function toBool(mixed $value): bool {
		if (is_bool($value)) {
			return $value;
		}
		if (is_int($value) || is_float($value)) {
			return $value !== 0;
		}
		return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function error(string $message, string $mode): array {
		return ['ok' => false, 'mode' => $mode, 'error' => $message];
	}
}

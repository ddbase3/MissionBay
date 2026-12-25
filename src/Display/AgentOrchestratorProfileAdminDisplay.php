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
use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionConfig;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\Api\IDisplay;
use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\MissionBay\Dto\Orchestrator\AgentModelDecisionConfig;
use Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfile;
use Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository;
use Base3\MissionBay\Service\ConfigurationRecordExport;
use Throwable;

/**
 * Admin UI for fixed-order orchestration profiles.
 *
 * Operators may choose a supported mode, limits and optional stages. Core
 * stages and their ordering are intentionally not editable.
 */
final class AgentOrchestratorProfileAdminDisplay implements IDisplay {

	private const BATCH_SIZE = 50;
	private const EXPORT_FIELDS = ['id' => 'profile_id', 'label' => 'label', 'description' => 'description', 'enabled' => 'enabled', 'mode' => 'mode', 'max_tool_loops' => 'loops', 'optional_stages' => 'optional_behavior_and_stages', 'stage_ids' => 'fixed_pipeline', 'capability_selection' => 'capability_selection', 'model_decision' => 'model_decision', 'deliberate_planning' => 'deliberate_planning', 'builtin' => 'configuration_origin'];

	public function __construct(
		private readonly IRequest $request,
		private readonly IMvcView $view,
		private readonly IAssetResolver $assetResolver,
		private readonly ILinkTargetService $linkTargetService,
		private readonly AgentOrchestratorProfileRepository $profileRepository,
		private readonly IAuthorizationService $settingsAuthorization,
		private readonly IClassMap $classMap,
		private readonly ITranslation $translation
	) {}

	public static function getName(): string {
		return 'agentorchestratorprofileadmindisplay';
	}

	public function setData($data) {
		// no-op
	}

	public function getOutput(string $out = 'html', bool $final = false): string {
		if (!$this->settingsAuthorization->decide(new AuthorizationRequest(
			$this->settingsAuthorization->getDefaultAuthority(),
			Permission::for('feature', \Base3\MissionBay\SettingsTab\AgentorchestratorprofileadminSettingsTab::getName())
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
		return 'Administrates MissionBay orchestrator profiles with a fixed canonical stage order.';
	}

	private function handleHtml(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->setTemplate('Display/AgentOrchestratorProfileAdminDisplay.php');
		$this->view->assign('service', $this->linkTargetService->getLink([
			'name' => self::getName(),
			'out' => 'json'
		]));
		$this->view->assign('model_decision_strategy_options', [
			['id' => AgentModelDecisionConfig::STRATEGY_AI_GUARDED, 'label' => 'AI-guarded model decision'],
			['id' => AgentModelDecisionConfig::STRATEGY_NATIVE, 'label' => 'Native model decision (live)'],
			['id' => AgentModelDecisionConfig::STRATEGY_NATIVE_CAPABILITY, 'label' => 'Agent-selected native model decision (live)'],
			['id' => AgentModelDecisionConfig::STRATEGY_SIMPLE, 'label' => 'Legacy compatibility model decision (text sentinel)']
		]);
		$this->view->assign('max_tool_loop_limit', AgentOrchestratorProfile::MAX_TOOL_LOOPS);
		$this->view->assign('mode_options', [
			['id' => AgentOrchestratorProfile::MODE_SIMPLE, 'label' => 'Simple tool agent'],
			['id' => AgentOrchestratorProfile::MODE_STANDARD, 'label' => 'Standard agent'],
			['id' => AgentOrchestratorProfile::MODE_DELIBERATE, 'label' => 'Deliberate evidence agent'],
			['id' => AgentOrchestratorProfile::MODE_GOVERNED, 'label' => 'Governed mutation agent']
		]);
		$this->view->assign('exportOptions', (new ConfigurationRecordExport($this->classMap, $this->translation))->getOptions(self::EXPORT_FIELDS));
		$this->view->assign('exportEndpoint', $this->linkTargetService->getLink(['name' => static::getName(), 'out' => 'export']));
		$this->view->assign('exportFilename', 'orchestrator-profiles');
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
			$this->request->getJsonBody(), self::EXPORT_FIELDS, 'id', 'orchestrator-profiles',
			function(string $scope, array $payload): array {
				if($scope !== 'filtered') unset($payload['search'], $payload['filters']);
				return $this->filterAndSortRows($payload)[0];
			},
			static fn(array $row, array $fields): array => json_decode($row['profile_json'], true, 512, JSON_THROW_ON_ERROR),
			$final
		);
	}

	/**
	 * Apply the same predicates and order for the page and the complete authorized export.
	 */
	private function filterAndSortRows(array $payload): array {
		$rows = array_values(array_map(
			fn(AgentOrchestratorProfile $profile): array => $this->normalizeRow($profile),
			$this->profileRepository->getProfiles()
		));
		$search = trim((string)($payload['search'] ?? ''));
		$filters = is_array($payload['filters'] ?? null) ? $payload['filters'] : [];
		if (!is_scalar($filters['builtin'] ?? null) || !in_array((string)$filters['builtin'], ['0', '1'], true)) {
			unset($filters['builtin']);
		}
		else {
			$filters['builtin'] = (string)$filters['builtin'];
		}

		if ($search !== '') {
			$needle = $this->lower($search);
			$rows = array_values(array_filter($rows, function(array $row) use ($needle): bool {
				return str_contains($this->lower(implode("\n", [
					(string)$row['profile_id'],
					(string)$row['label'],
					(string)$row['description'],
					(string)$row['mode'],
					(string)$row['model_decision_strategy'],
					(string)$row['stage_text']
				])), $needle);
			}));
		}

		if (($filters['mode'] ?? '') !== '') {
			$mode = strtolower(trim((string)$filters['mode']));
			$rows = array_values(array_filter($rows, static fn(array $row): bool => $row['mode'] === $mode));
		}
		if (($filters['enabled'] ?? '') !== '') {
			$enabled = $this->toBool($filters['enabled']);
			$rows = array_values(array_filter($rows, static fn(array $row): bool => $row['enabled'] === $enabled));
		}

		if (isset($filters['builtin'])) {
			$builtin = $filters['builtin'] === '1';
			$rows = array_values(array_filter($rows, static fn(array $row): bool => $row['builtin'] === $builtin));
		}

		$sort = $this->normalizeSort($payload['sort'] ?? null);
		usort($rows, function(array $left, array $right) use ($sort): int {
			$key = $sort['key'];
			if (in_array($key, ['builtin', 'enabled', 'max_tool_loops'], true)) {
				$result = ((int)$left[$key]) <=> ((int)$right[$key]);
			}
			else {
				$result = strcmp($this->lower((string)$left[$key]), $this->lower((string)$right[$key]));
			}
			if ($result === 0) {
				$result = strcmp((string)$left['profile_id'], (string)$right['profile_id']);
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
				'error' => 'Orchestrator profile request failed.',
				'details' => $e->getMessage()
			];
		}

		if ($final && !headers_sent()) {
			header('Content-Type: application/json; charset=utf-8');
		}

		return (string)json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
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
			'save' => $this->buildSaveResponse($payload),
			'delete' => $this->buildDeleteResponse((string)($payload['id'] ?? '')),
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
		$profiles = $this->profileRepository->getProfiles();

		if ($id === '' || !isset($profiles[$id])) {
			return $this->error('Orchestrator profile not found: ' . $id, 'record');
		}

		return [
			'ok' => true,
			'mode' => 'record',
			'record' => $this->normalizeRow($profiles[$id])
		];
	}

	/**
	 * @param array<string,mixed> $payload @return array<string,mixed>
	 */
	private function buildSaveResponse(array $payload): array {
		$oldId = $this->normalizeId((string)($payload['old_id'] ?? ''));
		$id = $this->normalizeId((string)($payload['id'] ?? ''));

		if ($id === '') {
			return $this->error('Profile ID must not be empty.', 'save');
		}
		if ($this->profileRepository->isBuiltin($id)) {
			return $this->error('Built-in profiles are read-only. Duplicate the profile first.', 'save');
		}
		if ($oldId !== '' && $oldId !== $id && $this->profileRepository->exists($id)) {
			return $this->error('Target profile already exists: ' . $id, 'save');
		}

		$loopLimit = $payload['max_tool_loops'] ?? 10;
		$maxToolLoops = is_numeric($loopLimit) && (float)$loopLimit === 0.0
			? 0
			: max(1, min(AgentOrchestratorProfile::MAX_TOOL_LOOPS, (int)$loopLimit));
		$capabilitySelectionEnabled = $maxToolLoops > 0 && $this->toBool($payload['capability_selection'] ?? false);
		$aiCapabilitySelectionEnabled = $maxToolLoops > 0 && $this->toBool($payload['ai_capability_selection'] ?? false);
		if ($capabilitySelectionEnabled && $aiCapabilitySelectionEnabled) {
			return $this->error('Capability selection stages are mutually exclusive.', 'save');
		}
		$selectionUnit = $maxToolLoops === 0 ? AgentCapabilitySelectionConfig::SELECTION_UNIT_FUNCTION : strtolower(trim((string)($payload['selection_unit'] ?? AgentCapabilitySelectionConfig::SELECTION_UNIT_FUNCTION)));
		if (!in_array($selectionUnit, [AgentCapabilitySelectionConfig::SELECTION_UNIT_FUNCTION, AgentCapabilitySelectionConfig::SELECTION_UNIT_SOURCE], true)) {
			return $this->error('Unsupported capability selection unit: ' . $selectionUnit, 'save');
		}
		if ($selectionUnit === AgentCapabilitySelectionConfig::SELECTION_UNIT_SOURCE && !$aiCapabilitySelectionEnabled) {
			return $this->error('Source-complete capability selection requires AI capability selection.', 'save');
		}

		$settings = [
			'label' => trim((string)($payload['label'] ?? $id)),
			'description' => trim((string)($payload['description'] ?? '')),
			'enabled' => $this->toBool($payload['enabled'] ?? true),
			'mode' => strtolower(trim((string)($payload['profile_mode'] ?? AgentOrchestratorProfile::MODE_STANDARD))),
			'max_tool_loops' => $maxToolLoops,
			'model_decision' => [
				'strategy' => strtolower(trim((string)($payload['model_decision_strategy'] ?? AgentModelDecisionConfig::STRATEGY_AI_GUARDED))),
				'repair_enabled' => $this->toBool($payload['model_decision_repair_enabled'] ?? true),
				'program_enabled' => $this->toBool($payload['model_decision_program_enabled'] ?? false),
				'confidence_threshold' => max(0.0, min(1.0, (float)($payload['model_decision_confidence_threshold'] ?? 0.7)))
			],
			'deliberate_planning' => $this->toBool($payload['deliberate_planning'] ?? false),
			'optional_stages' => [
				'capability-discovery' => $this->toBool($payload['capability_discovery'] ?? false),
				'capability-selection' => $capabilitySelectionEnabled,
				'ai-capability-selection' => $aiCapabilitySelectionEnabled,
				'context-compaction' => $this->toBool($payload['context_compaction'] ?? false),
				'semantic-verification' => $this->toBool($payload['semantic_verification'] ?? false)
			],
			'capability_selection' => [
				'enabled' => $capabilitySelectionEnabled || $aiCapabilitySelectionEnabled,
				'strategy' => $aiCapabilitySelectionEnabled
					? 'hybrid'
					: strtolower(trim((string)($payload['selection_strategy'] ?? 'hybrid'))),
				'max_tools' => max(1, min(512, (int)($payload['max_tools'] ?? 16))),
				'select_all_threshold' => max(0, min(512, (int)($payload['select_all_threshold'] ?? 16))),
				'semantic_candidate_tools' => max(1, min(512, (int)($payload['semantic_candidate_tools'] ?? 48))),
				'semantic_max_prompt_characters' => max(8000, min(200000, (int)($payload['semantic_max_prompt_characters'] ?? 48000))),
				'selection_unit' => $selectionUnit,
				'max_sources' => max(1, min(128, (int)($payload['max_sources'] ?? 8))),
				'sticky' => $this->toBool($payload['sticky'] ?? true)
			]
		];

		try {
			$profile = $this->profileRepository->save($id, $settings);
			if ($oldId !== '' && $oldId !== $id && !$this->profileRepository->isBuiltin($oldId)) {
				$this->profileRepository->remove($oldId);
			}
		}
		catch (Throwable $e) {
			return $this->error($e->getMessage(), 'save');
		}

		return [
			'ok' => true,
			'mode' => 'save',
			'action' => $oldId !== '' && $oldId !== $id ? 'renamed and saved' : 'saved',
			'record' => $this->normalizeRow($profile)
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildDeleteResponse(string $id): array {
		$id = $this->normalizeId($id);
		if ($id === '') {
			return $this->error('Missing profile ID.', 'delete');
		}
		if ($this->profileRepository->isBuiltin($id)) {
			return $this->error('Built-in profiles cannot be deleted.', 'delete');
		}

		try {
			$this->profileRepository->remove($id);
		}
		catch (Throwable $e) {
			return $this->error($e->getMessage(), 'delete');
		}

		return ['ok' => true, 'mode' => 'delete', 'action' => 'deleted', 'id' => $id];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function buildReloadResponse(): array {
		try {
			$this->profileRepository->reload();
		}
		catch (Throwable $e) {
			return $this->error($e->getMessage(), 'reload');
		}

		return ['ok' => true, 'mode' => 'reload', 'action' => 'reloaded'];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function normalizeRow(AgentOrchestratorProfile $profile): array {
		$data = $profile->toArray();
		$stages = $profile->getStageIds();
		$optional = $profile->getOptionalStages();
		$selection = $profile->getCapabilitySelection()->toArray();
		$modelDecision = $profile->getModelDecision()->toArray();

		return array_merge($data, [
			'profile_id' => $profile->getId(),
			'old_id' => $profile->getId(),
			'enabled_label' => $profile->isEnabled() ? 'enabled' : 'disabled',
			'builtin_label' => $profile->isBuiltin() ? 'built-in' : 'custom',
			'stage_count' => count($stages),
			'stage_text' => implode(' → ', $stages),
			'capability_discovery' => (bool)($optional['capability-discovery'] ?? false),
			'capability_selection' => (bool)($optional['capability-selection'] ?? false),
			'ai_capability_selection' => (bool)($optional['ai-capability-selection'] ?? false),
			'selection_stage' => (bool)($optional['ai-capability-selection'] ?? false)
				? 'ai-capability-selection'
				: ((bool)($optional['capability-selection'] ?? false) ? 'capability-selection' : 'none'),
			'context_compaction' => (bool)($optional['context-compaction'] ?? false),
			'semantic_verification' => (bool)($optional['semantic-verification'] ?? false),
			'selection_strategy' => (string)($selection['strategy'] ?? 'hybrid'),
			'max_tools' => (int)($selection['max_tools'] ?? 16),
			'select_all_threshold' => (int)($selection['select_all_threshold'] ?? 16),
			'semantic_candidate_tools' => (int)($selection['semantic_candidate_tools'] ?? 48),
			'semantic_max_prompt_characters' => (int)($selection['semantic_max_prompt_characters'] ?? 48000),
			'selection_unit' => (string)($selection['selection_unit'] ?? AgentCapabilitySelectionConfig::SELECTION_UNIT_FUNCTION),
			'max_sources' => (int)($selection['max_sources'] ?? 8),
			'sticky' => (bool)($selection['sticky'] ?? true),
			'model_decision_strategy' => (string)($modelDecision['strategy'] ?? AgentModelDecisionConfig::STRATEGY_AI_GUARDED),
			'model_decision_repair_enabled' => (bool)($modelDecision['repair_enabled'] ?? true),
			'model_decision_program_enabled' => (bool)($modelDecision['program_enabled'] ?? false),
			'model_decision_confidence_threshold' => (float)($modelDecision['confidence_threshold'] ?? 0.7),
			'deliberate_planning' => $profile->isDeliberatePlanningEnabled(),
			'profile_json' => $this->pretty($data)
		]);
	}

	/**
	 * @return array{key:string,dir:string,type:string}
	 */
	private function normalizeSort(mixed $payload): array {
		$allowed = ['profile_id', 'label', 'mode', 'enabled', 'enabled_label', 'builtin', 'builtin_label', 'max_tool_loops', 'stage_count'];
		$first = is_array($payload) && $payload !== [] ? reset($payload) : null;
		$key = is_array($first) ? (string)($first['key'] ?? 'profile_id') : 'profile_id';
		$key = in_array($key, $allowed, true) ? $key : 'profile_id';
		$dir = is_array($first) && strtolower((string)($first['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';

		return ['key' => $key, 'dir' => $dir, 'type' => in_array($key, ['builtin', 'enabled', 'max_tool_loops', 'stage_count'], true) ? 'int' : 'string'];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function error(string $message, string $mode): array {
		return ['ok' => false, 'mode' => $mode, 'error' => $message];
	}

	private function normalizeId(string $id): string {
		$id = strtolower(trim($id));
		return preg_replace('/[^a-z0-9._-]+/', '', $id) ?? '';
	}

	private function toBool(mixed $value): bool {
		if (is_bool($value)) return $value;
		if (is_int($value)) return $value !== 0;
		return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
	}

	private function lower(string $value): string {
		return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
	}

	/**
	 * @param array<string,mixed> $data
	 */
	private function pretty(array $data): string {
		$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		return is_string($json) ? $json : '{}';
	}
}

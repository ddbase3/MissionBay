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

namespace Base3\MissionBay\Service;

use Base3\CoreFoundation\Api\IClassMap;
use Base3\CoreFoundation\Api\IComponent;
use Base3\CoreFoundation\Api\IComponentResolver;
use Base3\CoreFoundation\Api\IRequest;
use Base3\CoreFoundation\Language\Api\ILanguage;
use Base3\CoreFoundation\Settings\Api\ISettingsStore;
use JsonException;
use Base3\AssistantFoundation\Api\IAgentRuntimeConfigFormService;
use Base3\AssistantFoundation\Api\IAgentCapabilityProvider;
use Base3\AssistantFoundation\Api\IAgentModule;
use Base3\AssistantFoundation\Dto\AgentCapabilitySelectionConfig;
use Base3\AssistantFoundation\Dto\AgentCapabilitySourceConfig;
use Base3\AssistantFoundation\Api\IAgentContextContributor;
use Base3\AssistantFoundation\Api\IAgentConversationMemory;
use Base3\AssistantFoundation\Api\IAgentMemory;
use Base3\AssistantFoundation\Api\IAiChatModel;
use Base3\MissionBay\Api\IAgentFlowCompiler;
use Base3\MissionBay\Api\IAgentComponentPresetRepository;
use Base3\MissionBay\Api\IAgentPromptProvider;
use Base3\MissionBay\Api\IAgentResource;
use Base3\MissionBay\Api\IAgentResourceProvider;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository;
use Base3\MissionBay\Profile\AgentContextProfileResolver;
use Base3\MissionBay\Profile\AgentMemoryProfileResolver;
use Base3\MissionBay\Profile\AgentToolProfileResolver;
use Throwable;

class AgentConfigFormService implements IAgentRuntimeConfigFormService {

	/**
	 * @var array<string,array<int,string>>|null
	 */
	protected ?array $resourceCapabilitiesByType = null;

	/**
	 * @var array<string,string>|null
	 */
	protected ?array $translations = null;

	public function __construct(
		private readonly IRequest $request,
		private readonly ILanguage $language,
		private readonly ISettingsStore $settingsStore,
		private readonly IClassMap $classMap,
		private readonly IComponentResolver $componentResolver,
		private readonly AgentOrchestratorProfileRepository $orchestratorProfileRepository,
		private readonly AgentToolProfileResolver $toolProfileResolver,
		private readonly AgentMemoryProfileResolver $memoryProfileResolver,
		private readonly AgentContextProfileResolver $contextProfileResolver,
		private readonly IAgentFlowCompiler $flowCompiler,
		private readonly IAgentComponentPresetRepository $presetRepository,
		private readonly ConfiguredServiceRuntimeResolver $workspaceResolver
	) {}

	public static function getName(): string {
		return 'missionbayagentconfigformservice';
	}

	public static function getRuntimeId(): string {
		return 'missionbay';
	}

	// ---------------------------------------------------------------------
	// Defaults and request handling
	// ---------------------------------------------------------------------

	public function getDefaultSettings(): array {
		return [
			'chatmodel' => '',
			'orchestrator_profile' => AgentOrchestratorProfileRepository::DEFAULT_PROFILE_ID,
			'tool_profiles' => [],
			'memory_profile' => '',
			'workspace_service' => '',
			'context_profile' => '',
			'expert_overrides_enabled' => false,
			'system_prompt' => '',
			'agent_components' => [],
			'capability_sources' => (new AgentCapabilitySourceConfig())->toArray(),
			'capability_selection' => (new AgentCapabilitySelectionConfig())->toArray()
		];
	}

	public function getPostedSettings(array &$errors): array {
		$agentComponentsInput = $this->decodePostedJsonValue(
			'agent_components_json_b64',
			'agent_components_json',
			$this->translate('agent_components_label', 'Agent components'),
			$errors
		);

		if ($agentComponentsInput === null) {
			$agentComponentsInput = $this->request->request('agent_components', []);
		}

		$agentComponents = $this->normalizeAgentComponentsInput(
			$agentComponentsInput,
			$errors
		);

		$chatModel = $this->normalizeTechnicalKey((string)$this->request->request('chatmodel'));

		if ($chatModel === '') {
			$errors[] = $this->translate('chatmodel_required', 'Please select a chat model preset.');
		}
		elseif (!$this->isUsableChatModelPreset($chatModel)) {
			$errors[] = sprintf($this->translate('selected_chatmodel_missing', 'Selected chat model preset is not available or does not implement IAiChatModel: %s'), $chatModel);
		}

		$orchestratorProfile = AgentOrchestratorProfileRepository::resolveProfileId((string)$this->request->request(
			'orchestrator_profile',
			AgentOrchestratorProfileRepository::DEFAULT_PROFILE_ID
		));
		$toolsEnabled = true;
		try {
			if ($orchestratorProfile !== AgentOrchestratorProfileRepository::AUTO_PROFILE_ID) {
				$toolsEnabled = $this->orchestratorProfileRepository->getProfile($orchestratorProfile)->getMaxToolLoops() > 0;
			}
		}
		catch (\Throwable $e) {
			$errors[] = sprintf($this->translate('orchestrator_missing', 'Selected orchestrator profile is not available: %s (%s)'), $orchestratorProfile, $e->getMessage());
		}

		$toolProfiles = $this->normalizeTechnicalKeyList($this->request->request('tool_profiles', []));
		$availableToolProfiles = [];
		foreach ($this->toolProfileResolver->getOptions() as $option) {
			$availableToolProfiles[(string)($option['id'] ?? '')] = true;
		}
		foreach ($toolProfiles as $toolProfile) {
			if ($toolsEnabled && !isset($availableToolProfiles[$toolProfile])) {
				$errors[] = sprintf($this->translate('tool_profile_missing', 'Selected tool profile is not available for internal agents: %s'), $toolProfile);
			}
		}

		$memoryProfile = $this->normalizeTechnicalKey((string)$this->request->request('memory_profile', ''));
		if ($memoryProfile !== '') {
			try {
				$profile = $this->memoryProfileResolver->getProfile($memoryProfile);
				if (empty($profile['enabled'])) {
					$errors[] = sprintf($this->translate('memory_profile_disabled', 'Selected memory profile is disabled: %s'), $memoryProfile);
				}
			}
			catch (\Throwable $e) {
				$errors[] = sprintf($this->translate('memory_profile_missing', 'Selected memory profile is not available: %s (%s)'), $memoryProfile, $e->getMessage());
			}
		}

		$contextProfile = $this->normalizeTechnicalKey((string)$this->request->request('context_profile', ''));
		if ($contextProfile !== '') {
			try {
				$profile = $this->contextProfileResolver->getProfile($contextProfile);
				if (empty($profile['enabled'])) {
					$errors[] = sprintf($this->translate('context_profile_disabled', 'Selected context profile is disabled: %s'), $contextProfile);
				}
			}
			catch (\Throwable $e) {
				$errors[] = sprintf($this->translate('context_profile_missing', 'Selected context profile is not available: %s (%s)'), $contextProfile, $e->getMessage());
			}
		}

		$settings = $this->normalizeSettings([
			'chatmodel' => $chatModel,
			'orchestrator_profile' => $orchestratorProfile,
			'tool_profiles' => $toolProfiles,
			'memory_profile' => $memoryProfile,
			'workspace_service' => $this->normalizeTechnicalKey((string)$this->request->request('workspace_service', '')),
			'context_profile' => $contextProfile,
			'expert_overrides_enabled' => $this->toBool($this->request->request('expert_overrides_enabled', false)),
			'system_prompt' => $this->normalizeTextBlock((string)$this->request->request('system_prompt')),
			'agent_components' => $agentComponents,
			'capability_sources' => $this->normalizeCapabilitySources($this->request->request('capability_sources', [])),
			'capability_selection' => $this->normalizeCapabilitySelection($this->request->request('capability_selection', []), $errors)
		]);
		if ($settings['workspace_service'] !== '' && !in_array($settings['workspace_service'], array_column($this->workspaceOptions(), 'id'), true)) {
			$errors[] = $this->getTranslations()['workspace_service_unavailable'];
		}
		if ($errors === [] && $orchestratorProfile === AgentOrchestratorProfileRepository::AUTO_PROFILE_ID) {
			try {
				$this->flowCompiler->compile($settings);
			} catch (\Throwable $e) {
				$errors[] = sprintf($this->getTranslations()['orchestrator_auto_invalid'], $e->getMessage());
			}
		}
		return $settings;
	}

	public function getPostedViewValues(): array {
		$errors = [];
		$agentComponentsInput = $this->decodePostedJsonValue(
			'agent_components_json_b64',
			'agent_components_json',
			$this->translate('agent_components_label', 'Agent components'),
			$errors
		);

		if ($agentComponentsInput === null) {
			$agentComponentsInput = $this->request->request('agent_components', []);
		}

		return [
			'chatmodel' => $this->normalizeTechnicalKey((string)$this->request->request('chatmodel')),
			'orchestrator_profile' => AgentOrchestratorProfileRepository::resolveProfileId((string)$this->request->request('orchestrator_profile', AgentOrchestratorProfileRepository::DEFAULT_PROFILE_ID)),
			'tool_profiles' => $this->normalizeTechnicalKeyList($this->request->request('tool_profiles', [])),
			'memory_profile' => $this->normalizeTechnicalKey((string)$this->request->request('memory_profile', '')),
			'workspace_service' => $this->normalizeTechnicalKey((string)$this->request->request('workspace_service', '')),
			'context_profile' => $this->normalizeTechnicalKey((string)$this->request->request('context_profile', '')),
			'expert_overrides_enabled' => $this->toBool($this->request->request('expert_overrides_enabled', false)),
			'system_prompt' => $this->normalizeTextBlock((string)$this->request->request('system_prompt')),
			'agent_components' => $this->normalizeAgentComponentsViewInput($agentComponentsInput),
			'capability_sources' => $this->normalizeCapabilitySources($this->request->request('capability_sources', [])),
			'capability_selection' => $this->normalizeCapabilitySelection($this->request->request('capability_selection', []), $errors)
		];
	}

	public function normalizeSettings(array $settings): array {
		$defaults = $this->getDefaultSettings();

		$agentComponents = $this->normalizeAgentComponentsViewInput($settings['agent_components'] ?? $defaults['agent_components']);
		$chatModel = $this->normalizeTechnicalKey((string)($settings['chatmodel'] ?? ''));

		$memoryProfile = $this->normalizeTechnicalKey((string)($settings['memory_profile'] ?? $defaults['memory_profile']));
		$contextProfile = $this->normalizeTechnicalKey((string)($settings['context_profile'] ?? $defaults['context_profile']));

		if ($contextProfile === '' && $memoryProfile !== ''
			&& $this->contextProfileResolver->hasProfile($memoryProfile)) {
			$contextProfile = $memoryProfile;
		}

		return [
			'chatmodel' => $chatModel,
			'orchestrator_profile' => AgentOrchestratorProfileRepository::resolveProfileId((string)($settings['orchestrator_profile'] ?? '')),
			'tool_profiles' => $this->normalizeTechnicalKeyList($settings['tool_profiles'] ?? $defaults['tool_profiles']),
			'memory_profile' => $memoryProfile,
			'workspace_service' => $this->normalizeTechnicalKey((string)($settings['workspace_service'] ?? '')),
			'context_profile' => $contextProfile,
			'expert_overrides_enabled' => $this->toBool($settings['expert_overrides_enabled'] ?? $defaults['expert_overrides_enabled']),
			'system_prompt' => $this->normalizeTextBlock((string)($settings['system_prompt'] ?? $defaults['system_prompt'])),
			'agent_components' => $agentComponents,
			'capability_sources' => $this->normalizeCapabilitySources($settings['capability_sources'] ?? $defaults['capability_sources']),
			'capability_selection' => $this->normalizeCapabilitySelection($settings['capability_selection'] ?? $defaults['capability_selection'])
		];
	}

	public function settingsToViewValues(array $settings): array {
		$settings = $this->normalizeSettings($settings);

		return [
			'chatmodel' => $settings['chatmodel'],
			'orchestrator_profile' => $settings['orchestrator_profile'],
			'tool_profiles' => $settings['tool_profiles'],
			'memory_profile' => $settings['memory_profile'],
			'workspace_service' => $settings['workspace_service'],
			'context_profile' => $settings['context_profile'],
			'expert_overrides_enabled' => $settings['expert_overrides_enabled'],
			'system_prompt' => $settings['system_prompt'],
			'agent_components' => $settings['agent_components'],
			'capability_sources' => $settings['capability_sources'],
			'capability_selection' => $settings['capability_selection']
		];
	}

	public function getConfigurationSummary(array $settings): array {
		$settings = $this->normalizeSettings($settings);

		return [
			'provider' => 'MissionBay',
			'model' => (string)$settings['chatmodel']
		];
	}

	/**
	 * @return list<array{id:string,name:string}> Enabled configured workspace services.
	 */
	public function workspaceOptions(): array {
		return $this->workspaceResolver->listServiceOptions('service-workspace', 'workspace');
	}

	public function getTemplate(): string {
		return dirname(__DIR__, 2) . '/tpl/Content/AgentConfigFormSection.php';
	}

	public function getTemplateData(array $values, array $options = []): array {
		$formId = trim((string)($options['form_id'] ?? 'base3_agent_config'));

		if ($formId === '') {
			$formId = 'base3_agent_config';
		}

		$componentPresets = $this->listAgentComponentPresetOptions();

		return [
			'form_id' => $formId,
			'values' => $values,
			'chatmodel_preset_options' => $this->filterPresetOptionsByCapability($componentPresets, 'chatmodel'),
			'orchestrator_profile_options' => $this->orchestratorProfileRepository->getOptions(),
			'tool_profile_options' => $this->toolProfileResolver->getOptions(),
			'memory_profile_options' => $this->memoryProfileResolver->getOptions(),
			'workspace_service_options' => $this->workspaceOptions(),
			'context_profile_options' => $this->contextProfileResolver->getOptions(),
			'agent_component_presets' => $this->filterPresetOptionsWithoutCapability($componentPresets, 'chatmodel'),
			'capability_component_options' => $this->listCapabilityComponentOptions(),
			'export_catalog' => $this->buildExportCatalog(),
			'translations' => $this->getTranslations(),
			'chatbot_resources' => is_array($options['chatbot_resources'] ?? null)
				? $options['chatbot_resources']
				: [],
			'agent_resources' => is_array($options['agent_resources'] ?? null)
				? $options['agent_resources']
				: []
		];
	}

	/**
	 * @return array<string,string>
	 */
	protected function getTranslations(): array {
		if ($this->translations !== null) {
			return $this->translations;
		}

		$language = strtolower(str_replace('_', '-', trim($this->language->getLanguage())));
		$language = explode('-', $language)[0] ?? 'en';
		if (!in_array($language, ['ar', 'bg', 'de', 'en', 'es', 'fr', 'hi', 'it', 'pl', 'pt', 'ru', 'zh'], true)) {
			$language = 'en';
		}

		$fallback = $this->readTranslationFile(dirname(__DIR__, 2) . '/lang/AgentConfigForm/en.ini');
		$current = $language === 'en'
			? []
			: $this->readTranslationFile(dirname(__DIR__, 2) . '/lang/AgentConfigForm/' . $language . '.ini');
		$this->translations = array_merge($fallback, $current);
		return $this->translations;
	}

	protected function translate(string $key, string $fallback): string {
		$value = $this->getTranslations()[$key] ?? null;
		return is_scalar($value) && trim((string)$value) !== '' ? trim((string)$value) : $fallback;
	}

	/**
	 * @return array<string,string>
	 */
	protected function readTranslationFile(string $filename): array {
		if (!is_file($filename) || !is_readable($filename)) {
			return [];
		}
		$data = parse_ini_file($filename, true);
		$section = is_array($data['missionbay_agent_config'] ?? null) ? $data['missionbay_agent_config'] : [];
		return array_filter($section, static fn($value): bool => is_scalar($value));
	}

	/**
	 * Returns a redacted catalog used by the browser-side diagnostic export.
	 * The export intentionally contains resolved profile and preset records, but
	 * never connection secrets or secret-like values.
	 *
	 * @return array<string,mixed>
	 */
	protected function buildExportCatalog(): array {
		$orchestratorProfiles = [];

		foreach ($this->orchestratorProfileRepository->getProfiles() as $id => $profile) {
			$orchestratorProfiles[(string)$id] = $profile->toArray();
		}

		return $this->redactSensitiveData([
			'orchestrator_profiles' => $orchestratorProfiles,
			'tool_profiles' => $this->normalizeExportGroup(AgentToolProfileResolver::SETTINGS_GROUP),
			'memory_profiles' => $this->normalizeExportGroup(AgentMemoryProfileResolver::SETTINGS_GROUP),
			'context_profiles' => $this->normalizeContextProfileExportGroup(),
			'component_presets' => $this->presetRepository->getPresets()
		]);
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function normalizeContextProfileExportGroup(): array {
		$result = [];
		foreach ($this->contextProfileResolver->getOptions() as $option) {
			$id = $this->normalizeTechnicalKey((string)($option['id'] ?? ''));
			if ($id === '') {
				continue;
			}
			try {
				$result[$id] = $this->contextProfileResolver->getProfile($id);
			}
			catch (Throwable) {
				// Invalid profile records remain absent from the diagnostic export.
			}
		}
		ksort($result);
		return $result;
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	protected function normalizeExportGroup(string $group): array {
		$records = $this->settingsStore->getGroup($group);
		$result = [];

		if (!is_array($records)) {
			return [];
		}

		foreach ($records as $id => $record) {
			if (!is_string($id) || !is_array($record)) {
				continue;
			}

			$record['id'] = (string)($record['id'] ?? $id);
			$result[$id] = $record;
		}

		ksort($result);
		return $result;
	}

	protected function redactSensitiveData(mixed $value, string $key = ''): mixed {
		if ($this->isSensitiveExportKey($key)) {
			return '***REDACTED***';
		}

		if (!is_array($value)) {
			return $value;
		}

		$result = [];
		foreach ($value as $itemKey => $itemValue) {
			$result[$itemKey] = $this->redactSensitiveData($itemValue, (string)$itemKey);
		}

		return $result;
	}

	protected function isSensitiveExportKey(string $key): bool {
		return ConfigurationRecordExport::isSensitiveKey($key);
	}

	/**
	 * @return array<int,string>
	 */
	protected function normalizeTechnicalKeyList(mixed $value): array {
		if (is_string($value)) {
			$value = preg_split('/[\r\n,]+/', $value) ?: [];
		}
		if (!is_array($value)) {
			return [];
		}
		$result = [];
		foreach ($value as $item) {
			$item = $this->normalizeTechnicalKey((string)$item);
			if ($item !== '') {
				$result[$item] = $item;
			}
		}
		return array_values($result);
	}


	/**
	 * @return array<string,mixed>
	 */
	protected function normalizeCapabilitySources(mixed $value): array {
		if (is_string($value)) {
			$decoded = json_decode($value, true);
			$value = is_array($decoded) ? $decoded : [];
		}

		return AgentCapabilitySourceConfig::fromArray(is_array($value) ? $value : [])->toArray();
	}

	/**
	 * @param array<int,string> $errors
	 * @return array<string,mixed>
	 */
	protected function normalizeCapabilitySelection(mixed $value, array &$errors = []): array {
		if (is_string($value)) {
			$decoded = json_decode($value, true);
			$value = is_array($decoded) ? $decoded : [];
		}

		$value = is_array($value) ? $value : [];
		foreach ([
			'include_tools',
			'exclude_tools',
			'include_tags',
			'exclude_tags',
			'include_categories',
			'exclude_categories',
			'always_available'
		] as $listKey) {
			if (is_string($value[$listKey] ?? null)) {
				$value[$listKey] = preg_split('/[\r\n,]+/', (string)$value[$listKey]) ?: [];
			}
		}

		try {
			return AgentCapabilitySelectionConfig::fromArray($value)->toArray();
		} catch (\Throwable $e) {
			$errors[] = sprintf($this->translate('invalid_capability_selection', 'Invalid capability selection configuration: %s'), $e->getMessage());
			return (new AgentCapabilitySelectionConfig())->toArray();
		}
	}

	/**
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	protected function listCapabilityComponentOptions(): array {
		return [
			'tools' => $this->listConfiguredComponentOptions(IAgentTool::class),
			'providers' => $this->listConfiguredComponentOptions(IAgentCapabilityProvider::class),
			'modules' => $this->listConfiguredComponentOptions(IAgentModule::class),
			'resourceProviders' => $this->listConfiguredComponentOptions(IAgentResourceProvider::class),
			'promptProviders' => $this->listConfiguredComponentOptions(IAgentPromptProvider::class)
		];
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	protected function listConfiguredComponentOptions(string $interfaceName): array {
		$rows = [];

		try {
			$components = $this->componentResolver->all($interfaceName);

			foreach ($components as $component) {
				if (!$component instanceof IComponent) {
					continue;
				}

				$id = trim($component->id());
				if ($id === '') {
					continue;
				}

				$label = $id;
				$description = '';

				try {
					if ($component instanceof IAgentModule) {
						$manifest = $component->manifest();
						$label = trim($manifest->getTitle()) !== '' ? trim($manifest->getTitle()) : $manifest->getName();
						$description = trim($manifest->getDescription());
					} elseif ($component instanceof IAgentTool) {
						$definitions = $component->getToolDefinitions();
						$definition = is_array($definitions[0] ?? null) ? $definitions[0] : [];
						$function = is_array($definition['function'] ?? null) ? $definition['function'] : $definition;
						$toolLabel = trim((string)($definition['label'] ?? ($function['name'] ?? '')));
						if ($toolLabel !== '') {
							$label = $toolLabel;
						}
						$description = trim((string)($function['description'] ?? ($definition['description'] ?? '')));
					} elseif (method_exists($component, 'name')) {
						$name = trim((string)$component->name());
						if ($name !== '') {
							$label = $name;
						}
					}

					if ($description === '' && method_exists($component, 'getDescription')) {
						$description = trim((string)$component->getDescription());
					}
				} catch (\Throwable) {
					// Keep the component selectable even when optional display metadata fails.
				}

				$rows[] = [
					'id' => $id,
					'label' => $label,
					'description' => $description,
					'implementation' => $component::getName(),
					'class' => $component::class
				];
			}
		} catch (\Throwable) {
			// A failing optional component list must not make the agent editor unusable.
		}

		usort($rows, static function(array $a, array $b): int {
			$cmp = strcasecmp((string)$a['label'], (string)$b['label']);
			return $cmp !== 0 ? $cmp : strcasecmp((string)$a['id'], (string)$b['id']);
		});

		return $rows;
	}

	// ---------------------------------------------------------------------
	// Agent component options
	// ---------------------------------------------------------------------

	/**
	 * @return array<int,array<string,mixed>>
	 */
	protected function listAgentComponentPresetOptions(): array {
		$rows = [];

		$group = $this->presetRepository->getPresets();

		if (!is_array($group)) {
			return [];
		}

		foreach ($group as $id => $settings) {
			if (!is_string($id) || $id === '' || !is_array($settings)) {
				continue;
			}

			$rows[] = $this->normalizeAgentComponentPresetOption($id, $settings);
		}

		usort($rows, static function(array $a, array $b): int {
			$aSort = trim((string)($a['label'] ?? ''));
			$bSort = trim((string)($b['label'] ?? ''));

			if ($aSort === '') {
				$aSort = (string)($a['id'] ?? '');
			}

			if ($bSort === '') {
				$bSort = (string)($b['id'] ?? '');
			}

			$cmp = strcasecmp($aSort, $bSort);

			if ($cmp !== 0) {
				return $cmp;
			}

			return strcasecmp((string)($a['id'] ?? ''), (string)($b['id'] ?? ''));
		});

		return $rows;
	}

	/**
	 * @return array<string,mixed>
	 */
	protected function normalizeAgentComponentPresetOption(string $id, array $settings): array {
		$label = trim((string)($settings['label'] ?? ($settings['name'] ?? '')));

		if ($label === '') {
			$label = $id;
		}

		$storedCapabilities = $settings['capabilities'] ?? [];

		if (!is_array($storedCapabilities)) {
			$storedCapabilities = [];
		}

		$capabilities = $this->derivePresetCapabilities($settings, $storedCapabilities);
		$meta = $settings['meta'] ?? [];

		if (!is_array($meta)) {
			$meta = [];
		}

		return [
			'id' => $id,
			'label' => $label,
			'type' => trim((string)($settings['type'] ?? '')),
			'enabled' => $this->toBool($settings['enabled'] ?? true),
			'capabilities' => array_values(array_filter(array_map('strval', $capabilities))),
			'capability_text' => implode(', ', array_values(array_filter(array_map('strval', $capabilities)))),
			'description' => trim((string)($meta['description'] ?? ($settings['description'] ?? '')))
		];
	}

	protected function normalizeAgentComponentsViewInput(mixed $value): array {
		$errors = [];

		return $this->normalizeAgentComponentsInput($value, $errors);
	}

	protected function normalizeAgentComponentsInput(mixed $value, array &$errors): array {
		if (!is_array($value)) {
			return [];
		}

		$components = [];

		foreach ($value as $row) {
			if (!is_array($row)) {
				continue;
			}

			$preset = $this->normalizeTechnicalKey((string)($row['preset'] ?? ''));

			if ($preset === '') {
				continue;
			}

			$enabled = $this->toBool($row['enabled'] ?? true);
			$presetSettings = $this->loadAgentComponentPresetSettings($preset);
			$attachAs = array_values(array_filter(
				$this->normalizeAgentComponentAttachAs($row, $presetSettings),
				static fn(string $capability): bool => $capability !== 'chatmodel'
			));

			if ($attachAs === []) {
				$errors[] = sprintf($this->translate('component_preset_capability_error', 'Agent component preset "%s" does not expose a tool, memory or context capability.'), $preset);
				continue;
			}

			$component = [
				'preset' => $preset,
				'attach_as' => $attachAs,
				'enabled' => $enabled
			];

			$order = trim((string)($row['order'] ?? ''));

			if ($order !== '') {
				$component['order'] = (int)$order;
			}

			if (in_array('memory', $attachAs, true)) {
				$component['memory_config'] = $this->buildAgentComponentMemoryConfig($row, $order);
			}

			if (in_array('tool', $attachAs, true)) {
				$component['tool_config'] = $this->buildAgentComponentToolConfig($row);
			}

			$components[] = $component;
		}

		return $components;
	}

	protected function normalizeAgentComponentAttachAs(array $row, ?array $presetSettings = null): array {
		if ($presetSettings !== null) {
			return $this->derivePresetCapabilities($presetSettings, []);
		}

		$attachAs = [];

		if (is_array($row['attach_as'] ?? null)) {
			foreach ($row['attach_as'] as $value) {
				$value = strtolower(trim((string)$value));

				if (in_array($value, ['memory', 'context', 'tool', 'chatmodel'], true)) {
					$attachAs[] = $value;
				}
			}
		}

		if ($this->toBool($row['attach_memory'] ?? false)) {
			$attachAs[] = 'memory';
		}

		if ($this->toBool($row['attach_tool'] ?? false)) {
			$attachAs[] = 'tool';
		}

		return array_values(array_unique($attachAs));
	}

	protected function loadAgentComponentPresetSettings(string $preset): ?array {
		if ($preset === '') {
			return null;
		}

		$settings = $this->presetRepository->getPreset($preset);

		return is_array($settings) && $settings !== [] ? $settings : null;
	}

	/**
	 * @param array<string,mixed> $preset
	 * @param array<int|string,mixed> $fallback
	 * @return array<int,string>
	 */
	protected function derivePresetCapabilities(array $preset, array $fallback = []): array {
		$type = $this->normalizeTechnicalKey((string)($preset['type'] ?? ''));
		$map = $this->getResourceCapabilitiesByType();
		$capabilities = $map[$type] ?? [];

		if ($capabilities === []) {
			$capabilities = $fallback;
		}

		return $this->normalizeAttachCapabilityList($capabilities);
	}

	/**
	 * @return array<string,array<int,string>>
	 */
	protected function getResourceCapabilitiesByType(): array {
		if ($this->resourceCapabilitiesByType !== null) {
			return $this->resourceCapabilitiesByType;
		}

		$map = [];

		try {
			$resources = $this->classMap->getInstancesByInterface(IAgentResource::class);
		}
		catch (Throwable) {
			$this->resourceCapabilitiesByType = [];

			return [];
		}

		foreach ($resources as $resource) {
			if (!$resource instanceof IAgentResource) {
				continue;
			}

			$type = $this->normalizeTechnicalKey((string)$resource::getName());

			if ($type === '') {
				continue;
			}

			$capabilities = [];

			if ($resource instanceof IAgentConversationMemory
				|| ($resource instanceof IAgentMemory && !($resource instanceof IAgentContextContributor))) {
				$capabilities[] = 'memory';
			}

			if ($resource instanceof IAgentContextContributor) {
				$capabilities[] = 'context';
			}

			if ($resource instanceof IAgentTool) {
				$capabilities[] = 'tool';
			}

			if ($resource instanceof IAiChatModel) {
				$capabilities[] = 'chatmodel';
			}

			$map[$type] = $this->normalizeAttachCapabilityList($capabilities);
		}

		$this->resourceCapabilitiesByType = $map;

		return $map;
	}

	/**
	 * @return array<int,string>
	 */
	protected function normalizeAttachCapabilityList(mixed $value): array {
		if (is_string($value)) {
			$value = explode(',', $value);
		}

		if (!is_array($value)) {
			return [];
		}

		$result = [];

		foreach ($value as $item) {
			$item = strtolower(trim((string)$item));

			if (in_array($item, ['memory', 'context', 'tool', 'chatmodel'], true)) {
				$result[] = $item;
			}
		}

		return array_values(array_unique($result));
	}

	protected function buildAgentComponentMemoryConfig(array $row, string $order): array {
		$config = is_array($row['memory_config'] ?? null) ? $row['memory_config'] : [];
		$config['enabled'] = $this->fixedValue(true);

		if ($order !== '') {
			$config['priority'] = $this->fixedValue((int)$order);
		}

		return $config;
	}

	protected function buildAgentComponentToolConfig(array $row): array {
		$config = is_array($row['tool_config'] ?? null) ? $row['tool_config'] : [];
		$config['enabled'] = $this->fixedValue(true);

		foreach (['namespace', 'label', 'description', 'category'] as $key) {
			$value = trim((string)($row[$key] ?? $this->getFixedConfigValue($config, $key, '')));

			if ($value !== '') {
				$config[$key] = $this->fixedValue($value);
			}
			else {
				unset($config[$key]);
			}
		}

		$tags = $row['tags'] ?? $this->getFixedConfigValue($config, 'tags', []);
		$tags = $this->normalizeStringList($tags);

		if ($tags !== []) {
			$config['tags'] = $this->fixedValue($tags);
		}
		else {
			unset($config['tags']);
		}

		$priority = trim((string)($row['priority'] ?? $this->getFixedConfigValue($config, 'priority', '')));

		if ($priority !== '') {
			$config['priority'] = $this->fixedValue((int)$priority);
		}
		else {
			unset($config['priority']);
		}

		return $config;
	}

	protected function fixedValue(mixed $value): array {
		return [
			'mode' => 'fixed',
			'value' => $value
		];
	}

	protected function getFixedConfigValue(array $config, string $key, mixed $default): mixed {
		$value = $config[$key] ?? null;

		if (!is_array($value)) {
			return $default;
		}

		if ((string)($value['mode'] ?? '') !== 'fixed') {
			return $default;
		}

		return $value['value'] ?? $default;
	}

	protected function normalizeStringList(mixed $value): array {
		if ($value === null || $value === '') {
			return [];
		}

		if (is_string($value)) {
			$value = explode(',', $value);
		}

		if (!is_array($value)) {
			return [];
		}

		$result = [];

		foreach ($value as $item) {
			$item = trim((string)$item);

			if ($item === '') {
				continue;
			}

			$result[] = $item;
		}

		return array_values(array_unique($result));
	}

	// ---------------------------------------------------------------------
	// Chat model preset options
	// ---------------------------------------------------------------------

	/**
	 * @param array<int,array<string,mixed>> $options
	 * @return array<int,array<string,mixed>>
	 */
	protected function filterPresetOptionsByCapability(array $options, string $capability): array {
		$capability = strtolower(trim($capability));

		return array_values(array_filter($options, static function(array $option) use ($capability): bool {
			$capabilities = is_array($option['capabilities'] ?? null) ? $option['capabilities'] : [];

			return in_array($capability, array_map('strval', $capabilities), true);
		}));
	}

	/**
	 * @param array<int,array<string,mixed>> $options
	 * @return array<int,array<string,mixed>>
	 */
	protected function filterPresetOptionsWithoutCapability(array $options, string $capability): array {
		$capability = strtolower(trim($capability));

		return array_values(array_filter($options, static function(array $option) use ($capability): bool {
			$capabilities = is_array($option['capabilities'] ?? null) ? $option['capabilities'] : [];

			return !in_array($capability, array_map('strval', $capabilities), true);
		}));
	}

	protected function isUsableChatModelPreset(string $id): bool {
		$preset = $this->loadAgentComponentPresetSettings($id);

		if ($preset === null || !$this->toBool($preset['enabled'] ?? true)) {
			return false;
		}

		return in_array('chatmodel', $this->derivePresetCapabilities($preset, []), true);
	}

	// ---------------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------------

	protected function getPostedJsonText(string $base64Field, string $plainField, string $label, array &$errors): string {
		$base64 = trim((string)$this->request->request($base64Field, ''));

		if ($base64 === '') {
			return trim((string)$this->request->request($plainField, ''));
		}

		$decoded = base64_decode($base64, true);

		if (!is_string($decoded)) {
			$errors[] = sprintf($this->translate('base64_decode_error', '%s could not be decoded from base64.'), $label);

			return '';
		}

		return trim($decoded);
	}

	protected function decodePostedJsonValue(string $base64Field, string $plainField, string $label, array &$errors): mixed {
		$raw = $this->getPostedJsonText($base64Field, $plainField, $label, $errors);

		if ($raw === '') {
			return null;
		}

		try {
			return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		}
		catch (JsonException $e) {
			$errors[] = sprintf($this->translate('json_invalid', '%s must be valid JSON: %s'), $label, $e->getMessage());

			return null;
		}
	}

	protected function normalizeTextBlock(string $value): string {
		return str_replace(["\r\n", "\r"], "\n", $value);
	}

	protected function normalizeTechnicalKey(string $value): string {
		$value = strtolower(trim($value));

		return preg_replace('/[^a-z0-9._-]+/', '', $value) ?? '';
	}

	protected function toBool(mixed $value): bool {
		if (is_bool($value)) {
			return $value;
		}

		if (is_int($value)) {
			return $value === 1;
		}

		$value = strtolower(trim((string)$value));

		return in_array($value, ['1', 'true', 'yes', 'on'], true);
	}

}

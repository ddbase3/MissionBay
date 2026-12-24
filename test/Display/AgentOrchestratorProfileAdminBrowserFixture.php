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


// CLI-only fixture. Uses the real ClassMap, profile repository, SettingsStore and displays.
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;

use Base3\Base3Backend\Translation\ModuleTranslation;
use Base3\Core\AssetResolver;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\LinkTarget\Standard\StandardLinkTargetService;
use Base3\Core\ModuleRegistry;
use Base3\Core\MvcView;
use Base3\Core\PluginClassMap;
use Base3\Core\ServiceLocator;
use Base3\Core\Settings\Json\JsonSettingsStore;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Display\AgentOrchestratorProfileAdminDisplay;
use Base3\MissionBay\Display\AgentAdminDisplay;
use Base3\MissionBay\Service\AgentConfigurationService;
use Base3\AssistantRuntime\Service\AgentRuntimeRegistry;
use Base3\Core\State\No\NoStateStore;
use Base3\MissionBay\Job\ScheduledAgentRunnerJob;
use Base3\MissionBay\Test\Display\Fixture\LlmConfigTestClassMap;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlConfigForm;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlExecution;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlSuspensionRepository;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlUsermanager;
use Base3\MissionBay\Display\LlmConfigDisplay;
use Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;

$root = dirname(__DIR__, 4);
$operation = $argv[1];
$language = $argv[2];
$directory = $argv[3];
$cacheDirectory = $argv[4];
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $cacheDirectory . '/'] as $name => $value) {
	define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

$configuration = new ArrayConfiguration(['language' => ['main' => $language], 'directories' => ['data' => $directory], 'fixture' => ['sample' => 'test value']]);
$lang = new SingleLang($configuration);
$registry = new ModuleRegistry();
$translation = new ModuleTranslation($lang, $registry);
$container = new ServiceLocator();
$container->set(IModuleRegistry::class, $registry, IContainer::SHARED);
$container->set(ITranslation::class, $translation, IContainer::SHARED);
$classMap = new PluginClassMap($container);
$store = new JsonSettingsStore($configuration);
$repository = new AgentOrchestratorProfileRepository($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability());
$request = new AgentAdminHitlRequest();
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = ($input['deny'] ?? false) ? AuthorizationDecision::deny() : AuthorizationDecision::allow();
$view = new MvcView($lang);
$assets = new AssetResolver();
$links = new StandardLinkTargetService();
$display = new AgentOrchestratorProfileAdminDisplay($request, $view, $assets, $links, $repository, $authorization, $classMap, $translation);
$llm = new LlmConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()), $classMap), $classMap, $authorization, $assets, $translation, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));

// The agent identity and list are real. Isolate unrelated runtime/provider and execution dependencies.
$agentConfigurations = new AgentConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability());
$isolatedRuntimeMap = new LlmConfigTestClassMap($container);
$execution = new AgentAdminHitlExecution();
$suspensions = new AgentAdminHitlSuspensionRepository();
$agentDisplay = new AgentAdminDisplay($request, $view, $assets, $agentConfigurations, $links, $classMap,
	new AgentAdminHitlConfigForm(), $execution, new AgentRuntimeRegistry($isolatedRuntimeMap), $authorization, $translation,
	new AgentAdminHitlUsermanager(), $suspensions,
	new ScheduledAgentRunnerJob($agentConfigurations, $isolatedRuntimeMap, $configuration, $execution, $suspensions, new NoStateStore()));

$presetRepository = new \Base3\MissionBay\Service\AgentComponentPresetRepository($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability());
$resourceFactory = new \Base3\MissionBay\Agent\AgentResourceFactory($classMap);
$toolProfiles = new \Base3\MissionBay\Profile\AgentToolProfileResolver($store, $presetRepository);
$memoryProfiles = new \Base3\MissionBay\Profile\AgentMemoryProfileResolver($store, $presetRepository, $resourceFactory);
$contextProfiles = new \Base3\MissionBay\Profile\AgentContextProfileResolver($store, $presetRepository, $resourceFactory);
$compiler = new \Base3\MissionBay\Service\AgentFlowCompiler(
	new \Base3\MissionBay\Service\AgentComponentFlowBuilder($presetRepository, new \Base3\MissionBay\Service\AgentComponentPresetFlowExpander($presetRepository)),
	$repository, $toolProfiles, $memoryProfiles, $contextProfiles
);
$components = new \Base3\Core\ComponentResolver($container, $classMap);
$inspector = new \Base3\MissionBay\Composition\AgentCompositionInspector(
	$store, $compiler, new \Base3\MissionBay\Agent\AgentContextFactory($classMap),
	new \Base3\MissionBay\Agent\AgentFlowFactory($classMap, new \Base3\MissionBay\Agent\AgentNodeFactory($classMap)),
	$repository, $toolProfiles, $memoryProfiles, $contextProfiles, $presetRepository,
	new \Base3\MissionBay\Capability\AgentCapabilityDiscoveryService($components),
	new \Base3\MissionBay\Capability\AgentCapabilityCatalogBuilder(),
	new \Base3\MissionBay\Orchestrator\AgentStagePipelineResolver($components, ['capability-discovery', 'capability-selection', 'model-decision', 'action-policy', 'tool-execution', 'context-compaction', 'tool-observation', 'semantic-verification']),
	new \Base3\MissionBay\Service\Memory\AgentMemoryRoleResolver()
);
$composition = new \Base3\MissionBay\Display\AgentCompositionAdminDisplay($request, $view, $assets, $agentConfigurations, $links, $repository, $toolProfiles, $memoryProfiles, $contextProfiles, $compiler, $inspector, $authorization, $classMap, $translation);
$toolDisplay = new \Base3\MissionBay\Display\ToolProfileAdminDisplay($request, $view, $assets, $store, $links, new \Base3\MissionBay\Mcp\McpToolProfileRepository($store), $authorization, $presetRepository, $classMap, $translation);
$memoryDisplay = new \Base3\MissionBay\Display\AgentMemoryProfileAdminDisplay($request, $view, $assets, $store, $links, $memoryProfiles, $contextProfiles, $authorization, $classMap, $translation);
$contextDisplay = new \Base3\MissionBay\Display\AgentContextProfileAdminDisplay($request, $view, $assets, $store, $links, $memoryProfiles, $contextProfiles, $authorization, $classMap, $translation);
$agentDisplays = ['agents-list' => $agentDisplay, 'composition-list' => $composition, 'orchestrators' => $display, 'tool-profiles' => $toolDisplay, 'memory-profiles' => $memoryDisplay, 'context-profiles' => $contextDisplay];
if ($operation === 'names') {
	echo json_encode(array_map(static fn($display) => $display::getName(), $agentDisplays + ['llms' => $llm]), JSON_THROW_ON_ERROR);
	return;
}
if (in_array($operation, ['export', 'agent-transfer-json'], true)) {
	$method = $input['method'] ?? 'POST';
	$request->body = $input['payload'];
	$_GET = $method === 'GET' ? $input['payload'] : [];
	$_POST = $method === 'POST' ? $input['payload'] : [];
	$_SERVER['REQUEST_METHOD'] = $method;
	$_SERVER['HTTP_X_REQUESTED_WITH'] = $input['header'] ?? 'XMLHttpRequest';
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $input['site'] ?? 'same-origin';
	$request->initFromGlobals();
	http_response_code(200);
	$body = ($agentDisplays + ['llms' => $llm])[$input['tab']]->getOutput($operation === 'export' ? 'export' : 'json');
	echo json_encode(['status' => http_response_code(), 'body' => $body], JSON_THROW_ON_ERROR);
	return;
}
if ($operation === 'fragment') {
	echo ($agentDisplays + ['llms' => $llm])[$input['tab']]->getOutput();
	return;
}
$configDisplay = new \Base3\ClientStack\Display\ConfigurationAdminDisplay($request, $view, $assets, $configuration, $links, $authorization);
// The state-store database boundary is isolated; exercise its real SQL page projection.
$stateDatabase = new class extends \Base3\CoreFoundation\Database\Base\AbstractDatabase {
	public function connect(): void {}
	public function connected(): bool { return true; }
	public function scalarQuery(string $query): mixed {
		if (!str_contains($query, 'SELECT COUNT(*)')) throw new RuntimeException('Unexpected fixture query.');
		return 1;
	}
	public function &multiQuery(string $query): array {
		if (!str_contains($query, 'LIMIT')) throw new RuntimeException('Unbounded fixture query.');
		$rows = [['key' => 'fixture.state', 'type' => 'bool', 'value_preview' => 'true', 'stored_value_preview' => 'true', 'expires_state' => 'persistent', 'updated_at' => '2026-12-01 10:00:00']];
		return $rows;
	}
	public function escape(string $str): string { return addslashes($str); }
};
$stateDisplay = new \Base3\ClientStack\Display\StateStoreAdminDisplay($request, $view, $assets, $stateDatabase, $links, $authorization);
// The provider catalog boundary is read-only in this fixture. A reload must not synchronize anything.
$providerService = new class implements \Base3\MessagingFoundation\Api\IMessageTypeSynchronizationService {
	public function syncAll(string $language = 'en'): array { throw new RuntimeException('Unexpected synchronization.'); }
	public function syncOne(string $typeName, string $language = 'en'): array { throw new RuntimeException('Unexpected synchronization.'); }
	public function getProviderSummaries(): array { return [['name' => 'fixtureprovider', 'label' => 'Fixture provider', 'description' => '', 'installed' => true, 'template_id' => 'fixture', 'placeholders' => []]]; }
};
$messageDisplay = new \Base3\MessageHub\Display\MessageTypeSyncAdminDisplay($request, $view, $assets, $links, $providerService, $lang, $authorization);


if ($operation === 'repository-remove') {
	try {
		$repository->remove($input['id']);
		echo json_encode(['ok' => true], JSON_THROW_ON_ERROR);
	}
	catch (RuntimeException $exception) {
		echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_THROW_ON_ERROR);
	}
	return;
}
if (in_array($operation, ['json', 'llm-json', 'agent-json', 'composition-json', 'configuration-json', 'state-json', 'message-json'], true)) {
	$request->body = $input['payload'];
	$_GET = [];
	$_POST = $input['payload'];
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
	$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
	$request->initFromGlobals();
	http_response_code(200);
	$output = match ($operation) {
		'json' => $display->getOutput('json'),
		'agent-json' => $agentDisplay->getOutput('json'),
		'llm-json' => $llm->getOutput('json'),
		'composition-json' => $composition->getOutput('json'),
		'configuration-json' => $configDisplay->getOutput('json'),
		'state-json' => $stateDisplay->getOutput('json'),
		'message-json' => $messageDisplay->getOutput('json')
	};
	echo json_encode(['status' => http_response_code(), 'body' => $output === '' ? null : json_decode($output, true, 512, JSON_THROW_ON_ERROR)], JSON_THROW_ON_ERROR);
	return;
}
if (in_array($operation, ['orchestrators', 'llms', 'agents-list', 'composition-list', 'configuration-list', 'state-list', 'message-list'], true)) {
	echo match ($operation) {
		'orchestrators' => $display->getOutput(),
		'agents-list' => $agentDisplay->getOutput(),
		'llms' => $llm->getOutput(),
		'composition-list' => $composition->getOutput(),
		'configuration-list' => $configDisplay->getOutput(),
		'state-list' => $stateDisplay->getOutput(),
		'message-list' => $messageDisplay->getOutput()
	};
	return;
}
if ($operation !== 'tab') throw new InvalidArgumentException('Unknown fixture operation.');
$active = $input['active'];
$initialAjax = $input['ajax'];
$entry = static fn(string $name, string $label): array => ['name' => $name, 'label' => $label, 'href' => '#tab-' . $name, 'url' => 'https://fixture.invalid/tabs/' . $name];
$content = $initialAjax ? '' : match ($active) {
	'orchestrators' => $display->getOutput(),
	'agents-list' => $agentDisplay->getOutput(),
	'llms' => $llm->getOutput(),
		'composition-list' => $composition->getOutput(),
		'configuration-list' => $configDisplay->getOutput(),
		'state-list' => $stateDisplay->getOutput(),
		'message-list' => $messageDisplay->getOutput(),
	'tool-profiles' => $toolDisplay->getOutput(),
	'memory-profiles' => $memoryDisplay->getOutput(),
	'context-profiles' => $contextDisplay->getOutput()
};
$view = new MvcView($lang);
$view->setPath(DIR_PLUGIN . 'ClientStack');
$view->setTemplate('Display/TabControlDisplay.php');
foreach ([
	'controlId' => 'orchestrator-test-tabs',
	'translations' => ['primary_navigation' => 'Settings', 'secondary_navigation' => 'Sections', 'more_tabs' => 'More', 'loading' => 'Loading', 'load_failed' => 'Tab failed'],
	'tabs' => [
		['name' => 'provider', 'label' => 'Provider', 'displays' => [$entry('llms', 'LLMs')]],
		['name' => 'agents', 'label' => 'Agents', 'displays' => [$entry('orchestrators', 'Orchestrators'), $entry('agents-list', 'Agents'), $entry('composition-list', 'Composition'), $entry('tool-profiles', 'Tool profiles'), $entry('memory-profiles', 'Memory profiles'), $entry('context-profiles', 'Context profiles')]],
		['name' => 'base3', 'label' => 'BASE3', 'displays' => [$entry('configuration-list', 'Configuration'), $entry('groups-list', 'Groups'), $entry('state-list', 'StateStore')]],
		['name' => 'messaging', 'label' => 'MessageHub', 'displays' => [$entry('message-list', 'Message types')]]
	],
	'activeTab' => $active === 'llms' ? 'provider' : 'agents',
	'activeDisplay' => $active,
	'defaultDisplay' => $active,
	'activeUrl' => 'https://fixture.invalid/tabs/' . $active,
	'initialLoadViaAjax' => $initialAjax,
	'content' => $content,
	'emptyMessage' => 'Empty'
] as $key => $value) $view->assign($key, $value);
echo $view->loadTemplate();

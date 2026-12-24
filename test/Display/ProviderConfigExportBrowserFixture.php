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


// CLI only. Actual provider displays, ClassMap, SettingsStore and report exporters.
if(PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;

use Base3\Base3Backend\Translation\ModuleTranslation;
use Base3\Core\AssetResolver;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\ConfigValue\Resolver\ConfigValueResolver;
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
use Base3\MissionBay\Agent\AgentConfigValueResolver;
use Base3\MissionBay\Display\ConnectionConfigDisplay;
use Base3\MissionBay\Display\EmbeddingConfigDisplay;
use Base3\MissionBay\Display\ImageConfigDisplay;
use Base3\MissionBay\Display\LlmConfigDisplay;
use Base3\MissionBay\Display\ParserServiceConfigDisplay;
use Base3\MissionBay\Display\SearchConfigDisplay;
use Base3\MissionBay\Display\SpeechToTextConfigDisplay;
use Base3\MissionBay\Display\TextToSpeechConfigDisplay;
use Base3\MissionBay\Display\VectorSearchConfigDisplay;
use Base3\MissionBay\Display\VectorStoreConfigDisplay;
use Base3\MissionBay\Display\WorkspaceConfigDisplay;
use Base3\MissionBay\ParserService\ConfiguredParserServiceResolver;
use Base3\MissionBay\ParserService\ParserServiceTestService;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Service\MaterializerNullLogger;

$root = dirname(__DIR__, 4);
[$operation, $language, $directory, $cacheDirectory] = array_slice($argv, 1);
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
foreach(['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $cacheDirectory . '/'] as $name => $value) define($name, $value);
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();
$configuration = new ArrayConfiguration(['language' => ['main' => $language], 'directories' => ['data' => $directory]]);
$lang = new SingleLang($configuration);
$registry = new ModuleRegistry();
$translation = new ModuleTranslation($lang, $registry);
$container = new ServiceLocator();
$container->set(IModuleRegistry::class, $registry, IContainer::SHARED);
$container->set(ITranslation::class, $translation, IContainer::SHARED);
$classMap = new PluginClassMap($container);
$store = new JsonSettingsStore($configuration);
$request = new AgentAdminHitlRequest();
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = ($input['deny'] ?? false) ? AuthorizationDecision::deny() : AuthorizationDecision::allow();
$view = new MvcView($lang);
$links = new StandardLinkTargetService();
$assets = new AssetResolver();
$values = new ConfigValueResolver($classMap);
$connections = new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability());
$runtime = new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, $connections, $classMap), $classMap, new AgentConfigValueResolver($values), $connections);
$classes = [
	'llms' => LlmConfigDisplay::class, 'embedding' => EmbeddingConfigDisplay::class, 'image' => ImageConfigDisplay::class,
	'search' => SearchConfigDisplay::class, 'stt' => SpeechToTextConfigDisplay::class, 'tts' => TextToSpeechConfigDisplay::class,
	'vectorstore' => VectorStoreConfigDisplay::class, 'workspace' => WorkspaceConfigDisplay::class, 'vectorsearch' => VectorSearchConfigDisplay::class
];
$displays = [];
foreach($classes as $key => $class) $displays[$key] = new $class($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, $connections, $classMap), $classMap, $authorization, $assets, $translation, $connections);
$displays['parser'] = new ParserServiceConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, $connections, $classMap), $classMap, new ConfiguredParserServiceResolver($runtime), new ParserServiceTestService(new MaterializerNullLogger()), $authorization, $assets, $translation, $connections);
$displays['connections'] = new ConnectionConfigDisplay($view, $request, $links, $connections, $assets, $classMap, $translation, $values, $authorization);
if($operation === 'names') {
	echo json_encode(array_map(static fn($display) => $display::getName(), $displays), JSON_THROW_ON_ERROR);
	return;
}
if(in_array($operation, ['export', 'json'], true)) {
	$method = $input['method'] ?? 'POST';
	$request->body = $input['payload'];
	$_GET = $method === 'GET' ? $input['payload'] : [];
	$_POST = $method === 'POST' ? $input['payload'] : [];
	$_SERVER['REQUEST_METHOD'] = $method;
	$_SERVER['HTTP_X_REQUESTED_WITH'] = $input['header'] ?? 'XMLHttpRequest';
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $input['site'] ?? 'same-origin';
	$request->initFromGlobals();
	http_response_code(200);
	$body = $displays[$input['tab']]->getOutput($operation);
	echo json_encode(['status' => http_response_code(), 'body' => $body], JSON_THROW_ON_ERROR);
	return;
}
if($operation === 'fragment') {
	echo $displays[$input['tab']]->getOutput();
	return;
}
if($operation !== 'tab') throw new InvalidArgumentException('Unknown fixture operation.');
$active = $input['active'];
$entry = static fn(string $name): array => ['name' => $name, 'label' => $name, 'href' => '#tab-' . $name, 'url' => 'https://fixture.invalid/tabs/' . $name];
$content = $input['ajax'] ? '' : $displays[$active]->getOutput();
$view = new MvcView($lang);
$view->setPath(DIR_PLUGIN . 'ClientStack');
$view->setTemplate('Display/TabControlDisplay.php');
foreach([
	'controlId' => 'provider-test-tabs',
	'translations' => ['primary_navigation' => 'Settings', 'secondary_navigation' => 'Sections', 'more_tabs' => 'More', 'loading' => 'Loading', 'load_failed' => 'Tab failed'],
	'tabs' => [['name' => 'provider', 'label' => 'Provider', 'displays' => array_map($entry, array_keys($displays))], ['name' => 'other', 'label' => 'Other', 'displays' => [$entry('other')]]],
	'activeTab' => 'provider', 'activeDisplay' => $active, 'defaultDisplay' => $active,
	'activeUrl' => 'https://fixture.invalid/tabs/' . $active, 'initialLoadViaAjax' => $input['ajax'], 'content' => $content, 'emptyMessage' => 'Empty'
] as $key => $value) $view->assign($key, $value);
echo $view->loadTemplate();

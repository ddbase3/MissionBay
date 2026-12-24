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


// CLI only: actual display, PHP templates and exporter discovery. The SQL boundary uses a synthetic SQLite database.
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
use Base3\CoreFoundation\Database\Base\AbstractDatabase;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\MissionBay\Api\IAgentTool;
use Base3\MissionBay\Display\AgentToolLogAdminDisplay;
use Base3\MissionBay\Display\LlmConfigDisplay;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;

$root = dirname(__DIR__, 4);
[$operation, $language, $directory, $cacheDirectory] = array_slice($argv, 1);
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $cacheDirectory . '/'] as $name => $value) define($name, $value);
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

final class ToolLogFixtureDatabase extends AbstractDatabase {
	private $process;
	private array $pipes = [];
	public array $queries = [];
	public function __construct(array $input) {
		$this->process = proc_open(['python3', __DIR__ . '/AgentToolLogExportBrowserTest.py', '--sql'], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => STDERR], $this->pipes);
		if (!is_resource($this->process)) throw new RuntimeException('Fixture SQL bridge unavailable.');
		$this->exchange(['seed' => (int)($input['count'] ?? 7), 'oversize' => (bool)($input['oversize'] ?? false), 'change' => (bool)($input['change'] ?? false)]);
	}
	private function exchange(array $input): array {
		fwrite($this->pipes[0], json_encode($input, JSON_THROW_ON_ERROR) . "\n");
		$result = json_decode(fgets($this->pipes[1]), true, 512, JSON_THROW_ON_ERROR);
		if (isset($result['error'])) throw new RuntimeException($result['error']);
		return $result['rows'];
	}
	public function connect(): void {}
	public function connected(): bool { return is_resource($this->process); }
	public function escape(string $str): string { return str_replace("'", "''", $str); }
	public function &multiQuery(string $query): array { $this->queries[] = $query; $rows = $this->exchange(['sql' => $query]); return $rows; }
	public function singleQuery(string $query): ?array { return $this->multiQuery($query)[0] ?? null; }
	public function scalarQuery(string $query): mixed { $row = $this->singleQuery($query); return $row === null ? null : reset($row); }
	public function disconnect(): void { if ($this->connected()) { fclose($this->pipes[0]); fclose($this->pipes[1]); proc_close($this->process); } }
	public function __destruct() { $this->disconnect(); }
}

$configuration = new ArrayConfiguration(['language' => ['main' => $language], 'directories' => ['data' => $directory]]);
$lang = new SingleLang($configuration);
$registry = new ModuleRegistry();
$translation = new ModuleTranslation($lang, $registry);
$container = new ServiceLocator();
$container->set(IModuleRegistry::class, $registry, IContainer::SHARED);
$container->set(ITranslation::class, $translation, IContainer::SHARED);
$classMap = new class($container) extends PluginClassMap {
	public function &getInstances(array $criteria = []) {
		// The fixture data supplies tool names, without constructing external tool dependencies.
		if (($criteria['interface'] ?? null) === IAgentTool::class) { $tools = []; return $tools; }
		return parent::getInstances($criteria);
	}
};
$request = new AgentAdminHitlRequest();
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = ($input['deny'] ?? false) ? AuthorizationDecision::deny() : AuthorizationDecision::allow();
$view = new MvcView($lang);
$assets = new AssetResolver();
$links = new StandardLinkTargetService();
$database = new ToolLogFixtureDatabase($input);
$display = new AgentToolLogAdminDisplay($request, $view, $assets, $database, $classMap, $links, $authorization, $translation);
$store = new JsonSettingsStore($configuration);
$llm = new LlmConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()), $classMap), $classMap, $authorization, $assets, $translation, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));

if (in_array($operation, ['json', 'llm-json'], true)) {
	$request->body = $input['payload'];
	$_GET = [];
	$_POST = $input['payload'];
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
	$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
	$request->initFromGlobals();
	http_response_code(200);
	$output = ($operation === 'json' ? $display : $llm)->getOutput('json');
	echo json_encode(['status' => http_response_code(), 'body' => $output, 'queries' => $database->queries], JSON_THROW_ON_ERROR);
	return;
}
if ($operation === 'logs' || $operation === 'llms') {
	echo ($operation === 'logs' ? $display : $llm)->getOutput();
	return;
}
if ($operation !== 'tab') throw new InvalidArgumentException('Unknown fixture operation.');
$active = $input['active'];
$entry = static fn(string $name, string $label): array => ['name' => $name, 'label' => $label, 'href' => '#tab-' . $name, 'url' => 'https://fixture.invalid/tabs/' . $name];
$content = $input['ajax'] ? '' : ($active === 'logs' ? $display : $llm)->getOutput();
$view = new MvcView($lang);
$view->setPath(DIR_PLUGIN . 'ClientStack');
$view->setTemplate('Display/TabControlDisplay.php');
foreach ([
	'controlId' => 'tool-log-test-tabs',
	'translations' => ['primary_navigation' => 'Settings', 'secondary_navigation' => 'Sections', 'more_tabs' => 'More', 'loading' => 'Loading', 'load_failed' => 'Tab failed'],
	'tabs' => [
		['name' => 'provider', 'label' => 'Provider', 'displays' => [$entry('llms', 'LLMs')]],
		['name' => 'tools', 'label' => 'Agent tools', 'displays' => [$entry('logs', 'Tool log')]]
	],
	'activeTab' => $active === 'logs' ? 'tools' : 'provider', 'activeDisplay' => $active, 'defaultDisplay' => $active,
	'activeUrl' => 'https://fixture.invalid/tabs/' . $active, 'initialLoadViaAjax' => $input['ajax'], 'content' => $content, 'emptyMessage' => 'Empty'
] as $key => $value) $view->assign($key, $value);
echo $view->loadTemplate();

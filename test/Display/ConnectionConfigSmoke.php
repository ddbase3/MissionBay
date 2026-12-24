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


/**
 * Exercises the existing administration endpoint and runtime secret resolver.
 */
use Base3\AssistantFoundation\Api\IConnectionDriverDefinition;
use Base3\Core\AssetResolver;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\ConfigValue\Mode\ConfigurationConfigValueModeResolver;
use Base3\Core\ConfigValue\Mode\EnvConfigValueModeResolver;
use Base3\Core\ConfigValue\Mode\FileConfigValueModeResolver;
use Base3\Core\ConfigValue\Mode\FixedConfigValueModeResolver;
use Base3\Core\ConfigValue\Resolver\ConfigValueResolver;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\LinkTarget\Standard\StandardLinkTargetService;
use Base3\Core\MvcView;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\ConfigValue\Api\IConfigValueModeResolver;
use Base3\MissionBay\Agent\AgentConfigValueResolver;
use Base3\MissionBay\ConnectionDriver\HttpConnectionDriverDefinition;
use Base3\MissionBay\Display\ConnectionConfigDisplay;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlTranslation;
use Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap;
use Base3\MissionBay\Test\ParserService\ResolverTestSettingsStore;
use Base3\MissionBay\Transport\OpenAiCompatibleTransport;

$root = dirname(__DIR__, 4);
foreach(['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/'] as $name => $value) {
	if(!defined($name)) define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

function verifyConnection(bool $condition, string $message): void {
	if(!$condition) throw new RuntimeException($message);
}

$configuration = new ArrayConfiguration(['language' => ['main' => 'en'], 'api' => ['secret' => 'connection-test-secret']]);
$classMap = new ConnectionConfigTestClassMap([
	IConnectionDriverDefinition::class => [new HttpConnectionDriverDefinition()],
	IConfigValueModeResolver::class => [new FixedConfigValueModeResolver(), new EnvConfigValueModeResolver(), new ConfigurationConfigValueModeResolver($configuration), new FileConfigValueModeResolver()]
]);
$values = new ConfigValueResolver($classMap);
$store = new ResolverTestSettingsStore([]);
$runtime = new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $classMap, new AgentConfigValueResolver($values), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = AuthorizationDecision::allow();
$request = new AgentAdminHitlRequest();
$display = new ConnectionConfigDisplay(new MvcView(new SingleLang($configuration)), $request, new StandardLinkTargetService(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $classMap, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()), new AssetResolver(), $classMap, new AgentAdminHitlTranslation(), $values, $authorization);
$call = static function(array $payload, string $method = 'POST', string $header = 'XMLHttpRequest', string $fetchSite = 'same-origin') use ($request, $display): array {
	$_SERVER['REQUEST_METHOD'] = $method;
	$_SERVER['HTTP_X_REQUESTED_WITH'] = $header;
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $fetchSite;
	$request->initFromGlobals();
	$request->body = $payload;
	http_response_code(200);
	$output = $display->getOutput('json');
	return ['http' => http_response_code(), 'output' => $output, 'json' => $output === '' ? [] : json_decode($output, true, 512, JSON_THROW_ON_ERROR)];
};
$base = ['action' => 'save', 'creating' => true, 'id' => 'alpha', 'name' => 'Alpha', 'type' => 'http', 'driver' => 'http', 'baseUrl' => 'https://example.invalid', 'authType' => 'bearer', 'authHeaderName' => 'Authorization', 'timeoutSeconds' => 12, 'scope' => 'global', 'enabled' => true, 'options' => '{"example":42}', 'secretConfig' => '{"mode":"fixed","value":"connection-test-secret"}'];
verifyConnection($call($base, 'GET')['http'] === 403, 'GET must not save');
verifyConnection($call($base, 'POST', '')['http'] === 403, 'Simple POST must not save');
verifyConnection($call($base, 'POST', 'XMLHttpRequest', 'cross-site')['http'] === 403, 'Cross-site POST must not save');
$authorization->decision = AuthorizationDecision::deny();
foreach(['list', 'save', 'remove'] as $action) verifyConnection($call(array_replace($base, ['action' => $action]))['http'] === 403, 'Authorization denial failed: ' . $action);
verifyConnection($store->getGroup('connection') === [], 'Denied requests changed the store');
$authorization->decision = AuthorizationDecision::allow();
$result = $call($base);
verifyConnection($result['json']['status'] === 'ok', 'Create failed');
verifyConnection(!str_contains($result['output'], 'connection-test-secret'), 'Create returned fixed secret');
verifyConnection($call($base)['json']['status'] === 'error', 'Duplicate creation overwrote a record');
$edit = array_replace($base, ['creating' => false, 'name' => 'Alpha changed', 'keepSecret' => true, 'secretConfig' => '{"mode":"fixed","configured":true}']);
verifyConnection($call($edit)['json']['status'] === 'ok', 'Keep fixed secret failed');
verifyConnection($runtime->resolveConnectionSecret($runtime->loadConnectionConfig('alpha')) === 'connection-test-secret', 'Fixed secret not retained');
$replace = array_replace($edit, ['secretConfig' => '{"mode":"fixed","value":"replacement"}']);
verifyConnection($call($replace)['json']['status'] === 'ok', 'Replace fixed secret failed');
verifyConnection($runtime->resolveConnectionSecret($runtime->loadConnectionConfig('alpha')) === 'replacement', 'New secret ignored because keep was set');
putenv('MB_CONNECTION_TEST=connection-test-secret');
$file = tempnam(sys_get_temp_dir(), 'mb-connection-test-');
file_put_contents($file, 'connection-test-secret');
try {
	foreach([
		['mode' => 'env', 'name' => 'MB_CONNECTION_TEST'],
		['mode' => 'configuration', 'group' => 'api', 'key' => 'secret'],
		['mode' => 'file', 'path' => $file, 'trim' => false]
	] as $secret) {
		verifyConnection($call(array_replace($edit, ['secretConfig' => json_encode($secret)]))['json']['status'] === 'ok', 'Secret mode save failed');
		$config = $runtime->loadConnectionConfig('alpha');
		verifyConnection($config->getAuthSecretConfig() === $secret, 'Secret definition changed');
		verifyConnection($runtime->resolveConnectionSecret($config) === 'connection-test-secret', 'Secret resolution failed');
	}
	verifyConnection($call($edit)['json']['status'] === 'error', 'Fixed keep accepted a file secret');
	verifyConnection($call(array_replace($edit, ['authType' => 'none', 'secretConfig' => '{}']))['json']['status'] === 'ok', 'No-auth save failed');
	verifyConnection($runtime->loadConnectionConfig('alpha')->getAuthSecretConfig() === [], 'No-auth retained secret');
	for($i = 0; $i < 75; $i++) {
		$id = sprintf('row-%02d', $i);
		verifyConnection($call(array_replace($base, ['id' => $id, 'name' => $id, 'enabled' => $i % 2 === 0]))['json']['status'] === 'ok', 'Grid fixture save failed');
	}
	$list = $call(['action' => 'list', 'page' => 2, 'pageSize' => 50, 'search' => 'row-', 'sort' => 'id', 'direction' => 'asc']);
	verifyConnection($list['json']['data']['total'] === 75 && count($list['json']['data']['connections']) === 25, 'Infinite scroll slice incorrect');
	verifyConnection($list['json']['data']['connections'][0]['id'] === 'row-50', 'Ordering incorrect');
	verifyConnection(!str_contains($list['output'], 'connection-test-secret'), 'List exposed fixed secret');
	$list = $call(['action' => 'list', 'filters' => ['enabled' => '0'], 'sort' => 'id', 'direction' => 'desc']);
	verifyConnection($list['json']['data']['total'] === 37 && $list['json']['data']['connections'][0]['id'] === 'row-73', 'Disabled filter or descending order incorrect');
	verifyConnection(count($call(['action' => 'list'])['json']['data']['connections']) === 76, 'Legacy full list lost records');
	verifyConnection($call(['action' => 'remove', 'id' => 'row-00'])['json']['status'] === 'ok' && !$store->has('connection', 'row-00'), 'Removal failed');
	$transport = new OpenAiCompatibleTransport();
	$headers = new ReflectionMethod($transport, 'buildHeaders');
	foreach([
		['none', '', '', ['Content-Type: application/json']],
		['bearer', '', 'token', ['Content-Type: application/json', 'Authorization: Bearer token']],
		['api-key', 'X-Test-Key', 'token', ['Content-Type: application/json', 'X-Test-Key: token']],
		['basic', '', 'test:password', ['Content-Type: application/json', 'Authorization: Basic ' . base64_encode('test:password')]]
	] as [$auth, $header, $secret, $expected]) {
		verifyConnection($headers->invoke($transport, ['auth_type' => $auth, 'auth_header_name' => $header, 'apikey' => $secret]) === $expected, 'Shared authentication header failed: ' . $auth);
	}
	$before = $store->getGroup('connection');
	verifyConnection($call(['action' => 'test', 'id' => 'row-02'])['json']['status'] === 'error', 'Removed connection test action still accepted');
	verifyConnection($before === $store->getGroup('connection'), 'Unsupported action changed settings');
	verifyConnection(str_contains($display->getOutput('html'), 'connection-config-admin'), 'HTML rendering failed');
	foreach(glob(dirname(__DIR__, 2) . '/lang/Administration/*.ini') as $lang) {
		$bricks = parse_ini_file($lang, true, INI_SCANNER_RAW)['missionbay_admin'];
		foreach(array_keys(parse_ini_file(dirname(__DIR__, 2) . '/lang/Administration/en.ini', true, INI_SCANNER_RAW)['missionbay_admin']) as $key) {
			if(in_array($key, ['connection_request_denied', 'connection_delete_confirm', 'connection_secret_required', 'connection_secret_keep_hint'], true)) verifyConnection(!empty($bricks[$key]), 'Missing translation: ' . $key . ' in ' . basename($lang));
		}
	}
	echo "PASS: connection configuration backend smoke\n";
} finally {
	unlink($file);
	putenv('MB_CONNECTION_TEST');
}

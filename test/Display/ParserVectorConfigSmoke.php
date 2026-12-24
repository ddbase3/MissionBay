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
 * Real display, authorization, resolver and service test paths, with no external requests.
 */
use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\AssistantFoundation\Api\IConfigurableVectorSearch;
use Base3\Core\AssetResolver;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\ConfigValue\Resolver\ConfigValueResolver;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\LinkTarget\Standard\StandardLinkTargetService;
use Base3\Core\MvcView;
use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\MissionBay\Agent\AgentConfigValueResolver;
use Base3\MissionBay\Display\ParserServiceConfigDisplay;
use Base3\MissionBay\Display\VectorStoreConfigDisplay;
use Base3\MissionBay\Display\VectorSearchConfigDisplay;
use Base3\MissionBay\Feature\VectorSearchConfigFeature;
use Base3\MissionBay\ParserService\ConfiguredParserServiceResolver;
use Base3\MissionBay\ParserService\ParserServiceTestService;
use Base3\MissionBay\ParserService\DoclingParserService;
use Base3\MissionBay\ParserService\UnstructuredParserService;
use Base3\MissionBay\Retrieval\DefaultRetrievalCollectionDefinition;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\ConfiguredServiceTestService;
use Base3\MissionBay\VectorStore\QdrantVectorStoreService;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlTranslation;
use Base3\MissionBay\Test\Display\Fixture\ParserVectorConfigTestClassMap;
use Base3\MissionBay\Test\Display\Fixture\ParserVectorConfigTestParser;
use Base3\MissionBay\Test\ParserService\ResolverTestSettingsStore;
use Base3\MissionBay\Test\Service\MaterializerNullLogger;
use Base3\MissionBay\Test\VectorStore\QdrantVectorStoreServiceTestDouble1;
use Base3\MissionBay\Test\VectorStore\QdrantVectorStoreServiceTestDouble2;

$root = dirname(__DIR__, 4);
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $root . '/tmp/'] as $name => $value) {
	if (!defined($name)) define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

function verifyParserVector(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException($message);
}

$connection = ['id' => 'provider', 'name' => 'Provider', 'driver' => 'http', 'type' => 'http', 'baseUrl' => 'https://example.invalid', 'auth' => ['type' => 'bearer', 'headerName' => 'Authorization', 'secret' => ['mode' => 'fixed', 'value' => 'parser-vector-test-secret']], 'enabled' => true];
$store = new ResolverTestSettingsStore(['connection' => ['provider' => $connection, 'off' => array_replace($connection, ['id' => 'off', 'name' => 'Offline', 'enabled' => false])], 'service-llm' => ['llm' => ['id' => 'llm', 'name' => 'Unchanged']]]);
$map = new ParserVectorConfigTestClassMap(new ServiceLocator());
$parser = new ParserVectorConfigTestParser();
$calls = [];
$vector = new QdrantVectorStoreServiceTestDouble1(new DefaultRetrievalCollectionDefinition(new QdrantVectorStoreServiceTestDouble2()), [
	['http' => 200, 'raw' => '{"result":{"collections":[{"name":"one"},{"name":"two"}]}}', 'error' => ''],
	['http' => 503, 'raw' => '', 'error' => 'Fixture provider unavailable']
], $calls);
$map->drivers = [DoclingParserService::class => $parser, UnstructuredParserService::class => $parser, QdrantVectorStoreService::class => $vector];
// The supplied MissionBay archive has no built-in vector-search driver definition.
// Exercise the existing extension contract with test-only metadata, never register a production driver.
$vectorSearchDefinition = new class implements IServiceDriverDefinition {
	public static function getName(): string { return 'parservectorfixturedefinition'; }
	public function getDriver(): string { return 'fixture-vectorsearch'; }
	public function getServiceType(): string { return 'vectorsearch'; }
	public function getLabel(): string { return 'Fixture vector search'; }
	public function requiresConnection(): bool { return true; }
	public function getSupportedConnectionTypes(): array { return ['http']; }
	public function getImplementationInterface(): string { return IConfigurableVectorSearch::class; }
	public function getImplementationName(): string { return 'fixture-vectorsearch'; }
	public function getConfigSchema(): array { return ['type' => 'object', 'properties' => ['collection' => ['type' => 'string', 'required' => true]]]; }
	public function getDefaultConfig(): array { return ['model' => 'qdrant', 'options' => ['collection' => 'courses']]; }
};
$runtime = new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, new AgentConfigValueResolver(new ConfigValueResolver($map)), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
$logger = new MaterializerNullLogger();
$map->tester = new ConfiguredServiceTestService($runtime, $logger);
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = AuthorizationDecision::allow();
$request = new AgentAdminHitlRequest();
$view = new MvcView(new SingleLang(new ArrayConfiguration(['language' => ['main' => 'en']])));
$links = new StandardLinkTargetService();
$assets = new AssetResolver();
$translation = new AgentAdminHitlTranslation();
$displays = [
	'parser' => new ParserServiceConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, new ConfiguredParserServiceResolver($runtime), new ParserServiceTestService($logger), $authorization, $assets, $translation, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())),
	'vectorstore' => new VectorStoreConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, $assets, $translation, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())),
	'vectorsearch' => new VectorSearchConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, $assets, $translation, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()))
];
$call = static function (string $type, array $payload, string $method = 'POST', string $header = 'XMLHttpRequest', string $site = 'same-origin') use ($request, $displays): array {
	$_GET = $method === 'GET' ? $payload : [];
	$_POST = $method === 'POST' ? $payload : [];
	$_SERVER['REQUEST_METHOD'] = $method;
	$_SERVER['HTTP_X_REQUESTED_WITH'] = $header;
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
	$request->initFromGlobals();
	http_response_code(200);
	$body = $displays[$type]->getOutput('json');
	return ['http' => http_response_code(), 'body' => $body, 'json' => $body === '' ? [] : json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
};
$common = ['action' => 'save', 'id' => 'sample', 'name' => 'Sample', 'connection' => 'provider', 'enabled' => '1', 'options' => '{"custom":{"flag":true}}'];
$payloads = [
	'parser' => array_merge($common, ['driver' => 'qualitus-docling-parser', 'model' => 'default', 'contentType' => 'application/x-agent-content-json', 'supportedTypes' => "FILE, text\nfile", 'priority' => '45', 'maxBytes' => '0', 'fileField' => 'file', 'timeoutSeconds' => '90', 'connectTimeoutSeconds' => '20']),
	'vectorstore' => array_merge($common, ['driver' => 'qdrant-vectorstore', 'model' => 'qdrant', 'createPayloadIndexes' => '0', 'timeoutSeconds' => '90', 'connectTimeoutSeconds' => '20']),
	'vectorsearch' => array_merge($common, ['driver' => 'fixture-vectorsearch', 'model' => 'qdrant', 'collection' => 'courses'])
];
$empty = $call('vectorsearch', ['action' => 'list', 'page' => 1], 'GET')['json']['data'];
verifyParserVector($empty['drivers'] === [] && $empty['vectorsearches'] === [] && $empty['total'] === 0, 'No-driver state must not synthesize a driver');
$map->extraDefinitions[] = $vectorSearchDefinition;
foreach ($payloads as $type => $payload) {
	foreach (['save', 'test', 'remove'] as $action) {
		$data = array_replace($payload, ['action' => $action]);
		foreach ([['GET', 'XMLHttpRequest', 'same-origin'], ['POST', '', 'same-origin'], ['POST', 'XMLHttpRequest', 'cross-site'], ['POST', 'XMLHttpRequest', 'same-site']] as [$method, $header, $site]) {
			verifyParserVector($call($type, $data, $method, $header, $site)['http'] === 403, "$type accepted an unprotected request");
		}
	}
	$authorization->decision = AuthorizationDecision::deny();
	foreach (['list', 'save', 'test', 'remove'] as $action) verifyParserVector($call($type, array_replace($payload, ['action' => $action]))['http'] === 403, "$type authorization denial failed");
	verifyParserVector($displays[$type]->getOutput('html') === '', "$type denied HTML rendered");
	verifyParserVector($store->getGroup('service-' . $type) === [], 'Denied request wrote settings');
	$authorization->decision = AuthorizationDecision::allow();
	$result = $call($type, $payload);
	verifyParserVector($result['json']['status'] === 'ok', "$type save failed: " . $result['body']);
}
verifyParserVector($parser->calls === [] && $calls === [], 'A denied request reached a provider');
verifyParserVector(end($authorization->requests)->permission->permission === VectorSearchConfigFeature::getName(), 'Vector-search feature changed');
$parserSaved = $store->get('service-parser', 'sample');
$vectorSaved = $store->get('service-vectorstore', 'sample');
$searchSaved = $store->get('service-vectorsearch', 'sample');
verifyParserVector($parserSaved['options'] == ['custom' => ['flag' => true], 'contentType' => 'application/x-agent-content-json', 'supportedTypes' => ['file', 'text'], 'priority' => 45, 'maxBytes' => 0, 'fileField' => 'file', 'timeoutSeconds' => 90, 'connectTimeoutSeconds' => 20], 'Parser options changed');
verifyParserVector($vectorSaved['options'] == ['custom' => ['flag' => true], 'createPayloadIndexes' => false, 'timeoutSeconds' => 90, 'connectTimeoutSeconds' => 20], 'Vector-store options changed');
verifyParserVector($searchSaved['options'] == ['custom' => ['flag' => true], 'collection' => 'courses'], 'Vector-search options changed');
foreach (['qualitus-docling-parser', 'unstructured-parser'] as $driver) {
	$test = $call('parser', array_replace($payloads['parser'], ['action' => 'test', 'driver' => $driver, 'priority' => '87', 'fileField' => 'files']));
	verifyParserVector($test['json']['status'] === 'ok', 'Parser test failed: ' . $test['body']);
	$result = $test['json']['data']['test'];
	verifyParserVector($result['driver'] === $driver && $result['inputType'] === 'file' && $result['textLength'] > 0 && str_contains($result['preview'], 'BASE3 parser service test marker') && !array_key_exists('ok', $result), 'Original parser test contract changed');
	$options = end($parser->calls)['options'];
	verifyParserVector($options['priority'] === 87 && $options['file_field'] === 'files' && $options['auth_secret'] === 'parser-vector-test-secret', 'Parser runtime draft not applied');
	verifyParserVector($parser->lastFile !== null && !is_file($parser->lastFile), 'Parser test retained its temporary file');
	verifyParserVector(!str_contains($test['body'], 'parser-vector-test-secret') && $store->get('service-parser', 'sample') === $parserSaved, 'Parser test leaked or persisted draft');
}
$parser->fail = true;
$result = $call('parser', array_replace($payloads['parser'], ['action' => 'test']));
verifyParserVector($result['json']['status'] === 'error' && str_contains($result['json']['message'], 'marker was not found') && !is_file($parser->lastFile), 'Parser failure or cleanup changed');
$result = $call('vectorstore', array_replace($payloads['vectorstore'], ['action' => 'test', 'createPayloadIndexes' => '1']));
verifyParserVector($result['json']['data']['test']['ok'] === true && $result['json']['data']['test']['details']['collectionCount'] === 2, 'Qdrant test failed: ' . $result['body']);
verifyParserVector($calls === [['method' => 'GET', 'url' => 'https://example.invalid/collections', 'body' => null]], 'Existing vector-store health operation changed');
verifyParserVector($vector->getOptions()['create_payload_indexes'] === true && $store->get('service-vectorstore', 'sample') === $vectorSaved && !str_contains($result['body'], 'parser-vector-test-secret'), 'Vector-store draft persisted or leaked');
$result = $call('vectorstore', array_replace($payloads['vectorstore'], ['action' => 'test']));
verifyParserVector($result['json']['data']['test']['ok'] === false && count($calls) === 2, 'Vector-store error not reported');
$result = $call('vectorsearch', array_replace($payloads['vectorsearch'], ['action' => 'test']));
verifyParserVector($result['json']['data']['test']['ok'] === false && str_contains($result['json']['data']['test']['message'], 'No configured service test'), 'Invented vector-search test');
verifyParserVector($call('vectorsearch', array_replace($payloads['vectorsearch'], ['collection' => '']))['json']['status'] === 'error', 'Missing collection accepted');
foreach ($payloads as $type => $payload) {
	$key = ['parser' => 'parsers', 'vectorstore' => 'vectorstores', 'vectorsearch' => 'vectorsearches'][$type];
	for ($i = 0; $i < 74; $i++) {
		$data = array_replace($payload, ['id' => sprintf('row-%02d', $i), 'name' => sprintf('Row %02d', $i), 'enabled' => $i % 2 ? '1' : '0']);
		if ($type === 'parser') $data['priority'] = (string)$i;
		if ($type === 'vectorsearch') $data['collection'] = 'collection-' . $i;
		verifyParserVector($call($type, $data)['json']['status'] === 'ok', 'Fixture save failed');
	}
	$list = $call($type, ['action' => 'list'], 'GET')['json']['data'];
	verifyParserVector(count($list[$key]) === 75 && !isset($list['total']), 'Legacy full list changed');
	foreach ([1 => 50, 2 => 25, 3 => 0] as $page => $size) {
		$list = $call($type, ['action' => 'list', 'page' => $page, 'pageSize' => 50], 'GET')['json']['data'];
		verifyParserVector($list['total'] === 75 && count($list[$key]) === $size, 'Infinite-scroll slice incorrect');
	}
	$list = $call($type, ['action' => 'list', 'page' => 1, 'filters' => ['status' => 'enabled']], 'GET')['json']['data'];
	verifyParserVector($list['total'] === 38, 'Status filter incorrect');
	if ($type === 'parser') {
		$list = $call($type, ['action' => 'list', 'page' => 1, 'sort' => 'priority', 'direction' => 'desc', 'search' => 'file'], 'GET')['json']['data'];
		verifyParserVector($list['total'] === 75 && (int)$list[$key][0]['priority'] === 73, 'Parser numeric sort or supported-type search incorrect');
	}
	if ($type === 'vectorsearch') {
		$list = $call($type, ['action' => 'list', 'page' => 1, 'sort' => 'collection', 'search' => 'collection-73'], 'GET')['json']['data'];
		verifyParserVector($list['total'] === 1 && $list[$key][0]['collection'] === 'collection-73', 'Collection search incorrect');
	}
	verifyParserVector($call($type, ['action' => 'remove', 'id' => 'sample'])['json']['status'] === 'ok' && !$store->has('service-' . $type, 'sample'), 'Remove failed');
	$html = $displays[$type]->getOutput('html');
	verifyParserVector(str_contains($html, 'service-config-admin') && !str_contains($html, 'parser-vector-test-secret'), 'HTML or credential masking incorrect');
}
verifyParserVector($store->get('connection', 'provider') === $connection && $store->get('service-llm', 'llm')['name'] === 'Unchanged', 'Unrelated settings changed');
echo "OK: parser and vector-store existing testers, vector-search extension/no-driver state, full options, draft tests, failure cleanup, authorization, masking, list/filter/sort and delete.\n";

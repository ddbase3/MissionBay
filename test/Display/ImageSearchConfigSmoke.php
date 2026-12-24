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
 * Real image/search displays, settings, authorization, resolver and service tester. No provider network calls.
 */
use Base3\Core\AssetResolver;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\ConfigValue\Resolver\ConfigValueResolver;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\LinkTarget\Standard\StandardLinkTargetService;
use Base3\Core\MvcView;
use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\MissionBay\Agent\AgentConfigValueResolver;
use Base3\MissionBay\Display\ImageConfigDisplay;
use Base3\MissionBay\Display\SearchConfigDisplay;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\ConfiguredServiceTestService;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlTranslation;
use Base3\MissionBay\Test\Display\Fixture\ImageSearchConfigTestClassMap;
use Base3\MissionBay\Test\Display\Fixture\ImageSearchConfigTestImageModel;
use Base3\MissionBay\Test\Display\Fixture\ImageSearchConfigTestSearchService;
use Base3\MissionBay\ImageModel\OpenAiImageModel;
use Base3\MissionBay\ImageModel\OpenAiCompatibleImageModel;
use Base3\MissionBay\ImageModel\MistralImageModel;
use Base3\MissionBay\SearchService\OpenAiWebSearchService;
use Base3\MissionBay\SearchService\MistralWebSearchService;
use Base3\AssistantFoundation\Api\IServiceDriverDefinition;
use Base3\MissionBay\Api\ISearchService;
use Base3\MissionBay\Test\ParserService\ResolverTestSettingsStore;
use Base3\MissionBay\Test\Service\MaterializerNullLogger;

$root = dirname(__DIR__, 4);
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $root . '/tmp/'] as $name => $value) {
	if (!defined($name)) define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

function verifyImageSearch(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException($message);
}

$connection = ['id' => 'provider', 'name' => 'Provider', 'driver' => 'http', 'type' => 'http', 'baseUrl' => 'https://example.invalid', 'auth' => ['type' => 'bearer', 'headerName' => 'Authorization', 'secret' => ['mode' => 'fixed', 'value' => 'image-search-test-secret']], 'enabled' => true];
$store = new ResolverTestSettingsStore(['connection' => ['provider' => $connection, 'off' => array_replace($connection, ['id' => 'off', 'name' => 'Off', 'enabled' => false]), 'other' => array_replace($connection, ['id' => 'other', 'type' => 'other'])], 'service-llm' => ['llm' => ['id' => 'llm', 'name' => 'Unchanged']], 'service-embedding' => ['embedding' => ['id' => 'embedding', 'name' => 'Unchanged']]]);
$map = new ImageSearchConfigTestClassMap(new ServiceLocator());
$image = new ImageSearchConfigTestImageModel();
$search = new ImageSearchConfigTestSearchService();
$map->drivers = [OpenAiImageModel::class => $image, OpenAiCompatibleImageModel::class => $image, MistralImageModel::class => $image, OpenAiWebSearchService::class => $search, MistralWebSearchService::class => $search];
// An extension with optional model metadata exercises the existing search validation policy.
$map->extraDefinitions[] = new class implements IServiceDriverDefinition {
	public static function getName(): string { return 'optionalsearchtestdefinition'; }
	public function getDriver(): string { return 'optional-search'; }
	public function getServiceType(): string { return 'search'; }
	public function getLabel(): string { return 'Optional search fixture'; }
	public function requiresConnection(): bool { return true; }
	public function getSupportedConnectionTypes(): array { return ['http']; }
	public function getImplementationInterface(): string { return ISearchService::class; }
	public function getImplementationName(): string { return OpenAiWebSearchService::getName(); }
	public function getConfigSchema(): array { return ['type' => 'object', 'properties' => ['model' => ['required' => false]]]; }
	public function getDefaultConfig(): array { return ['model' => '', 'options' => []]; }
};
$map->tester = new ConfiguredServiceTestService(new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, new AgentConfigValueResolver(new ConfigValueResolver($map)), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), new MaterializerNullLogger());
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = AuthorizationDecision::allow();
$request = new AgentAdminHitlRequest();
$view = new MvcView(new SingleLang(new ArrayConfiguration(['language' => ['main' => 'en']])));
$displays = [
	'image' => new ImageConfigDisplay($view, $request, new StandardLinkTargetService(), \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, new AssetResolver(), new AgentAdminHitlTranslation(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())),
	'search' => new SearchConfigDisplay($view, $request, new StandardLinkTargetService(), \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, new AssetResolver(), new AgentAdminHitlTranslation(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()))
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
$common = ['action' => 'save', 'id' => 'sample', 'name' => 'Sample', 'connection' => 'provider', 'model' => 'configured-model', 'enabled' => '1', 'timeoutSeconds' => '90', 'connectTimeoutSeconds' => '15'];
$imagePayload = array_merge($common, ['driver' => 'openai-image', 'size' => '1536x1024', 'quality' => 'high', 'outputFormat' => 'webp', 'background' => 'transparent', 'moderation' => 'low', 'numberOfImages' => '3', 'outputCompression' => '0', 'options' => '{"custom":{"flag":true},"quality":"ignored","timeout_seconds":20}']);
$searchPayload = array_merge($common, ['driver' => 'openai-websearch', 'searchContextSize' => 'high', 'returnTokenBudget' => 'unlimited', 'toolChoice' => 'required', 'maxResults' => '7', 'externalWebAccess' => '0', 'allowedDomains' => "https://example.org/path\nopenai.com, example.org", 'blockedDomains' => 'https://blocked.example/path', 'options' => '{"custom":{"flag":true},"maxResults":100}']);
foreach (['image' => $imagePayload, 'search' => $searchPayload] as $type => $payload) {
	foreach (['save', 'test', 'remove'] as $action) {
		$data = array_replace($payload, ['action' => $action]);
		verifyImageSearch($call($type, $data, 'GET')['http'] === 403, 'GET accepted');
		verifyImageSearch($call($type, $data, 'POST', '')['http'] === 403, 'Simple POST accepted');
		verifyImageSearch($call($type, $data, 'POST', 'XMLHttpRequest', 'cross-site')['http'] === 403, 'Cross-site POST accepted');
		verifyImageSearch($call($type, $data, 'POST', 'XMLHttpRequest', 'same-site')['http'] === 403, 'Cross-origin same-site POST accepted');
	}
	$authorization->decision = AuthorizationDecision::deny();
	foreach (['list', 'save', 'test', 'remove'] as $action) verifyImageSearch($call($type, array_replace($payload, ['action' => $action]))['http'] === 403, 'Authorization denial failed');
	verifyImageSearch($displays[$type]->getOutput('html') === '', 'Denied HTML rendered');
	verifyImageSearch($store->getGroup('service-' . $type) === [], 'Denied request changed settings');
	$authorization->decision = AuthorizationDecision::allow();
}
verifyImageSearch($image->calls === [] && $search->calls === [], 'Denied request reached provider');
verifyImageSearch($call('image', $imagePayload)['json']['status'] === 'ok', 'Image save failed');
$savedImage = $store->get('service-image', 'sample');
$expected = ['custom' => ['flag' => true], 'quality' => 'high', 'timeoutSeconds' => 90, 'connectTimeoutSeconds' => 15, 'size' => '1536x1024', 'outputFormat' => 'webp', 'background' => 'transparent', 'moderation' => 'low', 'numberOfImages' => 3, 'outputCompression' => 0];
verifyImageSearch($savedImage['options'] == $expected && $savedImage['options']['outputCompression'] === 0, 'Image options lost or changed: ' . json_encode($savedImage));
$test = $call('image', array_replace($imagePayload, ['action' => 'test', 'model' => 'draft-model', 'outputFormat' => 'jpeg', 'outputCompression' => '35']));
verifyImageSearch($test['json']['data']['test']['ok'] === true && $test['json']['data']['test']['details']['imageCount'] === 1, 'Image test failed: ' . $test['body']);
[$prompt, $runtime] = $image->calls[0];
verifyImageSearch(str_contains($prompt, 'one black dot') && $runtime['model'] === 'draft-model' && $runtime['n'] === 1 && $runtime['size'] === '1024x1024' && $runtime['quality'] === 'low' && $runtime['output_format'] === 'jpeg' && $runtime['output_compression'] === 35, 'Existing bounded image test overrides or draft options changed');
verifyImageSearch($runtime['apikey'] === 'image-search-test-secret' && !str_contains($test['body'], 'image-search-test-secret') && !str_contains($test['body'], 'private-fixture-image') && $store->get('service-image', 'sample') === $savedImage, 'Image test leaked data or saved draft');
$image->fail = true;
verifyImageSearch($call('image', array_replace($imagePayload, ['action' => 'test']))['json']['data']['test']['ok'] === false, 'Empty image result reported success');
$image->fail = false;
foreach (['openai-compatible-image', 'mistral-image'] as $driver) {
	$draft = array_replace($imagePayload, ['action' => 'test', 'driver' => $driver, 'id' => $driver]);
	if ($driver === 'mistral-image') foreach (['size', 'quality', 'outputFormat', 'background', 'moderation', 'numberOfImages', 'outputCompression'] as $key) unset($draft[$key]);
	$draft['options'] = '{"custom":true}';
	verifyImageSearch($call('image', $draft)['json']['data']['test']['ok'] === true && !$store->has('service-image', $driver), 'Image provider draft failed or persisted: ' . $driver);
}
foreach (['quality' => 'invalid', 'numberOfImages' => '0', 'outputCompression' => '101', 'connection' => 'other', 'model' => '', 'options' => '{"apikey":"invalid"}'] as $field => $value) verifyImageSearch($call('image', array_replace($imagePayload, [$field => $value]))['json']['status'] === 'error', 'Invalid image option accepted: ' . $field);
verifyImageSearch($call('search', $searchPayload)['json']['status'] === 'ok', 'Search save failed');
$savedSearch = $store->get('service-search', 'sample');
$expected = ['custom' => ['flag' => true], 'maxResults' => 7, 'searchContextSize' => 'high', 'externalWebAccess' => false, 'returnTokenBudget' => 'unlimited', 'toolChoice' => 'required', 'timeoutSeconds' => 90, 'connectTimeoutSeconds' => 15, 'allowedDomains' => ['example.org', 'openai.com'], 'blockedDomains' => ['blocked.example']];
verifyImageSearch($savedSearch['options'] == $expected && $savedSearch['options']['externalWebAccess'] === false, 'Search options lost or changed: ' . json_encode($savedSearch));
$test = $call('search', array_replace($searchPayload, ['action' => 'test', 'model' => 'draft-search', 'externalWebAccess' => '1', 'allowedDomains' => 'draft.example']));
verifyImageSearch($test['json']['data']['test']['ok'] === true && $test['json']['data']['test']['details']['resultCount'] === 1 && $test['json']['data']['test']['details']['citationCount'] === 1, 'Search test failed: ' . $test['body']);
[$query, $runtime, $overrides] = $search->calls[0];
verifyImageSearch($query === 'OpenAI' && $runtime['model'] === 'draft-search' && $runtime['max_results'] === 1 && $runtime['search_context_size'] === 'low' && $runtime['timeout_seconds'] === 20 && $runtime['allowed_domains'] === ['draft.example'] && $runtime['external_web_access'] === true && $overrides === ['max_results' => 1], 'Existing bounded search test overrides or draft options changed');
verifyImageSearch($runtime['apikey'] === 'image-search-test-secret' && !str_contains($test['body'], 'image-search-test-secret') && $store->get('service-search', 'sample') === $savedSearch, 'Search test leaked data or saved draft');
$search->fail = true;
verifyImageSearch($call('search', array_replace($searchPayload, ['action' => 'test']))['json']['data']['test']['ok'] === false, 'Empty search response reported success');
$search->fail = false;
verifyImageSearch($call('search', array_replace($searchPayload, ['action' => 'test', 'driver' => 'mistral-websearch', 'id' => 'mistral-draft']))['json']['data']['test']['ok'] === true && !$store->has('service-search', 'mistral-draft'), 'Mistral draft failed or was saved');
foreach (['maxResults' => '-1', 'model' => '', 'connection' => 'other', 'options' => '{"endpoint":"https://invalid.example"}'] as $field => $value) verifyImageSearch($call('search', array_replace($searchPayload, [$field => $value]))['json']['status'] === 'error', 'Invalid search option accepted: ' . $field);
$driverRows = array_column($call('search', ['action' => 'list'])['json']['data']['drivers'], null, 'driver');
verifyImageSearch($driverRows['openai-websearch']['modelRequired'] === true && $driverRows['mistral-websearch']['modelRequired'] === true && $driverRows['optional-search']['modelRequired'] === false, 'Search metadata differs from existing model policy');
verifyImageSearch($call('search', array_replace($searchPayload, ['id' => 'optional', 'driver' => 'optional-search', 'model' => '']))['json']['status'] === 'ok', 'Existing optional model save policy was changed');
verifyImageSearch($call('search', ['action' => 'remove', 'id' => 'optional'])['json']['status'] === 'ok', 'Optional fixture cleanup failed');
foreach (['image' => $imagePayload, 'search' => $searchPayload] as $type => $payload) {
	$key = $type === 'image' ? 'images' : 'searches';
	for ($i = 0; $i < 75; $i++) {
		$id = sprintf('row-%02d', $i);
		verifyImageSearch($call($type, array_replace($payload, ['id' => $id, 'name' => $id, 'timeoutSeconds' => (string)($i + 1), 'connection' => $i % 3 === 0 ? 'off' : 'provider', 'enabled' => $i % 2 === 0 ? '1' : '0']))['json']['status'] === 'ok', 'Fixture save failed');
	}
	$data = $call($type, ['action' => 'list', 'page' => 2, 'pageSize' => 50, 'search' => 'row-', 'sort' => 'timeoutSeconds'], 'GET')['json']['data'];
	verifyImageSearch($data['total'] === 75 && count($data[$key]) === 25 && $data[$key][0]['id'] === 'row-50', 'Infinite scroll or numeric sort failed');
	$data = $call($type, ['action' => 'list', 'page' => 1, 'search' => 'row-', 'sort' => 'timeoutSeconds', 'direction' => 'desc', 'filters' => ['status' => 'connection_off']], 'GET')['json']['data'];
	verifyImageSearch($data['total'] === 13 && $data[$key][0]['id'] === 'row-72', 'Grid filter or sort failed');
	$legacy = $call($type, ['action' => 'list'])['json']['data'];
	verifyImageSearch(array_keys($legacy) === ['group', 'connectionGroup', 'drivers', 'connections', $key] && count($legacy[$key]) === 76, 'Legacy list changed');
	verifyImageSearch($call($type, ['action' => 'remove', 'id' => 'sample'])['json']['status'] === 'ok' && !$store->has('service-' . $type, 'sample'), 'Delete failed');
	$markup = $displays[$type]->getOutput('html');
	verifyImageSearch(str_contains($markup, $type . '-config-form') && str_contains($markup, 'InfiniteScrollPlugin') && !str_contains($markup, 'image-search-test-secret'), 'HTML render or secret masking failed');
}
verifyImageSearch($store->get('connection', 'provider') === $connection && $store->get('service-llm', 'llm')['name'] === 'Unchanged' && $store->get('service-embedding', 'embedding')['name'] === 'Unchanged', 'Unrelated settings modified');
echo "OK: Image and search displays, all five built-in drivers, complete configuration, draft tests, errors, authorization, secret masking, sorting/filtering, infinite scrolling, legacy lists and deletion.\n";

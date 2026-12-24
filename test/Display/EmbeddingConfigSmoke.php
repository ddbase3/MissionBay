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
 * Real embedding display, settings, authorization, resolver and service tester. No provider network calls.
 */
use Base3\AssistantFoundation\Dto\AiEmbeddingResult;
use Base3\AssistantFoundation\Dto\AiResultMetadata;
use Base3\Core\AssetResolver;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\ConfigValue\Resolver\ConfigValueResolver;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\LinkTarget\Standard\StandardLinkTargetService;
use Base3\Core\MvcView;
use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\MissionBay\Agent\AgentConfigValueResolver;
use Base3\MissionBay\Display\EmbeddingConfigDisplay;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\ConfiguredServiceTestService;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlTranslation;
use Base3\MissionBay\Test\Display\Fixture\EmbeddingConfigTestClassMap;
use Base3\MissionBay\Test\Display\Fixture\EmbeddingConfigTestModel;
use Base3\MissionBay\Test\ParserService\ResolverTestSettingsStore;
use Base3\MissionBay\Test\Service\MaterializerNullLogger;

$root = dirname(__DIR__, 4);
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $root . '/tmp/'] as $name => $value) {
	if (!defined($name)) define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

function verifyEmbedding(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException($message);
}

$connection = ['id' => 'provider', 'name' => 'Provider', 'driver' => 'http', 'type' => 'http', 'baseUrl' => 'https://example.invalid', 'auth' => ['type' => 'bearer', 'headerName' => 'Authorization', 'secret' => ['mode' => 'fixed', 'value' => 'embedding-test-secret']], 'enabled' => true];
$llm = ['id' => 'llm', 'name' => 'Chat', 'serviceType' => 'llm', 'driver' => 'openai-chat', 'model' => 'gpt-test', 'connection' => 'provider', 'enabled' => true, 'options' => ['temperature' => 0.3]];
$store = new ResolverTestSettingsStore(['connection' => ['provider' => $connection, 'off' => array_replace($connection, ['id' => 'off', 'name' => 'Off', 'enabled' => false])], 'service-llm' => ['llm' => $llm]]);
$map = new EmbeddingConfigTestClassMap(new ServiceLocator());
$model = new EmbeddingConfigTestModel([
	new AiEmbeddingResult([[0.125, 0.25, 0.5]], new AiResultMetadata('embedding', 'fixture', 'resolved-model')),
	new AiEmbeddingResult([], new AiResultMetadata('embedding')),
	new AiEmbeddingResult([[0.125, 0.25]], new AiResultMetadata('embedding'))
]);
$map->model = $model;
$map->tester = new ConfiguredServiceTestService(new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, new AgentConfigValueResolver(new ConfigValueResolver($map)), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), new MaterializerNullLogger());
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = AuthorizationDecision::allow();
$request = new AgentAdminHitlRequest();
$view = new MvcView(new SingleLang(new ArrayConfiguration(['language' => ['main' => 'en']])));
$display = new EmbeddingConfigDisplay($view, $request, new StandardLinkTargetService(), \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, new AssetResolver(), new AgentAdminHitlTranslation(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
$call = static function (array $payload, string $method = 'POST', string $header = 'XMLHttpRequest', string $site = 'same-origin') use ($request, $display): array {
	$_GET = $method === 'GET' ? $payload : [];
	$_POST = $method === 'POST' ? $payload : [];
	$_SERVER['REQUEST_METHOD'] = $method;
	$_SERVER['HTTP_X_REQUESTED_WITH'] = $header;
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
	$request->initFromGlobals();
	http_response_code(200);
	$body = $display->getOutput('json');
	return ['http' => http_response_code(), 'body' => $body, 'json' => $body === '' ? [] : json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
};
$base = ['action' => 'save', 'id' => 'sample', 'name' => 'Sample', 'connection' => 'provider', 'driver' => 'openai-embedding', 'model' => 'embedding-model', 'dimensions' => '1536', 'batchSize' => '100', 'normalizeVectors' => '1', 'timeoutSeconds' => '60', 'connectTimeoutSeconds' => '5', 'options' => '{"custom":{"flag":true},"dimensions":999,"normalizeVectors":false}', 'enabled' => '1'];
foreach (['save', 'test', 'remove'] as $action) {
	$payload = array_replace($base, ['action' => $action]);
	verifyEmbedding($call($payload, 'GET')['http'] === 403, 'GET accepted: ' . $action);
	verifyEmbedding($call($payload, 'POST', '')['http'] === 403, 'Simple POST accepted: ' . $action);
	verifyEmbedding($call($payload, 'POST', 'XMLHttpRequest', 'cross-site')['http'] === 403, 'Cross-site request accepted: ' . $action);
	verifyEmbedding($call($payload, 'POST', 'XMLHttpRequest', 'same-site')['http'] === 403, 'Cross-origin same-site request accepted: ' . $action);
}
$authorization->decision = AuthorizationDecision::deny();
foreach (['list', 'save', 'test', 'remove'] as $action) verifyEmbedding($call(array_replace($base, ['action' => $action]))['http'] === 403, 'Authorization denial failed');
verifyEmbedding($display->getOutput('html') === '', 'Unauthorized HTML rendered');
verifyEmbedding($store->getGroup('service-embedding') === [] && $model->inputs === [], 'Denied action changed data or called model');
$authorization->decision = AuthorizationDecision::allow();
verifyEmbedding($call($base)['json']['status'] === 'ok', 'Save failed');
$saved = $store->get('service-embedding', 'sample');
verifyEmbedding($saved['options'] === ['custom' => ['flag' => true], 'dimensions' => 1536, 'normalizeVectors' => true, 'batchSize' => 100, 'timeoutSeconds' => 60, 'connectTimeoutSeconds' => 5], 'Saved embedding options changed');
$test = $call(array_replace($base, ['action' => 'test', 'model' => 'unsaved-model', 'dimensions' => '3', 'normalizeVectors' => '0']));
$details = $test['json']['data']['test']['details'];
verifyEmbedding($test['json']['data']['test']['ok'] === true && $details['vectorCount'] === 1 && $details['dimensions'] === 3 && $details['preview'] === '3 dimensions returned.', 'Existing test execution failed: ' . $test['body']);
verifyEmbedding($store->get('service-embedding', 'sample') === $saved, 'Testing persisted the draft');
verifyEmbedding($model->inputs === [['ping']], 'Unexpected embedding test input');
$runtime = $model->getOptions();
verifyEmbedding($runtime['model'] === 'unsaved-model' && $runtime['dimensions'] === 3 && $runtime['batch_size'] === 100 && $runtime['normalize_vectors'] === false && $runtime['timeout_seconds'] === 60 && $runtime['connect_timeout_seconds'] === 5, 'Runtime test did not use the existing configured embedding tester');
verifyEmbedding($runtime['apikey'] === 'embedding-test-secret' && !str_contains($test['body'], 'embedding-test-secret') && !str_contains($test['body'], '0.125'), 'Secret or vector response masking failed');
$failed = $call(array_replace($base, ['action' => 'test']));
verifyEmbedding($failed['json']['data']['test']['ok'] === false && count($model->inputs) === 2, 'Empty vector failure was not reported');
$test = $call(array_replace($base, ['action' => 'test', 'id' => 'new-embedding', 'driver' => 'openai-compatible-embedding', 'dimensions' => '2']));
verifyEmbedding($test['json']['data']['test']['ok'] === true && $test['json']['data']['test']['details']['dimensions'] === 2 && !$store->has('service-embedding', 'new-embedding'), 'New compatible embedding draft test failed or persisted');
foreach (['dimensions' => '-1', 'batchSize' => 'bad', 'options' => '{"apikey":"invalid"}', 'driver' => 'unknown', 'connection' => 'missing'] as $field => $value) {
	verifyEmbedding($call(array_replace($base, [$field => $value]))['json']['status'] === 'error', 'Invalid setting accepted: ' . $field);
}
verifyEmbedding($store->get('service-embedding', 'sample') === $saved, 'Failed mutation changed record');
for ($i = 0; $i < 75; $i++) {
	$id = sprintf('row-%02d', $i);
	verifyEmbedding($call(array_replace($base, ['id' => $id, 'name' => $id, 'dimensions' => (string)$i, 'batchSize' => (string)$i, 'normalizeVectors' => '0', 'connection' => $i % 3 === 0 ? 'off' : 'provider', 'enabled' => $i % 2 === 0 ? '1' : '0']))['json']['status'] === 'ok', 'Fixture save failed');
}
verifyEmbedding($store->get('service-embedding', 'row-00')['options']['normalizeVectors'] === false, 'Unchecked normalization not saved');
$list = $call(['action' => 'list', 'page' => 2, 'pageSize' => 50, 'search' => 'row-', 'sort' => 'id'], 'GET');
verifyEmbedding($list['json']['data']['total'] === 75 && count($list['json']['data']['embeddings']) === 25 && $list['json']['data']['embeddings'][0]['id'] === 'row-50', 'Infinite scroll slice incorrect');
verifyEmbedding(!str_contains($list['body'], 'embedding-test-secret'), 'List exposed fixed secret');
$list = $call(['action' => 'list', 'page' => 1, 'search' => 'row-', 'sort' => 'dimensions', 'direction' => 'desc', 'filters' => ['status' => 'connection_off']], 'GET')['json']['data'];
verifyEmbedding($list['total'] === 13 && $list['embeddings'][0]['id'] === 'row-72', 'Filter or numeric sort incorrect');
$list = $call(['action' => 'list', 'page' => 1, 'search' => 'row-', 'filters' => ['status' => 'disabled', 'driver' => 'openai-embedding', 'connection' => 'provider']], 'GET')['json']['data'];
verifyEmbedding($list['total'] === 25, 'Combined filters incorrect');
$list = $call(['action' => 'list', 'page' => 999, 'pageSize' => 50], 'GET')['json']['data'];
verifyEmbedding($list['total'] === 76 && $list['embeddings'] === [], 'Out-of-range page incorrect');
$legacy = $call(['action' => 'list'])['json']['data'];
verifyEmbedding(array_keys($legacy) === ['group', 'connectionGroup', 'drivers', 'connections', 'embeddings'] && count($legacy['embeddings']) === 76, 'Original list contract changed');
verifyEmbedding($call(['action' => 'remove', 'id' => 'sample'])['json']['status'] === 'ok' && !$store->has('service-embedding', 'sample'), 'Delete failed');
verifyEmbedding($store->get('connection', 'provider') === $connection && $store->get('service-llm', 'llm') === $llm, 'Unrelated settings modified');
$markup = $display->getOutput('html');
verifyEmbedding(str_contains($markup, 'embedding-config-form') && str_contains($markup, 'InfiniteScrollPlugin') && !str_contains($markup, 'embedding-test-secret'), 'Real HTML did not render or exposed fixed secret');
echo "OK: Embedding save, boolean and numeric options, real tester success/empty vector failure, compatible driver draft, rejection, filters, infinite scroll, legacy list, deletion, HTML and credential masking.\n";

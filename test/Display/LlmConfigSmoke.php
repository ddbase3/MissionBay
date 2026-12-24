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
 * Real LLM display, settings, authorization, service resolver and service tester. No provider network calls.
 */
use Base3\AssistantFoundation\Dto\AiChatResult;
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
use Base3\MissionBay\Display\LlmConfigDisplay;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\ConfiguredServiceTestService;
use Base3\MissionBay\Test\Assistant\FinalResponseGuardChatModel;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlTranslation;
use Base3\MissionBay\Test\Display\Fixture\LlmConfigTestClassMap;
use Base3\MissionBay\Test\ParserService\ResolverTestSettingsStore;
use Base3\MissionBay\Test\Service\MaterializerNullLogger;

$root = dirname(__DIR__, 4);
foreach(['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $root . '/tmp/'] as $name => $value) {
	if(!defined($name)) define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

function verifyLlm(bool $condition, string $message): void {
	if(!$condition) throw new RuntimeException($message);
}

$connection = ['id' => 'provider', 'name' => 'Provider', 'driver' => 'http', 'type' => 'http', 'baseUrl' => 'https://example.invalid', 'auth' => ['type' => 'bearer', 'headerName' => 'Authorization', 'secret' => ['mode' => 'fixed', 'value' => 'llm-test-secret']], 'enabled' => true];
$embedding = ['id' => 'embedding', 'name' => 'Embedding', 'serviceType' => 'embedding', 'driver' => 'openai-embedding', 'model' => 'embedding-model', 'connection' => 'provider', 'enabled' => true, 'options' => ['dimensions' => 1536]];
$store = new ResolverTestSettingsStore(['connection' => ['provider' => $connection, 'off' => array_replace($connection, ['id' => 'off', 'name' => 'Off', 'enabled' => false])], 'service-embedding' => ['embedding' => $embedding]]);
$map = new LlmConfigTestClassMap(new ServiceLocator());
$model = new FinalResponseGuardChatModel([new AiChatResult('pong', [], new AiResultMetadata('chat', 'fixture', 'resolved-model')), new AiChatResult(' ', [], new AiResultMetadata('chat'))]);
$map->model = $model;
$map->tester = new ConfiguredServiceTestService(new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, new AgentConfigValueResolver(new ConfigValueResolver($map)), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), new MaterializerNullLogger());
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = AuthorizationDecision::allow();
$request = new AgentAdminHitlRequest();
$configuration = new ArrayConfiguration(['language' => ['main' => 'en']]);
$view = new MvcView(new SingleLang($configuration));
$links = new StandardLinkTargetService();
$display = new LlmConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, new AssetResolver(), new AgentAdminHitlTranslation(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
$embeddingDisplay = new EmbeddingConfigDisplay($view, $request, $links, \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, new AssetResolver(), new AgentAdminHitlTranslation(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
$call = static function(array $payload, string $method = 'POST', string $header = 'XMLHttpRequest', string $site = 'same-origin', bool $other = false) use ($request, $display, $embeddingDisplay): array {
	$_GET = $method === 'GET' ? $payload : [];
	$_POST = $method === 'POST' ? $payload : [];
	$_SERVER['REQUEST_METHOD'] = $method;
	$_SERVER['HTTP_X_REQUESTED_WITH'] = $header;
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
	$request->initFromGlobals();
	http_response_code(200);
	$body = ($other ? $embeddingDisplay : $display)->getOutput('json');
	return ['http' => http_response_code(), 'body' => $body, 'json' => $body === '' ? [] : json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
};
$base = ['action' => 'save', 'id' => 'sample', 'name' => 'Sample', 'connection' => 'provider', 'driver' => 'openai-chat', 'model' => 'gpt-test', 'temperature' => '0', 'maxTokens' => '1234', 'topP' => '0', 'timeoutSeconds' => '60', 'connectTimeoutSeconds' => '5', 'options' => '{"reasoningEffort":"medium","custom":{"flag":true},"max_tokens":999}', 'enabled' => '1'];
foreach(['save', 'test', 'remove'] as $action) {
	$payload = array_replace($base, ['action' => $action]);
	verifyLlm($call($payload, 'GET')['http'] === 403, 'GET accepted: ' . $action);
	verifyLlm($call($payload, 'POST', '')['http'] === 403, 'Simple POST accepted: ' . $action);
	verifyLlm($call($payload, 'POST', 'XMLHttpRequest', 'cross-site')['http'] === 403, 'Cross-site request accepted: ' . $action);
}
$authorization->decision = AuthorizationDecision::deny();
foreach(['list', 'save', 'test', 'remove'] as $action) verifyLlm($call(array_replace($base, ['action' => $action]))['http'] === 403, 'Authorization denial failed');
verifyLlm($display->getOutput('html') === '', 'Unauthorized HTML rendered');
verifyLlm($store->getGroup('service-llm') === [] && $model->getCompleteCalls() === 0, 'Denied action changed data or called model');
$authorization->decision = AuthorizationDecision::allow();
verifyLlm($call($base)['json']['status'] === 'ok', 'Save failed');
$saved = $store->get('service-llm', 'sample');
verifyLlm($saved['options'] === ['reasoningEffort' => 'medium', 'custom' => ['flag' => true], 'temperature' => 0.0, 'maxTokens' => 1234, 'topP' => 0.0, 'timeoutSeconds' => 60, 'connectTimeoutSeconds' => 5], 'Saved LLM options changed');
$test = $call(array_replace($base, ['action' => 'test', 'model' => 'unsaved-model', 'temperature' => '0.7']));
verifyLlm($test['json']['data']['test']['ok'] === true && $test['json']['data']['test']['details']['preview'] === 'pong', 'Existing test execution failed: ' . $test['body']);
verifyLlm($store->get('service-llm', 'sample') === $saved, 'Testing persisted the draft');
verifyLlm($model->getOptions()['model'] === 'unsaved-model' && $model->getOptions()['max_tokens'] === 16 && $model->getOptions()['timeout_seconds'] === 15 && $model->getOptions()['enable_thinking'] === false, 'Runtime test did not use the original bounded service tester');
verifyLlm($model->getOptions()['apikey'] === 'llm-test-secret' && !str_contains($test['body'], 'llm-test-secret'), 'Secret resolution or response masking failed');
$failed = $call(array_replace($base, ['action' => 'test']));
verifyLlm($failed['json']['data']['test']['ok'] === false && $model->getCompleteCalls() === 2, 'Model failure was not reported');
verifyLlm($call(array_replace($base, ['options' => '{"apikey":"invalid"}']))['json']['status'] === 'error', 'Connection-owned option accepted');
verifyLlm($call(array_replace($base, ['temperature' => 'invalid']))['json']['status'] === 'error', 'Invalid numeric field accepted');
verifyLlm($call(array_replace($base, ['driver' => 'unknown']))['json']['status'] === 'error', 'Unknown driver accepted');
verifyLlm($call(array_replace($base, ['connection' => 'missing']))['json']['status'] === 'error', 'Unknown connection accepted');
verifyLlm($store->get('service-llm', 'sample') === $saved, 'Failed mutation changed record');
for($i = 0; $i < 75; $i++) {
	$id = sprintf('row-%02d', $i);
	verifyLlm($call(array_replace($base, ['id' => $id, 'name' => $id, 'maxTokens' => (string)$i, 'connection' => $i % 3 === 0 ? 'off' : 'provider', 'enabled' => $i % 2 === 0 ? '1' : '0']))['json']['status'] === 'ok', 'Fixture save failed');
}
$list = $call(['action' => 'list', 'page' => 2, 'pageSize' => 50, 'search' => 'row-', 'sort' => 'id'], 'GET');
verifyLlm($list['json']['data']['total'] === 75 && count($list['json']['data']['llms']) === 25 && $list['json']['data']['llms'][0]['id'] === 'row-50', 'Infinite scroll slice incorrect');
verifyLlm(!str_contains($list['body'], 'llm-test-secret'), 'List exposed fixed secret');
$list = $call(['action' => 'list', 'page' => 1, 'search' => 'row-', 'sort' => 'maxTokens', 'direction' => 'desc', 'filters' => ['status' => 'connection_off']], 'GET')['json']['data'];
verifyLlm($list['total'] === 13 && $list['llms'][0]['id'] === 'row-72', 'Filter or numeric sort incorrect');
$list = $call(['action' => 'list', 'page' => 1, 'search' => 'row-', 'filters' => ['status' => 'disabled', 'driver' => 'openai-chat', 'connection' => 'provider']], 'GET')['json']['data'];
verifyLlm($list['total'] === 25, 'Combined filters incorrect');
$list = $call(['action' => 'list', 'page' => 999, 'pageSize' => 50], 'GET')['json']['data'];
verifyLlm($list['total'] === 76 && $list['llms'] === [], 'Out-of-range page incorrect');
$legacy = $call(['action' => 'list'])['json']['data'];
verifyLlm(array_keys($legacy) === ['group', 'connectionGroup', 'drivers', 'connections', 'llms'] && count($legacy['llms']) === 76, 'Original LLM list contract changed');
$other = $call(['action' => 'list'], 'POST', '', 'same-origin', true)['json']['data'];
verifyLlm(array_keys($other) === ['group', 'connectionGroup', 'drivers', 'connections', 'embeddings'] && $other['embeddings'][0]['id'] === 'embedding', 'Legacy embedding list changed');
verifyLlm($call(['action' => 'remove', 'id' => 'sample'])['json']['status'] === 'ok' && !$store->has('service-llm', 'sample'), 'Delete failed');
verifyLlm($store->get('connection', 'provider') === $connection && $store->get('service-embedding', 'embedding') === $embedding, 'Unrelated settings modified');
$markup = $display->getOutput('html');
verifyLlm(str_contains($markup, 'llm-config-form') && str_contains($markup, 'InfiniteScrollPlugin') && !str_contains($markup, 'llm-test-secret'), 'Real HTML did not render or exposed fixed secret');
echo "OK: LLM save, options including zero, real bounded model test success/failure without writes, rejection, filters, infinite scrolling, legacy lists, deletion, HTML and credential masking.\n";

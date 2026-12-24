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
 * Real STT/TTS displays, settings, authorization, resolver and service tester. No provider network calls.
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
use Base3\MissionBay\Display\SpeechToTextConfigDisplay;
use Base3\MissionBay\Display\TextToSpeechConfigDisplay;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\ConfiguredServiceTestService;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlTranslation;
use Base3\MissionBay\Test\Display\Fixture\SpeechConfigTestClassMap;
use Base3\MissionBay\Test\Display\Fixture\SpeechConfigTestSttDriver;
use Base3\MissionBay\Test\Display\Fixture\SpeechConfigTestTtsDriver;
use Base3\MissionBay\Speech\OpenAiSpeechToTextDriver;
use Base3\MissionBay\Speech\MistralSpeechToTextDriver;
use Base3\MissionBay\Speech\OpenAiTextToSpeechDriver;
use Base3\MissionBay\Speech\MistralTextToSpeechDriver;
use Base3\MissionBay\Test\ParserService\ResolverTestSettingsStore;
use Base3\MissionBay\Test\Service\MaterializerNullLogger;

$root = dirname(__DIR__, 4);
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $root . '/tmp/'] as $name => $value) {
	if (!defined($name)) define($name, $value);
}
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

function verifySpeech(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException($message);
}

$connection = ['id' => 'provider', 'name' => 'Provider', 'driver' => 'http', 'type' => 'http', 'baseUrl' => 'https://example.invalid', 'auth' => ['type' => 'bearer', 'headerName' => 'Authorization', 'secret' => ['mode' => 'fixed', 'value' => 'speech-test-secret']], 'enabled' => true];
$store = new ResolverTestSettingsStore(['connection' => ['provider' => $connection, 'off' => array_replace($connection, ['id' => 'off', 'name' => 'Off', 'enabled' => false])], 'service-llm' => ['llm' => ['id' => 'llm', 'name' => 'Unchanged']], 'service-embedding' => ['embedding' => ['id' => 'embedding', 'name' => 'Unchanged']]]);
$map = new SpeechConfigTestClassMap(new ServiceLocator());
$openaiStt = new SpeechConfigTestSttDriver('openai-stt');
$mistralStt = new SpeechConfigTestSttDriver('mistral-stt');
$openaiTts = new SpeechConfigTestTtsDriver('openai-tts');
$mistralTts = new SpeechConfigTestTtsDriver('mistral-tts');
$map->drivers = [OpenAiSpeechToTextDriver::class => $openaiStt, MistralSpeechToTextDriver::class => $mistralStt, OpenAiTextToSpeechDriver::class => $openaiTts, MistralTextToSpeechDriver::class => $mistralTts];
$map->tester = new ConfiguredServiceTestService(new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, new AgentConfigValueResolver(new ConfigValueResolver($map)), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), new MaterializerNullLogger());
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = AuthorizationDecision::allow();
$request = new AgentAdminHitlRequest();
$view = new MvcView(new SingleLang(new ArrayConfiguration(['language' => ['main' => 'en']])));
$displays = [
	'stt' => new SpeechToTextConfigDisplay($view, $request, new StandardLinkTargetService(), \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, new AssetResolver(), new AgentAdminHitlTranslation(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())),
	'tts' => new TextToSpeechConfigDisplay($view, $request, new StandardLinkTargetService(), \Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($store, new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $authorization, new AssetResolver(), new AgentAdminHitlTranslation(), new \Base3\MissionBay\Service\ConnectionConfigurationService($store, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()))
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
$common = ['action' => 'save', 'id' => 'sample', 'name' => 'Sample', 'connection' => 'provider', 'model' => 'speech-model', 'enabled' => '1'];
$stt = array_merge($common, ['driver' => 'openai-stt', 'requiredWords' => "ILIAS\nBASE3, ILIAS", 'languages' => "de\nen", 'delay' => 'medium', 'noiseReduction' => 'near_field', 'clientSecretTtlSeconds' => '120', 'prompt' => 'Dictation prompt', 'finalizationTimeoutMs' => '10000', 'options' => '{"custom":{"flag":true},"keywords":["ignored"],"languages":["ignored"]}']);
$tts = array_merge($common, ['driver' => 'openai-tts', 'voice' => 'alloy', 'responseFormat' => 'wav', 'speed' => '1.25', 'instructions' => 'Speak clearly', 'options' => '{"custom":{"flag":true},"voice":"ignored"}']);
foreach (['stt' => $stt, 'tts' => $tts] as $type => $payload) {
	foreach (['save', 'test', 'remove'] as $action) {
		$data = array_replace($payload, ['action' => $action]);
		verifySpeech($call($type, $data, 'GET')['http'] === 403, 'GET accepted');
		verifySpeech($call($type, $data, 'POST', '')['http'] === 403, 'Simple POST accepted');
		verifySpeech($call($type, $data, 'POST', 'XMLHttpRequest', 'cross-site')['http'] === 403, 'Cross-site request accepted');
		verifySpeech($call($type, $data, 'POST', 'XMLHttpRequest', 'same-site')['http'] === 403, 'Cross-origin same-site request accepted');
	}
	$authorization->decision = AuthorizationDecision::deny();
	foreach (['list', 'save', 'test', 'remove'] as $action) verifySpeech($call($type, array_replace($payload, ['action' => $action]))['http'] === 403, 'Authorization denial failed');
	verifySpeech($displays[$type]->getOutput('html') === '', 'Unauthorized HTML rendered');
	verifySpeech($store->getGroup('service-' . $type) === [], 'Denied action changed data');
	$authorization->decision = AuthorizationDecision::allow();
}
foreach ($map->drivers as $driver) verifySpeech($driver->calls === [], 'Denied request reached provider');
verifySpeech($call('stt', $stt)['json']['status'] === 'ok', 'STT save failed');
$savedStt = $store->get('service-stt', 'sample');
verifySpeech($savedStt['options'] === ['custom' => ['flag' => true], 'languages' => ['de', 'en'], 'keywords' => ['ILIAS', 'BASE3'], 'delay' => 'medium', 'noiseReduction' => 'near_field', 'clientSecretTtlSeconds' => 120, 'prompt' => 'Dictation prompt', 'finalizationTimeoutMs' => 10000], 'OpenAI STT options changed');
$test = $call('stt', array_replace($stt, ['action' => 'test', 'model' => 'draft-model', 'finalizationTimeoutMs' => '22222']));
verifySpeech($test['json']['data']['test']['ok'] === true && $test['json']['data']['test']['details']['realtimeModel'] === 'resolved-stt-model', 'STT test failed: ' . $test['body']);
verifySpeech($openaiStt->calls[0][0]->getModel() === 'draft-model' && $openaiStt->calls[0][0]->getOptions()['finalizationTimeoutMs'] === 22222 && $openaiStt->calls[0][2] === 'speech-test-secret', 'STT test did not use draft');
verifySpeech(!str_contains($test['body'], 'speech-test-secret') && !str_contains($test['body'], 'private-client-token'), 'STT exposed credentials');
verifySpeech($store->get('service-stt', 'sample') === $savedStt, 'STT test saved draft');
$openaiStt->fail = true;
verifySpeech($call('stt', array_replace($stt, ['action' => 'test']))['json']['data']['test']['ok'] === false, 'Empty STT session reported success');
$mistral = array_replace($stt, ['driver' => 'mistral-stt', 'model' => 'voxtral', 'requiredWords' => "ILIAS\nBASE3", 'fastStreamingDelayMs' => '240', 'slowStreamingDelayMs' => '2400', 'chunkDurationMs' => '20', 'sessionTimeoutMs' => '12000', 'finalizationTimeoutMs' => '25000']);
$test = $call('stt', array_replace($mistral, ['action' => 'test', 'id' => 'mistral-draft']));
verifySpeech($test['json']['data']['test']['ok'] === true && !$store->has('service-stt', 'mistral-draft'), 'Mistral draft failed or was saved');
verifySpeech($mistralStt->calls[0][0]->getOptions() === ['custom' => ['flag' => true], 'vocabulary' => ['ILIAS', 'BASE3'], 'fastStreamingDelayMs' => 240, 'slowStreamingDelayMs' => 2400, 'chunkDurationMs' => 20, 'sessionTimeoutMs' => 12000, 'finalizationTimeoutMs' => 25000], 'Mistral STT options changed or retained OpenAI options');
verifySpeech($call('stt', $mistral)['json']['status'] === 'ok', 'Mistral save failed');
$list = $call('stt', ['action' => 'list'])['json']['data']['speechToTextServices'][0];
verifySpeech($list['requiredWords'] === "ILIAS\nBASE3" && $list['advancedOptions'] === ['custom' => ['flag' => true]], 'STT dedicated options leaked into advanced JSON');
foreach (['delay' => 'invalid', 'noiseReduction' => 'invalid', 'clientSecretTtlSeconds' => '-1', 'driver' => 'unknown', 'connection' => 'missing'] as $field => $value) verifySpeech($call('stt', array_replace($stt, [$field => $value]))['json']['status'] === 'error', 'Invalid STT option accepted: ' . $field);
verifySpeech($call('tts', $tts)['json']['status'] === 'ok', 'TTS save failed');
$savedTts = $store->get('service-tts', 'sample');
verifySpeech($savedTts['options'] === ['custom' => ['flag' => true], 'voice' => 'alloy', 'responseFormat' => 'wav', 'speed' => 1.25, 'instructions' => 'Speak clearly'], 'TTS options changed');
$test = $call('tts', array_replace($tts, ['action' => 'test', 'voice' => 'draft-voice', 'speed' => '0.5']));
verifySpeech($test['json']['data']['test']['ok'] === true && $test['json']['data']['test']['details']['mimeType'] === 'audio/mpeg' && $test['json']['data']['test']['details']['audioBytes'] === strlen('private-fixture-audio'), 'TTS test failed: ' . $test['body']);
verifySpeech($openaiTts->calls[0][0]->getOptions()['voice'] === 'draft-voice' && $openaiTts->calls[0][0]->getOptions()['speed'] === 0.5 && $openaiTts->calls[0][2] === 'speech-test-secret' && $openaiTts->calls[0][3]->getText() === 'ping', 'TTS test did not use draft and fixed text');
verifySpeech(!str_contains($test['body'], 'speech-test-secret') && !str_contains($test['body'], 'private-fixture-audio') && $store->get('service-tts', 'sample') === $savedTts, 'TTS test exposed private data or saved draft');
$openaiTts->fail = true;
verifySpeech($call('tts', array_replace($tts, ['action' => 'test']))['json']['data']['test']['ok'] === false, 'Missing audio reported success');
$test = $call('tts', array_replace($tts, ['action' => 'test', 'id' => 'new-voice', 'driver' => 'mistral-tts', 'voice' => 'mistral-voice', 'responseFormat' => 'mp3']));
verifySpeech($test['json']['data']['test']['ok'] === true && !$store->has('service-tts', 'new-voice') && count($mistralTts->calls) === 1, 'Mistral TTS draft failed or persisted');
foreach (['voice' => '', 'responseFormat' => 'invalid', 'speed' => '4.1', 'options' => '{"apikey":"invalid"}'] as $field => $value) verifySpeech($call('tts', array_replace($tts, [$field => $value]))['json']['status'] === 'error', 'Invalid TTS option accepted: ' . $field);
verifySpeech($store->get('service-tts', 'sample') === $savedTts, 'Rejected TTS save modified record');
foreach (['stt' => $mistral, 'tts' => $tts] as $type => $payload) {
	$key = $type === 'stt' ? 'speechToTextServices' : 'textToSpeechServices';
	$sortField = $type === 'stt' ? 'requiredWords' : 'voice';
	for ($i = 0; $i < 75; $i++) {
		$id = sprintf('row-%02d', $i);
		verifySpeech($call($type, array_replace($payload, ['id' => $id, 'name' => $id, $sortField => $id, 'connection' => $i % 3 === 0 ? 'off' : 'provider', 'enabled' => $i % 2 === 0 ? '1' : '0']))['json']['status'] === 'ok', 'Fixture save failed');
	}
	$data = $call($type, ['action' => 'list', 'page' => 2, 'pageSize' => 50, 'search' => 'row-', 'sort' => $sortField], 'GET')['json']['data'];
	verifySpeech($data['total'] === 75 && count($data[$key]) === 25 && $data[$key][0]['id'] === 'row-50', 'Infinite scroll or textual sort failed');
	$data = $call($type, ['action' => 'list', 'page' => 1, 'search' => 'row-', 'sort' => $sortField, 'direction' => 'desc', 'filters' => ['status' => 'connection_off']], 'GET')['json']['data'];
	verifySpeech($data['total'] === 13 && $data[$key][0]['id'] === 'row-72', 'Grid filter or sort failed');
	$data = $call($type, ['action' => 'list', 'page' => 1, 'search' => $type === 'stt' ? 'BASE3' : 'alloy'], 'GET')['json']['data'];
	verifySpeech($data['total'] === 1 && $data[$key][0]['id'] === 'sample', 'Specific field search failed');
	$legacy = $call($type, ['action' => 'list'])['json']['data'];
	verifySpeech(array_keys($legacy) === ['group', 'connectionGroup', 'drivers', 'connections', $key] && count($legacy[$key]) === 76, 'Legacy list changed');
	verifySpeech($call($type, ['action' => 'remove', 'id' => 'sample'])['json']['status'] === 'ok' && !$store->has('service-' . $type, 'sample'), 'Delete failed');
	$markup = $displays[$type]->getOutput('html');
	verifySpeech(str_contains($markup, $type . '-config-form') && str_contains($markup, 'InfiniteScrollPlugin') && !str_contains($markup, 'speech-test-secret'), 'HTML render or masking failed');
}
verifySpeech($store->get('connection', 'provider') === $connection && $store->get('service-llm', 'llm')['name'] === 'Unchanged' && $store->get('service-embedding', 'embedding')['name'] === 'Unchanged', 'Unrelated settings modified');
echo "OK: STT and TTS real display/tester/resolver paths, both providers, complete options, draft tests, missing token/audio, authorization, masking, sorting/filtering, infinite scrolling, legacy lists and deletion.\n";

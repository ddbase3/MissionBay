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


use Base3\Core\ServiceLocator;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\MissionBay\Display\RetrievalCollectionAdminDisplay;
use Base3\MissionBay\Retrieval\DefaultRetrievalCollectionDefinition;
use Base3\MissionBay\Retrieval\RetrievalCollectionDefinition;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\EmbeddingOrchestratorConfigRepository;
use Base3\MissionBay\Service\RetrievalCollectionConfigRepository;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlTranslation;
use Base3\MissionBay\Test\Display\Fixture\RetrievalCollectionAdminTestClassMap;
use Base3\MissionBay\Test\Service\ConversationConfigValueResolverDouble;
use Base3\MissionBay\Test\Service\ConversationPresetRepositoryDouble;
use Base3\MissionBay\Test\Service\ConversationSettingsStoreDouble;
use Base3\MissionBay\Test\VectorStore\QdrantVectorStoreServiceTestDouble1;

$root = dirname(__DIR__, 4);
if (!defined('DIR_PLUGIN')) define('DIR_PLUGIN', $root . '/plugin/');
if (!defined('DIR_TMP')) define('DIR_TMP', sys_get_temp_dir() . '/');
require_once $root . '/bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

$checks = 0;
function check(bool $condition, string $message): void {
	global $checks;
	if (!$condition) throw new RuntimeException($message);
	$checks++;
}
function response(int $http, mixed $data): array {
	return ['http' => $http, 'raw' => is_string($data) ? $data : json_encode($data, JSON_THROW_ON_ERROR)];
}
function request(RetrievalCollectionAdminDisplay $display, AgentAdminHitlRequest $request, array $payload): array {
	$request->body = $payload;
	return json_decode($display->getOutput('json'), true, 512, JSON_THROW_ON_ERROR);
}

$map = new RetrievalCollectionAdminTestClassMap(new ServiceLocator());
$mapping = ['backend_collection' => 'physical', 'embedding_service' => 'embed', 'vector_store_service' => 'vector', 'definition' => DefaultRetrievalCollectionDefinition::getName()];
$records = [];
foreach (['a-empty', 'b-missing', 'c-denied', 'd-invalid', 'e-timeout', 'f-incomplete', 'g-html-404', 'h-populated'] as $key) {
	$records[$key] = ['backend_collection' => $key] + $mapping;
}
$records['f-incomplete']['definition'] = '';
$settings = new ConversationSettingsStoreDouble([
	'retrieval-collection' => $records,
	'connection' => ['conn' => ['baseUrl' => 'https://qdrant.example', 'type' => 'http', 'auth' => ['type' => 'none']]],
	'service-embedding' => ['embed' => ['serviceType' => 'embedding', 'connection' => 'conn', 'driver' => 'test', 'enabled' => true, 'options' => ['dimensions' => 1536]]],
	'service-vectorstore' => ['vector' => ['serviceType' => 'vectorstore', 'connection' => 'conn', 'driver' => 'qdrant-vectorstore', 'model' => 'qdrant', 'enabled' => true]]
]);
$resolver = new ConversationConfigValueResolverDouble();
$runtime = new ConfiguredServiceRuntimeResolver(\Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture::create($settings, new \Base3\MissionBay\Service\ConnectionConfigurationService($settings, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability())), $map, $resolver, new \Base3\MissionBay\Service\ConnectionConfigurationService($settings, $map, new \Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability()));
$repository = new RetrievalCollectionConfigRepository($settings, $runtime, $map);
$map->definition = new DefaultRetrievalCollectionDefinition($repository);
$definition = new RetrievalCollectionDefinition($repository, $map);
$actual = ['status' => 'ok', 'result' => ['status' => 'green', 'points_count' => 0, 'indexed_vectors_count' => 0,
	'config' => ['params' => ['vectors' => ['dense_text_v1' => ['size' => 1536, 'distance' => 'Cosine']], 'sparse_vectors' => ['bm25_text_v1' => ['modifier' => 'idf']]]],
	'payload_schema' => ['legacy.field' => ['data_type' => 'keyword']]]];
$populated = $actual;
$populated['result']['points_count'] = 42;
$missing = response(404, ['status' => ['error' => 'Not found: collection does not exist']]);
$calls = [];
$map->service = new QdrantVectorStoreServiceTestDouble1($definition, [
	response(200, $actual), $missing, response(403, ['status' => ['error' => 'Denied']]),
	response(200, ['result' => []]), response(0, ''), response(404, '<html>not found</html>'), response(200, $populated),
	$missing, response(200, $actual), response(503, ['status' => ['error' => 'Unavailable']])
], $calls);
$authorization = new AgentAdminHitlAuthorization();
$authorization->decision = AuthorizationDecision::allow();
$request = new AgentAdminHitlRequest();
// JSON endpoints do not use view, link or asset services. Use the established smoke-test fixture pattern.
$display = (new ReflectionClass(RetrievalCollectionAdminDisplay::class))->newInstanceWithoutConstructor();
foreach ([
	'request' => $request, 'collectionRepository' => $repository,
	'orchestratorConfigRepository' => new EmbeddingOrchestratorConfigRepository($settings),
	'runtimeResolver' => $runtime, 'classMap' => $map, 'presetRepository' => new ConversationPresetRepositoryDouble([]),
	'configResolver' => $resolver, 'collectionDefinition' => $definition, 'settingsAuthorization' => $authorization,
	'translation' => new AgentAdminHitlTranslation()
] as $property => $value) {
	(new ReflectionProperty(RetrievalCollectionAdminDisplay::class, $property))->setValue($display, $value);
}
$result = request($display, $request, ['action' => 'bootstrap']);
check($result['ok'] === true, 'One backend failure broke the entire list.');
$rows = array_column($result['collections'], null, 'key');
check(count($rows) === 8, 'All mappings must remain editable.');
check($rows['a-empty']['backend_state'] === 'exists' && $rows['a-empty']['points_count'] === 0, 'Existing empty collection not distinguished from missing.');
check($rows['h-populated']['backend_state'] === 'exists' && $rows['h-populated']['points_count'] === 42, 'Point count unavailable.');
check($rows['b-missing']['backend_state'] === 'missing' && $rows['b-missing']['points_count'] === null, 'Missing collection is not an empty collection.');
check($rows['f-incomplete']['backend_state'] === 'not_checked' && $rows['f-incomplete']['configuration_state'] === 'incomplete', 'Incomplete mapping was not distinguished.');
foreach (['c-denied', 'd-invalid', 'e-timeout', 'g-html-404'] as $key) {
	check($rows[$key]['backend_state'] === 'unavailable' && $rows[$key]['points_count'] === null, 'Backend failure claimed absence or a count: ' . $key);
	check($rows[$key]['backend_info']['index_schema']['dense']['size'] === 1536, 'Expected definition not available after backend failure.');
}
check($rows['a-empty']['backend_info']['payload_schema']['legacy.field']['data_type'] === 'keyword', 'Existing extra indexes hidden.');
check(!isset($rows['a-empty']['backend_info']['expected_payload_schema']['legacy.field']), 'Expected and actual schemas confused.');
check($rows['a-empty']['backend_info']['backend_status'] === 'green', 'Backend health not returned.');
check($rows['b-missing']['backend_info']['expected_payload_schema']['text']['index'] === true, 'Missing collection has no expected schema.');
check(count($calls) === 7, 'Expected one probe per configured mapping, none for incomplete.');
check(array_unique(array_column($calls, 'method')) === ['GET'], 'Read-only list modified backend.');
check($calls[0]['url'] === 'https://qdrant.example/collections/a-empty', 'Wrong provider collection requested.');
$info = request($display, $request, ['action' => 'info', 'collection_key' => 'b-missing']);
check($info['ok'] && $info['exists'] === false, 'Existing info action misreported absence.');
$info = request($display, $request, ['action' => 'info', 'collection_key' => 'a-empty']);
check($info['ok'] && $info['exists'] === true, 'Existing info action lost confirmed status.');
$info = request($display, $request, ['action' => 'info', 'collection_key' => 'e-timeout']);
check($info['ok'] === false, 'Existing info action swallowed backend failure.');
$authorization->decision = AuthorizationDecision::deny();
$request->body = ['action' => 'bootstrap'];
check($display->getOutput('json') === '' && http_response_code() === 403 && count($calls) === 10, 'Unauthorized list probed the vector backend.');
echo "Retrieval collection administration: $checks checks passed.\n";

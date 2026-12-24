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


// CLI-only integration smoke: actual class discovery, configuration and authorization boundary.
// Remote HTTP responses, host identity and authorization are simulated; no live writes.
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;

use Base3\Base3Backend\Translation\ModuleTranslation;
use Base3\Core\Configuration\ArrayConfiguration;
use Base3\Core\ConfigValue\Resolver\ConfigValueResolver;
use Base3\Core\Language\SingleLang\SingleLang;
use Base3\Core\ModuleRegistry;
use Base3\Core\PluginClassMap;
use Base3\Core\ServiceLocator;
use Base3\Core\Settings\Json\JsonSettingsStore;
use Base3\CoreFoundation\Api\IContainer;
use Base3\CoreFoundation\Api\IModuleRegistry;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;
use Base3\CoreFoundation\Settings\FixedSettingsDefinitionAvailability;
use Base3\CoreFoundation\Translation\Api\ITranslation;
use Base3\CoreFoundation\Usermanager\Permission;
use Base3\MissionBay\Agent\AgentConfigValueResolver;
use Base3\MissionBay\Api\IWorkspaceHttpTransport;
use Base3\MissionBay\Api\IWorkspaceService;
use Base3\MissionBay\Context\AgentContext;
use Base3\MissionBay\Dto\SandboxReference;
use Base3\MissionBay\Dto\WorkspaceReference;
use Base3\MissionBay\Dto\WorkspaceBinding;
use Base3\MissionBay\Dto\WorkspaceHttpResponse;
use Base3\MissionBay\Exception\WorkspaceApiException;
use Base3\MissionBay\Resource\AgentTool\Workspace\WorkspaceFilesAgentTool;
use Base3\MissionBay\Resource\AgentTool\Workspace\WorkspaceExecutionAgentTool;
use Base3\MissionBay\Resource\AgentTool\Workspace\WorkspaceSkillsAgentTool;
use Base3\MissionBay\Service\ConnectionConfigurationService;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Service\ConfiguredServiceTestService;
use Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlAuthorization;
use Base3\MissionBay\Test\Display\Fixture\ServiceConfigurationFixture;
use Base3\MissionBay\Test\Service\MaterializerNullLogger;
use Base3\MissionBay\Workspace\WorkspaceProtocol;

$root = dirname(__DIR__, 4);
$dir = $argv[1] ?? throw new InvalidArgumentException('Pass an empty writable test directory.');
if (!is_dir($dir) || count(scandir($dir)) !== 2) throw new InvalidArgumentException('Test directory must be empty.');
mkdir($dir . '/cache');
foreach (['DIR_ROOT' => $root . '/', 'DIR_PLUGIN' => $root . '/plugin/', 'DIR_TEST' => $root . '/test/', 'DIR_TMP' => $dir . '/cache/'] as $name => $value) define($name, $value);
require_once DIR_ROOT . 'bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();

function check(bool $value, string $message): void {
	if (!$value) throw new RuntimeException($message);
}
function denied(callable $fn, string $expected): void {
	try {
		$fn();
	} catch (Throwable $e) {
		check(str_contains($e->getMessage(), $expected), 'Unexpected denial: ' . $e->getMessage());
		return;
	}
	throw new RuntimeException('Expected failure: ' . $expected);
}
final class WorkspaceSmokeTransport implements IWorkspaceHttpTransport {
	public array $queue = [];
	public string $provider = '11111111-1111-4111-8111-111111111111';
	public function enqueue(string $method, string $path, int $status, array|string $body, array $responseHeaders = [], array $requestHeaders = [], ?string $input = null, ?array $json = null): void {
		$this->queue[] = [$method,$path,$status,$body,$responseHeaders,$requestHeaders,$input,$json];
	}
	public function request(string $url, array $headers, string $method, ?string $body, mixed $source, ?int $length, mixed $target, array $successStatuses, int $maxBytes, int $timeoutSeconds, int $connectTimeoutSeconds): WorkspaceHttpResponse {
		check($this->queue !== [], 'Unexpected HTTP call ' . $method . ' ' . $url);
		[$verb,$path,$status,$reply,$replyHeaders,$expectedHeaders,$expectedInput,$expectedJson] = array_shift($this->queue);
		check($url === 'https://sandbox.invalid' . $path && $verb === $method, 'Unexpected HTTP route: ' . $method . ' ' . $url);
		check(($headers['Authorization'] ?? null) === 'Bearer smoke-secret', 'Connection credential not resolved');
		check(($headers['X-Provider-Instance-ID'] ?? null) === ($path === '/v1/info' ? null : $this->provider), 'Provider pin missing');
		check($timeoutSeconds === 60 && $connectTimeoutSeconds === 10, 'Incorrect limits');
		foreach ($expectedHeaders as $key => $value) check(($headers[$key] ?? null) === $value, 'Incorrect request header ' . $key);
		if ($expectedInput !== null) check(is_resource($source) && $length === strlen($expectedInput) && stream_get_contents($source) === $expectedInput, 'Binary upload mismatch');
		if ($expectedJson !== null) {
			$decoded = json_decode($body ?? '', true, 512, JSON_THROW_ON_ERROR);
			foreach ($expectedJson as $k => $v) check(($decoded[$k] ?? null) === $v, 'Request JSON mismatch: ' . $k);
		}
		$rh = $replyHeaders + ['x-provider-instance-id' => $this->provider, 'content-type' => is_array($reply) ? 'application/json' : 'application/octet-stream'];
		$wire = is_array($reply) ? json_encode((object)$reply, JSON_THROW_ON_ERROR) : $reply;
		if (is_resource($target) && in_array($status, $successStatuses, true) && $rh['x-provider-instance-id'] === $this->provider) {
			check(strlen($wire) <= $maxBytes, 'Download limit exceeded');
			fwrite($target, $wire);
			return new WorkspaceHttpResponse($status, $rh, '', strlen($wire));
		}
		return new WorkspaceHttpResponse($status, $rh, $wire, 0);
	}
}

$config = new ArrayConfiguration(['language' => ['main' => 'en'], 'directories' => ['data' => $dir]]);
$registry = new ModuleRegistry();
$translation = new ModuleTranslation(new SingleLang($config), $registry);
$container = new ServiceLocator();
$container->set(IModuleRegistry::class, $registry, IContainer::SHARED);
$container->set(ITranslation::class, $translation, IContainer::SHARED);
$transport = new WorkspaceSmokeTransport();
$container->set(IWorkspaceHttpTransport::class, $transport, IContainer::SHARED);
$classMap = new PluginClassMap($container);
$store = new JsonSettingsStore($config);
$connection = ['id'=>'sandbox-connection','name'=>'Sandbox','driver'=>'http','type'=>'http','baseUrl'=>'https://sandbox.invalid',
	'auth'=>['type'=>'bearer','headerName'=>'Authorization','secret'=>['mode'=>'fixed','value'=>'smoke-secret']],
	'enabled'=>true,'timeoutSeconds'=>60,'scope'=>'global','options'=>[]];
$settings = ['id'=>'sandbox-service','name'=>'Workspace','serviceType'=>'workspace','connection'=>'sandbox-connection','driver'=>'agentsandbox-http',
	'model'=>'agentsandbox-v1','enabled'=>true,'options'=>['timeoutSeconds'=>60,'connectTimeoutSeconds'=>10]];
$store->set('connection','sandbox-connection',$connection);
$store->set('service-workspace','sandbox-service',$settings);
$connections = new ConnectionConfigurationService($store, $classMap, new FixedSettingsDefinitionAvailability());
$values = new AgentConfigValueResolver(new ConfigValueResolver($classMap));
$runtime = new ConfiguredServiceRuntimeResolver(ServiceConfigurationFixture::create($store, $connections, $classMap), $classMap, $values, $connections);
$service = $runtime->resolve('service-workspace','sandbox-service','workspace','workspace_service',IWorkspaceService::class);
check($service instanceof IWorkspaceService, 'Driver not discovered');
$instance = $transport->provider;
$owner = 'opaque-host-subject';
$sid = '22222222-2222-4222-8222-222222222222';
$wid = '33333333-3333-4333-8333-333333333333';
$eid = '44444444-4444-4444-8444-444444444444';
$aid = '55555555-5555-4555-8555-555555555555';
$key = '66666666-6666-4666-8666-666666666666';
$sandbox = new SandboxReference('sandbox-service',$instance,$sid);
$workspace = new WorkspaceReference($sandbox,$wid);
$sp = '/v1/sandboxes/' . $sid;
$wp = $sp . '/workspaces/' . $wid;
$si = ['id'=>$sid,'provider_instance_id'=>$instance,'owner_reference'=>$owner,'status'=>'ready','catalog_release'=>'release-1','catalog_etag'=>'"catalog-1"'];
$wi = ['id'=>$wid,'sandbox_id'=>$sid,'provider_instance_id'=>$instance,'status'=>'ready', 'created_at'=>gmdate(DATE_ATOM), 'expires_at'=>gmdate(DATE_ATOM,time()+86400), 'etag'=>'"workspace-revision"','effective_limits'=>['max_workspace_ttl_seconds'=>86400]];
$file = ['path'=>'output/result.txt','name'=>'result.txt','type'=>'file','etag'=>'"r1"','modified_at'=>'2026-12-23T00:00:00Z','size_bytes'=>3];
$execution = ['execution_id'=>$eid,'workspace_id'=>$wid,'sandbox_id'=>$sid,'status'=>'queued'];
$artifact = ['id'=>$aid,'sandbox_id'=>$sid,'workspace_id'=>$wid,
	'source_path'=>'output/result.txt','filename'=>'result.txt','label'=>null,'media_type'=>'application/octet-stream',
	'size_bytes'=>3,'sha256'=>hash('sha256', "a\0b"),'etag'=>'"r1"','created_at'=>gmdate(DATE_ATOM),
	'expires_at'=>gmdate(DATE_ATOM, time()+3600),'execution_id'=>null];
$info = ['api_version'=>'1.0','provider_instance_id'=>$instance,'capabilities'=>[
	'sandbox.personal','workspace.persistence','files.binary','files.streaming','files.list','files.mutate','files.name_search',
	'transfers.resumable','execution.async','execution.cancel','execution.logs','execution.stdin','artifacts.immutable','skills.read','skills.archive','skills.install','usage.read'
],'limits'=>[]];
$transport->enqueue('GET','/v1/info',200,$info);
$transport->enqueue('GET','/v1/environments?limit=1',200,['items'=>[['id'=>'python']],'limit'=>1,'next_cursor'=>null]);
$transport->enqueue('GET','/v1/usage',200,[]);
$tester = new ConfiguredServiceTestService($runtime,new MaterializerNullLogger());
check($tester->test(['id'=>'sandbox-service','settings'=>$settings])['ok'], 'Authenticated draft compatibility test failed');
$transport->enqueue('POST','/v1/sandboxes',201,$si,[],['Idempotency-Key'=>$key],null,['owner_reference'=>$owner]);
check($service->createSandbox($instance,$owner,$key)['id'] === $sid,'Sandbox create');
$transport->enqueue('POST',$sp.'/workspaces',201,$wi,[],['Idempotency-Key'=>$key],null,['client_reference'=>'conversation-opaque']);
check($service->createWorkspace($sandbox,['client_reference'=>'conversation-opaque'],$key)['id'] === $wid,'Workspace create');
$transport->enqueue('GET',$wp,200,$wi);
$storage = $service->openStorage($workspace);
$tmp = fopen('php://temp','w+b');
fwrite($tmp,"a\0b");rewind($tmp);
$transport->enqueue('PUT',$wp.'/files/content?path=output%2Fresult.txt',201,$file,[],['If-None-Match'=>'*'],"a\0b");
check($storage->writeFromStream('output/result.txt',$tmp,3)['etag'] === '"r1"','Binary write');
fclose($tmp);
$transport->enqueue('GET',$wp.'/files/stat?path=output%2Fresult.txt',200,$file);
$transport->enqueue('GET',$wp.'/files/content?path=output%2Fresult.txt',206,"a\0b",['content-range'=>'bytes 0-2/3','etag'=>'"r1"'],['If-Match'=>'"r1"','Range'=>'bytes=0-2']);
check($storage->read('output/result.txt') === "a\0b",'Binary read');
$transport->enqueue('GET',$wp.'/files/stat?path=work%2Fmissing',404,['code'=>'file_not_found']);
check($storage->stat('work/missing') === null,'Exact not found');
$transport->enqueue('GET',$wp.'/files/stat?path=work%2Fmissing',403,['code'=>'forbidden']);
denied(fn()=>$storage->stat('work/missing'),'forbidden');
denied(fn()=>$storage->stat('work/../output/result.txt'),'Invalid workspace path');
$transport->enqueue('GET',$wp,200,$wi,['x-provider-instance-id'=>'99999999-9999-4999-8999-999999999999']);
denied(fn()=>$service->getWorkspace($workspace),'provider_instance_mismatch');
$auth = new AgentAdminHitlAuthorization();
$auth->decision = AuthorizationDecision::allow();
$requests = [];
foreach (['read','write','execute','publish','skills'] as $permission) $requests[$permission] = new AuthorizationRequest('test-xrm',Permission::for('workspace',$permission));
$ctx = new AgentContext();
$files = new WorkspaceFilesAgentTool($values,$runtime,$auth,$translation);
$execute = new WorkspaceExecutionAgentTool($values,$runtime,$auth,$translation);
$skills = new WorkspaceSkillsAgentTool($values,$runtime,$auth,$translation);
foreach ([$files,$execute,$skills] as $tool) $tool->setConfig(['service'=>'sandbox-service']);
denied(fn()=>$files->callTool('workspace_list',['path'=>''],$ctx),'authorized workspace binding');
$ctx->setVar(WorkspaceBinding::CONTEXT_KEY,['workspace_id'=>$wid]);
denied(fn()=>$files->callTool('workspace_list',['path'=>''],$ctx),'authorized workspace binding');
$ctx->setVar(WorkspaceBinding::CONTEXT_KEY,new WorkspaceBinding($workspace,$requests));
denied(fn()=>$files->callTool('workspace_list',['path'=>'','sandbox_id'=>$sid],$ctx),'Unexpected workspace tool argument');
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('GET',$wp.'/files?path=&recursive=false&limit=25',200,['items'=>[$file],'limit'=>25,'next_cursor'=>null]);
check(count($files->callTool('workspace_list',['path'=>''],$ctx)['items']) === 1,'Workspace tool list');
$auth->decision = AuthorizationDecision::deny();
denied(fn()=>$files->callTool('workspace_list',['path'=>''],$ctx),'denied');
$auth->decision = AuthorizationDecision::allow();
$transport->enqueue('GET',$wp,200,$wi);
denied(fn()=>$files->callTool('workspace_write',['path'=>'input/readonly','content'=>'x'],$ctx),'restricted');
$transport->enqueue('GET',$sp,200,$si);
$transport->enqueue('GET',$sp.'/skills?limit=25&release=release-1',200,['items'=>[['name'=>'example','release'=>'release-1']],'limit'=>25,'next_cursor'=>null]);
check($skills->callTool('workspace_skills',[],$ctx)['release'] === 'release-1','Personal skills scope');
$transport->enqueue('GET',$sp,200,$si);
denied(fn()=>$execute->callTool('workspace_execute',['command'=>['python','x.py'],'catalog_release'=>'stale'],$ctx),'catalog changed');
$transport->enqueue('GET',$sp,200,$si);
$transport->enqueue('POST',$wp.'/executions',202,$execution,[],[],null,['command'=>['python','x.py'],'catalog_release'=>'release-1']);
check($execute->callTool('workspace_execute',['command'=>['python','x.py'],'catalog_release'=>'release-1'],$ctx)['execution_id'] === $eid,'Execution launch');
$transport->enqueue('GET',$wp.'/executions/'.$eid.'/output?stream=stdout&offset=0&limit=16384',200,'ok',['x-next-offset'=>'2','x-stream-complete'=>'true','x-output-truncated'=>'false']);
check($execute->callTool('workspace_execution_output',['execution_id'=>$eid,'stream'=>'stdout'],$ctx)['data'] === 'ok','Output');
$transport->enqueue('DELETE',$wp.'/executions/'.$eid,202,array_replace($execution,['status'=>'cancelling']));
check($execute->callTool('workspace_execution_cancel',['execution_id'=>$eid],$ctx)['status'] === 'cancelling','Cancel');
$transport->enqueue('POST',$wp.'/artifacts',201,$artifact,[],[],null,['path'=>'output/result.txt','expected_etag'=>'"r1"']);
$headlessArtifact = $files->callTool('workspace_publish',['path'=>'output/result.txt','expected_etag'=>'"r1"'],$ctx);
check($headlessArtifact['id'] === $aid && !isset($headlessArtifact['download_url']),'Headless publish remains transport neutral');
$contracts = new \Base3\MissionBay\Orchestrator\Service\AgentToolContractValidationService();
foreach ($files->getToolDefinitions() as $definition) {
	check($contracts->getProgramContract($definition['function']['name'], [$files]) !== null, 'Missing program contract: ' . $definition['function']['name']);
}
// Exercise all additional file result contracts through the actual file tool.
$validateFileTool = static function(string $name,array $arguments) use ($files,$ctx,$contracts): void {
	$result = $files->callTool($name,$arguments,$ctx);
	$validation = $contracts->validateOutput(new \Base3\AssistantFoundation\Dto\AiToolCall('output-test',$name,$arguments),$result,[$files]);
	check($validation->isValidated(),'File output contract differs: ' . $name . ': ' . json_encode($validation->getIssues()));
};
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('GET',$wp.'/files?path=&recursive=false&limit=25',200,['items'=>[$file],'limit'=>25,'next_cursor'=>null]);
$validateFileTool('workspace_list',['path'=>'']);
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('GET',$wp.'/files/stat?path=output%2Fresult.txt',200,$file);
$transport->enqueue('GET',$wp.'/files/content?path=output%2Fresult.txt',206,"a\0b",['content-range'=>'bytes 0-2/3','etag'=>'"r1"'],['If-Match'=>'"r1"','Range'=>'bytes=0-2']);
$validateFileTool('workspace_read',['path'=>'output/result.txt']);
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('POST',$wp.'/search',200,['items'=>[['path'=>'output/result.txt','line'=>null,'excerpt'=>null]],'limit'=>25,'next_cursor'=>null]);
$validateFileTool('workspace_search',['path'=>'output','query'=>'result','kind'=>'name']);
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('PUT',$wp.'/files/content?path=output%2Fresult.txt',201,$file,[],['If-None-Match'=>'*'],'abc');
$validateFileTool('workspace_write',['path'=>'output/result.txt','content'=>'abc']);
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('POST',$wp.'/mkdir',201,array_replace($file,['path'=>'work/dir','name'=>'dir','type'=>'directory','size_bytes'=>null]));
$validateFileTool('workspace_mkdir',['path'=>'work/dir']);
foreach (['workspace_copy'=>'copy','workspace_move'=>'move'] as $name=>$action) {
	$transport->enqueue('GET',$wp,200,$wi);
	$transport->enqueue('POST',$wp.'/'.$action,201,array_replace($file,['path'=>'work/target.txt','name'=>'target.txt']));
	$validateFileTool($name,['source'=>'output/result.txt','target'=>'work/target.txt','source_etag'=>'"r1"']);
}
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('DELETE',$wp.'/files/content?path=work%2Ftarget.txt',204,'',[],['If-Match'=>'"r1"']);
$validateFileTool('workspace_delete',['path'=>'work/target.txt','expected_etag'=>'"r1"']);
$statCall = new \Base3\AssistantFoundation\Dto\AiToolCall('stat-test','workspace_stat',['path'=>'output/result.txt']);
foreach ([
	['file'=>$file,'path'=>'output/result.txt','status'=>200],
	['file'=>array_replace($file,['path'=>'output','name'=>'output','type'=>'directory','size_bytes'=>null]),'path'=>'output','status'=>200],
	['file'=>['code'=>'file_not_found'],'path'=>'work/missing','status'=>404]
] as $entry) {
	$transport->enqueue('GET',$wp,200,$wi);
	$transport->enqueue('GET',$wp.'/files/stat?path='.rawurlencode($entry['path']),$entry['status'],$entry['file']);
	$result = $files->callTool('workspace_stat',['path'=>$entry['path']],$ctx);
	check($contracts->validateOutput($statCall,$result,[$files])->isValidated(),'Stat output contract does not match provider response');
	check($entry['status'] !== 404 || $result['file'] === null,'Missing file is not a successful file stat');
}
check(!$contracts->validateOutput($statCall,['file'=>['etag'=>123]],[$files])->passes(),'Invalid stat accepted');
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('GET',$wp.'/files/stat?path=output%2Fresult.txt',403,['code'=>'forbidden']);
denied(fn()=>$files->callTool('workspace_stat',['path'=>'output/result.txt'],$ctx),'forbidden');
// Existing program orchestrator calls the real workspace tool, with its normal scoped authorization.
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('GET',$wp.'/files/stat?path=output%2Fresult.txt',200,$file);
$program = \Base3\MissionBay\Test\Orchestrator\Fixture\ProgramToolLoopScenario::runToolProgram($files,$ctx,
	'let r = tools.workspace_stat({path:"output/result.txt"}); if (r.status !== "success") { return r; } return r.output.file.etag;');
check($program['result'] === '"r1"', 'Program stat result: '.json_encode($program));
$transport->enqueue('POST',$sp.'/skills/installations',201,['release'=>'release-2'],[],['If-Match'=>'"catalog-1"','Idempotency-Key'=>$key],null,['workspace_id'=>$wid,'artifact_id'=>$aid,'sha256'=>str_repeat('a',64)]);
check($service->installSkillArtifact($workspace,$aid,str_repeat('a',64),'"catalog-1"',$key)['release'] === 'release-2','Explicit host skill installation');
// Privacy: contract/client routes only. No account workflow or remote processing in this patch.
$transport->enqueue('POST',$sp.'/exports',202,['id'=>$aid,'sandbox_id'=>$sid,'status'=>'queued'],[],['Idempotency-Key'=>$key]);
check($service->createDataExport($sandbox,$key)['status'] === 'queued','Export contract');
$transport->enqueue('GET',$sp.'/exports/'.$aid,200,['id'=>$aid,'sandbox_id'=>$sid,'status'=>'completed']);
check($service->getDataExport($sandbox,$aid)['status'] === 'completed','Export status contract');
$target = fopen('php://temp','w+b');
$transport->enqueue('GET',$sp.'/exports/'.$aid.'/content',200,'fake ZIP',['content-type'=>'application/zip','etag'=>'"export"'],['If-Match'=>'"export"']);
check($service->downloadDataExport($sandbox,$aid,$target,null,'"export"')['bytes'] === 8,'Export content contract');
rewind($target);
check(stream_get_contents($target) === 'fake ZIP','Export stream');
fclose($target);
$transport->enqueue('DELETE',$sp.'/exports/'.$aid,204,'');
$service->deleteDataExport($sandbox,$aid);
$transport->enqueue('POST',$sp.'/exports',501,['code'=>'unsupported_capability']);
denied(fn()=>$service->createDataExport($sandbox,$key),'unsupported_capability');
$transport->enqueue('DELETE',$sp,202,['id'=>$aid,'sandbox_id'=>$sid,'status'=>'queued'],[],['Idempotency-Key'=>$key]);
check($service->deleteSandbox($sandbox,$key)['status'] === 'queued','Erase contract');
$transport->enqueue('GET',$sp.'/operations/'.$aid,200,['id'=>$aid,'sandbox_id'=>$sid,'status'=>'completed']);
check($service->getOperation($sandbox,$aid)['status'] === 'completed','Erase status contract');

// Same Provider display/SettingsStore used by the browser. Draft test does not write.
$view = new \Base3\Core\MvcView(new SingleLang($config));
$request = new \Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlRequest();
$display = new \Base3\MissionBay\Display\WorkspaceConfigDisplay($view,$request,new \Base3\Core\LinkTarget\Standard\StandardLinkTargetService(),
	ServiceConfigurationFixture::create($store,$connections,$classMap),$classMap,$auth,new \Base3\Core\AssetResolver(),$translation,$connections);
$tab = new \Base3\MissionBay\SettingsTab\WorkspaceconfigSettingsTab($translation,$auth);
check($tab->getParentTabName() === 'providersettingstab' && $tab->getDisplayName() === $display::getName(),'Provider tab registration');
$call = static function(array $payload, bool $sameOrigin = true) use ($display,$request) {
	$_GET = []; $_POST = $payload;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $sameOrigin ? 'same-origin' : 'cross-site';
	$request->body = $payload;
	$request->initFromGlobals();
	http_response_code(200);
	$body = $display->getOutput('json');
	return [http_response_code(),$body === '' ? null : json_decode($body,true,512,JSON_THROW_ON_ERROR)];
};
[$status,$list] = $call(['action'=>'list','page'=>1]);
check($status === 200 && $list['data']['total'] === 1 && $list['data']['drivers'][0]['driver'] === 'agentsandbox-http','Workspace provider list');
$draft = ['action'=>'save','creating'=>true,'id'=>'another-service','name'=>'Another workspace','connection'=>'sandbox-connection','driver'=>'agentsandbox-http',
	'model'=>'agentsandbox-v1','enabled'=>true,'options'=>'{}','timeoutSeconds'=>'60','connectTimeoutSeconds'=>'10','maxTransferBytes'=>'1024'];
check($call($draft,false)[0] === 403,'Cross-site mutation blocked');
check($call(array_replace($draft,['maxTransferBytes'=>'999999999999999999999999']))[1]['status'] === 'error','Invalid transfer limit rejected');
check($call($draft)[1]['status'] === 'ok','Create provider service');
check($call(array_replace($draft,['creating'=>false,'name'=>'Changed']))[1]['status'] === 'ok','Edit provider service');
check($call(['action'=>'list','page'=>1,'search'=>'Changed'])[1]['data']['workspaces'][0]['id'] === 'another-service','Filter provider service');
$auth->decision = AuthorizationDecision::deny();
check($call(['action'=>'remove','id'=>'another-service'])[0] === 403,'Provider management revocation');
$auth->decision = AuthorizationDecision::allow();
check($call(['action'=>'remove','id'=>'another-service'])[1]['status'] === 'ok','Delete provider configuration');
check($call(['action'=>'list','page'=>1])[1]['data']['total'] === 1,'Post-delete list');
$html = $display->getOutput();
check(str_contains($html,'workspacecfg-') && str_contains($html,'agentsandbox-http'),'Actual grid template rendered');
// The full data export and erasure are never exposed as model tool functions.
foreach ([$files,$execute,$skills] as $tool) foreach ($tool->getToolDefinitions() as $definition) {
	check(!preg_match('/erase|install|export|sandbox_delete/',$definition['function']['name']),'Sensitive host operation exposed as tool');
}

// Host lifecycle: use the existing SessionMemory implementation, not a database-specific fixture.
$config->setGroup('base', ['url' => 'https://xrm.invalid/']);
$actor = new \Base3\MissionBay\Test\Display\Fixture\AgentAdminHitlUsermanager();
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id' => '42']);
$state = new \Base3\MissionBay\Test\Orchestrator\ApprovalMemoryStateStore();
$lifecycle = new \Base3\MissionBay\Service\ConversationWorkspaceLifecycle($runtime, $auth, $actor, $config, $state);
$memory = new \Base3\MissionBay\Resource\AgentMemory\Session\SessionMemoryAgentResource(
	new \Base3\MissionBay\Test\Service\ConversationSessionDouble(),
	new \Base3\MissionBay\Test\Service\ConversationConfigValueResolverDouble(), 'main-memory'
);
$memorySettings = new \Base3\MissionBay\Test\Service\ConversationSettingsStoreDouble([
	'agent-memory-profile' => ['main' => ['enabled' => true, 'memories' => ['main-memory']]]
]);
$repository = new \Base3\MissionBay\Test\Service\ConversationPresetRepositoryDouble([
	'main-memory' => ['id' => 'main-memory', 'type' => $memory::getName(), 'enabled' => true],
	'demo-model' => ['id'=>'demo-model', 'type'=>\Base3\MissionBay\Test\Service\TextTaskChatModelDouble::getName(), 'enabled'=>true]
]);
$memories = new \Base3\MissionBay\Profile\AgentMemoryProfileResolver($memorySettings, $repository,
	new \Base3\MissionBay\Test\Service\ConversationResourceFactoryDouble($memory));
// Discover the conversation runtime and form via the same ClassMap mechanism as AssistantRuntime.
$container->set(\Base3\MissionBay\Profile\AgentMemoryProfileResolver::class, $memories, IContainer::SHARED);
$container->set(\Base3\MissionBay\Api\IAgentComponentPresetMaterializer::class, new \Base3\MissionBay\Test\Service\ConversationPresetMaterializerDouble($memory), IContainer::SHARED);
$container->set(\Base3\CoreFoundation\State\Api\IStateStore::class, $state, IContainer::SHARED);
$fingerprint = new \Base3\MissionBay\Orchestrator\AgentActionFingerprint();
$container->set(\Base3\MissionBay\Orchestrator\AgentActionFingerprint::class, $fingerprint, IContainer::SHARED);
$container->set(\Base3\MissionBay\Service\ConversationWorkspaceLifecycle::class, $lifecycle, IContainer::SHARED);
$conversations = $classMap->getInstanceByInterfaceName(\Base3\AssistantFoundation\Api\IAgentConversationRuntimeService::class, 'missionbayagentconversationservice');
check($conversations instanceof \Base3\MissionBay\Service\AgentConversationService, 'Conversation runtime discovery');
$container->set(\Base3\MissionBay\Service\AgentConversationService::class, $conversations, IContainer::SHARED);
$container->set(\Base3\CoreFoundation\Api\IRequest::class, $request, IContainer::SHARED);
$container->set(\Base3\CoreFoundation\Language\Api\ILanguage::class, new SingleLang($config), IContainer::SHARED);
$container->set(\Base3\CoreFoundation\Settings\Api\ISettingsStore::class, $store, IContainer::SHARED);
// Model and capability discovery outside this workspace scenario needs no provider setup.
$formClassMap = new class($container) extends PluginClassMap {
	public function &getInstancesByInterface($interface) {
		if ($interface === \Base3\MissionBay\Api\IAgentResource::class) {
			$instances = [new \Base3\MissionBay\Test\Service\TextTaskChatModelDouble()];
			return $instances;
		}
		if ($interface === \Base3\AssistantFoundation\Api\IAgentOrchestratorProfile::class) {
			$instances = [];
			return $instances;
		}
		return parent::getInstancesByInterface($interface);
	}
};
$container->set(\Base3\CoreFoundation\Api\IClassMap::class, $formClassMap, IContainer::SHARED);
$container->set(\Base3\CoreFoundation\Api\IComponentResolver::class, new \Base3\MissionBay\Test\Capability\DiscoveryComponentResolver([]), IContainer::SHARED);
$container->set(\Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository::class,
	new \Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository($store, $formClassMap, new FixedSettingsDefinitionAvailability()), IContainer::SHARED);
$container->set(\Base3\MissionBay\Profile\AgentToolProfileResolver::class, new \Base3\MissionBay\Profile\AgentToolProfileResolver($store, $repository), IContainer::SHARED);
$container->set(\Base3\MissionBay\Profile\AgentContextProfileResolver::class, new \Base3\MissionBay\Profile\AgentContextProfileResolver($store, $repository, new \Base3\MissionBay\Test\Service\ConversationResourceFactoryDouble($memory)), IContainer::SHARED);
$container->set(\Base3\MissionBay\Api\IAgentFlowCompiler::class, new \Base3\MissionBay\Test\Service\TextTaskFlowCompilerDouble(), IContainer::SHARED);
$container->set(\Base3\MissionBay\Api\IAgentComponentPresetRepository::class, $repository, IContainer::SHARED);
$container->set(\Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver::class, $runtime, IContainer::SHARED);
$form = $formClassMap->getInstanceByInterfaceName(\Base3\AssistantFoundation\Api\IAgentRuntimeConfigFormService::class, 'missionbayagentconfigformservice');
check($form instanceof \Base3\MissionBay\Service\AgentConfigFormService, 'Agent form discovery');
check($form->workspaceOptions() === [['id'=>'sandbox-service','name'=>'Workspace']], 'ClassMap-injected provider resolver returns names and IDs');
$renderForm = static function(array $values) use ($form): string {
	$runtimeAgentConfigForm = $form->getTemplateData($form->settingsToViewValues($values));
	ob_start();
	include $form->getTemplate();
	return ob_get_clean();
};
$html = $renderForm(['workspace_service'=>'sandbox-service']);
check(str_contains($html, '<option value="sandbox-service" selected="selected">Workspace</option>'), 'Configured workspace renders with its name and selected ID');
check(str_contains($html, '>No workspace</option>') && str_contains($html, '>No conversation memory</option>'), 'Independent off choices have visible labels');
// Exercise a valid configuration with the existing isolated model and compiler fixtures.
$_GET = []; $_POST = ['chatmodel'=>'demo-model', 'workspace_service'=>'sandbox-service', 'orchestrator_profile'=>'auto']; $request->initFromGlobals();
$errors = []; $saved = $form->getPostedSettings($errors);
check($saved['workspace_service'] === 'sandbox-service' && $errors === [], 'Valid provider selection survives posted validation: ' . json_encode($errors));
$_POST['workspace_service'] = 'missing'; $request->initFromGlobals(); $errors = [];
$form->getPostedSettings($errors);
check(in_array('The selected workspace is not available.', $errors, true), 'Unknown provider selection is rejected');
$store->set('service-workspace','sandbox-service',array_replace($settings,['enabled'=>false]));
check($form->workspaceOptions() === [], 'Disabled workspace not selectable');
$html = $renderForm(['workspace_service'=>'sandbox-service']);
check(str_contains($html, 'sandbox-service (unavailable)') && str_contains($html, 'No workspace is currently available.'), 'Unavailable stored value is visible and not silently replaced');
$_POST['workspace_service'] = 'sandbox-service'; $request->initFromGlobals(); $errors = [];
$form->getPostedSettings($errors);
check(in_array('The selected workspace is not available.', $errors, true), 'Disabled provider selection is rejected');
$_POST['workspace_service'] = ''; $request->initFromGlobals(); $errors = [];
check($form->getPostedSettings($errors)['workspace_service'] === '' && !in_array('The selected workspace is not available.', $errors, true), 'Workspace is optional');
$store->set('service-workspace','sandbox-service',$settings);
$container->set(\Base3\MissionBay\Api\IAgentContextFactory::class, new \Base3\MissionBay\Test\Service\MaterializerContextFactoryDouble(), IContainer::SHARED);
$container->set(\Base3\MissionBay\Api\IAgentFlowFactory::class, new \Base3\MissionBay\Test\Service\TextTaskFlowFactoryDouble(new \Base3\MissionBay\Test\Service\TextTaskChatModelDouble()), IContainer::SHARED);
$container->set(\Base3\MissionBay\Orchestrator\Service\AgentActionResumeService::class,
	new \Base3\MissionBay\Orchestrator\Service\AgentActionResumeService($fingerprint, new \Base3\MissionBay\Test\Service\ComponentPresetTestSuspensionRepository()), IContainer::SHARED);
$executionRuntime = $classMap->getInstanceByInterfaceName(\Base3\AssistantFoundation\Api\IAgentRuntimeService::class, 'agentexecutionservice');
check($executionRuntime instanceof \Base3\MissionBay\Service\AgentExecutionService, 'Agent execution runtime discovery');
check((new ReflectionProperty($executionRuntime, 'conversationService'))->getValue($executionRuntime) === $conversations, 'Discovered execution runtime receives required conversation service');

// Use the very same configuration/channel resolution as the Chatbot download route.
$chatbotGroup = 'chatbot'; $chatbotName = 'workspace-test';
$channelResolver = new \Base3\Chatbot\Service\ChatbotConversationChannelResolver();
$channel = $channelResolver->resolve($chatbotGroup, $chatbotName);
$memoryRequest = new \Base3\AssistantFoundation\Dto\AgentConversationRequest(['memory_profile' => 'main'], ['conversation_channel_id' => $channel]);
$conversations->createConversation($memoryRequest, 'memory-only', 'Memory only');
check($conversations->deleteConversation($memoryRequest, 'memory-only')->getConversations() === [], 'Memory without workspace performs no provider calls');
$info['idempotency_retention_seconds'] = 86400;
$ownerFor = static fn(string $identity): string => hash('sha256', json_encode(['https://xrm.invalid/', 'test-xrm', $identity], JSON_THROW_ON_ERROR));
$allocate = static function(string $owner) use ($transport, $info, $si, $wi, $sp): void {
	$transport->enqueue('GET', '/v1/info', 200, $info);
	$transport->enqueue('POST', '/v1/sandboxes', 201, array_replace($si, ['owner_reference' => $owner]), [], [], null, ['owner_reference' => $owner]);
	$transport->enqueue('POST', $sp . '/workspaces', 201, $wi);
};
$deleteWorkspace = static function() use ($transport, $wp, $sid, $wid, $aid): void {
	$transport->enqueue('DELETE', $wp, 202, ['id' => $aid, 'sandbox_id' => $sid, 'workspace_id' => $wid, 'status' => 'completed']);
};
$memoryWorkspaceRequest = new \Base3\AssistantFoundation\Dto\AgentConversationRequest(['memory_profile' => 'main', 'workspace_service' => 'sandbox-service'], ['conversation_channel_id' => $channel]);
denied(fn() => $conversations->bindWorkspace($memoryWorkspaceRequest, 'missing'), 'Conversation not found');
$conversations->createConversation($memoryWorkspaceRequest, 'with-memory', 'Workspace and memory');
$allocate($ownerFor('user:42'));
$binding = $conversations->bindWorkspace($memoryWorkspaceRequest, 'with-memory');
check($binding->workspace->workspaceId === $wid, 'Workspace with independent session memory');
$linkKey = \Base3\AssistantFoundation\Api\IAgentConversationWorkspaceService::ARTIFACT_DOWNLOAD_LINK_CONTEXT_KEY;
$container->set(\Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService::class,
	new \Base3\Core\LinkTarget\PrettyName\PrettyNameLinkTargetService(), IContainer::SHARED);
$container->set(\Base3\CoreFoundation\Session\Api\ISession::class,
	new \Base3\Chatbot\Test\Service\ChatbotDraftSessionStub(), IContainer::SHARED);
(new \Base3\Chatbot\ChatbotPlugin($container))->init();
$factory = $container->get(\Base3\Chatbot\Service\ChatbotTurnRequestFactory::class);
$selector = new \Base3\AssistantRuntime\Service\StrictAgentRuntimeSelector(new \Base3\AssistantRuntime\Service\AgentRuntimeRegistry($classMap));
$chatbotSettings = new \Base3\Chatbot\Service\ChatbotSettingsService($store,$selector);
$store->set($chatbotGroup,$chatbotName,$memoryWorkspaceRequest->getAgentConfiguration()+['agent_runtime'=>'missionbay']);
$textTasks = new class implements \Base3\AssistantFoundation\Api\IAgentTextTaskService {
	public static function getName(): string { return 'workspacesmoketexttasks'; }
	public function executeTextTask(\Base3\AssistantFoundation\Dto\AgentTextTaskRequest $request): \Base3\AssistantFoundation\Dto\AgentTextTaskResult {
		throw new RuntimeException('Unexpected text task during download');
	}
};
$logger = new MaterializerNullLogger();
$drafts = $container->get(\Base3\Chatbot\Service\SessionChatbotConversationDraftStore::class);
$opening = new \Base3\Chatbot\Service\ChatbotOpeningMessageService($textTasks,$chatbotSettings,new SingleLang($config));
$host = new \Base3\Chatbot\Service\ChatbotConversationService($conversations,$textTasks,
	new \Base3\MissionBay\Test\Service\ComponentPresetTestSuspensionRepository(),$chatbotSettings,$channelResolver,$opening,$drafts,$logger);
$chatbot = new \Base3\Chatbot\Service\ChatbotService(
	$request,$chatbotSettings,$executionRuntime,$factory,
	new \Base3\Chatbot\Service\ChatbotTurnResponder(new SingleLang($config),
		new \Base3\Chatbot\Service\ChatbotTurnCancellationService($state),$logger),
	$channelResolver,new \Base3\Chatbot\Service\ChatbotExtensionService(
		new \Base3\Chatbot\Service\ChatbotExtensionRegistry($classMap),$store),$opening
);
$contextForTurn = static fn($turn,$settings) => (new ReflectionMethod(
	\Base3\Chatbot\Service\AbstractChatbotService::class,'getAgentContextVars'))->invoke($chatbot,$turn,$settings);
$turn = new \Base3\Chatbot\Dto\ChatbotTurnRequest(['config_group'=>$chatbotGroup,'config_name'=>$chatbotName,'conversation_id'=>'with-memory']);
$ctx->setVar(WorkspaceBinding::CONTEXT_KEY,$binding);
$turnContext = $contextForTurn($turn,$memoryWorkspaceRequest->getAgentConfiguration());
check($turnContext[$linkKey] instanceof \Closure, 'Workspace turn supplies host link callback');
check(!isset($contextForTurn($turn,['memory_profile'=>'main'])[$linkKey]), 'Memory-only turn has no workspace link callback');
$ctx->setVar($linkKey,$turnContext[$linkKey]);
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('GET',$wp.'/files/stat?path=output%2Fresult.txt',200,$file);
$transport->enqueue('POST',$wp.'/artifacts',201,$artifact + ['download_url'=>'https://foreign.invalid/'],[],[],null,
	['path'=>'output/result.txt','expected_etag'=>'"r1"']);
$program = \Base3\MissionBay\Test\Orchestrator\Fixture\ProgramToolLoopScenario::runToolProgram($files,$ctx,
	'let s = tools.workspace_stat({path:"output/result.txt"}); if (s.status !== "success") { return s; } let p = tools.workspace_publish({path:s.output.file.path,expected_etag:s.output.file.etag}); if (p.status !== "success") { return p; } return p.output.download_url;');
$url = $program['result'];
check(is_string($url) && str_starts_with($url,'chatbotconversationworkspaceoutput.php?') && !str_contains($url,'foreign.invalid'),
	'Program publish returns only the host download link: ' . json_encode($program));
parse_str(parse_url($url, PHP_URL_QUERY), $query);
check($query === ['config_group'=>$chatbotGroup,'config_name'=>$chatbotName,'conversation_id'=>'with-memory',
	'workspace_action'=>'download','artifact_id'=>$aid,'etag'=>'"r1"'],'Exact link scope/revision');
$transport->enqueue('GET',$wp.'/artifacts?limit=25',200,['items'=>[$artifact],'limit'=>25,'next_cursor'=>null]);
$listed = $files->callTool('workspace_artifacts',[],$ctx);
check($listed['items'][0]['download_url'] === $url, 'Existing artifact linked without republishing');
check($contracts->validateOutput(new \Base3\AssistantFoundation\Dto\AiToolCall('list-artifacts','workspace_artifacts',[]),$listed,[$files])->isValidated(),'Artifact list contract');
$ctx->setVar($linkKey, 'https://foreign.invalid/');
$transport->enqueue('GET',$wp.'/artifacts?limit=25',200,['items'=>[$artifact + ['download_url'=>'https://foreign.invalid/']],'limit'=>25,'next_cursor'=>null]);
check(!isset($files->callTool('workspace_artifacts',[],$ctx)['items'][0]['download_url']),'Untrusted string/provider URL ignored');
// Execute the real existing download output with the generated GET parameters.
$output = new \Base3\Chatbot\Output\ChatbotConversationWorkspaceOutput($request,$host,$logger);
$download = static function(array $params, string $site = 'same-origin') use ($request,$output): array {
	$_GET = $params; $_POST = []; $request->body = [];
	$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
	$request->initFromGlobals(); http_response_code(200);
	ob_start();
	try { $response = $output->getOutput('php',true); $bytes = ob_get_contents(); }
	finally { ob_end_clean(); }
	return [http_response_code(),$response,$bytes];
};
$queueDownload = static function() use ($transport,$wp,$wi,$artifact,$aid): void {
	$transport->enqueue('GET',$wp,200,$wi);
	$transport->enqueue('GET',$wp.'/artifacts/'.$aid,200,$artifact);
	$transport->enqueue('GET',$wp.'/artifacts/'.$aid.'/content',200,"a\0b",['etag'=>'"r1"'],['If-Match'=>'"r1"']);
};
$queueDownload();
check($download($query) === [200,'',"a\0b"], 'Generated URL returns exact immutable bytes');
$transport->enqueue('GET',$wp,200,$wi);
$transport->enqueue('GET',$wp.'/artifacts/'.$aid,200,$artifact);
check($download(array_replace($query,['etag'=>'"stale"']))[0] === 400,'Stale artifact revision denied before content transfer');
check($download(array_replace($query,['conversation_id'=>'missing']))[0] === 400,'Unknown conversation denied');
check($download($query,'cross-site')[0] === 400,'Cross-site request denied');
$auth->decision = AuthorizationDecision::deny();
check($download($query)[0] === 400,'Revoked authorization denies previously issued link');
$auth->decision = AuthorizationDecision::allow();
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id'=>'43']);
check($download($query)[0] === 400,'Another actor cannot use the link');
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id'=>'42']);
$queueDownload();
check($download($query) === [200,'',"a\0b"], 'Authorized download remains available after denied requests');
// The same host endpoint lists the real input directory independently of the immutable artifact catalog.
$post = static function(
	array $params,
	string $site = 'same-origin',
	string $header = '1'
) use ($request, $output): array {
	$_GET = []; $_POST = $params; $request->body = [];
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['HTTP_SEC_FETCH_SITE'] = $site;
	$_SERVER['HTTP_X_BASE3_WORKSPACE'] = $header;
	$request->initFromGlobals();
	http_response_code(200);
	$response = $output->getOutput('json', true);
	return [http_response_code(), json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
};
$inputFile = array_replace($file, ['path' => 'input/import.csv', 'name' => 'import.csv']);
$inputDirectory = array_replace($file, ['path' => 'input/nested', 'name' => 'nested', 'type' => 'directory', 'size_bytes' => null]);
$inputParams = array_diff_key($query, array_flip(['artifact_id', 'etag'])) + ['area' => 'input'];
$listInput = array_replace($inputParams, ['workspace_action' => 'list']);
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp . '/files?path=input&recursive=true&limit=50', 200, [
	'items' => [$inputFile, $inputDirectory], 'next_cursor' => 'next-input', 'limit' => 50
]);
[$code, $inputList] = $post($listInput);
check($code === 200 && $inputList['ok'] && $inputList['data'] === [
	'items' => [['path' => 'input/import.csv', 'filename' => 'import.csv', 'size_bytes' => 3, 'etag' => '"r1"']],
	'next_cursor' => 'next-input', 'limit' => 50
], 'Input listing projection, separate pagination and directory exclusion');
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp . '/files?path=input&recursive=true&cursor=next-input&limit=50', 200, [
	'items' => [array_replace($inputFile, ['path' => 'input/nested/import.csv'])], 'next_cursor' => null, 'limit' => 50
]);
[$code, $nextInput] = $post($listInput + ['cursor' => 'next-input']);
check($code === 200 && $nextInput['data']['items'][0]['filename'] === 'nested/import.csv', 'Input listing supports nested files and opaque continuation');
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp . '/artifacts?limit=50', 200, ['items' => [$artifact], 'limit' => 50, 'next_cursor' => null]);
$transport->enqueue('GET', $sp, 200, $si);
[$code, $published] = $post(array_replace($listInput, ['area' => 'output']));
check($code === 200 && $published['data']['items'][0]['id'] === $aid && $published['data']['catalog_etag'] === '"catalog-1"', 'Output remains the published artifact catalog');
$inputDownload = array_replace($inputParams, ['workspace_action' => 'download', 'path' => 'input/import.csv', 'etag' => '"r1"']);
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp . '/files/stat?path=input%2Fimport.csv', 200, $inputFile);
$transport->enqueue('GET', $wp . '/files/content?path=input%2Fimport.csv', 200, "a\0b", ['etag' => '"r1"'], ['If-Match' => '"r1"']);
check($download($inputDownload) === [200, '', "a\0b"], 'Exact input revision bytes via existing host output');
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp, 200, $wi);
$transport->enqueue('GET', $wp . '/files/stat?path=input%2Fimport.csv', 200, $inputFile);
$staleInput = $download(array_replace($inputDownload, ['etag' => '"stale"']));
check($staleInput[0] === 400 && $staleInput[2] === '', 'Stale input revision denied without bytes');
foreach (['input/../output/result.txt', 'output/result.txt', 'work/secret.txt'] as $invalidPath) {
	$transport->enqueue('GET', $wp, 200, $wi);
	$transport->enqueue('GET', $wp, 200, $wi);
	$result = $download(array_replace($inputDownload, ['path' => $invalidPath]));
	check($result[0] === 400 && $result[2] === '', 'Raw non-input path denied');
}
$auth->decision = AuthorizationDecision::deny();
check($download($inputDownload)[0] === 400 && $post($listInput)[0] === 400, 'Revoked input access denied');
$auth->decision = AuthorizationDecision::allow();
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id' => '43']);
check($download($inputDownload)[0] === 400 && $post($listInput)[0] === 400, 'Other actor cannot read input');
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id' => '42']);

// Explicit host deletion uses the current input revision and existing write authorization.
$inputDelete = array_replace($inputDownload, ['workspace_action' => 'delete']);
$queueInputStorage = static function() use ($transport, $wp, $wi): void {
	$transport->enqueue('GET', $wp, 200, $wi);
	$transport->enqueue('GET', $wp, 200, $wi);
};
$deletePath = $wp . '/files/content?path=input%2Fimport.csv';
check($download($inputDelete)[0] === 400, 'GET cannot delete input');
check($post($inputDelete, 'cross-site')[0] === 400, 'Cross-site input deletion denied');
check($post($inputDelete, 'same-origin', '')[0] === 400, 'Mutation header required');
foreach (['output', 'work', ''] as $invalidArea) {
	check($post(array_replace($inputDelete, ['area' => $invalidArea]))[0] === 400, 'Only explicit input deletion');
}
foreach (['input', 'input/../output/result.txt', 'output/result.txt', 'work/counter.txt'] as $invalidPath) {
	$queueInputStorage();
	check($post(array_replace($inputDelete, ['path' => $invalidPath]))[0] === 400, 'Non-input/root path denied');
}
foreach (['', '*', 'W/"r1"'] as $invalidEtag) {
	$queueInputStorage();
	check($post(array_replace($inputDelete, ['etag' => $invalidEtag]))[0] === 400, 'Strong exact revision required');
}
$auth->decision = AuthorizationDecision::deny();
check($post($inputDelete)[0] === 400, 'Revoked input deletion denied');
$auth->decision = AuthorizationDecision::allow();
$auth->deniedOperation = 'write';
$transport->enqueue('GET', $wp, 200, $wi);
check($post($inputDelete)[0] === 400, 'Read/access permission alone cannot delete');
$auth->deniedOperation = null;
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id' => '43']);
check($post($inputDelete)[0] === 400, 'Other actor cannot delete input');
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id' => '42']);
check($post(array_replace($inputDelete, ['conversation_id' => 'missing']))[0] === 400, 'Unknown chat denied');
$conversations->createConversation($memoryWorkspaceRequest, 'unallocated', 'No workspace');
check($post(array_replace($inputDelete, ['conversation_id' => 'unallocated']))[0] === 400, 'Delete never allocates');
$conversations->deleteConversation($memoryWorkspaceRequest, 'unallocated');
$queueInputStorage();
$transport->enqueue('DELETE', $deletePath, 412, ['code' => 'revision_conflict'], [], ['If-Match' => '"stale"']);
check($post(array_replace($inputDelete, ['etag' => '"stale"']))[0] === 400, 'Provider rejects changed revision');
foreach ([403 => 'forbidden', 409 => 'workspace_busy'] as $status => $problem) {
	$queueInputStorage();
	$transport->enqueue('DELETE', $deletePath, $status, ['code' => $problem], [], ['If-Match' => '"r1"']);
	check($post($inputDelete)[0] === 400, 'Provider denial or busy state must not report deletion');
}
$queueInputStorage();
$transport->enqueue(
	'DELETE',
	$wp . '/files/content?path=input%2Fnested',
	422,
	['code' => 'not_regular_file'],
	[],
	['If-Match' => '"r1"']
);
check($post(array_replace($inputDelete, ['path' => 'input/nested']))[0] === 400, 'Directory deletion rejected');
$queueInputStorage();
$transport->enqueue('DELETE', $deletePath, 204, '', [], ['If-Match' => '"r1"']);
check($post($inputDelete) === [200, ['ok' => true, 'data' => [
	'deleted' => true,
	'path' => 'input/import.csv'
]]], 'Host deletes exactly the listed input revision');
check(
	$auth->requests[array_key_last($auth->requests)]->parameters['operation'] === 'write',
	'Deletion checks the existing write permission'
);
$queueInputStorage();
$transport->enqueue('DELETE', $deletePath, 404, ['code' => 'file_not_found'], [], ['If-Match' => '"r1"']);
check($post($inputDelete)[0] === 400, 'Missing input is not a successful deletion');
$queueInputStorage();
$transport->enqueue('GET', $wp . '/files/stat?path=input%2Fimport.csv', 404, ['code' => 'file_not_found']);
check($download($inputDownload)[0] === 400, 'Old download link no longer works');
$queueInputStorage();
$transport->enqueue('GET', $wp . '/files?path=input&recursive=true&limit=50', 200, [
	'items' => [],
	'next_cursor' => null,
	'limit' => 50
]);
check($post($listInput)[1]['data']['items'] === [], 'Deleted file absent from input list');
$queueDownload();
check($download($query) === [200, '', "a\0b"], 'Published output remains available after input deletion');
$transport->enqueue('GET', $wp, 200, $wi);
denied(
	fn() => $files->callTool('workspace_delete', ['path' => 'input/import.csv', 'expected_etag' => '"r1"'], $ctx),
	'restricted'
);
check($transport->queue === [], 'Input deletion used only expected provider operations');

$transport->enqueue('GET', $wp, 200, $wi);
check($conversations->bindWorkspace($memoryWorkspaceRequest, 'with-memory')->workspace->workspaceId === $wid, 'Existing conversation reuses workspace');
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id' => '43']);
denied(fn() => $binding->requireAllowed('read', $auth), 'denied');
$actor->actor = \Base3\CoreFoundation\Usermanager\User::fromArray(['id' => '42']);
$deleteWorkspace();
check($conversations->deleteConversation($memoryWorkspaceRequest, 'with-memory')->getConversations() === [], 'Delete workspace before deleting memory');
check($download($query)[0] === 400, 'Deleted conversation link is invalid');
// No configured memory: use the real host session draft identity and the same runtime lifecycle.
$draftStore = $drafts;
$draftStore->save($channel, new \Base3\Chatbot\Dto\ChatbotConversationDraft(str_repeat('d', 48), 'session-chat', '', [], time()));
$scopeContext = $draftStore->requireScopeContext($channel, 'session-chat');
denied(fn() => $draftStore->requireScopeContext('other-channel', 'session-chat'), 'identity not found');
$noMemorySettings = ['workspace_service' => 'sandbox-service'];
$sessionContext = ['conversation_channel_id' => $channel] + $scopeContext;
$noMemoryRequest = new \Base3\AssistantFoundation\Dto\AgentConversationRequest($noMemorySettings, $sessionContext);
denied(fn() => $conversations->bindWorkspace($noMemoryRequest, 'unissued-chat'), 'Verified host conversation identity');
$allocate($ownerFor('user:42'));
$sessionBinding = $conversations->bindWorkspace($noMemoryRequest, 'session-chat');
check($sessionBinding->workspace->workspaceId === $wid, 'Workspace without memory');
// The host session store owns the same current draft for download authorization.
$store->set($chatbotGroup,$chatbotName,$noMemorySettings+['agent_runtime'=>'missionbay']);
$sessionTurn = new \Base3\Chatbot\Dto\ChatbotTurnRequest(['config_group'=>$chatbotGroup,'config_name'=>$chatbotName,'conversation_id'=>'session-chat']);
$sessionCtx = new AgentContext();
$sessionCtx->setVar(WorkspaceBinding::CONTEXT_KEY,$sessionBinding);
$sessionTurnContext = $contextForTurn($sessionTurn,$noMemorySettings);
check($sessionTurnContext[$linkKey] instanceof \Closure && isset($sessionTurnContext['host_conversation_scope']), 'Session workspace turn has verified scope and link callback');
$sessionCtx->setVar($linkKey,$sessionTurnContext[$linkKey]);
$transport->enqueue('GET',$wp.'/artifacts?limit=25',200,['items'=>[$artifact],'limit'=>25,'next_cursor'=>null]);
$sessionUrl = $files->callTool('workspace_artifacts',[],$sessionCtx)['items'][0]['download_url'];
parse_str(parse_url($sessionUrl,PHP_URL_QUERY),$sessionQuery);
$queueDownload();
check($download($sessionQuery) === [200,'',"a\0b"], 'Session-only workspace download');
$sessionDelete = array_replace($inputDelete, ['conversation_id' => 'session-chat']);
$queueInputStorage();
$transport->enqueue('DELETE', $deletePath, 204, '', [], ['If-Match' => '"r1"']);
check($post($sessionDelete)[1]['data']['deleted'] === true, 'Session-only input deletion');
$auth->decision = AuthorizationDecision::deny();
denied(fn() => $conversations->bindWorkspace($noMemoryRequest, 'session-chat'), 'denied');
$auth->decision = AuthorizationDecision::allow();
$deleteWorkspace();
check($conversations->workspaceAction($noMemoryRequest, 'session-chat', 'release')['released'], 'Release without memory');
$draftStore->remove($channel, str_repeat('d', 48));
check($download($sessionQuery)[0] === 400, 'Released session link denied');
check($post($sessionDelete)[0] === 400, 'Released session cannot delete input');
denied(fn() => $draftStore->requireScopeContext($channel, 'session-chat'), 'identity not found');
// Scheduled runs have their own sandbox identity and never resolve a memory profile.
$jobId = 'daily-job';
$jobContext = ['scheduled_agent_id' => $jobId, 'conversation_channel_id' => 'scheduled-agent:' . $jobId,
	'conversation_id' => 'scheduled-run:' . $jobId, 'agent_suspension_subject' => 'scheduled-agent:' . $jobId];
$jobRequest = new \Base3\AssistantFoundation\Dto\AgentConversationRequest($noMemorySettings, $jobContext);
denied(fn() => $conversations->bindScheduledWorkspace(new \Base3\AssistantFoundation\Dto\AgentConversationRequest($noMemorySettings, array_replace($jobContext, ['conversation_id' => 'wrong']))), 'Verified scheduled agent identity');
$allocate($ownerFor('scheduled-agent:daily-job'));
check($conversations->bindScheduledWorkspace($jobRequest)->workspace->workspaceId === $wid, 'Scheduled workspace without memory');
$transport->enqueue('GET', $wp, 200, $wi);
check($conversations->bindScheduledWorkspace($jobRequest)->workspace->workspaceId === $wid, 'Recurring execution reuses same workspace');
$transport->enqueue('GET', $wp, 200, array_replace($wi, ['expires_at'=>gmdate(DATE_ATOM,time()+20)]));
$transport->enqueue('PATCH', $wp, 200, $wi, [], ['If-Match'=>'"workspace-revision"'], null, ['ttl_seconds'=>86400]);
check($conversations->bindScheduledWorkspace($jobRequest)->workspace->workspaceId === $wid, 'Active scheduled workspace renews its original provider lifetime');
$auth->decision = AuthorizationDecision::deny();
denied(fn() => $conversations->bindScheduledWorkspace($jobRequest), 'denied');
$auth->decision = AuthorizationDecision::allow();
check(count($state->listKeys('missionbay.workspace.')) === 1, 'Only job allocation remains; released conversations and locks removed');

$store->set('connection','sandbox-connection',array_replace($connection,['enabled'=>false]));
denied(fn()=>$files->callTool('workspace_list',['path'=>''],$ctx),'disabled');
check($transport->queue === [], 'Missing expected HTTP call');
echo "Workspace provider smoke PASS\n";

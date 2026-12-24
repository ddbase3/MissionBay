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


namespace Base3\MissionBay\Test\Mcp;

use Base3\MissionBay\Mcp\Mcp;
use Base3\MissionBay\Mcp\McpProfileAuthorizer;
use Base3\MissionBay\Mcp\McpJsonRpcHandler;
use Base3\MissionBay\Mcp\McpToolDefinitionMapper;
use Base3\MissionBay\Mcp\McpToolPresetMaterializer;
use Base3\MissionBay\Mcp\McpToolProfileRepository;
use Base3\MissionBay\Mcp\McpToolResultMapper;
use Base3\MissionBay\Test\Display\Fixture\ConnectionConfigTestClassMap;

/**
 * Exercises real MCP discovery, contract validation and the shared interpreter.
 */
final class McpCodeModeScenario {

	private int $checks = 0;

	public static function run(): int {
		$scenario = new self();
		$scenario->exercise();
		return $scenario->checks;
	}

	private function exercise(): void {
		$tool = new ClientAuthorizedToolTestDouble();
		$logger = new McpContentNullLogger();
		$profile = ['id' => 'profile-1', 'type' => 'mcp', 'enabled' => true, 'tools' => ['test-tool'], 'token' => 'test-only-token'];
		$settings = new ClientAuthorizedSettingsStore(['tool-profile' => ['profile-1' => $profile]]);
		$presets = new ClientAuthorizedPresetMaterializer($tool);
		$this->verifyEndpoint($settings, $presets, $logger, $profile);
		$handler = new McpJsonRpcHandler(new McpToolProfileRepository($settings), new McpToolPresetMaterializer($presets, $logger), new McpToolDefinitionMapper(), new McpToolResultMapper(), new ConnectionConfigTestClassMap([]), $logger);
		$public = $this->rpc($handler, 'tools/list')['tools'];
		$this->check(array_column($public, 'name') === ['missionbay_search_tools', 'missionbay_execute'], 'Only two public tools expected.');
		$this->check($presets->materializations === 0, 'Public listing must not materialize profile tools.');
		$this->check($public[1]['annotations']['readOnlyHint'] === false && $public[1]['_meta']['missionbay/approvalReusable'] === false, 'Unsafe generic approval metadata.');
		$wire = json_encode($public, JSON_THROW_ON_ERROR);
		$first = $this->search($handler, ['detail' => 'full']);
		$this->check(isset($first['programming']), 'Missing programming guide for tools-only clients.');
		$found = array_column($first['tools'], null, 'name');
		$read = $found['list_plugins'];
		$write = $found['set_plugin_state'];
		$this->check($read['programCallable'] === true && $write['programCallable'] === false, 'Program eligibility does not distinguish reads and writes.');
		$this->check(isset($read['inputSchema'], $read['outputSchema'], $read['fingerprint']), 'Full discovery lacks contracts.');
		$page = $this->search($handler, ['limit' => 1]);
		$this->check(count($page['tools']) === 1 && $page['nextOffset'] === 1 && !isset($page['tools'][0]['inputSchema']), 'Summary pagination failed.');
		$this->check(count($this->search($handler, ['limit' => 1, 'offset' => 1])['tools']) === 1, 'Second page missing.');
		$this->check($this->search($handler, ['names' => ['unlisted']])['tools'] === [], 'Unknown function leaked.');
		$this->check(in_array('list_plugins', array_column($this->search($handler, ['query' => 'list plugins'])['tools'], 'name'), true), 'Shared keyword ranker failed.');
		$this->error($handler, 'list_plugins', []);
		$this->error($handler, 'missionbay_search_tools', ['query' => 'x', 'names' => ['list_plugins']]);
		$this->error($handler, 'missionbay_execute', ['tool' => 'list_plugins', 'arguments' => []]);
		$this->error($handler, 'missionbay_execute', ['tool' => 'set_plugin_state', 'arguments' => ['plugin' => 'one'], 'fingerprint' => $write['fingerprint']]);
		$this->check($tool->getCallCount() === 0, 'Invalid call had effects.');
		$mutation = $this->execute($handler, ['tool' => 'set_plugin_state', 'arguments' => ['plugin' => 'one', 'state' => 'inactive'], 'fingerprint' => $write['fingerprint']]);
		$this->check($mutation['result']['ok'] && $tool->getCallCount() === 1 && $tool->getConfirmationRequestCount() === 0, 'Existing client-authorized mutation semantics changed.');
		$program = ['program' => 'let r = tools.list_plugins({}); return r.output.plugins.length;', 'fingerprints' => ['list_plugins' => $read['fingerprint']]];
		$result = $this->execute($handler, $program);
		$this->check($result['result'] === 2 && $result['execution']['successful'] === 1, 'Read program did not execute via shared VM.');
		$loop = $this->execute($handler, ['program' => 'let n = 0; for (let i = 0; i < 3; i++) { let r = tools.list_plugins({}); n += r.output.plugins.length; } return n;', 'fingerprints' => $program['fingerprints']]);
		$this->check($loop['result'] === 6 && $loop['execution']['calls'] === 3, 'Dependent program calls failed.');
		$count = $tool->getCallCount();
		$this->error($handler, 'missionbay_execute', ['program' => 'let r = tools.list_plugins({}); if (false) { let w = tools.set_plugin_state({plugin: "one", state: "active"}); } return r;', 'fingerprints' => ['list_plugins' => $read['fingerprint'], 'set_plugin_state' => $write['fingerprint']]]);
		$this->error($handler, 'missionbay_execute', ['program' => $program['program'], 'fingerprints' => []]);
		$this->error($handler, 'missionbay_execute', ['program' => 'let r = catalog.search({query: "test"}); return r;', 'fingerprints' => []]);
		$this->error($handler, 'missionbay_execute', ['program' => 'return eval("1");', 'fingerprints' => []]);
		$this->error($handler, 'missionbay_execute', ['program' => 'while (true) { let n = 1; } return 0;', 'fingerprints' => []]);
		$this->check($tool->getCallCount() === $count, 'Rejected program executed a concrete action.');
		$this->check($this->execute($handler, ['program' => 'return 42;', 'fingerprints' => []])['result'] === 42, 'Pure program failed.');
		$tool->invalidRead = true;
		$bad = $this->execute($handler, ['program' => 'let r = tools.list_plugins({}); return r.status;', 'fingerprints' => $program['fingerprints']]);
		$this->check($bad['result'] !== 'success' && $bad['execution']['failed'] === 1, 'Output schema violation was not reported.');
		$tool->invalidRead = false;
		$other = ['id' => 'profile-other', 'type' => 'mcp', 'enabled' => true, 'tools' => ['extra-tool']];
		$settings->set('tool-profile', 'profile-other', $other);
		$otherSearch = $handler->handle(['id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'missionbay_search_tools', 'arguments' => ['detail' => 'full']]], 'profile-other');
		$this->check(array_column($otherSearch['result']['structuredContent']['tools'], 'name') === ['remote_tool'], 'Discovery crossed the profile boundary.');
		$count = $tool->getCallCount();
		$crossProfile = $handler->handle(['id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'missionbay_execute', 'arguments' => ['tool' => 'list_plugins', 'arguments' => [], 'fingerprint' => $read['fingerprint']]]], 'profile-other');
		$this->check(($crossProfile['result']['isError'] ?? false) === true && $tool->getCallCount() === $count, 'A fingerprint authorized a function in a different profile.');
		$profile['tools'][] = 'extra-tool';
		$settings->set('tool-profile', 'profile-1', $profile);
		$this->check(json_encode($this->rpc($handler, 'tools/list')['tools'], JSON_THROW_ON_ERROR) === $wire, 'Adding a tool changed public specs.');
		$extra = $this->search($handler, ['names' => ['remote_tool'], 'detail' => 'full'])['tools'][0];
		$this->check(!isset($extra['outputSchema']) && $extra['programCallable'] === false, 'Missing output contract was invented.');
		$extraCall = ['tool' => 'remote_tool', 'arguments' => [], 'fingerprint' => $extra['fingerprint']];
		$this->check($this->execute($handler, $extraCall)['result']['name'] === 'remote_tool', 'New untyped function not available.');
		$this->error($handler, 'missionbay_execute', ['program' => 'return tools.remote_tool({});', 'fingerprints' => ['remote_tool' => $extra['fingerprint']]]);
		$profile['tools'] = ['test-tool'];
		$settings->set('tool-profile', 'profile-1', $profile);
		$this->check($this->search($handler, ['names' => ['remote_tool']])['tools'] === [], 'Withdrawn function still discoverable.');
		$this->error($handler, 'missionbay_execute', $extraCall);
		$this->check(json_encode($this->rpc($handler, 'tools/list')['tools'], JSON_THROW_ON_ERROR) === $wire, 'Withdrawing a tool changed public specs.');
		$tool->readDescription = 'Lists currently installed plugins.';
		$this->error($handler, 'missionbay_execute', $program);
		$new = $this->search($handler, ['names' => ['list_plugins'], 'detail' => 'full'])['tools'][0];
		$this->check($new['fingerprint'] !== $read['fingerprint'], 'Contract change not detected.');
		$this->check($this->execute($handler, ['tool' => 'list_plugins', 'arguments' => [], 'fingerprint' => $new['fingerprint']])['result']['plugins'] === ['one', 'two'], 'Updated contract cannot execute.');
		$uris = array_column($this->rpc($handler, 'resources/list')['resources'], 'uri');
		$this->check(in_array('missionbay://docs/programming', $uris, true), 'Programming resource missing.');
		$this->check(str_contains($this->rpc($handler, 'resources/read', ['uri' => 'missionbay://docs/programming'])['contents'][0]['text'], 'Restricted JavaScript'), 'Resource does not describe the shared VM.');
		$profile['tools'][] = 'duplicate-tool';
		$settings->set('tool-profile', 'profile-1', $profile);
		$this->error($handler, 'missionbay_search_tools', []);
		$this->error($handler, 'missionbay_execute', ['tool' => 'list_plugins', 'arguments' => [], 'fingerprint' => $new['fingerprint']]);
		$profile['enabled'] = false;
		$settings->set('tool-profile', 'profile-1', $profile);
		$this->error($handler, 'missionbay_search_tools', []);
		$this->check(isset($handler->handle(['id' => 1, 'method' => 'tools/list'], 'profile-1')['error']), 'Disabled profile still lists tools.');
	}

	private function verifyEndpoint(ClientAuthorizedSettingsStore $settings, ClientAuthorizedPresetMaterializer $presets, McpContentNullLogger $logger, array $profile): void {
		$payload = ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/list'];
		$repository = new McpToolProfileRepository($settings);
		$invoke = static function(string $token, array $headers = [], ?array $body = null) use ($payload, $repository, $logger, $presets): array {
			$request = new McpCodeModeRequest($body ?? $payload, $token, $headers);
			$endpoint = new Mcp($request, new ConnectionConfigTestClassMap([]), $repository, new McpProfileAuthorizer($request, $repository, $logger), $presets, $logger);
			return json_decode($endpoint->getOutput(), true, 512, JSON_THROW_ON_ERROR);
		};
		$this->check(($invoke('wrong')['error']['code'] ?? null) === -32001, 'Invalid bearer reached public discovery.');
		$this->check(count($invoke('test-only-token')['result']['tools'] ?? []) === 2, 'Authorized endpoint did not list the stable tools.');
		$this->check(isset($invoke('test-only-token', ['HTTP_X_BASE3_NONCE' => 'invalid'])['error']), 'HMAC header fell back to the fixed bearer.');
		$profile['token'] = 'rotated-test-token';
		$settings->set('tool-profile', 'profile-1', $profile);
		$call = ['jsonrpc' => '2.0', 'id' => 8, 'method' => 'tools/call', 'params' => ['name' => 'missionbay_search_tools', 'arguments' => ['detail' => 'full']]];
		$this->check(($invoke('test-only-token', [], $call)['error']['code'] ?? null) === -32001, 'Revoked token still authorizes search.');
		$this->check(isset($invoke('rotated-test-token', [], $call)['result']['structuredContent']['tools']), 'Rotated bearer could not search.');
		$profile['enabled'] = false;
		$settings->set('tool-profile', 'profile-1', $profile);
		$this->check(($invoke('rotated-test-token')['error']['code'] ?? null) === -32004, 'Disabled profile still authorized.');
		$profile['enabled'] = true;
		$profile['token'] = 'test-only-token';
		$settings->set('tool-profile', 'profile-1', $profile);
		$presets->materializations = 0;
	}

	private function rpc(McpJsonRpcHandler $handler, string $method, array $params = []): array {
		$response = $handler->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params], 'profile-1');
		$this->check(isset($response['result']) && !isset($response['error']), 'Unexpected RPC failure: ' . json_encode($response));
		return $response['result'];
	}

	private function search(McpJsonRpcHandler $handler, array $arguments): array {
		return $this->execute($handler, $arguments, 'missionbay_search_tools');
	}

	private function execute(McpJsonRpcHandler $handler, array $arguments, string $name = 'missionbay_execute'): array {
		$result = $this->rpc($handler, 'tools/call', ['name' => $name, 'arguments' => $arguments]);
		$this->check(!isset($result['isError']) && isset($result['structuredContent']), 'Unexpected tool failure: ' . json_encode($result));
		return $result['structuredContent'];
	}

	private function error(McpJsonRpcHandler $handler, string $name, array $arguments): void {
		$result = $this->rpc($handler, 'tools/call', ['name' => $name, 'arguments' => $arguments]);
		$this->check(($result['isError'] ?? false) === true, 'Expected tool rejection: ' . json_encode($result));
	}

	private function check(bool $valid, string $message): void {
		if (!$valid) { throw new \RuntimeException($message); }
		$this->checks++;
	}
}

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
use Base3\MissionBay\Api\IWorkspaceService;
use Base3\MissionBay\Dto\SandboxReference;
use Base3\MissionBay\Dto\WorkspaceReference;
use Base3\MissionBay\Exception\WorkspaceApiException;
use Base3\MissionBay\Service\ConfiguredServiceRuntimeResolver;
use Base3\MissionBay\Workspace\WorkspaceProtocol;

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit(1);
}
if ($argc !== 2 || !preg_match('/^[a-z0-9._-]+$/D', $argv[1])) {
	fwrite(STDERR, "Usage: php plugin/MissionBay/test/Workspace/WorkspaceProviderLive.php SERVICE_ID\n");
	exit(1);
}
$serviceId = $argv[1];
$root = dirname(__DIR__, 4);
chdir($root);
// Use a real, read-only Core output to complete the installed bootstrap.
$completed = false;
register_shutdown_function(static function() use (&$completed): void {
	if (!$completed) {
		fwrite(STDERR, "MissionBay live acceptance did not complete.\n");
		exit(1);
	}
});
$_SERVER['argv'] = $argv = [$root . '/index.php', '--name=check', '--out=help'];
$_SERVER['argc'] = $argc = count($argv);
ob_start();
try {
	require $root . '/index.php';
	$bootstrapOutput = ob_get_contents();
} finally {
	ob_end_clean();
}
if (trim($bootstrapOutput) !== 'Help of Check') {
	throw new RuntimeException('Unexpected BASE3 bootstrap output; expected Help of Check.');
}

function check(bool $condition, string $message): void {
	if (!$condition) throw new RuntimeException($message);
}

function waitFor(callable $read, callable $done): array {
	$deadline = microtime(true) + 60;
	do {
		$result = $read();
		if ($done($result)) return $result;
		usleep(200000);
	} while (microtime(true) < $deadline);
	throw new RuntimeException('Polling deadline exceeded.');
}

$service = ServiceLocator::getInstance()->get(ConfiguredServiceRuntimeResolver::class)
	->resolve('service-workspace', $serviceId, 'workspace', 'workspace_service', IWorkspaceService::class);
check($service instanceof IWorkspaceService, 'Invalid workspace service.');
$info = $service->getInfo();
$instance = $info['provider_instance_id'];
$owner = 'missionbay-operator-acceptance-' . hash('sha256', $root . ':' . $serviceId);
$personal = $service->createSandbox($instance, $owner, WorkspaceProtocol::uuid());
$sandbox = new SandboxReference($serviceId, $instance, $personal['id']);
$workspace = null;
$executionId = null;
try {
	$created = $service->createWorkspace($sandbox, ['label' => 'MissionBay live acceptance', 'ttl_seconds' => 3600], WorkspaceProtocol::uuid());
	$workspace = new WorkspaceReference($sandbox, $created['id']);
	echo 'PASS: configured provider and workspace creation' . PHP_EOL;
	$storage = $service->openStorage($workspace);
	$bytes = "MissionBay\0\xff\n";
	$source = fopen('php://temp', 'w+b');
	try {
		fwrite($source, $bytes);
		rewind($source);
		$storage->writeFromStream('input/probe.bin', $source, strlen($bytes));
	} finally {
		fclose($source);
	}
	check($storage->read('input/probe.bin') === $bytes, 'Binary upload/read mismatch.');
	echo 'PASS: binary upload and read' . PHP_EOL;
	$execution = $service->startExecution($workspace, [
		'command' => ['python3', '-c', "from pathlib import Path; Path('/workspace/output/result.bin').write_bytes(Path('/workspace/input/probe.bin').read_bytes()); print('MISSIONBAY_OK')"],
		'catalog_release' => $personal['catalog_release'],
		'timeout_seconds' => 30
	], WorkspaceProtocol::uuid());
	$executionId = $execution['execution_id'];
	$result = waitFor(fn() => $service->getExecution($workspace, $executionId), fn(array $r) => $r['output_complete'] === true);
	check($result['status'] === 'completed' && $result['exit_code'] === 0, 'Execution failed: ' . $result['status']);
	$executionId = null;
	echo 'PASS: Python execution' . PHP_EOL;
	$file = $storage->stat('output/result.bin');
	check($file !== null, 'Output file missing.');
	$artifact = $service->publishArtifact($workspace, ['path' => 'output/result.bin', 'expected_etag' => $file['etag']], WorkspaceProtocol::uuid());
	$target = fopen('php://temp', 'w+b');
	try {
		$service->downloadArtifact($workspace, $artifact['id'], $target);
		rewind($target);
		check(stream_get_contents($target) === $bytes, 'Artifact bytes mismatch.');
	} finally {
		fclose($target);
	}
	echo 'PASS: immutable artifact download' . PHP_EOL;
	$uploaded = $storage->stat('input/probe.bin');
	check($uploaded !== null && $uploaded['type'] === 'file', 'Uploaded file missing.');
	try {
		$storage->deleteWithRevision('input/probe.bin', '"' . WorkspaceProtocol::uuid() . '"');
		throw new RuntimeException('Unexpected stale revision deletion.');
	} catch (WorkspaceApiException $error) {
		check($error->status === 412, 'Expected stale revision rejection.');
	}
	check($storage->read('input/probe.bin') === $bytes, 'Failed deletion changed uploaded bytes.');
	$storage->deleteWithRevision('input/probe.bin', $uploaded['etag']);
	check($storage->stat('input/probe.bin') === null, 'Deleted input still exists.');
	check($storage->read('output/result.bin') === $bytes, 'Input deletion changed output bytes.');
	check(
		$service->getArtifact($workspace, $artifact['id'])['id'] === $artifact['id'],
		'Input deletion changed artifact.'
	);
	echo 'PASS: revision-bound input deletion' . PHP_EOL;
} finally {
	if ($workspace !== null) {
		if ($executionId !== null) {
			$state = $service->getExecution($workspace, $executionId);
			if (!$state['output_complete']) {
				$service->cancelExecution($workspace, $executionId);
				waitFor(fn() => $service->getExecution($workspace, $executionId), fn(array $r) => $r['output_complete'] === true);
			}
		}
		$operation = $service->deleteWorkspace($workspace);
		$cleanup = waitFor(fn() => $service->getOperation($sandbox, $operation['id']), fn(array $r) => in_array($r['status'], ['completed', 'failed'], true));
		check($cleanup['status'] === 'completed', 'Workspace cleanup failed.');
		echo 'PASS: workspace cleanup' . PHP_EOL;
	}
}
$completed = true;
echo 'MISSIONBAY LIVE ACCEPTANCE PASSED' . PHP_EOL;

# Browser regression with the actual PHP template and ClientStack modules.
# Endpoint simulated; SpeechConfigSmoke.php covers the real backend and both existing service testers.
# Run: python test/Display/SpeechConfigGridTest.py (PHP, Playwright, Chromium required).
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
import json
import base64
import os
import re
import shutil
import subprocess

root = Path(__file__).resolve().parents[2]
assets = Path(os.environ.get('CLIENTSTACK_ASSETS', root.parent / 'ClientStack/assets')).resolve()
chromium = os.environ.get('CHROMIUM', shutil.which('chromium') or 'chromium')
# Embed the supplied ClientStack modules in the test document without external navigation.
module_urls = {}
for component in ['modulargrid', 'modulardialog', 'modulardropdown', 'modularselect']:
	for module in (assets / component).rglob('*.js'):
		name = '@local/' + str(module.relative_to(assets))
		def resolve(match):
			return match[1] + match[2] + '@local/' + str((module.parent / match[3]).resolve().relative_to(assets)) + match[2]
		source = re.sub(r"(\bfrom\s*|\bimport\s*|\bimport\(\s*)(['\"])(\.{1,2}/[^'\"]+)\2", resolve, module.read_text())
		module_urls[name] = 'data:text/javascript;base64,' + base64.b64encode(source.encode()).decode()
# Read the actual provider definitions so a changed driver default is not hidden by the UI fixture.
all_drivers = json.loads(subprocess.check_output(['php', '-r', r'''
define('DIR_PLUGIN', dirname($argv[1]) . '/');
require dirname(DIR_PLUGIN) . '/bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();
$result = [];
foreach (['OpenAiSpeechToTextDriverDefinition', 'MistralSpeechToTextDriverDefinition', 'OpenAiTextToSpeechDriverDefinition', 'MistralTextToSpeechDriverDefinition'] as $name) {
	$class = 'Base3\\MissionBay\\ServiceDriver\\' . $name;
	$driver = new $class();
	$result[] = ['driver' => $driver->getDriver(), 'label' => $driver->getLabel(), 'defaultConfig' => $driver->getDefaultConfig()];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
''', str(root)], text=True))
connections = [{'id': 'provider', 'name': 'Provider', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://provider.invalid', 'enabled': True}, {'id': 'off', 'name': 'Offline', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://off.invalid', 'enabled': False}]


def run(browser, kind):
	stt = kind == 'stt'
	list_key = 'speechToTextServices' if stt else 'textToSpeechServices'
	single_key = 'speechToTextService' if stt else 'textToSpeechService'
	template = 'SpeechToTextConfigDisplay.php' if stt else 'TextToSpeechConfigDisplay.php'
	drivers = [driver for driver in all_drivers if driver['driver'].endswith('-' + kind)]
	defaults = {driver['driver']: driver['defaultConfig'] for driver in drivers}
	labels = {driver['driver']: driver['label'] for driver in drivers}
	openai = 'openai-' + kind
	mistral = 'mistral-' + kind
	html = subprocess.check_output(['php', '-r', r"""class Fixture { public array $_; public function loadBricks($name) {} public function run($template,$lang,$drivers,$connections) {$this->_=['bricks'=>parse_ini_file($lang,true,INI_SCANNER_RAW),'instanceId'=>'speech-grid-test','endpoint'=>'https://test.invalid/endpoint?action=list','exportEndpoint'=>'https://test.invalid/export','exportFilename'=>'fixture','exportOptions'=>['exporters'=>[],'fields'=>[],'defaultFields'=>[]],'drivers'=>json_decode($drivers,true),'connections'=>json_decode($connections,true),'resolve'=>fn($src)=>'/assets/'.substr($src,strlen('plugin/ClientStack/assets/'))];require $template;}} (new Fixture())->run($argv[1],$argv[2],$argv[3],$argv[4]);""", str(root / 'tpl/Display' / template), str(root / 'lang/Administration/en.ini'), json.dumps(drivers), json.dumps(connections)], text=True)
	# Reproduce the embedded host's single-brace placeholder substitution.
	html = re.sub(r'(<script>)(.*?)(</script>)', lambda m: m[1] + re.sub(r'\{\s*[A-Za-z0-9_.-]+\s*\}', '', m[2]) + m[3], html, flags=re.S)
	html = re.sub(r'<link rel="stylesheet" href="/assets/([^"]+)">', lambda match: '<style>' + re.sub(r'@import[^;]+;', '', (assets / match[1]).read_text()) + '</style>', html)
	html = html.replace('/assets/modulargrid/index.js', module_urls['@local/modulargrid/index.js']).replace('/assets/modulardialog/index.js', module_urls['@local/modulardialog/index.js'])
	rows = []
	for i in range(75):
		driver = openai if i % 2 == 0 else mistral
		row = {'id': f'{kind}-{i:02}', 'name': f'{kind.upper()} {i:02}', 'connection': 'off' if i % 3 == 1 else 'provider', 'connectionName': 'Offline' if i % 3 == 1 else 'Provider', 'connectionType': 'http', 'connectionEnabled': i % 3 != 1, 'driver': driver, 'driverLabel': labels[driver], 'model': defaults[driver]['model'], 'enabled': i % 2 == 0}
		if stt:
			advanced = {'custom': {'flag': True}, 'requiredWords': 'Unrelated custom provider option'}
			row.update({'requiredWords': 'ILIAS\nBASE3', 'advancedOptions': advanced, 'options': dict(defaults[driver]['options'], **advanced)})
			for key, value in defaults[driver]['options'].items():
				if key not in ('keywords', 'vocabulary'):
					row[key] = '\n'.join(value) if isinstance(value, list) else str(value)
		else:
			row.update({'voice': 'alloy', 'responseFormat': 'wav', 'speed': '1.25', 'instructions': 'Speak clearly', 'options': {'voice': 'alloy', 'responseFormat': 'wav', 'speed': 1.25, 'instructions': 'Speak clearly', 'custom': {'flag': True}}})
		rows.append(row)
	requests = []
	flags = {'reject': False, 'deny': False, 'testFailure': False}
	errors = []

	def row_status(row):
		return 'disabled' if not row['enabled'] else ('enabled' if row['connectionEnabled'] else 'connection_off')

	def mock_request(source, payload, headers):
		requests.append(payload)
		assert headers.get('X-Requested-With') == 'XMLHttpRequest'
		if flags['deny']:
			return [403, {}]
		if payload['action'] == 'list':
			filtered = [row for row in rows if (not payload.get('filters[status]') or row_status(row) == payload['filters[status]']) and (not payload.get('filters[driver]') or row['driver'] == payload['filters[driver]']) and (not payload.get('filters[connection]') or row['connection'] == payload['filters[connection]']) and payload.get('search', '').lower() in row['name'].lower()]
			key = payload.get('sort') or 'name'
			filtered.sort(key=lambda row: str(row.get(key, '')), reverse=payload.get('direction') == 'desc')
			size = int(payload['pageSize'])
			start = (int(payload['page']) - 1) * size
			data = {'group': 'service-' + kind, 'connectionGroup': 'connection', 'drivers': drivers, 'connections': connections, list_key: filtered[start:start + size], 'total': len(filtered)}
		elif flags['reject']:
			return [200, {'status': 'error', 'message': 'Rejected'}]
		elif payload['action'] == 'test':
			details = {'driver': payload['driver'], 'connectionId': payload['connection'], 'model': payload['model'], 'durationMs': 12}
			if not flags['testFailure']:
				details.update({'realtimeModel': 'resolved-stt-model', 'sampleRate': 24000, 'transport': 'webrtc', 'preview': 'Realtime session created; client token was received and is not displayed.'} if stt else {'mimeType': 'audio/mpeg', 'audioBytes': 500, 'preview': '500 audio bytes returned.'})
			data = {'test': {'ok': not flags['testFailure'], 'message': 'Provider rejected test' if flags['testFailure'] else 'Service test succeeded.', 'details': details}}
		elif payload['action'] == 'remove':
			rows[:] = [row for row in rows if row['id'] != payload['id']]
			data = {'id': payload['id']}
		elif payload['action'] == 'save':
			row = dict(payload)
			row.pop('action')
			row['enabled'] = payload['enabled'] == '1'
			row['connectionEnabled'] = payload['connection'] == 'provider'
			row['connectionName'] = 'Provider' if row['connectionEnabled'] else 'Offline'
			row['connectionType'] = 'http'
			row['driverLabel'] = labels[row['driver']]
			row['options'] = json.loads(row['options'])
			if stt:
				row['advancedOptions'] = row['options']
			rows[:] = [existing for existing in rows if existing['id'] != row['id']] + [row]
			data = {single_key: row}
		else:
			raise AssertionError(payload)
		return [200, {'status': 'ok', 'timestamp': '2026-12-09T00:00:00Z', 'data': data}]

	page = browser.new_page(viewport={'width': 1440, 'height': 1000})
	page.on('pageerror', lambda error: errors.append(str(error)))
	page.expose_binding('mockSpeechRequest', mock_request)
	page.set_content('<!doctype html><meta charset="utf-8"><base href="https://test.invalid/"><script type="importmap">' + json.dumps({'imports': module_urls}) + '</script><style>' + (assets / 'modulardropdown/styles/modulardropdown.css').read_text() + '</style><script>window.fetch = async (url, options) => { const params = options.method === "GET" ? new URL(url).searchParams : new URLSearchParams(options.body); const result = await window.mockSpeechRequest(Object.fromEntries(params), options.headers); return new Response(JSON.stringify(result[1]), {status:result[0]}); };</script>' + html)
	try:
		triggers = page.locator('tbody .mg-row-actions-trigger')
		expect(triggers).to_have_count(50, timeout=10000)
		assert page.locator('.mg-admin-table-view').count() == 1
		assert page.locator('.mg-table-scroll').bounding_box()['height'] == 540
		add = page.get_by_role('button', name='New service', exact=True)
		expect(add).to_be_enabled()
		assert add.evaluate('(e) => getComputedStyle(e).backgroundColor') == 'rgb(47, 93, 145)'
		pills = page.locator('tbody tr').first.locator('.mg-cell-pills > .mg-pill')
		assert pills.count() >= 5
		assert any(('Required words: ILIAS, BASE3' if stt else 'Voice: alloy') in text for text in pills.all_text_contents())
		for pill in pills.all():
			assert pill.evaluate('e => Math.abs(e.getBoundingClientRect().width - (e.firstElementChild.getBoundingClientRect().width + parseFloat(getComputedStyle(e).paddingLeft) + parseFloat(getComputedStyle(e).paddingRight))) < 2'), 'Pill wider than content'
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = e.scrollHeight; }')
		expect(triggers).to_have_count(75)
		assert any(request.get('page') == '2' for request in requests)
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = 0; }')
		def row_action(label):
			triggers.first.click()
			page.locator('.mg-row-action-button:visible').filter(has_text=label).click()
		def last(action):
			return [request for request in requests if request['action'] == action][-1]
		triggers.first.click()
		assert page.locator('.mg-row-action-button:visible').all_text_contents() == ['Edit', 'Test service', 'Delete service']
		triggers.first.click()
		row_action('Test service')
		form = page.locator('.' + kind + '-config-form')
		field = lambda name: form.locator(f'[name="{name}"]')
		expect(form).to_be_visible()
		expect(field('id')).not_to_be_editable()
		expect(form.locator('[data-test-preview]')).to_contain_text('Realtime session created' if stt else '500 audio bytes returned.')
		if stt:
			expect(form.locator('[data-test-meta]')).to_contain_text('resolved-stt-model')
			expect(field('requiredWords')).to_have_value('ILIAS\nBASE3')
			expect(field('languages')).to_be_visible()
			expect(field('fastStreamingDelayMs')).to_be_hidden()
			assert last('test')['requiredWords'] == 'ILIAS\nBASE3' and last('test')['finalizationTimeoutMs'] == str(defaults[openai]['options']['finalizationTimeoutMs'])
			assert 'fastStreamingDelayMs' not in last('test')
			assert json.loads(last('test')['options']) == {'custom': {'flag': True}, 'requiredWords': 'Unrelated custom provider option'}
			field('requiredWords').fill('New word\nBASE3')
			field('finalizationTimeoutMs').fill('12345')
		else:
			expect(field('voice')).to_have_value('alloy')
			expect(field('responseFormat')).to_have_value('wav')
			expect(field('speed')).to_have_value('1.25')
			expect(field('instructions')).to_have_value('Speak clearly')
			assert json.loads(last('test')['options']) == {'custom': {'flag': True}}
			field('voice').fill('draft-voice')
			field('responseFormat').select_option('opus')
			field('speed').fill('0.75')
			field('instructions').fill('Updated instructions')
		field('model').fill('unsaved-model')
		expect(form.locator('[data-test-result]')).to_be_hidden()
		flags['testFailure'] = True
		page.locator('[data-md-button=test]').click()
		expect(form.locator('[data-test-preview]')).to_contain_text('Provider rejected test')
		expect(field('model')).to_have_value('unsaved-model')
		assert last('test')['model'] == 'unsaved-model'
		assert not any(request['action'] == 'save' for request in requests)
		if stt:
			assert last('test')['requiredWords'] == 'New word\r\nBASE3' or last('test')['requiredWords'] == 'New word\nBASE3'
			assert last('test')['finalizationTimeoutMs'] == '12345'
		else:
			assert last('test')['voice'] == 'draft-voice' and last('test')['responseFormat'] == 'opus' and last('test')['speed'] == '0.75' and last('test')['instructions'] == 'Updated instructions'
		flags['testFailure'] = False
		flags['reject'] = True
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Rejected', exact=True)).to_be_visible()
		expect(field('model')).to_have_value('unsaved-model')
		flags['reject'] = False
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert last('save')['model'] == 'unsaved-model'
		add.click()
		expect(form).to_be_visible()
		field('id').fill('new-' + kind)
		field('name').fill('A new speech service')
		field('connection').select_option('provider')
		field('driver').select_option(openai)
		expect(field('model')).to_have_value(defaults[openai]['model'])
		if stt:
			expect(field('requiredWords')).to_have_value('\n'.join(defaults[openai]['options']['keywords']))
			expect(field('languages')).to_have_value('\n'.join(defaults[openai]['options']['languages']))
			expect(field('prompt')).to_have_value(defaults[openai]['options']['prompt'])
			expect(field('delay')).to_have_value(defaults[openai]['options']['delay'])
			expect(field('noiseReduction')).to_have_value(defaults[openai]['options']['noiseReduction'])
			expect(field('clientSecretTtlSeconds')).to_have_value(str(defaults[openai]['options']['clientSecretTtlSeconds']))
		else:
			expect(field('voice')).to_have_value(defaults[openai]['options']['voice'])
			expect(field('speed')).to_have_value(str(defaults[openai]['options']['speed']))
		field('driver').select_option(mistral)
		expect(field('model')).to_have_value(defaults[mistral]['model'])
		if stt:
			expect(field('languages')).to_be_hidden()
			expect(field('languages')).to_be_disabled()
			expect(field('requiredWords')).to_have_value('\n'.join(defaults[mistral]['options']['vocabulary']))
			for key in ('fastStreamingDelayMs', 'slowStreamingDelayMs', 'chunkDurationMs', 'sessionTimeoutMs', 'finalizationTimeoutMs'):
				expect(field(key)).to_be_visible()
				expect(field(key)).to_have_value(str(defaults[mistral]['options'][key]))
			field('requiredWords').fill('Mistral word')
		else:
			expect(field('voice')).to_have_value(defaults[mistral]['options']['voice'])
			expect(field('voice')).to_have_attribute('required', '')
			field('voice').fill('mistral-voice')
			expect(field('responseFormat')).to_have_value(defaults[mistral]['options']['responseFormat'])
			expect(field('speed')).to_have_value('1')
		field('options').fill('not JSON')
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Advanced options must be valid JSON.', exact=True)).to_be_visible()
		field('options').fill('{"custom":{"value":true}}')
		page.locator('[data-md-button=test]').click()
		expect(form.locator('[data-test-preview]')).to_contain_text('Realtime session created' if stt else '500 audio bytes returned.')
		assert last('test')['driver'] == mistral
		if stt:
			assert all(key not in last('test') for key in ('languages', 'noiseReduction', 'delay', 'prompt', 'clientSecretTtlSeconds'))
			assert last('test')['requiredWords'] == 'Mistral word' and last('test')['finalizationTimeoutMs'] == str(defaults[mistral]['options']['finalizationTimeoutMs'])
		else:
			assert last('test')['voice'] == 'mistral-voice' and last('test')['speed'] == '1'
		field('enabled').uncheck()
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert last('save')['id'] == 'new-' + kind and last('save')['enabled'] == '0' and last('save')['driver'] == mistral
		row_action('Delete service')
		expect(page.get_by_text('Delete service new-' + kind + '?', exact=True)).to_be_visible()
		page.locator('[data-md-button=cancel]').click()
		assert not any(request['action'] == 'remove' for request in requests)
		row_action('Delete service')
		page.locator('[data-md-button=delete]').click()
		expect(page.get_by_text('Service deleted.', exact=False)).to_be_visible()
		assert last('remove')['id'] == 'new-' + kind
		page.locator('[data-filter-key=status] select').select_option('connection_off')
		expect(triggers).to_have_count(12)
		assert requests[-1]['filters[status]'] == 'connection_off'
		page.locator('[data-filter-key=connection] select').select_option('provider')
		expect(triggers).to_have_count(0)
		page.get_by_role('button', name='Reset', exact=True).click()
		expect(triggers).to_have_count(50)
		page.get_by_placeholder('Search all columns').fill(kind.upper() + ' 07')
		expect(triggers).to_have_count(1)
		page.get_by_role('button', name='Reset', exact=True).click()
		expect(triggers).to_have_count(50)
		page.set_viewport_size({'width': 550, 'height': 800})
		assert page.locator('.mg-table-scroll').bounding_box()['height'] == 420
		add.click()
		expect(form).to_be_visible()
		field('driver').select_option(openai)
		assert form.evaluate('e => e.scrollWidth <= e.clientWidth + 2'), 'Narrow editor overflows'
		page.locator('[data-md-button=cancel]').click()
		flags['deny'] = True
		page.get_by_role('button', name='Reload', exact=True).click()
		expect(triggers).to_have_count(0)
		expect(add).to_be_disabled()
		assert not errors, errors
		print('PASS: ' + kind.upper() + ' shared grid, pills, infinite scroll, provider defaults, conditional fields, tests, CRUD, filtering, narrow dialog and authorization withdrawal.', flush=True)
	except Exception:
		print('Page errors:', errors, flush=True)
		print(page.locator('body').inner_text()[:2500], flush=True)
		raise
	finally:
		page.close()

with sync_playwright() as pw:
	browser = pw.chromium.launch(executable_path=chromium, headless=True, args=['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu'])
	try:
		for kind in ('stt', 'tts'):
			run(browser, kind)
	finally:
		browser.close()

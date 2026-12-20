# Browser regression with the actual PHP template and ClientStack modules.
# Endpoint simulated; LlmConfigSmoke.php covers the real backend and model tester.
# Run: python test/Display/LlmConfigGridTest.py (PHP, Playwright, Chromium required).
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
driver = {'driver': 'openai-chat', 'label': 'OpenAI Chat', 'defaultConfig': {'model': 'gpt-default', 'options': {'temperature': 0.3, 'maxTokens': 4000, 'topP': 1}}}
drivers = [driver, {'driver': 'openai-responses', 'label': 'OpenAI Responses', 'defaultConfig': {'model': 'gpt-reasoning', 'options': {}}}]
connections = [{'id': 'provider', 'name': 'Provider', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://provider.invalid', 'enabled': True}, {'id': 'off', 'name': 'Offline', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://off.invalid', 'enabled': False}]
html = subprocess.check_output(['php', '-r', r"""class Fixture { public array $_; public function loadBricks($name) {} public function run($template,$lang,$drivers,$connections) {$this->_=['bricks'=>parse_ini_file($lang,true,INI_SCANNER_RAW),'instanceId'=>'llm-grid-test','endpoint'=>'https://test.invalid/endpoint?action=list','exportEndpoint'=>'https://test.invalid/export','exportFilename'=>'fixture','exportOptions'=>['exporters'=>[],'fields'=>[],'defaultFields'=>[]],'drivers'=>json_decode($drivers,true),'connections'=>json_decode($connections,true),'resolve'=>fn($src)=>'/assets/'.substr($src,strlen('plugin/ClientStack/assets/'))];require $template;}} (new Fixture())->run($argv[1],$argv[2],$argv[3],$argv[4]);""", str(root / 'tpl/Display/LlmConfigDisplay.php'), str(root / 'lang/Administration/en.ini'), json.dumps(drivers), json.dumps(connections)], text=True)
# Reproduce the embedded host's single-brace placeholder substitution.
html = re.sub(r'(<script>)(.*?)(</script>)', lambda m: m[1] + re.sub(r'\{\s*[A-Za-z0-9_.-]+\s*\}', '', m[2]) + m[3], html, flags=re.S)
rows = [{'id': f'llm-{i:02}', 'name': f'LLM {i:02}', 'connection': 'off' if i % 3 == 1 else 'provider', 'connectionName': 'Offline' if i % 3 == 1 else 'Provider', 'connectionType': 'http', 'connectionEnabled': i % 3 != 1, 'driver': 'openai-chat', 'driverLabel': 'OpenAI Chat', 'model': 'gpt-model', 'temperature': '0', 'maxTokens': str(i), 'topP': '0', 'timeoutSeconds': '60', 'connectTimeoutSeconds': '5', 'enabled': i % 2 == 0, 'options': {'temperature': 0, 'maxTokens': i, 'topP': 0, 'timeoutSeconds': 60, 'connectTimeoutSeconds': 5, 'reasoningEffort': 'medium', 'custom': {'flag': True}}} for i in range(75)]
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
		filtered.sort(key=lambda row: float(row[key] or -1) if key in ['temperature', 'maxTokens', 'topP', 'timeoutSeconds', 'connectTimeoutSeconds'] else row[key], reverse=payload.get('direction') == 'desc')
		size = int(payload['pageSize'])
		start = (int(payload['page']) - 1) * size
		data = {'group': 'service-llm', 'connectionGroup': 'connection', 'drivers': drivers, 'connections': connections, 'llms': filtered[start:start + size], 'total': len(filtered)}
	elif flags['reject']:
		return [200, {'status': 'error', 'message': 'Rejected'}]
	elif payload['action'] == 'test':
		data = {'test': {'ok': not flags['testFailure'], 'message': 'Provider rejected test' if flags['testFailure'] else 'Chat model responded to ping.', 'details': {'driver': payload['driver'], 'connectionId': payload['connection'], 'model': payload['model'], 'durationMs': 12, 'preview': '' if flags['testFailure'] else 'pong'}}}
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
		row['driverLabel'] = next(driver['label'] for driver in drivers if driver['driver'] == row['driver'])
		row['options'] = json.loads(row['options'])
		rows[:] = [existing for existing in rows if existing['id'] != row['id']] + [row]
		data = {'llm': row}
	else:
		raise AssertionError(payload)
	return [200, {'status': 'ok', 'timestamp': '2026-12-09T00:00:00Z', 'data': data}]

# Embed the supplied ClientStack modules in the test document without external navigation.
module_urls = {}
for component in ['modulargrid', 'modulardialog', 'modulardropdown', 'modularselect']:
	for module in (assets / component).rglob('*.js'):
		name = '@local/' + str(module.relative_to(assets))
		def resolve(match):
			return match[1] + match[2] + '@local/' + str((module.parent / match[3]).resolve().relative_to(assets)) + match[2]
		source = re.sub(r"(\bfrom\s*|\bimport\s*|\bimport\(\s*)(['\"])(\.{1,2}/[^'\"]+)\2", resolve, module.read_text())
		module_urls[name] = 'data:text/javascript;base64,' + base64.b64encode(source.encode()).decode()
html = re.sub(r'<link rel="stylesheet" href="/assets/([^"]+)">', lambda match: '<style>' + re.sub(r'@import[^;]+;', '', (assets / match[1]).read_text()) + '</style>', html)
html = html.replace('/assets/modulargrid/index.js', module_urls['@local/modulargrid/index.js']).replace('/assets/modulardialog/index.js', module_urls['@local/modulardialog/index.js'])

with sync_playwright() as pw:
	browser = pw.chromium.launch(executable_path=chromium, headless=True, args=['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu'])
	page = browser.new_page(viewport={'width': 1440, 'height': 1000})
	page.on('pageerror', lambda error: errors.append(str(error)))
	page.expose_binding('mockLlmRequest', mock_request)
	page.set_content('<!doctype html><meta charset="utf-8"><base href="https://test.invalid/"><script type="importmap">' + json.dumps({'imports': module_urls}) + '</script><style>' + (assets / 'modulardropdown/styles/modulardropdown.css').read_text() + '</style><script>window.fetch = async (url, options) => { const params = options.method === "GET" ? new URL(url).searchParams : new URLSearchParams(options.body); const result = await window.mockLlmRequest(Object.fromEntries(params), options.headers); return new Response(JSON.stringify(result[1]), {status:result[0]}); };</script>' + html)
	try:
		triggers = page.locator('tbody .mg-row-actions-trigger')
		expect(triggers).to_have_count(50, timeout=10000)
		assert page.locator('.mg-admin-table-view').count() == 1
		assert page.locator('.mg-table-scroll').bounding_box()['height'] == 540
		add = page.get_by_role('button', name='New LLM', exact=True)
		expect(add).to_be_enabled()
		assert add.evaluate('(e) => getComputedStyle(e).backgroundColor') == 'rgb(47, 93, 145)'
		pills = page.locator('tbody tr').first.locator('.mg-cell-pills > .mg-pill')
		assert pills.count() >= 3
		for pill in pills.all():
			assert pill.evaluate('e => Math.abs(e.getBoundingClientRect().width - (e.firstElementChild.getBoundingClientRect().width + parseFloat(getComputedStyle(e).paddingLeft) + parseFloat(getComputedStyle(e).paddingRight))) < 2'), 'Pill wider than content'
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = e.scrollHeight; }')
		expect(triggers).to_have_count(75)
		assert any(request.get('page') == '2' for request in requests)
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = 0; }')
		def row_action(label):
			triggers.first.click()
			page.locator('.mg-row-action-button:visible').filter(has_text=label).click()
		triggers.first.click()
		assert page.locator('.mg-row-action-button:visible').all_text_contents() == ['Edit', 'Test LLM', 'Delete LLM']
		triggers.first.click()
		row_action('Test LLM')
		form = page.locator('.llm-config-form')
		field = lambda name: form.locator(f'[name="{name}"]')
		expect(form).to_be_visible()
		expect(form.locator('[data-test-preview]')).to_contain_text('pong')
		expect(field('id')).not_to_be_editable()
		expect(field('temperature')).to_have_value('0')
		expect(field('topP')).to_have_value('0')
		last = [request for request in requests if request['action'] == 'test'][-1]
		assert last['model'] == 'gpt-model' and last['temperature'] == '0' and last['topP'] == '0'
		assert json.loads(last['options']) == {'reasoningEffort': 'medium', 'custom': {'flag': True}}
		field('model').fill('unsaved-model')
		expect(form.locator('[data-test-result]')).to_be_hidden()
		flags['testFailure'] = True
		page.locator('[data-md-button=test]').click()
		expect(form.locator('[data-test-preview]')).to_contain_text('Provider rejected test')
		expect(field('model')).to_have_value('unsaved-model')
		assert [request for request in requests if request['action'] == 'test'][-1]['model'] == 'unsaved-model'
		assert not any(request['action'] == 'save' for request in requests)
		flags['testFailure'] = False
		flags['reject'] = True
		field('name').fill('Changed label')
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Rejected', exact=True)).to_be_visible()
		expect(field('name')).to_have_value('Changed label')
		flags['reject'] = False
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		last = [request for request in requests if request['action'] == 'save'][-1]
		assert last['model'] == 'unsaved-model' and last['temperature'] == '0' and last['connectTimeoutSeconds'] == '5'
		print('Row test, unsaved test, failed test, failed save and complete options OK', flush=True)
		add.click()
		expect(form).to_be_visible()
		field('id').fill('new-llm')
		field('name').fill('A new model')
		field('connection').select_option('provider')
		field('driver').select_option('openai-chat')
		expect(field('model')).to_have_value('gpt-default')
		expect(field('maxTokens')).to_have_value('4000')
		field('options').fill('not JSON')
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Advanced options must be valid JSON.', exact=True)).to_be_visible()
		field('options').fill('{"reasoningEffort":"high"}')
		field('enabled').uncheck()
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		last = [request for request in requests if request['action'] == 'save'][-1]
		assert last['id'] == 'new-llm' and last['enabled'] == '0'
		row_action('Delete LLM')
		expect(page.get_by_text('Delete LLM new-llm?', exact=True)).to_be_visible()
		page.locator('[data-md-button=cancel]').click()
		assert not any(request['action'] == 'remove' for request in requests)
		row_action('Delete LLM')
		page.locator('[data-md-button=delete]').click()
		expect(page.get_by_text('LLM deleted.', exact=False)).to_be_visible()
		assert [request for request in requests if request['action'] == 'remove'][-1]['id'] == 'new-llm'
		page.locator('[data-filter-key=status] select').select_option('connection_off')
		expect(triggers).to_have_count(12)
		assert requests[-1]['filters[status]'] == 'connection_off'
		page.locator('[data-filter-key=connection] select').select_option('provider')
		expect(triggers).to_have_count(0)
		page.get_by_role('button', name='Reset', exact=True).click()
		expect(triggers).to_have_count(50)
		page.get_by_placeholder('Search all columns').fill('LLM 07')
		expect(triggers).to_have_count(1)
		page.get_by_role('button', name='Reset', exact=True).click()
		expect(triggers).to_have_count(50)
		page.set_viewport_size({'width': 550, 'height': 800})
		assert page.locator('.mg-table-scroll').bounding_box()['height'] == 420
		add.click()
		expect(form).to_be_visible()
		assert form.evaluate('e => e.scrollWidth <= e.clientWidth + 2'), 'Narrow editor overflows'
		page.locator('[data-md-button=cancel]').click()
		flags['deny'] = True
		page.get_by_role('button', name='Reload', exact=True).click()
		expect(triggers).to_have_count(0)
		expect(add).to_be_disabled()
		assert not errors, errors
		print('PASS: LLM browser grid, pills, infinite scroll, tests, create/edit/delete, filter/search/reset, narrow dialog and authorization withdrawal.', flush=True)
	except Exception:
		print('Page errors:', errors, flush=True)
		print(page.locator('body').inner_text()[:2500], flush=True)
		raise
	finally:
		browser.close()

# Browser regression using the real PHP template, Grid and Dialog assets.
# The administration HTTP endpoint is simulated; backend behavior has a separate smoke test.
# Run: python test/Display/ConnectionConfigGridTest.py (PHP, Playwright and Chromium required).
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
driver = {'driver': 'http', 'label': 'HTTP', 'type': 'http', 'defaultConfig': {'type': 'http', 'auth': {'type': 'bearer', 'headerName': 'Authorization', 'secret': {'mode': 'fixed', 'value': ''}}, 'timeoutSeconds': 60, 'scope': 'global', 'enabled': True, 'options': []}}
schemas = {
	'fixed': {'properties': {'value': {}}, 'required': ['value']},
	'env': {'properties': {'name': {'type': 'string'}}, 'required': ['name']},
	'configuration': {'properties': {'group': {'type': 'string'}, 'key': {'type': 'string'}}, 'required': ['group', 'key']},
	'file': {'properties': {'path': {'type': 'string'}, 'trim': {'type': 'boolean', 'default': True}}, 'required': ['path']},
	'custom': {'properties': {'name': {'type': 'string'}, 'counter': {'type': 'integer'}, 'enabled': {'type': 'boolean'}}, 'required': ['name', 'counter', 'enabled']},
	'json-mode': {'properties': {}}
}
html = subprocess.check_output(['php', '-r', r'''class Fixture { public array $_; public function loadBricks($name) {} public function run($template,$lang,$drivers) {$this->_=['bricks'=>parse_ini_file($lang,true,INI_SCANNER_RAW),'instanceId'=>'connection-grid-test','endpoint'=>'https://test.invalid/endpoint','exportEndpoint'=>'https://test.invalid/export','exportFilename'=>'fixture','exportOptions'=>['exporters'=>[],'fields'=>[],'defaultFields'=>[]],'drivers'=>json_decode($drivers,true),'resolve'=>fn($src)=>'/assets/'.substr($src,strlen('plugin/ClientStack/assets/'))];require $template;}} (new Fixture())->run($argv[1],$argv[2],$argv[3]);''', str(root / 'tpl/Display/ConnectionConfigDisplay.php'), str(root / 'lang/Administration/en.ini'), json.dumps([driver])], text=True)
# The embedded host can substitute bare single-brace tokens in script source.
html = re.sub(r'(<script>)(.*?)(</script>)', lambda m: m[1] + re.sub(r'\{\s*[A-Za-z0-9_.-]+\s*\}', '', m[2]) + m[3], html, flags=re.S)
rows = [{'id': f'connection-{i:02}', 'name': f'Connection {i:02}', 'driver': 'http', 'driverLabel': 'HTTP', 'type': 'http', 'baseUrl': 'https://provider.invalid', 'authType': 'bearer', 'authHeaderName': 'Authorization', 'authSecretMode': 'fixed', 'authSecretSummary': 'stored value', 'authSecretConfigured': True, 'authSecretConfig': {'mode': 'fixed', 'value': '', 'configured': True}, 'enabled': i % 2 == 0, 'scope': 'global', 'timeoutSeconds': 60, 'options': {'example': 42}} for i in range(75)]
requests = []
flags = {'reject': False, 'deny': False}
errors = []

def mock_request(source, payload, headers):
	requests.append(payload)
	assert headers.get('X-Requested-With') == 'XMLHttpRequest'
	if flags['deny']:
		return [403, {}]
	if payload['action'] == 'list':
		filters = payload.get('filters', {})
		filtered = [row for row in rows if (not filters.get('enabled') or str(int(row['enabled'])) == filters['enabled']) and (not filters.get('driver') or row['driver'] == filters['driver']) and (not filters.get('authType') or row['authType'] == filters['authType']) and payload.get('search', '').lower() in row['name'].lower()]
		filtered.sort(key=lambda row: row[payload.get('sort') or 'name'], reverse=payload.get('direction') == 'desc')
		size = payload['pageSize']
		start = (payload['page'] - 1) * size
		data = {'group': 'connection', 'drivers': [driver], 'connections': filtered[start:start + size], 'total': len(filtered), 'configValueModes': list(schemas), 'configValueModeSchemas': schemas}
	elif flags['reject']:
		return [200, {'status': 'error', 'message': 'Rejected'}]
	elif payload['action'] == 'remove':
		rows[:] = [row for row in rows if row['id'] != payload['id']]
		data = {'id': payload['id']}
	else:
		data = {}
	return [200, {'status': 'ok', 'timestamp': '2026-12-08T00:00:00Z', 'data': data}]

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
	page.expose_binding('mockConnectionRequest', mock_request)
	page.set_content('<!doctype html><meta charset="utf-8"><base href="https://test.invalid/"><script type="importmap">' + json.dumps({'imports': module_urls}) + '</script><style>' + (assets / 'modulardropdown/styles/modulardropdown.css').read_text() + '</style><script>window.fetch = async (url, options) => { const result = await window.mockConnectionRequest(JSON.parse(options.body), options.headers); return new Response(JSON.stringify(result[1]), {status:result[0]}); };</script>' + html)
	try:
		triggers = page.locator('tbody .mg-row-actions-trigger')
		expect(triggers).to_have_count(50, timeout=10000)
		assert page.locator('.mg-admin-table-view').count() == 1
		# All three composite pills must have intrinsic width, not grid-track width.
		pills = page.locator('tbody tr').first.locator('.connection-cell > .mg-cell-pills > .mg-pill')
		expect(pills).to_have_count(3)
		for pill in pills.all():
			assert pill.evaluate('e => e.getBoundingClientRect().width < e.parentElement.getBoundingClientRect().width - 4'), 'Stretched category pill'
			assert pill.evaluate('e => Math.abs(e.getBoundingClientRect().width - (e.firstElementChild.getBoundingClientRect().width + parseFloat(getComputedStyle(e).paddingLeft) + parseFloat(getComputedStyle(e).paddingRight))) < 2'), 'Pill wider than content'
		triggers.first.click()
		assert page.locator('.mg-row-action-button:visible').all_text_contents() == ['Edit', 'Delete connection']
		triggers.first.click()
		assert page.locator('.mg-table-scroll').bounding_box()['height'] == 540
		add = page.get_by_role('button', name='New connection', exact=True)
		expect(add).to_be_enabled()
		assert add.evaluate('(e) => getComputedStyle(e).backgroundColor') == 'rgb(47, 93, 145)'
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = e.scrollHeight; }')
		expect(triggers).to_have_count(75)
		assert any(request.get('page') == 2 for request in requests)
		print('Infinite scroll and blue button OK', flush=True)
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = 0; }')
		def row_action(label):
			triggers.first.click()
			page.locator('.mg-row-action-button:visible').filter(has_text=label).click()
		row_action('Edit')
		form = page.locator('.connection-config-form')
		expect(form).to_be_visible()
		field = lambda name: form.locator(f'[name="{name}"]')
		secret = lambda name: form.locator(f'[data-secret-field="{name}"]')
		expect(field('id')).not_to_be_editable()
		expect(field('keepSecret')).to_be_checked()
		expect(secret('value')).to_be_disabled()
		expect(secret('value')).to_have_value('')
		flags['reject'] = True
		field('name').fill('Changed label')
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Rejected', exact=True)).to_be_visible()
		assert requests[-1]['keepSecret'] is True
		assert json.loads(requests[-1]['secretConfig']) == {'mode': 'fixed', 'configured': True}
		expect(field('name')).to_have_value('Changed label')
		field('keepSecret').uncheck()
		expect(secret('value')).to_be_enabled()
		secret('value').fill('replacement-test-value')
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Rejected', exact=True)).to_be_visible()
		page.wait_for_function('() => !document.querySelector("[data-md-button=save]").disabled')
		assert json.loads(requests[-1]['secretConfig'])['value'] == 'replacement-test-value'
		assert requests[-1]['keepSecret'] is False
		for mode, values in [('env', {'name': 'API_TEST'}), ('configuration', {'group': 'api', 'key': 'key'}), ('file', {'path': '/tmp/test-key', 'trim': False}), ('custom', {'name': 'example', 'counter': 5, 'enabled': False})]:
			field('secretMode').select_option(mode)
			for key, value in values.items():
				if isinstance(value, bool): secret(key).set_checked(value)
				else: secret(key).fill(str(value))
			count = len(requests)
			page.locator('[data-md-button=save]').click()
			page.wait_for_function('() => !document.querySelector("[data-md-button=save]").disabled')
			assert len(requests) > count
			assert json.loads(requests[-1]['secretConfig']) == {'mode': mode, **values}, requests[-1]
		field('secretMode').select_option('json-mode')
		form.locator('[data-secret-json]').fill('{"ref":"example","mode":"wrong"}')
		field('authType').select_option('basic')
		page.locator('[data-md-button=save]').click()
		page.wait_for_function('() => !document.querySelector("[data-md-button=save]").disabled')
		assert json.loads(requests[-1]['secretConfig']) == {'mode': 'json-mode', 'ref': 'example'}
		field('authType').select_option('api-key')
		field('authHeaderName').fill('X-Test-Key')
		page.locator('[data-md-button=save]').click()
		page.wait_for_function('() => !document.querySelector("[data-md-button=save]").disabled')
		assert requests[-1]['authHeaderName'] == 'X-Test-Key'
		field('authType').select_option('none')
		expect(field('secretMode')).to_be_hidden()
		flags['reject'] = False
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert json.loads(next(request for request in reversed(requests) if request['action'] == 'save')['secretConfig']) == {}
		print('All auth types, secret modes and failed save OK', flush=True)
		expect(triggers).to_have_count(50)
		add.click()
		expect(form).to_be_visible()
		expect(field('authType')).to_have_value('bearer')
		expect(field('keepSecret')).not_to_be_visible()
		expect(secret('value')).to_have_value('')
		field('id').fill('new-connection')
		field('name').fill('New connection')
		field('baseUrl').fill('https://example.invalid')
		secret('value').fill('new-test-value')
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert next(request for request in reversed(requests) if request['action'] == 'save')['creating'] is True
		expect(triggers).to_have_count(50)
		row_action('Delete connection')
		expect(page.get_by_text('Delete connection connection-00?', exact=True)).to_be_visible()
		page.locator('[data-md-button=cancel]').click()
		assert not any(request['action'] == 'remove' for request in requests)
		row_action('Delete connection')
		page.locator('[data-md-button=delete]').click()
		expect(page.get_by_text('Connection deleted.', exact=False)).to_be_visible()
		assert any(request['action'] == 'remove' for request in requests)
		print('New, delete and cancellation OK', flush=True)
		page.locator('[data-filter-key=enabled] select').select_option('0')
		expect(triggers).to_have_count(37)
		assert requests[-1]['filters']['enabled'] == '0'
		page.get_by_role('button', name='Reset', exact=True).click()
		expect(triggers).to_have_count(50)
		page.set_viewport_size({'width': 550, 'height': 800})
		assert page.locator('.mg-table-scroll').bounding_box()['height'] == 420
		flags['deny'] = True
		page.get_by_role('button', name='Reload', exact=True).click()
		expect(triggers).to_have_count(0)
		expect(add).to_be_disabled()
		assert not errors, errors
		print('PASS: browser connection grid regression', flush=True)
	except Exception:
		print('Page errors:', errors, flush=True)
		print(page.locator('body').inner_text()[:3000], flush=True)
		raise
	finally:
		browser.close()

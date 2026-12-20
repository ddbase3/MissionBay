# Browser regression using the production template and original ClientStack assets.
# Endpoint simulated; ParserVectorConfigSmoke.php exercises backend behavior.
# Run: python test/Display/ParserVectorConfigGridTest.py (PHP, Playwright, Chromium required).
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
import base64
import json
import os
import re
import shutil
import subprocess

root = Path(__file__).resolve().parents[2]
assets = Path(os.environ.get('CLIENTSTACK_ASSETS', root.parent / 'ClientStack/assets')).resolve()
chromium = os.environ.get('CHROMIUM', shutil.which('chromium') or 'chromium')
module_urls = {}
for component in ['modulargrid', 'modulardialog', 'modulardropdown', 'modularselect']:
	for module in (assets / component).rglob('*.js'):
		def resolve(match):
			return match[1] + match[2] + '@local/' + str((module.parent / match[3]).resolve().relative_to(assets)) + match[2]
		source = re.sub(r"(\bfrom\s*|\bimport\s*|\bimport\(\s*)(['\"])(\.{1,2}/[^'\"]+)\2", resolve, module.read_text())
		module_urls['@local/' + str(module.relative_to(assets))] = 'data:text/javascript;base64,' + base64.b64encode(source.encode()).decode()
all_drivers = json.loads(subprocess.check_output(['php', '-r', r'''
define('DIR_PLUGIN', dirname($argv[1]) . '/');
require dirname(DIR_PLUGIN) . '/bootstrap/Autoloader.php';
Base3\Bootstrap\Autoloader::register();
$result = [];
foreach (['DoclingParserServiceDriverDefinition', 'UnstructuredParserServiceDriverDefinition', 'QdrantVectorStoreServiceDriverDefinition'] as $name) {
	$class = 'Base3\\MissionBay\\ServiceDriver\\' . $name;
	$driver = new $class();
	$result[] = ['driver' => $driver->getDriver(), 'serviceType' => $driver->getServiceType(), 'label' => $driver->getLabel(), 'defaultConfig' => $driver->getDefaultConfig(), 'configSchema' => $driver->getConfigSchema(), 'supportedConnectionTypes' => $driver->getSupportedConnectionTypes()];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
''', str(root)], text=True))
# No vector-search driver is supplied; this metadata models a driver contributed by an extension.
all_drivers.append({'driver': 'fixture-vectorsearch', 'serviceType': 'vectorsearch', 'label': 'Fixture vector search', 'defaultConfig': {'model': 'qdrant', 'options': {'collection': 'courses'}}, 'supportedConnectionTypes': ['http']})
connections = [{'id': 'provider', 'name': 'Provider', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://provider.invalid', 'authHeaderName': 'Authorization', 'enabled': True}, {'id': 'off', 'name': 'Offline', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://off.invalid', 'enabled': False}]

def render(template, drivers):
	html = subprocess.check_output(['php', '-r', r'''class Fixture { public array $_; public function loadBricks($name) {} public function run($template,$lang,$drivers,$connections) {$this->_=['bricks'=>parse_ini_file($lang,true,INI_SCANNER_RAW),'instanceId'=>'parser-vector-grid-test','endpoint'=>'https://test.invalid/endpoint?action=list','exportEndpoint'=>'https://test.invalid/export','exportFilename'=>'fixture','exportOptions'=>['exporters'=>[],'fields'=>[],'defaultFields'=>[]],'drivers'=>json_decode($drivers,true),'connections'=>json_decode($connections,true),'resolve'=>fn($src)=>'/assets/'.substr($src,strlen('plugin/ClientStack/assets/'))];require $template;}} (new Fixture())->run($argv[1],$argv[2],$argv[3],$argv[4]);''', str(root / 'tpl/Display' / template), str(root / 'lang/Administration/en.ini'), json.dumps(drivers), json.dumps(connections)], text=True)
	# Reproduce embedded host single-brace substitution.
	html = re.sub(r'(<script>)(.*?)(</script>)', lambda m: m[1] + re.sub(r'\{\s*[A-Za-z0-9_.-]+\s*\}', '', m[2]) + m[3], html, flags=re.S)
	html = re.sub(r'<link rel="stylesheet" href="/assets/([^"]+)">', lambda match: '<style>' + re.sub(r'@import[^;]+;', '', (assets / match[1]).read_text()) + '</style>', html)
	return html.replace('/assets/modulargrid/index.js', module_urls['@local/modulargrid/index.js']).replace('/assets/modulardialog/index.js', module_urls['@local/modulardialog/index.js'])

def run(browser, kind, without_drivers=False):
	template, list_key, label = {'parser': ('ParserServiceConfigDisplay.php', 'parsers', 'parser'), 'vectorstore': ('VectorStoreConfigDisplay.php', 'vectorstores', 'vector store'), 'vectorsearch': ('VectorSearchConfigDisplay.php', 'vectorsearches', 'vector search')}[kind]
	drivers = [] if without_drivers else [driver for driver in all_drivers if driver['serviceType'] == kind]
	defaults = {driver['driver']: driver['defaultConfig'] for driver in drivers}
	labels = {driver['driver']: driver['label'] for driver in drivers}
	first = drivers[0]['driver'] if drivers else None
	rows = []
	if drivers:
		for i in range(75):
			driver = drivers[i % len(drivers)]['driver']
			options = dict(defaults[driver]['options'], custom={'flag': True})
			if kind == 'parser':
				options.update({'supportedTypes': ['file', 'text'], 'priority': 0, 'maxBytes': 0})
			elif kind == 'vectorstore':
				options['createPayloadIndexes'] = False
			row = {'id': f'{kind}-{i:02}', 'name': f'{kind.upper()} {i:02}', 'connection': 'off' if i % 3 == 1 else 'provider', 'connectionName': 'Offline' if i % 3 == 1 else 'Provider', 'connectionType': 'http', 'connectionEnabled': i % 3 != 1, 'driver': driver, 'driverLabel': labels[driver], 'model': defaults[driver]['model'], 'enabled': i % 2 == 0, 'options': options}
			row.update({key: value for key, value in options.items() if key not in ['custom', 'convertPath', 'supportedExtensions']})
			if kind == 'parser':
				row['supportedTypesText'] = '\n'.join(options['supportedTypes'])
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
			assert kind != 'vectorsearch', 'Unexpected test request'
			if kind == 'parser':
				if flags['testFailure']:
					return [200, {'status': 'error', 'message': 'Provider rejected test'}]
				data = {'test': {'serviceId': payload['id'], 'driver': payload['driver'], 'connectionId': payload['connection'], 'inputType': 'file', 'inputName': 'base3-parser-service-test.txt', 'durationMs': 12, 'textLength': 42, 'preview': 'BASE3 parser service test marker'}}
			else:
				data = {'test': {'ok': not flags['testFailure'], 'message': 'Provider rejected test' if flags['testFailure'] else 'Qdrant responded successfully.', 'details': {'driver': payload['driver'], 'connectionId': payload['connection'], 'model': payload['model'], 'durationMs': 12, 'collectionCount': 2}}}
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
			if kind == 'parser':
				row['supportedTypes'] = payload['supportedTypes'].splitlines()
				row['supportedTypesText'] = payload['supportedTypes']
				keys = ['contentType', 'supportedTypes', 'priority', 'fileField', 'maxBytes', 'timeoutSeconds', 'connectTimeoutSeconds']
			elif kind == 'vectorstore':
				row['createPayloadIndexes'] = payload['createPayloadIndexes'] == '1'
				keys = ['createPayloadIndexes', 'timeoutSeconds', 'connectTimeoutSeconds']
			else:
				keys = ['collection']
			row['options'].update({key: row[key] for key in keys})
			rows[:] = [existing for existing in rows if existing['id'] != row['id']] + [row]
			data = {kind: row}
		else:
			raise AssertionError(payload)
		return [200, {'status': 'ok', 'timestamp': '2026-12-09T00:00:00Z', 'data': data}]
	page = browser.new_page(viewport={'width': 1440, 'height': 1000})
	page.on('pageerror', lambda error: errors.append(str(error)))
	page.expose_binding('mockParserVectorRequest', mock_request)
	page.set_content('<!doctype html><meta charset="utf-8"><base href="https://test.invalid/"><script type="importmap">' + json.dumps({'imports': module_urls}) + '</script><style>' + (assets / 'modulardropdown/styles/modulardropdown.css').read_text() + '</style><script>window.fetch = async (url, options) => { const params = options.method === "GET" ? new URL(url).searchParams : new URLSearchParams(options.body); const result = await window.mockParserVectorRequest(Object.fromEntries(params), options.headers); return new Response(JSON.stringify(result[1]), {status:result[0]}); };</script>' + render(template, drivers))
	try:
		triggers = page.locator('tbody .mg-row-actions-trigger')
		expect(triggers).to_have_count(0 if without_drivers else 50, timeout=10000)
		expect(page.locator('.mg-admin-table-view')).to_have_count(1, timeout=10000)
		if not without_drivers:
			assert page.locator('.mg-table-scroll').bounding_box()['height'] == 540
		add = page.get_by_role('button', name='New ' + label, exact=True)
		expect(add).to_be_enabled()
		assert add.evaluate('(e) => getComputedStyle(e).backgroundColor') == 'rgb(47, 93, 145)'
		form = page.locator('.' + kind + '-config-form')
		field = lambda name: form.locator(f'[name="{name}"]')
		if without_drivers:
			add.click()
			expect(form).to_be_visible()
			expect(field('driver')).to_have_value('')
			assert field('driver').locator('option').all_text_contents() == ['No vector-search drivers available']
			assert page.locator('[data-md-button=test]').count() == 0
			page.locator('[data-md-button=cancel]').click()
			assert not errors, errors
			print('OK: vectorsearch no-driver state')
			return
		pills = page.locator('tbody tr').first.locator('.mg-cell-pills > .mg-pill')
		assert pills.count() >= 4
		for pill in pills.all():
			assert pill.evaluate('e => Math.abs(e.getBoundingClientRect().width - (e.firstElementChild.getBoundingClientRect().width + parseFloat(getComputedStyle(e).paddingLeft) + parseFloat(getComputedStyle(e).paddingRight))) < 2'), 'Pill wider than content'
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = e.scrollHeight; }')
		expect(triggers).to_have_count(75)
		assert any(request.get('page') == '2' for request in requests)
		page.locator('.mg-table-scroll').evaluate('(e) => { e.scrollTop = 0; }')
		def row_action(name):
			triggers.first.click()
			page.locator('.mg-row-action-button:visible').filter(has_text=name).click()
		def last(action):
			return [request for request in requests if request['action'] == action][-1]
		test_label = 'Test ' + label
		delete_label = 'Delete ' + label
		triggers.first.click()
		assert page.locator('.mg-row-action-button:visible').all_text_contents() == (['Edit', delete_label] if kind == 'vectorsearch' else ['Edit', test_label, delete_label])
		triggers.first.click()
		row_action('Edit' if kind == 'vectorsearch' else test_label)
		expect(form).to_be_visible()
		expect(field('id')).not_to_be_editable()
		expect(field('model')).to_have_value('default' if kind == 'parser' else 'qdrant')
		expect(field('model')).to_be_hidden()
		assert form.locator('[name="baseUrl"], [name="secret"], [name="authType"]').count() == 0
		if kind == 'parser':
			expect(form.locator('[data-test-preview]')).to_contain_text('BASE3 parser service test marker')
			expect(form.locator('[data-test-meta]')).to_contain_text('Parsed: 42 bytes')
			expect(field('supportedTypes')).to_have_value('file\ntext')
			expect(field('priority')).to_have_value('0')
			expect(field('maxBytes')).to_have_value('0')
			assert last('test')['priority'] == '0' and last('test')['maxBytes'] == '0'
			expect(field('fileField')).to_have_value('file')
			assert json.loads(last('test')['options'])['supportedExtensions'] == defaults[first]['options']['supportedExtensions']
			field('priority').fill('87')
			field('supportedTypes').fill('file\nstream')
		elif kind == 'vectorstore':
			expect(form.locator('[data-test-preview]')).to_contain_text('"collectionCount": 2')
			expect(field('createPayloadIndexes')).not_to_be_checked()
			assert last('test')['createPayloadIndexes'] == '0'
			field('createPayloadIndexes').check()
		else:
			assert page.locator('[data-md-button=test]').count() == 0
			assert form.locator('[data-test-result], [name="timeoutSeconds"], [name="connectTimeoutSeconds"]').count() == 0
			expect(field('collection')).to_have_value('courses')
			field('collection').fill('')
			page.locator('[data-md-button=save]').click()
			assert not any(request['action'] == 'save' for request in requests)
			field('collection').fill('draft-collection')
		if kind != 'vectorsearch':
			expect(form.locator('[data-test-result]')).to_be_hidden()
			expect(field('timeoutSeconds')).to_have_value('90')
			expect(field('connectTimeoutSeconds')).to_have_value('20')
			flags['testFailure'] = True
			page.locator('[data-md-button=test]').click()
			expect(page.get_by_text('Provider rejected test', exact=False)).to_be_visible()
			assert not any(request['action'] == 'save' for request in requests)
			if kind == 'parser':
				expect(field('priority')).to_have_value('87')
				assert last('test')['supportedTypes'] == 'file\nstream'
			else:
				expect(field('createPayloadIndexes')).to_be_checked()
				assert last('test')['createPayloadIndexes'] == '1'
			flags['testFailure'] = False
		flags['reject'] = True
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Rejected', exact=True)).to_be_visible()
		expect(form).to_be_visible()
		flags['reject'] = False
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert json.loads(last('save')['options'])['custom'] == {'flag': True}
		if kind == 'parser':
			assert last('save')['priority'] == '87' and last('save')['maxBytes'] == '0'
		elif kind == 'vectorstore':
			assert last('save')['createPayloadIndexes'] == '1'
		else:
			assert last('save')['collection'] == 'draft-collection'
		add.click()
		field('id').fill('new-' + kind)
		field('name').fill('A new service')
		field('connection').select_option('provider')
		field('driver').select_option(first)
		expect(field('model')).to_have_value(defaults[first]['model'])
		if kind == 'parser':
			expect(field('fileField')).to_have_value('file')
			expect(field('supportedTypes')).to_have_value('file')
			field('driver').select_option(drivers[1]['driver'])
			expect(field('fileField')).to_have_value('files')
			expect(field('priority')).to_have_value('35')
			expect(field('maxBytes')).to_have_value('0')
			assert json.loads(field('options').input_value())['supportedExtensions'] == defaults[drivers[1]['driver']]['options']['supportedExtensions']
		elif kind == 'vectorstore':
			expect(field('createPayloadIndexes')).to_be_checked()
			field('createPayloadIndexes').uncheck()
		else:
			expect(field('collection')).to_have_value('courses')
		field('options').fill('not JSON')
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Advanced options must be valid JSON.', exact=True)).to_be_visible()
		field('options').fill('{"custom":{"value":true}}')
		if kind != 'vectorsearch':
			page.locator('[data-md-button=test]').click()
			expect(form.locator('[data-test-result]')).to_be_visible()
			assert last('test')['id'] == 'new-' + kind
		field('enabled').uncheck()
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert last('save')['id'] == 'new-' + kind and last('save')['enabled'] == '0'
		row_action(delete_label)
		expect(page.get_by_text('Delete service new-' + kind + '?', exact=True)).to_be_visible()
		page.locator('[data-md-button=cancel]').click()
		assert not any(request['action'] == 'remove' for request in requests)
		row_action(delete_label)
		page.locator('[data-md-button=delete]').click()
		expect(page.get_by_text(label.capitalize() + ' deleted.', exact=False)).to_be_visible()
		assert last('remove')['id'] == 'new-' + kind
		page.locator('[data-filter-key=status] select').select_option('connection_off')
		expect(triggers).to_have_count(12)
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
		field('driver').select_option(first)
		assert form.evaluate('e => e.scrollWidth <= e.clientWidth + 2'), 'Narrow editor overflows'
		page.locator('[data-md-button=cancel]').click()
		flags['deny'] = True
		page.get_by_role('button', name='Reload', exact=True).click()
		expect(triggers).to_have_count(0)
		expect(add).to_be_disabled()
		assert not errors, errors
		print('OK:', kind, 'grid, fields, defaults, actions, validation, filters, infinite scroll, pills, narrow layout and authorization')
	finally:
		page.close()

with sync_playwright() as playwright:
	browser = playwright.chromium.launch(executable_path=chromium, args=['--no-sandbox'])
	try:
		for kind in ['parser', 'vectorstore', 'vectorsearch']:
			run(browser, kind)
		run(browser, 'vectorsearch', without_drivers=True)
	finally:
		browser.close()

# Browser regression with the actual PHP template and ClientStack modules.
# Endpoint simulated; ImageSearchConfigSmoke.php covers the real backend and both existing service testers.
# Run: python test/Display/ImageSearchConfigGridTest.py (PHP, Playwright, Chromium required).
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
foreach (['OpenAiImageServiceDriverDefinition', 'OpenAiCompatibleImageServiceDriverDefinition', 'MistralImageServiceDriverDefinition', 'OpenAiWebSearchServiceDriverDefinition', 'MistralWebSearchServiceDriverDefinition'] as $name) {
	$class = 'Base3\\MissionBay\\ServiceDriver\\' . $name;
	$driver = new $class();
	$result[] = ['driver' => $driver->getDriver(), 'label' => $driver->getLabel(), 'defaultConfig' => $driver->getDefaultConfig(), 'configSchema' => $driver->getConfigSchema(), 'supportedConnectionTypes' => $driver->getSupportedConnectionTypes(), 'modelRequired' => $driver->getConfigSchema()['properties']['model']['required']];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
''', str(root)], text=True))
connections = [{'id': 'provider', 'name': 'Provider', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://provider.invalid', 'enabled': True}, {'id': 'off', 'name': 'Offline', 'type': 'http', 'driver': 'http', 'baseUrl': 'https://off.invalid', 'enabled': False}]


# Synthetic extension metadata exercises schema field types not used by the built-in image drivers.
all_drivers.append({'driver': 'fixture-image', 'label': 'Fixture Image', 'defaultConfig': {'model': 'fixture-model', 'options': {'fraction': 0.25, 'flag': True}}, 'configSchema': {'properties': {'model': {'required': True}, 'fraction': {'type': 'number', 'label': 'Fraction', 'minimum': 0, 'maximum': 1}, 'flag': {'type': 'boolean', 'label': 'Flag'}, 'requiredText': {'type': 'string', 'label': 'Required text', 'required': True, 'description': 'Fixture description'}}}, 'supportedConnectionTypes': ['http'], 'modelRequired': True})
all_drivers.append({'driver': 'optional-search', 'label': 'Optional Search', 'defaultConfig': {'model': '', 'options': {}}, 'configSchema': {'properties': {'model': {'required': False}}}, 'supportedConnectionTypes': ['http'], 'modelRequired': False})
connections.append({'id': 'other', 'name': 'Other', 'type': 'other', 'driver': 'other', 'baseUrl': 'https://other.invalid', 'enabled': True})


def run(browser, kind):
	image = kind == 'image'
	list_key = 'images' if image else 'searches'
	single_key = kind
	template = 'ImageConfigDisplay.php' if image else 'SearchConfigDisplay.php'
	drivers = [driver for driver in all_drivers if driver['driver'].endswith('-image' if image else 'search')]
	defaults = {driver['driver']: driver['defaultConfig'] for driver in drivers}
	labels = {driver['driver']: driver['label'] for driver in drivers}
	openai = 'openai-image' if image else 'openai-websearch'
	mistral = 'mistral-image' if image else 'mistral-websearch'
	html = subprocess.check_output(['php', '-r', r"""class Fixture { public array $_; public function loadBricks($name) {} public function run($template,$lang,$drivers,$connections) {$this->_=['bricks'=>parse_ini_file($lang,true,INI_SCANNER_RAW),'instanceId'=>'image-search-grid-test','endpoint'=>'https://test.invalid/endpoint?action=list','exportEndpoint'=>'https://test.invalid/export','exportFilename'=>'fixture','exportOptions'=>['exporters'=>[],'fields'=>[],'defaultFields'=>[]],'drivers'=>json_decode($drivers,true),'connections'=>json_decode($connections,true),'resolve'=>fn($src)=>'/assets/'.substr($src,strlen('plugin/ClientStack/assets/'))];require $template;}} (new Fixture())->run($argv[1],$argv[2],$argv[3],$argv[4]);""", str(root / 'tpl/Display' / template), str(root / 'lang/Administration/en.ini'), json.dumps(drivers), json.dumps(connections)], text=True)
	# Reproduce the embedded host's single-brace placeholder substitution.
	html = re.sub(r'(<script>)(.*?)(</script>)', lambda m: m[1] + re.sub(r'\{\s*[A-Za-z0-9_.-]+\s*\}', '', m[2]) + m[3], html, flags=re.S)
	html = re.sub(r'<link rel="stylesheet" href="/assets/([^"]+)">', lambda match: '<style>' + re.sub(r'@import[^;]+;', '', (assets / match[1]).read_text()) + '</style>', html)
	html = html.replace('/assets/modulargrid/index.js', module_urls['@local/modulargrid/index.js']).replace('/assets/modulardialog/index.js', module_urls['@local/modulardialog/index.js'])
	rows = []
	for i in range(75):
		driver = openai if i % 2 == 0 else mistral
		row = {'id': f'{kind}-{i:02}', 'name': f'{kind.upper()} {i:02}', 'connection': 'off' if i % 3 == 1 else 'provider', 'connectionName': 'Offline' if i % 3 == 1 else 'Provider', 'connectionType': 'http', 'connectionEnabled': i % 3 != 1, 'driver': driver, 'driverLabel': labels[driver], 'model': defaults[driver]['model'] or 'fixture-model', 'enabled': i % 2 == 0, 'timeoutSeconds': '90', 'connectTimeoutSeconds': '15'}
		if image:
			options = dict(defaults[driver]['options'], custom={'flag': True}, timeoutSeconds=90, connectTimeoutSeconds=15)
			if driver == openai:
				options.update({'quality': 'high', 'outputCompression': 0, 'outputFormat': 'webp'})
			row['options'] = options
		else:
			row.update({'searchContextSize': 'high', 'toolChoice': 'required', 'returnTokenBudget': 'unlimited', 'maxResults': '7', 'externalWebAccess': False, 'allowedDomains': ['example.org', 'openai.com'], 'blockedDomains': ['blocked.example']})
			row['options'] = dict((key, row[key]) for key in ('searchContextSize', 'toolChoice', 'returnTokenBudget', 'maxResults', 'externalWebAccess', 'allowedDomains', 'blockedDomains', 'timeoutSeconds', 'connectTimeoutSeconds'))
			row['options']['custom'] = {'flag': True}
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
				details.update({'imageCount': 1, 'preview': '1 image result returned.'} if image else {'resultCount': 1, 'citationCount': 1, 'preview': 'Fixture search answer'})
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
			if image:
				for key, property in next(driver['configSchema']['properties'] for driver in drivers if driver['driver'] == row['driver']).items():
					if key != 'model' and key in payload:
						row['options'][key] = payload[key]
			else:
				row['externalWebAccess'] = payload['externalWebAccess'] == '1'
				for key in ('allowedDomains', 'blockedDomains'):
					row[key] = payload[key].splitlines()
				for key in ('searchContextSize', 'toolChoice', 'returnTokenBudget', 'maxResults', 'externalWebAccess', 'allowedDomains', 'blockedDomains'):
					row['options'][key] = row[key]
			row['options']['timeoutSeconds'] = row['timeoutSeconds']
			row['options']['connectTimeoutSeconds'] = row['connectTimeoutSeconds']
			rows[:] = [existing for existing in rows if existing['id'] != row['id']] + [row]
			data = {single_key: row}
		else:
			raise AssertionError(payload)
		return [200, {'status': 'ok', 'timestamp': '2026-12-09T00:00:00Z', 'data': data}]

	page = browser.new_page(viewport={'width': 1440, 'height': 1000})
	page.on('pageerror', lambda error: errors.append(str(error)))
	page.expose_binding('mockImageSearchRequest', mock_request)
	page.set_content('<!doctype html><meta charset="utf-8"><base href="https://test.invalid/"><script type="importmap">' + json.dumps({'imports': module_urls}) + '</script><style>' + (assets / 'modulardropdown/styles/modulardropdown.css').read_text() + '</style><script>window.fetch = async (url, options) => { const params = options.method === "GET" ? new URL(url).searchParams : new URLSearchParams(options.body); const result = await window.mockImageSearchRequest(Object.fromEntries(params), options.headers); return new Response(JSON.stringify(result[1]), {status:result[0]}); };</script>' + html)
	try:
		triggers = page.locator('tbody .mg-row-actions-trigger')
		expect(triggers).to_have_count(50, timeout=10000)
		assert page.locator('.mg-admin-table-view').count() == 1
		assert page.locator('.mg-table-scroll').bounding_box()['height'] == 540
		add = page.get_by_role('button', name='New ' + kind + ' service', exact=True)
		expect(add).to_be_enabled()
		assert add.evaluate('(e) => getComputedStyle(e).backgroundColor') == 'rgb(47, 93, 145)'
		pills = page.locator('tbody tr').first.locator('.mg-cell-pills > .mg-pill')
		assert pills.count() >= 5
		assert any(('Output compression: 0' if image else 'External web access: disabled') in value for value in pills.all_text_contents())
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
		test_label = 'Test ' + kind + ' service'
		delete_label = 'Delete ' + kind + ' service'
		triggers.first.click()
		assert page.locator('.mg-row-action-button:visible').all_text_contents() == ['Edit', test_label, delete_label]
		triggers.first.click()
		row_action(test_label)
		form = page.locator('.' + kind + '-config-form')
		field = lambda name: form.locator(f'[name="{name}"]')
		preview = '1 image result returned.' if image else 'Fixture search answer'
		expect(form).to_be_visible()
		expect(field('id')).not_to_be_editable()
		expect(form.locator('[data-test-preview]')).to_contain_text(preview)
		expect(field('timeoutSeconds')).to_have_value('90')
		expect(field('connectTimeoutSeconds')).to_have_value('15')
		assert json.loads(last('test')['options']) == {'custom': {'flag': True}}
		if image:
			expect(field('size')).to_have_value(defaults[openai]['options']['size'])
			expect(field('quality')).to_have_value('high')
			expect(field('outputFormat')).to_have_value('webp')
			expect(field('outputCompression')).to_have_value('0')
			expect(field('outputCompression')).to_have_attribute('min', '0')
			expect(field('outputCompression')).to_have_attribute('max', '100')
			assert field('connection').locator('option[value=other]').count() == 0
			assert last('test')['outputCompression'] == '0' and last('test')['quality'] == 'high'
			field('quality').select_option('medium')
			field('outputCompression').fill('25')
			field('numberOfImages').fill('2')
		else:
			expect(field('model')).to_have_attribute('required', '')
			expect(field('allowedDomains')).to_have_value('example.org\nopenai.com')
			expect(field('blockedDomains')).to_have_value('blocked.example')
			expect(field('externalWebAccess')).not_to_be_checked()
			assert last('test')['externalWebAccess'] == '0' and last('test')['toolChoice'] == 'required' and last('test')['returnTokenBudget'] == 'unlimited'
			field('externalWebAccess').check()
			field('allowedDomains').fill('draft.example\nother.example')
			field('toolChoice').select_option('auto')
			field('returnTokenBudget').select_option('default')
		field('model').fill('unsaved-model')
		expect(form.locator('[data-test-result]')).to_be_hidden()
		flags['testFailure'] = True
		page.locator('[data-md-button=test]').click()
		expect(form.locator('[data-test-preview]')).to_contain_text('Provider rejected test')
		expect(field('model')).to_have_value('unsaved-model')
		assert last('test')['model'] == 'unsaved-model' and not any(request['action'] == 'save' for request in requests)
		if image:
			assert last('test')['outputCompression'] == '25' and last('test')['numberOfImages'] == '2' and last('test')['quality'] == 'medium'
		else:
			assert last('test')['externalWebAccess'] == '1' and last('test')['allowedDomains'].splitlines() == ['draft.example', 'other.example'] and last('test')['toolChoice'] == 'auto' and last('test')['returnTokenBudget'] == 'default'
		flags['testFailure'] = False
		flags['reject'] = True
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Rejected', exact=True)).to_be_visible()
		expect(field('model')).to_have_value('unsaved-model')
		flags['reject'] = False
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert last('save')['model'] == 'unsaved-model' and last('save')['timeoutSeconds'] == '90'
		add.click()
		expect(form).to_be_visible()
		field('id').fill('new-' + kind)
		field('name').fill('A new service')
		field('connection').select_option('provider')
		field('driver').select_option(openai)
		expect(field('model')).to_have_value(defaults[openai]['model'])
		if image:
			expect(field('size')).to_have_value(defaults[openai]['options']['size'])
			expect(field('numberOfImages')).to_have_value(str(defaults[openai]['options']['numberOfImages']))
			field('driver').select_option('openai-compatible-image')
			expect(field('model')).to_have_value('')
			assert field('quality').evaluate('e => e.tagName') == 'INPUT'
			field('driver').select_option('fixture-image')
			expect(field('fraction')).to_have_value('0.25')
			expect(field('fraction')).to_have_attribute('step', 'any')
			expect(field('flag')).to_be_checked()
			field('flag').uncheck()
			field('requiredText').fill('fixture')
			page.locator('[data-md-button=test]').click()
			expect(form.locator('[data-test-preview]')).to_contain_text(preview)
			assert last('test')['flag'] == '0' and last('test')['fraction'] == '0.25' and last('test')['requiredText'] == 'fixture'
			field('timeoutSeconds').fill('80')
			field('driver').select_option(mistral)
			expect(field('model')).to_have_value(defaults[mistral]['model'])
			assert form.locator('[data-schema-field]').count() == 0
			expect(field('timeoutSeconds')).to_have_value('80')
		else:
			expect(field('model')).to_have_attribute('required', '')
			expect(field('searchContextSize')).to_have_value(defaults[openai]['options']['searchContextSize'])
			expect(field('externalWebAccess')).to_be_checked()
			field('driver').select_option('optional-search')
			assert field('model').get_attribute('required') is None
			expect(form.locator('[data-model-hint]')).to_contain_text('does not require a model')
			field('driver').select_option(mistral)
			expect(field('model')).to_have_attribute('required', '')
			expect(field('model')).to_have_value('')
			expect(field('maxResults')).to_have_value(str(defaults[mistral]['options']['maxResults']))
			field('model').fill('mistral-model')
			field('externalWebAccess').uncheck()
		field('options').fill('not JSON')
		page.locator('[data-md-button=save]').click()
		expect(page.get_by_text('Advanced options must be valid JSON.', exact=True)).to_be_visible()
		field('options').fill('{"custom":{"value":true}}')
		page.locator('[data-md-button=test]').click()
		expect(form.locator('[data-test-preview]')).to_contain_text(preview)
		assert last('test')['driver'] == mistral
		if image:
			assert 'size' not in last('test') and 'fraction' not in last('test') and last('test')['timeoutSeconds'] == '80'
		else:
			assert last('test')['externalWebAccess'] == '0' and last('test')['maxResults'] == str(defaults[mistral]['options']['maxResults'])
		field('enabled').uncheck()
		page.locator('[data-md-button=save]').click()
		expect(form).not_to_be_visible()
		assert last('save')['id'] == 'new-' + kind and last('save')['enabled'] == '0' and last('save')['driver'] == mistral
		row_action(delete_label)
		expect(page.get_by_text('Delete service new-' + kind + '?', exact=True)).to_be_visible()
		page.locator('[data-md-button=cancel]').click()
		assert not any(request['action'] == 'remove' for request in requests)
		row_action(delete_label)
		page.locator('[data-md-button=delete]').click()
		expect(page.get_by_text(kind.capitalize() + ' service deleted.', exact=False)).to_be_visible()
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
		print('PASS: ' + kind.upper() + ' shared grid, pills, infinite scroll, schema-driven fields, optional model, provider defaults, tests, CRUD, filtering, narrow dialog and authorization withdrawal.', flush=True)
	except Exception:
		print('Page errors:', errors, flush=True)
		print(page.locator('body').inner_text()[:2500], flush=True)
		raise
	finally:
		page.close()

with sync_playwright() as pw:
	browser = pw.chromium.launch(executable_path=chromium, headless=True, args=['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu'])
	try:
		for kind in ('image', 'search'):
			run(browser, kind)
	finally:
		browser.close()

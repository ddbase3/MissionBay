# Real TabControl, ModularGrid, ModularDialog, PHP endpoints, ClassMap and JSON SettingsStore.
# Run with PHP, Playwright and Chromium: python test/Display/AgentOrchestratorProfileAdminBrowserTest.py
from pathlib import Path
from playwright.sync_api import sync_playwright, expect
from urllib.parse import urlparse, parse_qs
import json
import posixpath
import re
import os
import shutil
import subprocess
import tempfile
from ConfigurationOriginGridAssertions import check_origin_grid, check_status_grid, check_enabled_pages, ORIGIN_KEYS, STATUS_KEYS, check_toolbar

ROOT = Path(__file__).resolve().parents[4]
FIXTURE = Path(__file__).with_name('AgentOrchestratorProfileAdminBrowserFixture.php')
CATALOGS = ROOT / 'plugin/MissionBay/lang/Administration'
PROFILE_GROUP = 'agent-orchestrator-profile'
NATIVE_IDS = {'direct-call', 'native-tool-loop', 'large-catalog-native', 'program-tool-loop', 'agent-selected-native'}


def php(operation, language, data, cache, payload=None):
	return subprocess.check_output(['php', str(FIXTURE), operation, language, str(data), str(cache)], input=json.dumps(payload or {}), text=True)


def call(language, data, cache, payload, deny=False):
	return json.loads(php('json', language, data, cache, {'payload': payload, 'deny': deny}))


def labels(language):
	# Use PHP's actual INI parser, including the plugin's locale-specific values.
	return json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(parse_ini_file($argv[1], true)["missionbay_admin"], JSON_THROW_ON_ERROR);', str(CATALOGS / (language + '.ini'))], text=True))


def backend_checks(data, cache):
	settings = data / 'cnf/settings.json'
	initial = call('en', data, cache, {'mode': 'page'})['body']
	fixed = {row['profile_id'] for row in initial['data'] if row['builtin'] is True}
	assert NATIVE_IDS <= fixed, fixed
	assert initial['total'] == len(fixed) and not settings.exists()
	assert 'auto' not in fixed
	for identifier in fixed:
		record = call('en', data, cache, {'mode': 'record', 'id': identifier})['body']['record']
		assert record['builtin'] is True
		assert not call('en', data, cache, {'mode': 'delete', 'id': identifier.upper()})['body']['ok']
		assert not call('en', data, cache, {'mode': 'save', 'id': identifier, 'old_id': identifier})['body']['ok']
		assert not json.loads(php('repository-remove', 'en', data, cache, {'id': identifier}))['ok']
	assert not settings.exists(), 'Reading and rejected mutations must not persist fixed profiles.'
	assert call('en', data, cache, {'mode': 'save', 'id': 'custom-profile', 'label': 'Custom profile', 'max_tool_loops': 1000})['body']['ok']
	assert call('en', data, cache, {'mode': 'record', 'id': 'custom-profile'})['body']['record']['max_tool_loops'] == 1000
	assert call('en', data, cache, {'mode': 'save', 'id': 'custom-profile', 'old_id': 'custom-profile', 'label': 'Custom profile', 'max_tool_loops': 1001})['body']['ok']
	assert call('en', data, cache, {'mode': 'record', 'id': 'custom-profile'})['body']['record']['max_tool_loops'] == 1000
	assert 'name="max_tool_loops" min="0" max="1000"' in php('orchestrators', 'en', data, cache)
	stored = settings.read_bytes()
	for value, expected in [('0', {'custom-profile'}), ('1', fixed), ('', fixed | {'custom-profile'})]:
		result = call('en', data, cache, {'mode': 'page', 'filters': {'builtin': value}})['body']
		assert result['total'] == len(expected) and {row['profile_id'] for row in result['data']} == expected
	for direction in ['asc', 'desc']:
		result = call('en', data, cache, {'mode': 'page', 'pageSize': 1, 'sort': [{'key': 'builtin', 'dir': direction}]})['body']
		assert result['total'] == len(fixed) + 1 and result['data'][0]['builtin'] is (direction == 'desc')
	assert call('en', data, cache, {'mode': 'page', 'filters': {'builtin': '0', 'enabled': '0'}})['body']['total'] == 0
	result = call('en', data, cache, {'mode': 'page', 'filters': {'builtin': '1'}, 'pageSize': 1, 'page': 2, 'sort': [{'key': 'builtin', 'dir': 'asc'}]})['body']
	assert result['total'] == len(fixed) and result['data'][0]['profile_id'] == sorted(fixed)[1]
	assert call('en', data, cache, {'mode': 'page', 'filters': {'builtin': '1'}}, deny=True)['status'] == 403
	assert stored == settings.read_bytes()
	assert call('en', data, cache, {'mode': 'delete', 'id': 'custom-profile'}, deny=True)['status'] == 403
	assert stored == settings.read_bytes()
	assert call('en', data, cache, {'mode': 'record', 'id': 'custom-profile'})['body']['record']['builtin'] is False
	assert call('en', data, cache, {'mode': 'save', 'id': 'custom-profile', 'old_id': 'custom-profile', 'label': 'Custom profile', 'enabled': False})['body']['ok']
	check_enabled_pages(lambda p: call('en', data, cache, p)['body'], 'profile_id', 'builtin')
	assert call('en', data, cache, {'mode': 'delete', 'id': 'custom-profile'})['body']['ok']
	assert set(row['profile_id'] for row in call('en', data, cache, {'mode': 'page'})['body']['data']) == fixed
	# A conflicting stored record must not control the fixed definition's ownership.
	settings.write_text(json.dumps({PROFILE_GROUP: {'direct-call': {'label': 'Shadowed record', 'builtin': False}}}))
	stored = settings.read_bytes()
	record = call('en', data, cache, {'mode': 'record', 'id': 'direct-call'})['body']['record']
	assert record['builtin'] is True and record['label'] != 'Shadowed record'
	assert not call('en', data, cache, {'mode': 'delete', 'id': 'direct-call'})['body']['ok']
	assert settings.read_bytes() == stored
	settings.write_text(json.dumps({'agent': {'custom-enabled': {'label': 'Custom enabled', 'enabled': True, 'fixed': True}, 'custom-disabled': {'label': 'Custom disabled', 'enabled': False, 'fixed': True}, 'jarvis': {'label': 'Shadowed Jarvis', 'fixed': False}}}))
	stored = settings.read_bytes()
	def agent_page(filters=None, sort=None, page_size=50, page=1, deny=False):
		return json.loads(php('agent-json', 'en', data, cache, {'payload': {'mode': 'page', 'filters': filters or {}, 'sort': sort or [], 'pageSize': page_size, 'page': page}, 'deny': deny}))
	for value, expected in [('0', {'custom-enabled', 'custom-disabled'}), ('1', {'jarvis'}), ('', {'custom-enabled', 'custom-disabled', 'jarvis'})]:
		result = agent_page({'fixed': value})['body']
		assert result['ok'] and result['total'] == len(expected) and {row['agent_id'] for row in result['data']} == expected
	assert [row['agent_id'] for row in agent_page({'fixed': '0', 'enabled': '1'})['body']['data']] == ['custom-enabled']
	for direction, expected in [('asc', ['custom-disabled', 'custom-enabled', 'jarvis']), ('desc', ['jarvis', 'custom-enabled', 'custom-disabled'])]:
		pages = [agent_page(sort=[{'key': 'fixed', 'dir': direction}], page_size=1, page=i)['body'] for i in [1, 2, 3]]
		assert all(p['total'] == 3 and p['ok'] for p in pages)
		assert [p['data'][0]['agent_id'] for p in pages] == expected
	check_enabled_pages(lambda p: agent_page(p.get('filters'), p.get('sort'), p.get('pageSize', 50), p.get('page', 1))['body'], 'agent_id', 'fixed')
	assert agent_page({'fixed': '1'}, deny=True)['status'] == 403
	assert stored == settings.read_bytes()
	print('Backend: origin filters/sorting, actual fixed agent identity, classmap discovery, read-only built-ins, no implicit writes, direct repository protection, authorization and custom deletion PASS', flush=True)
	return fixed


def run_round(browser, index, language, width, dev, initial_ajax, reverse_css, count, data, cache, fixed, screenshot_dir):
	settings = data / 'cnf/settings.json'
	settings.parent.mkdir(parents=True)
	customs = {'zz-custom-%03d' % i: {'label': 'Custom profile %03d' % i, 'enabled': i % 2 == 0, 'builtin': True} for i in range(count)}
	custom_agents = {'zz-agent-%03d' % i: {'label': 'Custom agent %03d' % i, 'enabled': i % 2 == 0, 'fixed': True} for i in range(count)}
	settings.write_text(json.dumps({PROFILE_GROUP: customs, 'agent': custom_agents, 'service-llm': {'test-llm': {'name': 'Fixture LLM', 'serviceType': 'llm', 'driver': 'openai-chat', 'model': 'fixture-model', 'enabled': True}}}))
	text = labels(language)
	context = browser.new_context(viewport={'width': width, 'height': 950})
	page = context.new_page()
	page.set_default_timeout(10000)
	errors = []
	requests = []
	page.on('pageerror', lambda error: errors.append(str(error)))
	assets = ROOT / 'plugin/ClientStack/assets'
	grid = ROOT / 'plugin/ClientStack/dev/ModularGrid/src' if dev else assets / 'modulargrid'
	page.set_content('<html lang="' + language + '"><head></head><body class="embed"><main></main></body></html>')
	# This isolated document has no HTTP origin. Supply only the storage boundary
	# used by the existing MessageHub SessionStoragePlugin; no production code is replaced.
	page.evaluate('''() => {
		const values = new Map();
		Object.defineProperty(window, 'sessionStorage', { value: {
			getItem: key => values.has(String(key)) ? values.get(String(key)) : null,
			setItem: (key, value) => values.set(String(key), String(value)),
			removeItem: key => values.delete(String(key)), clear: () => values.clear()
		}});
	}''')
	styles = [(ROOT / 'plugin/Base3Template/assets/custom/style.css').read_text(), (assets / 'modulardropdown/styles/modulardropdown.css').read_text(), re.sub(r'@import[^;]+;', '', (grid / 'styles/modulargrid.css').read_text()), (assets / 'modulardialog/styles/modulardialog.css').read_text(), (assets / 'modularselect/styles/modularselect.css').read_text()]
	if reverse_css:
		styles = styles[1:] + styles[:1]
	for css in styles:
		page.add_style_tag(content=css)
	modules = {}
	for folder, name in [(grid, 'modulargrid'), (assets / 'modulardialog', 'modulardialog'), (assets / 'modulardropdown', 'modulardropdown'), (assets / 'modularselect', 'modularselect')]:
		for file in folder.rglob('*.js'):
			key = name + '/' + file.relative_to(folder).as_posix()
			def replace(match):
				return match[1] + match[2] + '@fixture/' + posixpath.normpath(posixpath.join(posixpath.dirname(key), match[3])) + match[2]
			modules['@fixture/' + key] = re.sub(r'(\bfrom\s+|\bimport\s*)([\'"])(\.[^\'"\n]+)\2', replace, file.read_text())
	urls = page.evaluate('''sources => {
		const imports = {};
		for (const [id, source] of Object.entries(sources)) imports[id] = URL.createObjectURL(new Blob([source], {type:'text/javascript'}));
		const map = document.createElement('script');
		map.type = 'importmap';
		map.textContent = JSON.stringify({imports});
		document.head.append(map);
		return imports;
	}''', modules)
	group_fixture = ROOT / 'plugin/ClientStack/test/Display/AuthorizationFeaturesGridBrowserFixture.php'
	group_state = {}
	def group_call(body=''):
		result = json.loads(subprocess.check_output(['php', str(group_fixture)], input=json.dumps({'kind': 'groups', 'lang': language, 'body': body or '', **group_state}), text=True))
		group_state.update(entries=result['entries'], defaultGroup=result['defaultGroup'])
		return result
	def fragment(operation, payload=None):
		html = group_call()['html'] if operation == 'groups-list' else php(operation, language, data, cache, payload)
		html = re.sub(r'<link\b[^>]*>', '', html)
		for name in ['modulargrid', 'modulardialog', 'modularselect']:
			html = re.sub(r'assets/ClientStack/' + name + r'/index\.js\?t=[a-f0-9]+', urls['@fixture/' + name + '/index.js'], html)
			asset = 'https://grid.test/' + name + '/index.js'
			html = html.replace(asset, urls['@fixture/' + name + '/index.js']).replace(asset.replace('/', '\\/'), urls['@fixture/' + name + '/index.js'])
		# The application normally runs at an HTTP origin. The test stays on about:blank
		# and transports the actual PHP endpoint responses without a network connection.
		return html.replace('"?name=', '"https://fixture.invalid/?name=')
	def fixture_fetch(source, url, method, body):
		url = urlparse(url)
		if url.netloc == 'grid.test' and url.path == '/authorizationgroupsdisplay':
			requests.append({'display': 'groups', 'mode': 'reload' if not body else 'editor'})
			result = group_call(body)
			return [result['status'], result['html']]
		assert url.netloc == 'fixture.invalid', url
		if url.path.startswith('/tabs/'):
			return [200, fragment(url.path.split('/')[-1])]
		query = parse_qs(url.query)
		name = query['name'][0]
		if name == 'agentorchestratorprofileadmindisplay':
			payload = json.loads(body)
			requests.append(payload)
			result = call(language, data, cache, payload)
		elif name == 'agentadmindisplay':
			payload = json.loads(body)
			requests.append(payload)
			result = json.loads(php('agent-json', language, data, cache, {'payload': payload}))
		elif name in ['agentcompositionadmindisplay', 'configurationadmindisplay', 'statestoreadmindisplay', 'messagetypesyncadmindisplay']:
			payload = json.loads(body)
			requests.append({'display': name, **payload})
			result = json.loads(php({'agentcompositionadmindisplay': 'composition-json', 'configurationadmindisplay': 'configuration-json', 'statestoreadmindisplay': 'state-json', 'messagetypesyncadmindisplay': 'message-json'}[name], language, data, cache, {'payload': payload}))
		elif name == 'llmconfigdisplay':
			params = {key: values[-1] for key, values in parse_qs(body or '', keep_blank_values=True).items()}
			params.update({key: values[-1] for key, values in query.items()})
			result = json.loads(php('llm-json', language, data, cache, {'payload': params}))
		else:
			raise AssertionError(name)
		return [result['status'], json.dumps(result['body'])]
	page.expose_binding('fixtureFetch', fixture_fetch)
	page.evaluate('''() => {
		window.fetch = async (url, options = {}) => {
			if (options.signal?.aborted) throw new DOMException('Aborted', 'AbortError');
			const [status, body] = await window.fixtureFetch(new URL(url, "https://fixture.invalid/").href, options.method || 'GET', options.body == null ? null : String(options.body));
			if (options.signal?.aborted) throw new DOMException('Aborted', 'AbortError');
			return new Response(body, {status});
		};
	}''')
	try:
		page.evaluate('''html => {
			const template = document.createElement('template');
			template.innerHTML = html;
			const scripts = [...template.content.querySelectorAll('script')];
			for (const script of scripts) script.remove();
			document.querySelector('main').append(template.content);
			for (const source of scripts) {
				const script = document.createElement('script');
				script.textContent = source.textContent;
				document.querySelector('main').append(script);
			}
		}''', fragment('tab', {'active': 'llms', 'ajax': initial_ajax}))
		panel = page.locator('[data-base3-tab-panel]')
		llm_grid = page.locator('.llm-config-admin .mg-table')
		expect(llm_grid).to_be_visible()
		if screenshot_dir:
			page.screenshot(path=str(screenshot_dir / f'{index:02}-llm.png'))
		def switch(name):
			primary = {'composition-list': 'orchestrators', 'agents-list': 'orchestrators', 'groups-list': 'configuration-list', 'state-list': 'configuration-list'}.get(name)
			def click_target(selector):
				target = page.locator(selector + ':visible')
				if not target.count():
					overflow = page.locator('[data-base3-tab-overflow]:visible').filter(has=page.locator(selector))
					overflow.locator('summary').click()
				target.first.click()
			if primary:
				selector = '.base3-tab-control-primary-button[data-base3-tab-target="' + primary + '"]'
				button = page.locator(selector).first
				if button.get_attribute('aria-current') != 'page':
					click_target(selector)
					expect(panel).to_have_attribute('data-base3-tab-target', primary)
					expect(page.locator('[data-base3-tab-control]')).to_have_attribute('aria-busy', 'false')
			click_target('[data-base3-tab-target="' + name + '"]')
			expect(panel).to_have_count(1)
			expect(panel).to_have_attribute('data-base3-tab-target', name)
			expect(page.locator('[data-base3-tab-control]')).to_have_attribute('aria-busy', 'false')
		def ready():
			expect(page.locator('#orchestrator-profile-grid .mg-table')).to_be_visible()
			expect(page.locator('#orchestrator-profile-grid tbody tr.mg-row').first).to_be_visible()
		def row(identifier):
			return page.locator('#orchestrator-profile-grid tbody tr.mg-row').filter(has=page.locator('.orchestrator-profile-cell-sub', has_text=re.compile(r"^" + re.escape(identifier) + r"(?: · .*)?$"))).first
		def menu(identifier):
			trigger = row(identifier).locator('.mg-row-actions-trigger')
			trigger.scroll_into_view_if_needed()
			trigger.click()
			items = page.locator('.mg-row-action-button:visible')
			expect(items.first).to_be_visible()
			return trigger, items
		def check_fixed():
			for identifier in sorted(fixed):
				trigger, items = menu(identifier)
				assert items.all_text_contents() == [text['open_profile'], text['duplicate_profile'], text['copy_to_clipboard']], (identifier, items.all_text_contents())
				trigger.click()
		switch('orchestrators')
		ready()
		check_origin_grid(page, page.locator('#orchestrator-profile-grid'), 'builtin', 'profile_id', '.orchestrator-profile-cell > .orchestrator-profile-cell-sub', fixed, set(), count, text, requests)
		check_status_grid(page, page.locator('#orchestrator-profile-grid'), 'builtin', 'profile_id', len(fixed) + (count + 1) // 2, count // 2, text, requests)
		check_fixed()
		if screenshot_dir:
			trigger, items = menu('direct-call')
			page.screenshot(path=str(screenshot_dir / f'{index:02}-fixed-menu.png'))
			trigger.click()
		trigger, items = menu('direct-call')
		items.filter(has_text=text['open_profile']).click()
		dialog = page.locator('.orchestrator-profile-dialog.md-open')
		expect(dialog).to_be_visible()
		expect(dialog.locator('[name="id"]')).to_be_disabled()
		expect(dialog.locator('[data-md-button="delete"]')).to_have_count(0)
		expect(dialog.locator('[data-md-button="save"]')).to_have_count(0)
		expect(dialog.locator('[data-md-button="duplicate"]')).to_be_visible()
		# Duplication must remain available, but must never mutate the fixed identity.
		dialog.locator('[data-md-button="duplicate"]').click()
		expect(dialog.locator('[name="id"]')).to_have_value('direct-call-custom')
		expect(dialog.locator('[name="id"]')).to_be_enabled()
		expect(dialog.locator('[data-md-button="save"]')).to_be_visible()
		dialog.locator('[data-md-button="save"]').click()
		expect(dialog).to_have_count(0)
		expect(row('direct-call-custom')).to_be_visible()
		assert json.loads(settings.read_text())[PROFILE_GROUP]['direct-call-custom']['builtin'] is False
		assert 'direct-call' not in json.loads(settings.read_text())[PROFILE_GROUP]
		trigger, items = menu('direct-call-custom')
		page.once('dialog', lambda confirmation: confirmation.accept())
		items.filter(has_text=text['delete_custom_profile']).click()
		expect(row('direct-call-custom')).to_have_count(0)
		assert not any(item.get('mode') == 'delete' and item.get('id') in fixed for item in requests)
		if count:
			identifier = 'zz-custom-000'
			trigger, items = menu(identifier)
			assert items.all_text_contents() == [text['open_profile'], text['duplicate_profile'], text['delete_custom_profile'], text['copy_to_clipboard']]
			items.filter(has_text=text['open_profile']).click()
			expect(dialog.locator('[name="id"]')).to_be_enabled()
			expect(dialog.locator('[data-md-button="delete"]')).to_be_visible()
			expect(dialog.locator('[data-md-button="save"]')).to_be_visible()
			dialog.locator('.md-close-button').click()
			# Cancel and then confirm the existing delete action; only the custom row may send a request.
			trigger, items = menu(identifier)
			page.once('dialog', lambda confirmation: confirmation.dismiss())
			items.filter(has_text=text['delete_custom_profile']).click()
			assert [item['id'] for item in requests if item.get('mode') == 'delete'] == ['direct-call-custom']
			trigger, items = menu(identifier)
			page.once('dialog', lambda confirmation: confirmation.accept())
			items.filter(has_text=text['delete_custom_profile']).click()
			expect(row(identifier)).to_have_count(0)
			assert [item['id'] for item in requests if item.get('mode') == 'delete'] == ['direct-call-custom', identifier]
			assert identifier not in json.loads(settings.read_text()).get(PROFILE_GROUP, {})
		# Re-enter via real AJAX TabControl, without reloading the document.
		switch('llms')
		expect(llm_grid).to_be_visible()
		switch('orchestrators')
		ready()
		check_fixed()
		switch('agents-list')
		agent_root = page.locator('#agent-admin-grid')
		expect(agent_root.locator('.mg-table')).to_be_visible()
		check_origin_grid(page, agent_root, 'fixed', 'agent_id', '.agent-admin-cell-stack > .agent-admin-cell-sub', {'jarvis'}, {'jarvis'}, count, text, requests)
		check_status_grid(page, agent_root, 'fixed', 'agent_id', (count + 1) // 2, 1 + count // 2, text, requests)
		module_url = urls['@fixture/modulargrid/index.js']
		reload = check_toolbar(page, agent_root, module_url, text['reload'], 'agent_id', 'robot', text['add_agent'])
		start = len(requests)
		reload.click()
		page.wait_for_function('() => document.querySelector("#agent-admin-grid tbody .mg-row") !== null')
		for _ in range(100):
			if any(p.get('mode') == 'reload' for p in requests[start:]) and any(p.get('mode') == 'page' for p in requests[start:]): break
			page.wait_for_timeout(30)
		else: raise AssertionError(requests[start:])
		if screenshot_dir:
			page.screenshot(path=str(screenshot_dir / f'{index:02}-agents-origin.png'))
		def check_list(tab, root_selector, name, key, icon, create_label=None):
			switch(tab)
			root = page.locator(root_selector)
			expect(root.locator('tbody tr.mg-row').first).to_be_visible()
			reload = check_toolbar(page, root, module_url, text['reload'], key, icon, create_label)
			start = len(requests)
			reload.click()
			for _ in range(100):
				modes = [p.get('mode') for p in requests[start:] if p.get('display') == name]
				if 'reload' in modes and 'page' in modes: break
				page.wait_for_timeout(30)
			else: raise AssertionError(requests[start:])
			expect(root.locator('tbody tr.mg-row').first).to_be_visible()
			if screenshot_dir: page.screenshot(path=str(screenshot_dir / f'{index:02}-{tab}.png'))
			return root
		check_list('composition-list', '#agent-composition-grid', 'agentcompositionadmindisplay', 'agent_id', 'robot')
		config_labels = json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(parse_ini_file($argv[1], true)["clientstack_configuration_admin"], JSON_THROW_ON_ERROR);', str(ROOT / 'plugin/ClientStack/lang/Display' / (language + '.ini'))], text=True))
		check_list('configuration-list', '#configuration-admin-grid', 'configurationadmindisplay', 'key', 'gear', config_labels['addConfigurationValue'])
		# Group editor stays at its existing host owner. No fake UI or replaced Grid.
		switch('groups-list')
		group_root = page.locator('[data-base3-display="authorizationgroupsdisplay"]')
		expect(group_root.locator('tbody tr.mg-row')).to_have_count(5)
		group_labels = json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(parse_ini_file($argv[1], true)["authorization_groups_display"], JSON_THROW_ON_ERROR);', str(ROOT / 'plugin/ClientStack/lang/Display' / (language + '.ini'))], text=True))
		reload = check_toolbar(page, group_root, module_url, text['reload'], 'name', 'person', group_labels['create'])
		start = len(requests)
		reload.click()
		for _ in range(100):
			if any(p.get('display') == 'groups' for p in requests[start:]): break
			page.wait_for_timeout(30)
		else: raise AssertionError(requests[start:])
		expect(group_root.locator('tbody tr.mg-row')).to_have_count(5)
		if screenshot_dir: page.screenshot(path=str(screenshot_dir / f'{index:02}-groups.png'))
		# The two additional manual reload controls still call only their original read operation.
		for tab, root_selector, name, key, icon, mode in [
			('state-list', '#state-store-admin-grid', 'statestoreadmindisplay', 'key', 'database', 'page'),
			('message-list', '#message-type-sync-grid', 'messagetypesyncadmindisplay', 'name', 'file-earmark-text', 'providers')
		]:
			switch(tab)
			root = page.locator(root_selector)
			expect(root.locator('tbody tr.mg-row').first).to_be_visible()
			reload = check_toolbar(page, root, module_url, text['reload'], key, icon)
			start = len(requests)
			reload.click()
			for _ in range(100):
				modes = [p.get('mode') for p in requests[start:] if p.get('display') == name]
				if modes: break
				page.wait_for_timeout(30)
			assert modes and all(m == mode for m in modes), requests[start:]
			expect(root.locator('tbody tr.mg-row').first).to_be_visible()
			if screenshot_dir: page.screenshot(path=str(screenshot_dir / f'{index:02}-{tab}.png'))

		check_list('composition-list', '#agent-composition-grid', 'agentcompositionadmindisplay', 'agent_id', 'robot')

		switch('llms')
		expect(llm_grid).to_be_visible()
		assert not errors, errors
		print(f'Round {index:02}: {language}, {width}px, {"dev" if dev else "assets"}, {count} custom profiles, real tab re-entry PASS', flush=True)
	finally:
		context.close()


def check_reload_catalogs():
	def ini(path):
		return json.loads(subprocess.check_output(['php', '-r', 'echo json_encode(parse_ini_file($argv[1], true, INI_SCANNER_RAW), JSON_THROW_ON_ERROR);', str(path)], text=True))
	for catalog in sorted(CATALOGS.glob('*.ini')):
		locale = catalog.name
		def display(plugin): return ini(ROOT / 'plugin' / plugin / 'lang/Display' / locale)
		cs = display('ClientStack')
		canonical = cs['authorization_groups_display']['reload']
		assert canonical and cs['authorization_features_display']['reload'] == cs['clientstack_modulargrid']['reload'] == cs['clientstack_modulargrid']['autoRefreshReload'] == canonical
		assert cs['clientstack_configuration_admin']['addConfigurationValue'] and cs['clientstack_configuration_admin']['group'] and cs['clientstack_statestore_admin']['updatedAt']
		mb = ini(catalog)['missionbay_admin']
		assert mb['reload'] == mb['cs_grid_autoRefreshReload'] == canonical
		kh = display('KeyHarbor')
		assert all(kh[section]['refresh'] == kh[section]['cs_grid_autoRefreshReload'] == canonical for section in ['keyharbor_admin_display', 'keyharbor_management_display', 'keyharbor_encryption_display'])
		assert ini(ROOT / 'plugin/ClientStack/lang/JobsAdminDisplay' / locale)['jobsadmindisplay']['reload'] == canonical
		assert display('DataHawk')['datahawk_materialization_display']['reload'] == canonical
		assert display('MessageHub')['messagehub_common']['refresh_list'] == canonical
	print('Canonical reload captions: all twelve catalogs PASS', flush=True)


check_reload_catalogs()

with tempfile.TemporaryDirectory(prefix='missionbay-orchestrator-test-') as tmp:
	tmp = Path(tmp)
	cache = tmp / 'cache'
	cache.mkdir()
	fixed = backend_checks(tmp / 'backend', cache)
	for catalog in sorted(CATALOGS.glob('*.ini')):
		assert all(labels(catalog.stem)[k].strip() for k in ['delete_custom_profile'] + ORIGIN_KEYS + STATUS_KEYS), catalog
	print('Existing delete action translations: all catalogs PASS', flush=True)
	screenshot_dir = Path(os.environ['ORCHESTRATOR_BROWSER_SCREENSHOTS']) if 'ORCHESTRATOR_BROWSER_SCREENSHOTS' in os.environ else None
	if screenshot_dir:
		screenshot_dir.mkdir(parents=True, exist_ok=True)
	with sync_playwright() as pw:
		browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM', shutil.which('chromium') or 'chromium'), headless=True, args=['--no-sandbox', '--disable-dev-shm-usage'])
		try:
			for i in [int(round_number) - 1 for round_number in os.environ.get('ORCHESTRATOR_BROWSER_ROUNDS', '1,2,3,4,5,6,7,8,9,10').split(',')]:
				run_round(browser, i + 1, 'en' if i % 2 == 0 else 'de', [1440, 900, 768, 390, 1280][i % 5], i % 2 == 1, i % 3 != 0, i % 2 == 1, [1, 3, 0, 120, 2][i % 5], tmp / f'round-{i}', cache, fixed, screenshot_dir)
		finally:
			browser.close()

# Real PHP display, SQL query evaluation over synthetic SQLite rows, and actual TabControl/Grid browser test.
# MySQL dialect adaptation is limited to casts, TIMESTAMPDIFF, OCTET_LENGTH and group preview aggregation.
import json
import re
import sys


def sql_bridge():
	import sqlite3
	from datetime import datetime
	db = sqlite3.connect(':memory:')
	db.row_factory = sqlite3.Row
	db.create_function('OCTET_LENGTH', 1, lambda v: len(str(v).encode()) if v is not None else None)
	db.create_function('TIMESTAMPDIFF', 3, lambda unit, a, b: int((datetime.fromisoformat(b) - datetime.fromisoformat(a)).total_seconds()) if a and b else None)
	columns = 'id INTEGER PRIMARY KEY, turn_id TEXT, node_id TEXT, call_id TEXT, call_index INTEGER, chatbot_key TEXT, config_group TEXT, config_name TEXT, user_id INTEGER, user_login TEXT, prompt_text TEXT, meta_json TEXT, tool_name TEXT, label TEXT, iteration INTEGER, status TEXT, arguments_json TEXT, result_json TEXT, error_message TEXT, error_type TEXT, error_code TEXT, created_at TEXT, updated_at TEXT, finished_at TEXT'
	db.execute('CREATE TABLE base3_missionbay_tooluse (' + columns + ')')
	change = False
	for line in sys.stdin:
		try:
			request = json.loads(line)
			if 'seed' in request:
				change = request['change']
				for i in range(1, request['seed'] + 1):
					args = json.dumps({'nested': {'id': i}, 'text': 'arg-' + str(i)})
					result = json.dumps({'result': 'x' * (9 * 1024 * 1024)}) if request['oversize'] and i == 1 else json.dumps({'result': i, 'list': [1, 2]})
					values = (i, 'turn-a' if i <= 600 else 'turn-b', 'node', 'call-' + str(i), i, 'chat', 'group', 'config', 7, 'fixture', 'prompt', '{}', 'tool-a' if i % 2 else 'tool-b', '=1+2' if i == 1 else 'record-' + str(i), 1, 'finished' if i % 2 else 'failed', args, result, '', '', '', '2026-01-01 10:00:00', '2026-01-01 10:00:01', '2026-01-01 10:00:01')
					db.execute('INSERT INTO base3_missionbay_tooluse VALUES (' + ','.join('?' for _ in values) + ')', values)
				rows = []
			else:
				sql = request['sql'].replace('TIMESTAMPDIFF(SECOND,', "TIMESTAMPDIFF('SECOND',")
				sql = re.sub(r' AS (?:UNSIGNED|SIGNED)\)', ' AS INTEGER)', sql).replace(' AS CHAR)', ' AS TEXT)')
				sql = re.sub(r"GROUP_CONCAT\(DISTINCT (t\.`\w+`) ORDER BY t\.`\w+` SEPARATOR ', '\)", r'GROUP_CONCAT(DISTINCT \1)', sql)
				rows = [dict(row) for row in db.execute(sql)]
				if change and 'AS `export_bytes`' in sql:
					db.execute('DELETE FROM base3_missionbay_tooluse WHERE id=1')
			print(json.dumps({'rows': rows}), flush=True)
		except Exception as error:
			print(json.dumps({'error': str(error)}), flush=True)


if '--sql' in sys.argv:
	sql_bridge()
	sys.exit(0)

from pathlib import Path
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright, expect
import csv
import io
import os
import posixpath
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[4]
FIXTURE = Path(__file__).with_name('AgentToolLogExportBrowserFixture.php')


def php(op, lang, data, cache, payload):
	return subprocess.check_output(['php', str(FIXTURE), op, lang, str(data), str(cache)], input=json.dumps(payload), text=True)


def api(data, cache, payload, **options):
	return json.loads(php('json', 'en', data, cache, {'payload': payload, **options}))


def export_request(scope, fields, **options):
	return dict(mode='export', exporter='jsonreportexporter', scope=scope, fields=fields, **options)


def backend(data, cache):
	request = export_request('selected', ['id', 'arguments', 'result', 'label'], selectedRowIds=[1, 601], request={'filters': {'tool_name': 'tool-b'}})
	result = api(data, cache, request, count=601)
	assert result['status'] == 200, result
	rows = json.loads(result['body'])['rows']
	assert [row['id'] for row in rows] == [601, 1] and rows[1]['arguments']['nested']['id'] == 1
	assert all('prompt_text' not in row for row in rows)
	assert len(result['queries']) == 3
	for bad in [dict(request, selectedRowIds=[999]), dict(request, selectedRowIds=[1, 1]), dict(request, fields=['password']), dict(request, exporter='html'), dict(request, scope='bad')]:
		assert api(data, cache, bad, count=2)['status'] == 400
	assert api(data, cache, request, deny=True)['status'] == 403
	filtered = export_request('filtered', ['id'], request={'search': '', 'filters': {'tool_name': 'tool-b'}, 'sort': [{'key': 'id', 'dir': 'asc'}]})
	result = api(data, cache, filtered, count=121)
	assert result['status'] == 200 and [row['id'] for row in json.loads(result['body'])['rows']] == list(range(2, 122, 2)), result
	assert api(data, cache, dict(filtered, request={'filters': {'unknown': 'x'}}))['status'] == 400
	group = export_request('group', ['id'], request={'group': [{'key': 'turn_id', 'dir': 'asc'}], 'groupValues': {'turn_id': 'turn-a'}})
	result = api(data, cache, group, count=601)
	assert result['status'] == 200 and len(json.loads(result['body'])['rows']) == 600
	assert api(data, cache, dict(group, request={'group': [{'key': 'turn_id'}], 'groupValues': {}}))['status'] == 400
	result = api(data, cache, export_request('all', ['result_json']), oversize=True)
	assert result['status'] == 413 and len(result['queries']) == 2, result
	assert api(data, cache, export_request('all', ['id']), change=True)['status'] == 500
	result = api(data, cache, dict(export_request('all', ['id', 'label']), exporter='csvreportexporter'), count=2)
	assert result['status'] == 200 and list(csv.DictReader(io.StringIO(result['body'])))[-1]['Label'] == "'=1+2", result
	print('Backend: selected, full filtered, 600 group records, fields, JSON/CSV, denied, oversize, changed records PASS', flush=True)


def run_round(browser, index, lang, width, dev, reverse, count, data, cache, screenshot_dir):
	text = json.loads(subprocess.check_output(['php','-r','echo json_encode(parse_ini_file($argv[1], false, INI_SCANNER_RAW));',str(ROOT / 'plugin/MissionBay/lang/Administration' / (lang + '.ini'))],text=True))
	(data / 'cnf').mkdir(parents=True)
	(data / 'cnf/settings.json').write_text(json.dumps({'service-llm': {'test-llm': {'name':'Fixture LLM','serviceType':'llm','driver':'openai-chat','model':'fixture-model','enabled':True}}}))
	context = browser.new_context(viewport={'width': width, 'height': 950}, accept_downloads=True)
	page = context.new_page()
	page.set_default_timeout(10000)
	errors, requests = [], []
	page.on('pageerror', lambda error: errors.append(str(error)))
	assets = ROOT / 'plugin/ClientStack/assets'
	grid_dir = ROOT / 'plugin/ClientStack/dev/ModularGrid/src' if dev else assets / 'modulargrid'
	folders = [(grid_dir,'modulargrid')] + [(assets / name,name) for name in ['modulardropdown','modulardialog','chronopicker','jsonlens']]
	try:
		page.set_content('<html lang="' + lang + '"><head></head><body class="embed"><main></main></body></html>')
		styles = [(ROOT / 'plugin/Base3Template/assets/custom/style.css').read_text()] + [re.sub(r'@import[^;]+;','',(folder / 'styles' / (name + '.css')).read_text()) for folder,name in folders]
		if reverse: styles = styles[1:] + styles[:1]
		for css in styles: page.add_style_tag(content=css)
		modules = {}
		for folder,name in folders:
			for file in folder.rglob('*.js'):
				key = name + '/' + file.relative_to(folder).as_posix()
				def replace(match): return match[1] + match[2] + '@fixture/' + posixpath.normpath(posixpath.join(posixpath.dirname(key),match[3])) + match[2]
				modules['@fixture/' + key] = re.sub(r'(\bfrom\s+|\bimport\s*)([\'"])(\.[^\'"\n]+)\2',replace,file.read_text())
		urls = page.evaluate('''sources=>{const imports={}; for(const [id, source] of Object.entries(sources)) imports[id]=URL.createObjectURL(new Blob([source],{type:'text/javascript'})); const map=document.createElement('script'); map.type='importmap'; map.textContent=JSON.stringify({imports}); document.head.append(map); return imports}''',modules)
		def fragment(op, payload=None):
			html = php(op,lang,data,cache,{'count':count, **(payload or {})})
			html = re.sub(r'<link\b[^>]*>','',html)
			for name in ['modulargrid','modulardialog','chronopicker','jsonlens']:
				html = re.sub(r'assets/ClientStack/'+name+r'/index\.js\?t=[a-f0-9]+',urls['@fixture/'+name+'/index.js'],html)
			return html.replace('"?name=', '"https://fixture.invalid/?name=')
		def fixture_fetch(source,url,method,body):
			url = urlparse(url)
			assert url.netloc == 'fixture.invalid',url
			if url.path.startswith('/tabs/'): return [200,fragment(url.path.split('/')[-1])]
			query = parse_qs(url.query)
			if query['name'][0] == 'agenttoollogadmindisplay':
				payload = json.loads(body); requests.append(payload)
				result = json.loads(php('json',lang,data,cache,{'count':count,'payload':payload}))
			else:
				params = {key: values[-1] for key, values in parse_qs(body or '',keep_blank_values=True).items()}; params.update({key:values[-1] for key,values in query.items()})
				result = json.loads(php('llm-json',lang,data,cache,{'count':count,'payload':params}))
			return [result['status'],result['body']]
		page.expose_binding('fixtureFetch',fixture_fetch)
		# Simulate the host storage/network/clipboard boundary only. The actual component and tab lifetime runs unchanged.
		page.evaluate('''()=>{const store=new Map(); Object.defineProperty(window,'sessionStorage',{configurable:true,value:{getItem:k=>store.get(k)??null,setItem:(k,v)=>store.set(k,String(v)),removeItem:k=>store.delete(k)}}); window.copiedRecords=[];window.failClipboard=false;Object.defineProperty(window,'isSecureContext',{configurable:true,value:true}); Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async t=>{if(window.failClipboard)throw new Error('denied');window.copiedRecords.push(t)}}});window.fetch=async(url,o={})=>{if(o.signal?.aborted)throw new DOMException('Aborted','AbortError');const [status,body]=await fixtureFetch(new URL(url,'https://fixture.invalid/').href,o.method||'GET',o.body==null?null:String(o.body));if(o.signal?.aborted)throw new DOMException('Aborted','AbortError');return new Response(body,{status})}}''')
		page.evaluate('''html=>{const t=document.createElement('template');t.innerHTML=html;const scripts=[...t.content.querySelectorAll('script')];for(const s of scripts)s.remove();document.querySelector('main').append(t.content);for(const s of scripts){const script=document.createElement('script');script.textContent=s.textContent;document.querySelector('main').append(script)}}''',fragment('tab',{'active':'llms' if index % 2 else 'logs','ajax':index % 3 != 0}))
		def switch(name):
			page.locator('.base3-tab-control-primary-bar [data-base3-tab-target="'+name+'"]').first.evaluate('(node)=>node.click()')
			expect(page.locator('[data-base3-tab-panel]')).to_have_count(1)
			expect(page.locator('[data-base3-tab-panel]')).to_have_attribute('data-base3-tab-target',name)
		root = page.locator('[data-tool-log-grid]')
		llm = page.locator('.llm-config-admin .mg-table')
		if index % 2:
			expect(llm).to_be_visible(); switch('logs')
		expect(root.locator('.mg-table')).to_be_visible()
		# Await initial server page, not merely the table skeleton.
		page.wait_for_function("document.querySelector('[data-tool-log-output]')?.textContent.length > 0")
		assert root.locator('.mg-layout-root > .mg-zone').evaluate_all('(zones)=>zones.map(z=>z.dataset.zone)') == ['toolbar','filters','footerInfo']
		frame = root.locator('.mg-bulk-actions')
		expect(frame.locator('[role=status]')).to_have_text(text['cs_grid_noSelection'])
		expect(frame.locator('button')).to_have_count(0)
		assert frame.evaluate('(n)=>getComputedStyle(n).borderTopWidth') == '1px'
		assert frame.evaluate('(n)=>n.closest(".mg-zone").dataset.zone') == 'toolbar'
		export = root.locator('.mg-export-button')
		expect(export).to_be_visible()
		assert export.evaluate('(n)=>getComputedStyle(n).backgroundColor') == 'rgb(25, 135, 84)'
		assert export.evaluate('(n)=>n.closest("details").parentElement.lastElementChild===n.closest("details")')
		from ConfigurationOriginGridAssertions import check_control_palette, check_selection_export_flow, check_export_popup_alignment, check_vertical_grid_spacing
		check_control_palette(root, text['reload'])
		check_selection_export_flow(root)
		assert root.locator('thead th').first.get_attribute('data-mg-column-key') == '__mg_selection__'
		rows = root.locator('tbody tr.mg-row')
		if count:
			expect(rows.first).to_be_visible()
			rows.first.locator('.mg-selection-toggle input').check()
			if count>1: rows.nth(1).locator('.mg-selection-toggle input').check()
			expect(frame.locator('button')).to_have_count(2)
			expect(frame.locator('[role=status]')).to_have_text(text['cs_grid_selected']+': '+str(min(count,2)))
			check_selection_export_flow(root)
			if screenshot_dir: page.screenshot(path=str(screenshot_dir/f'{index:02}-selected.png'))
			copy = frame.get_by_role('button',name=text['copy_selected_entries'],exact=True)
			copy.click()
			expect(frame.get_by_role('button',name=text['copied'],exact=True)).to_be_visible()
			expect(copy).to_be_visible(timeout=4000)
			page.wait_for_function('window.copiedRecords.length===1')
			records = json.loads(page.evaluate('window.copiedRecords[0]'))
			assert len(records)==min(count,2) and records[0]['arguments']['nested']['id']==count
			# Selected export independent from visibility or active filters.
			search = root.locator('input[type=search]')
			search.fill('no-matching-record')
			expect(rows).to_have_count(0)
			export.click(); menu=page.locator('.mg-export-menu:visible')
			check_export_popup_alignment(export, menu)
			with page.expect_download() as downloaded: menu.locator('.mg-export-run-button').click()
			assert downloaded.value.suggested_filename=='tool-log.json'
			assert json.loads(Path(downloaded.value.path()).read_text())['rows']==records
			search.fill(''); expect(rows.first).to_be_visible()
			frame.get_by_role('button',name=text['clear_selection'],exact=True).click()
			expect(frame.locator('button')).to_have_count(0)
			rows.first.locator('.mg-row-actions-trigger').click()
			items=page.locator('.mg-row-action-button:visible')
			expect(items.first).to_be_visible(); expect(page.locator('.mg-row-actions-list:visible .mg-menu-section-divider')).to_have_count(0)
			items.filter(has_text=text['copy_to_clipboard']).click()
			page.wait_for_function('window.copiedRecords.length===2')
			assert json.loads(page.evaluate('window.copiedRecords[1]'))['id']==count
			page.evaluate('window.failClipboard=true')
			rows.first.locator('.mg-row-actions-trigger').click(); page.locator('.mg-row-action-button:visible').filter(has_text=text['copy_to_clipboard']).click()
			expect(page.locator('[data-tool-log-output]')).to_contain_text(text['tool_log_clipboard_failed'])
			assert page.evaluate('window.copiedRecords.length')==2
			page.evaluate('window.failClipboard=false')
		# File export works without selection (choose all) and with selected fields.
		export.click(); menu=page.locator('.mg-export-menu:visible')
		check_export_popup_alignment(export, menu)
		menu.locator('.mg-export-tab').filter(has_text=text['export_tab_format']).click(); menu.get_by_text('CSV',exact=True).click()
		menu.locator('.mg-export-tab').filter(has_text=text['export_tab_data']).click(); menu.get_by_text(text['export_scope_all'],exact=True).click()
		menu.locator('.mg-export-tab').filter(has_text=text['export_tab_fields']).click()
		fields=menu.locator('.mg-export-field-list input')
		for i in range(1,fields.count()): fields.nth(i).uncheck()
		with page.expect_download() as downloaded: menu.locator('.mg-export-run-button').click()
		assert downloaded.value.suggested_filename=='tool-log.csv'
		csv_rows=list(csv.DictReader(io.StringIO(Path(downloaded.value.path()).read_text())))
		assert len(csv_rows)==count and all(set(rec)=={text['id']} for rec in csv_rows),csv_rows[:2]
		if count:
			# A grouped result is not a selectable synthetic record. Its existing full group copy remains available.
			root.locator('.agent-tool-log-grouping-dropdown-summary').click()
			group_menu=page.locator('.agent-tool-log-grouping-dropdown-menu:visible')
			expect(group_menu).to_be_visible()
			group_menu.get_by_text(text['turn_id'],exact=True).click()
			expect(rows).to_have_count(1)
			expect(rows.first.locator('.mg-selection-toggle input')).to_have_count(0)
			expect(root.locator('thead .mg-selection-toggle input')).to_be_disabled()
			if group_menu.is_visible(): root.locator('.agent-tool-log-grouping-dropdown-summary').click()
			rows.first.locator('.mg-row-actions-trigger').click()
			page.locator('.mg-row-action-button:visible').filter(has_text=text['copy_to_clipboard']).click()
			page.wait_for_function('window.copiedRecords.length===3')
			assert len(json.loads(page.evaluate('window.copiedRecords[2]'))['records'])==count
		old_root=page.locator('.agent-tool-log-shell').get_attribute('id')
		switch('llms');expect(llm).to_be_visible();expect(root).to_have_count(0)
		check_vertical_grid_spacing(page.locator('.llm-config-admin'))
		switch('logs');expect(root.locator('.mg-table')).to_be_visible()
		assert page.locator('.agent-tool-log-shell').get_attribute('id')!=old_root
		expect(root.locator('.mg-bulk-actions > button')).to_have_count(0)
		assert not errors,errors
		print(f'Round {index:02}: {lang}, {width}px, {"dev" if dev else "assets"}, {count} logs, actual tabs PASS',flush=True)
	finally:
		context.close()


if __name__ == '__main__':
	with tempfile.TemporaryDirectory(prefix='tool-log-export-test-') as tmp:
		tmp=Path(tmp);cache=tmp/'cache';cache.mkdir();backend_data=tmp/'backend';backend_data.mkdir()
		backend(backend_data,cache)
		if '--backend-only' not in sys.argv:
			screenshot_dir=Path(os.environ['LOG_BROWSER_SCREENSHOTS']) if 'LOG_BROWSER_SCREENSHOTS' in os.environ else None
			if screenshot_dir: screenshot_dir.mkdir(parents=True,exist_ok=True)
			with sync_playwright() as pw:
				browser=pw.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
				try:
					for n in map(int,os.environ.get('LOG_BROWSER_ROUNDS','1,2,3,4,5,6,7,8,9,10').split(',')):
						i=n-1;run_round(browser,n,'en' if i%2==0 else 'de',[1440,900,768,390,1280][i%5],i%2==1,i%2==1,[7,121,0,121,1][i%5],tmp/f'round-{i}',cache,screenshot_dir)
				finally: browser.close()

# Actual provider displays, ClassMap and JSON SettingsStore, with real TabControl and ClientStack.
# Only host authorization, browser clipboard and HTTP transport are simulated. No remote provider calls.
from pathlib import Path
from urllib.parse import urlparse, parse_qs
from playwright.sync_api import sync_playwright, expect
from ConfigurationOriginGridAssertions import check_selection_export_flow, check_vertical_grid_spacing, check_export_popup_alignment
import csv
import io
import json
import os
import posixpath
import re
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[4]
FIXTURE = Path(__file__).with_name('ProviderConfigExportBrowserFixture.php')
CATALOGS = ROOT / 'plugin/MissionBay/lang/Administration'
TYPES = {'llms': ('llm', 'openai-chat'), 'embedding': ('embedding', 'openai-embedding'),
	'image': ('image', 'openai-image'), 'search': ('search', 'openai-websearch'), 'stt': ('stt', 'openai-stt'),
	'tts': ('tts', 'openai-tts'), 'vectorstore': ('vectorstore', 'qdrant-vectorstore'),
	'workspace': ('workspace', 'agentsandbox-http'), 'vectorsearch': ('vectorsearch', 'unavailable-fixture-driver'), 'parser': ('parser', 'qualitus-docling-parser')}
TABS = [*TYPES, 'connections']
if os.environ.get('PROVIDER_TABS'):
	TABS = os.environ['PROVIDER_TABS'].split(',')
SECRET = 'never-export-this-secret-1723'


def php(op, lang, data, cache, payload):
	return subprocess.check_output(['php', str(FIXTURE), op, lang, str(data), str(cache)], input=json.dumps(payload), text=True)


def api(op, lang, data, cache, tab, payload, **kw):
	return json.loads(php(op, lang, data, cache, {'tab': tab, 'payload': payload, **kw}))


def labels(lang):
	return json.loads(subprocess.check_output(['php','-r','echo json_encode(parse_ini_file($argv[1],true)["missionbay_admin"], JSON_THROW_ON_ERROR);',str(CATALOGS / (lang + '.ini'))],text=True))


def seed(data, count):
	(data / 'cnf').mkdir(parents=True)
	settings = {}
	settings['connection'] = {f'row-{i:03d}': {'id': f'row-{i:03d}', 'name': f'Record {i:03d}', 'driver': 'http', 'type': 'http',
		'baseUrl': 'https://provider.invalid' + ('?secret=' + SECRET if i == 1 else ''), 'auth': {'type': 'bearer', 'headerName': 'Authorization',
		'secret': {'mode': 'env', 'name': 'FIXTURE_SECRET_REF'} if i == 1 else {'mode': 'fixed', 'value': SECRET}},
		'enabled': i % 2 == 0, 'timeoutSeconds': 60, 'scope': 'global', 'options': {'nested': {'token': SECRET, 'flag': False}}}
		for i in range(count)}
	for tab, (kind, driver) in TYPES.items():
		# Vector-search is an extension slot: no installed vector-search driver in this archive.
		# Existing records with empty options can still be transferred without inventing a driver.
		settings['service-' + kind] = {f'row-{i:03d}': {'id': f'row-{i:03d}', 'name': f'Record {i:03d}', 'serviceType': kind, 'connection': 'row-000', 'driver': driver, 'model': 'fixture-model',
			'enabled': i % 2 == 0, 'options': {} if tab == 'vectorsearch' else {'nested': {'accessToken': SECRET, 'flag': False, 'zero': 0, 'empty': []}}} for i in range(count)}
	(data / 'cnf/settings.json').write_text(json.dumps(settings))
	return settings


def request(scope, fields, **kw):
	return dict(exporter='jsonreportexporter', scope=scope, fields=fields, **kw)


def backend(data, cache):
	settings = seed(data, 121)
	before = (data / 'cnf/settings.json').read_bytes()
	for tab in TABS:
		fields = ['id','options','auth','baseUrl'] if tab == 'connections' else ['id','options','enabled','serviceType']
		payload = request('selected',fields,selectedRowIds=['row-000','row-001','row-120'],request={'search':'missing','filters':{'enabled':'0','status':'disabled'}})
		result = api('export','en',data,cache,tab,payload)
		assert result['status']==200, (tab,result)
		assert SECRET not in result['body'], tab
		rows = json.loads(result['body'])['rows']
		assert [row['id'] for row in rows] == ['row-000','row-001','row-120'], tab
		if tab == 'connections':
			assert rows[0]['auth']['secret']=={'mode':'fixed','configured':True}
			assert rows[1]['auth']['secret']=={'mode':'env','name':'FIXTURE_SECRET_REF'} and rows[1]['baseUrl']=='***REDACTED***'
		elif tab != 'vectorsearch':
			assert rows[0]['options']['nested']=={'accessToken':'***REDACTED***','flag':False,'zero':0,'empty':[]}
		for bad in [dict(payload,selectedRowIds=['absent']),dict(payload,fields=['authSecretConfig']),dict(payload,fields=[]),dict(payload,exporter='html'),dict(payload,scope='bad')]:
			assert api('export','en',data,cache,tab,bad)['status']==400,(tab,bad)
		assert api('export','en',data,cache,tab,payload,deny=True)['status']==403
		assert api('export','en',data,cache,tab,payload,method='GET')['status']==403
		assert api('export','en',data,cache,tab,payload,site='cross-site')['status']==403
		assert api('export','en',data,cache,tab,payload,header='')['status']==403
		filters = {'enabled':'0'} if tab=='connections' else {'status':'disabled'}
		filtered = request('filtered',['id'],request={'search':'Record','sort':'id','direction':'desc','filters':filters})
		result=api('export','en',data,cache,tab,filtered)
		assert result['status']==200 and [row['id'] for row in json.loads(result['body'])['rows']]==[f'row-{i:03d}' for i in reversed(range(1,121,2))],(tab,result)
		result=api('export','en',data,cache,tab,dict(filtered,scope='all',exporter='csvreportexporter'))
		assert result['status']==200 and len(list(csv.DictReader(io.StringIO(result['body']))))==(124 if tab=='connections' else 122 if tab=='vectorstore' else 121),(tab,result)
		print('Backend:',tab,'PASS',flush=True)
	assert (data / 'cnf/settings.json').read_bytes()==before
	# Fixed rows are effective catalog entries, not seeded records.
	def connection_action(payload):
		return json.loads(api('json','en',data,cache,'connections',payload)['body'])
	fixed = connection_action({'action':'list','filters':{'fixed':'1'},'sort':'name'})['data']['connections']
	assert [row['id'] for row in fixed]==['base3_qdrant_connection','mistral_connection','openai_connection']
	assert all(row['fixed'] and row['editable'] and not row['enabled'] and not row['authSecretConfigured'] for row in fixed)
	assert connection_action({'action':'list','filters':{'fixed':'0'}})['data']['total']==121
	assert connection_action({'action':'list','sort':'fixed','direction':'desc'})['data']['connections'][0]['fixed']
	assert connection_action({'action':'remove','id':'openai_connection'})['status']=='error'
	fixed_save = {'action':'save','creating':True,'id':'openai_connection','name':'OpenAI','driver':'http','type':'http','baseUrl':'https://api.openai.com','authType':'bearer','authHeaderName':'Authorization','secretConfig':json.dumps({'mode':'fixed','value':SECRET}),'timeoutSeconds':60,'scope':'global','enabled':True,'options':'{}'}
	assert connection_action(fixed_save)['status']=='error'
	assert connection_action(dict(fixed_save,creating=False,name='Renamed'))['status']=='error'
	assert (data / 'cnf/settings.json').read_bytes()==before
	result = connection_action(dict(fixed_save,creating=False))
	assert result['status']=='ok' and SECRET not in json.dumps(result)
	assert connection_action({'action':'list','filters':{'fixed':'1'},'search':'OpenAI'})['data']['connections'][0]['authSecretConfigured']
	assert connection_action({'action':'remove','id':'openai_connection'})['status']=='error'
	(data / 'cnf/settings.json').write_bytes(before)
	def vector_action(payload):
		return json.loads(api('json','en',data,cache,'vectorstore',payload)['body'])
	fixed_vectors = vector_action({'action':'list','page':1,'filters':{'fixed':'1'}})['data']['vectorstores']
	assert len(fixed_vectors)==1
	v=fixed_vectors[0]
	assert v['id']=='base3_qdrant_vectorstore' and v['fixed'] and v['editable'] and v['enabled'] and not v['connectionEnabled']
	assert v['connection']=='base3_qdrant_connection' and v['options']=={'createPayloadIndexes':True,'timeoutSeconds':90,'connectTimeoutSeconds':20}
	assert vector_action({'action':'list','page':1,'filters':{'status':'connection_off'}})['data']['total']==1
	assert vector_action({'action':'remove','id':v['id']})['status']=='error'
	fixed_vector_save={'action':'save','creating':True,'id':v['id'],'name':v['name'],'connection':v['connection'],'driver':v['driver'],'model':v['model'],'enabled':True,'options':'{}','createPayloadIndexes':'1','timeoutSeconds':'90','connectTimeoutSeconds':'20'}
	assert vector_action(fixed_vector_save)['status']=='error'
	assert vector_action(dict(fixed_vector_save,creating=False,name='Renamed'))['status']=='error'
	assert (data / 'cnf/settings.json').read_bytes()==before
	assert vector_action(dict(fixed_vector_save,creating=False))['status']=='ok'
	assert vector_action({'action':'list','page':1,'filters':{'status':'connection_off'}})['data']['total']==1
	fixed_qdrant_save=dict(fixed_save,creating=False,id='base3_qdrant_connection',name='BASE3 Qdrant',baseUrl='https://qdrant.base3.de',authType='api-key',authHeaderName='X-API-Key')
	assert connection_action(fixed_qdrant_save)['status']=='ok'
	assert vector_action({'action':'list','page':1,'filters':{'fixed':'1'}})['data']['vectorstores'][0]['connectionEnabled']
	assert connection_action(dict(fixed_qdrant_save,enabled=False))['status']=='ok'
	v=vector_action({'action':'list','page':1,'filters':{'fixed':'1'}})['data']['vectorstores'][0]
	assert v['enabled'] and not v['connectionEnabled']
	assert json.loads((data / 'cnf/settings.json').read_text())['service-vectorstore'][v['id']]['enabled'] is True
	(data / 'cnf/settings.json').write_bytes(before)
	settings['service-vectorsearch']['row-000']['options']={'unknown':'cannot verify schema'}
	(data / 'cnf/settings.json').write_text(json.dumps(settings))
	assert api('export','en',data,cache,'vectorsearch',request('selected',['options'],selectedRowIds=['row-000']))['status']==400


def run_round(browser,index,lang,width,dev,reverse,initial_ajax,count,data,cache,screens):
	seed(data,count)
	text=labels(lang)
	names={value:key for key,value in json.loads(php('names',lang,data,cache,{})).items()}
	context=browser.new_context(viewport={'width':width,'height':950},accept_downloads=True)
	page=context.new_page()
	page.set_default_timeout(12000)
	errors=[]
	requests=[]
	page.on('pageerror',lambda error: errors.append(str(error)))
	assets=ROOT/'plugin/ClientStack/assets'
	grid=ROOT/'plugin/ClientStack/dev/ModularGrid/src' if dev else assets/'modulargrid'
	page.set_content('<html lang="'+lang+'"><head></head><body class="embed"><main></main></body></html>')
	styles=[(ROOT/'plugin/Base3Template/assets/custom/style.css').read_text(),(assets/'modulardropdown/styles/modulardropdown.css').read_text(),re.sub(r'@import[^;]+;','',(grid/'styles/modulargrid.css').read_text()),(assets/'modulardialog/styles/modulardialog.css').read_text()]
	if reverse: styles=styles[1:]+styles[:1]
	for style in styles: page.add_style_tag(content=style)
	modules={}
	for folder,name in [(grid,'modulargrid'),(assets/'modulardialog','modulardialog'),(assets/'modulardropdown','modulardropdown')]:
		for file in folder.rglob('*.js'):
			key=name+'/'+file.relative_to(folder).as_posix()
			def replace(match): return match[1]+match[2]+'@fixture/'+posixpath.normpath(posixpath.join(posixpath.dirname(key),match[3]))+match[2]
			modules['@fixture/'+key]=re.sub(r'(\bfrom\s+|\bimport\s*)([\'"])(\.[^\'"\n]+)\2',replace,file.read_text())
	urls=page.evaluate('''sources=>{const imports={};for(const [id,source] of Object.entries(sources))imports[id]=URL.createObjectURL(new Blob([source],{type:'text/javascript'}));const map=document.createElement('script');map.type='importmap';map.textContent=JSON.stringify({imports});document.head.append(map);return imports;}''',modules)
	def fragment(op,payload):
		html=php(op,lang,data,cache,payload)
		html=re.sub(r'<link\b[^>]*>','',html)
		for name in ['modulargrid','modulardialog']:
			# AssetResolver emits host/script-directory prefixes as part of the full URL.
			# Replace the entire quoted URL, not a trailing substring.
			html=re.sub(r"""(?<=["'])[^"'\s]*assets/ClientStack/"""+name+r'/index\.js\?t=[a-f0-9]+',lambda _:urls['@fixture/'+name+'/index.js'],html)
		return html.replace('"?name=','"https://fixture.invalid/?name=')
	def fetch(source,url,method,body):
		url=urlparse(url)
		if url.path.startswith('/tabs/'):
			tab=url.path.split('/')[-1]
			return [200,'<h3>Other</h3>' if tab=='other' else fragment('fragment',{'tab':tab})]
		query=parse_qs(url.query)
		tab=names[query['name'][0]]
		if query.get('out')==['export']:
			payload=json.loads(body); op='export'
		elif method=='POST':
			# Existing service editor mutations use form encoding; Connections uses JSON.
			payload=json.loads(body) if tab=='connections' else {k:v[-1] for k,v in parse_qs(body or '',keep_blank_values=True).items()};op='json'
		else:
			# AjaxAdapter form payload carries PHP-style filters[...].
			params={k:v[-1] for k,v in parse_qs(body or '',keep_blank_values=True).items()}
			params.update({k:v[-1] for k,v in query.items()})
			payload={}; filters={}
			for key,value in params.items():
				if key.startswith('filters['): filters[key[8:-1]]=value
				else: payload[key]=value
			payload['filters']=filters;op='json'
		requests.append((tab,op,payload))
		result=api(op,lang,data,cache,tab,payload,method=method)
		return [result['status'],result['body']]
	page.expose_binding('fixtureFetch',fetch)
	page.evaluate('''()=>{window.copiedRecords=[];window.failClipboard=false;Object.defineProperty(window,'isSecureContext',{configurable:true,value:true});Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async t=>{if(window.failClipboard)throw new Error('denied');window.copiedRecords.push(t)}}});window.fetch=async(url,o={})=>{if(o.signal?.aborted)throw new DOMException('Aborted','AbortError');const [status,body]=await fixtureFetch(new URL(url,'https://fixture.invalid/').href,o.method||'GET',o.body==null?null:String(o.body));if(o.signal?.aborted)throw new DOMException('Aborted','AbortError');return new Response(body,{status})}}''')
	try:
		page.evaluate('''html=>{const t=document.createElement('template');t.innerHTML=html;const scripts=[...t.content.querySelectorAll('script')];for(const s of scripts)s.remove();document.querySelector('main').append(t.content);for(const source of scripts){const script=document.createElement('script');script.textContent=source.textContent;document.querySelector('main').append(script)}}''',fragment('tab',{'active':'llms','ajax':initial_ajax}))
		panel=page.locator('[data-base3-tab-panel]')
		def switch(tab):
			if panel.count()==1 and panel.get_attribute('data-base3-tab-target')==tab: return
			bar=page.locator('.base3-tab-control-secondary-bar[data-base3-tab-group="provider"]') if tab!='other' else page.locator('.base3-tab-control-primary-bar')
			link=bar.locator(f'[data-base3-tab-target="{tab}"]:visible')
			if link.count()==0: bar.locator('.base3-tab-control-overflow-toggle:visible').click()
			bar.locator(f'[data-base3-tab-target="{tab}"]:visible').first.click()
			expect(panel).to_have_count(1)
			expect(panel).to_have_attribute('data-base3-tab-target',tab)
			expect(page.locator('[data-base3-tab-control]')).to_have_attribute('aria-busy','false')
		for tab in TABS:
			row_count = count + (3 if tab == 'connections' else 1 if tab == 'vectorstore' else 0)
			switch(tab)
			root=panel.locator('.service-config-admin, .connection-config-admin')
			try:expect(root.locator('.mg-table')).to_be_visible()
			except AssertionError:
				print('INITIALIZATION',tab,root.inner_text(),errors,requests[-3:],flush=True)
				raise
			rows=root.locator('tbody tr.mg-row')
			expect(rows).to_have_count(min(row_count,50))
			if tab=='workspace' and index==1 and count>0:
				root.get_by_role('button',name=text['new_workspace'],exact=True).click()
				form=page.locator('.workspace-config-form')
				field=lambda name:form.locator(f'[name="{name}"]')
				expect(form).to_be_visible()
				field('id').fill('workspace-browser-created')
				field('name').fill('Browser workspace')
				field('connection').select_option('row-000')
				field('driver').select_option('agentsandbox-http')
				expect(field('model')).to_have_value('agentsandbox-v1')
				expect(field('maxTransferBytes')).to_have_value('2147483648')
				field('maxTransferBytes').fill('4096')
				page.locator('[data-md-button=save]').click()
				expect(form).not_to_be_visible()
				added=rows.filter(has_text='workspace-browser-created')
				expect(added).to_have_count(1)
				added.locator('.mg-row-actions-trigger').click()
				page.locator('.mg-row-action-button:visible').filter(has_text=text['edit']).click()
				expect(field('id')).not_to_be_editable()
				expect(field('maxTransferBytes')).to_have_value('4096')
				field('name').fill('Browser workspace changed')
				page.locator('[data-md-button=save]').click()
				expect(form).not_to_be_visible()
				expect(added).to_contain_text('Browser workspace changed')
				added.locator('.mg-row-actions-trigger').click()
				page.locator('.mg-row-action-button:visible').filter(has_text=text['delete_workspace']).click()
				page.locator('[data-md-button=delete]').click()
				expect(added).to_have_count(0)
				expect(rows).to_have_count(min(row_count,50))
				print('Workspace browser create/edit/delete PASS',flush=True)
			assert root.locator('.mg-layout-root > .mg-zone').evaluate_all('(zones)=>zones.map(z=>z.dataset.zone)')==['toolbar','filters','footerInfo']
			check_vertical_grid_spacing(root)
			frame=root.locator('.mg-bulk-actions')
			expect(frame.locator('[role=status]')).to_have_text(text['cs_grid_noSelection'])
			expect(frame.locator('button')).to_have_count(0)
			assert frame.locator('[role=status]').evaluate('e=>getComputedStyle(e).color')=='rgb(102, 102, 102)'
			check_selection_export_flow(root)
			assert root.locator('thead th').first.get_attribute('data-mg-column-key')=='__mg_selection__'
			export=root.locator('.mg-export-button')
			trigger=root.locator('.mg-header-menu-trigger').first
			trigger.click()
			menu=page.locator('.mg-header-menu-dropdown:visible')
			expect(menu).to_be_visible()
			expect(menu.locator('.mg-header-menu-title')).to_have_count(0)
			expect(menu.locator('.mg-header-menu-section-title').first).to_be_visible()
			trigger.click()
			if row_count:
				assert rows.first.locator('td').nth(1).locator('.mg-cell-label svg').count()==1
				rows.first.locator('.mg-selection-toggle input').check()
				if row_count>1: rows.nth(1).locator('.mg-selection-toggle input').check()
				header_checkbox=root.locator('thead .mg-selection-toggle input')
				expect(header_checkbox).to_have_attribute('aria-checked','true' if row_count<=2 else 'mixed')
				assert header_checkbox.evaluate('e=>e.indeterminate')==(row_count>2)
				copy=frame.get_by_role('button',name=text['copy_selected_entries'],exact=True)
				expect(copy).to_be_enabled()
				assert copy.evaluate('e=>getComputedStyle(e).color')==root.get_by_role('button',name=text['reload'],exact=True).evaluate('e=>getComputedStyle(e).color')
				check_selection_export_flow(root)
				before=page.evaluate('window.copiedRecords.length')
				copy.click()
				confirm=frame.get_by_role('button',name=text['copied'],exact=True)
				expect(confirm).to_be_visible()
				assert confirm.locator('svg').count()==1
				assert page.evaluate('window.copiedRecords.length')==before+1
				clipboard=json.loads(page.evaluate('window.copiedRecords.at(-1)'))
				assert len(clipboard)==min(row_count,2) and all(SECRET not in json.dumps(row) for row in clipboard)
				# The selection survives a filter that hides all selected rows.
				search=root.locator('input[type=search]');search.fill('no-matching-record')
				expect(rows).to_have_count(0)
				export.click(); popup=page.locator('.mg-export-menu:visible');check_export_popup_alignment(export,popup)
				with page.expect_download() as downloaded: popup.locator('.mg-export-run-button').click()
				assert json.loads(Path(downloaded.value.path()).read_text())['rows']==clipboard
				if popup.is_visible(): export.click()
				search.fill('');expect(rows.first).to_be_visible()
				expect(copy).to_be_visible(timeout=5000)
				page.evaluate('window.failClipboard=true')
				copy.click()
				expect(root.locator('[data-status]')).to_contain_text(text['preset_export_clipboard_failed'])
				expect(confirm).to_have_count(0)
				assert page.evaluate('window.copiedRecords.length')==before+1
				page.evaluate('window.failClipboard=false')
				frame.get_by_role('button',name=text['clear_selection'],exact=True).click()
				expect(frame.locator('button')).to_have_count(0)
				header_checkbox=root.locator('thead .mg-selection-toggle input')
				expect(header_checkbox).not_to_be_checked()
				assert not header_checkbox.evaluate('e=>e.indeterminate')
				expect(header_checkbox).to_have_attribute('aria-checked','false')
				rows.first.locator('.mg-row-actions-trigger').click()
				separator=page.locator('.mg-row-actions-list:visible .mg-menu-section-divider[role=separator]')
				expect(separator).to_have_count(1)
				if tab in ['connections', 'vectorstore']:
					expect(page.locator('.mg-row-action-button:visible').filter(has_text=text['delete_connection' if tab=='connections' else 'delete_vector_store'])).to_have_count(0)
				assert separator.bounding_box()['height']==1
				page.locator('.mg-row-action-button:visible').filter(has_text=text['copy_to_clipboard']).click()
				page.wait_for_function(f'window.copiedRecords.length === {before+2}')
				assert json.loads(page.evaluate('window.copiedRecords.at(-1)'))['id']==('base3_qdrant_connection' if tab=='connections' else 'base3_qdrant_vectorstore' if tab=='vectorstore' else 'row-000')
			export.click();popup=page.locator('.mg-export-menu:visible')
			popup.locator('.mg-export-tab').filter(has_text=text['export_tab_format']).click();popup.get_by_text('CSV',exact=True).click()
			popup.locator('.mg-export-tab').filter(has_text=text['export_tab_data']).click();popup.get_by_text(text['export_scope_all'],exact=True).click()
			popup.locator('.mg-export-tab').filter(has_text=text['export_tab_fields']).click()
			fields=popup.locator('.mg-export-field-list input')
			for i in range(1,fields.count()):fields.nth(i).uncheck()
			with page.expect_download() as downloaded:popup.locator('.mg-export-run-button').click()
			assert len(list(csv.DictReader(io.StringIO(Path(downloaded.value.path()).read_text()))))==row_count
			if popup.is_visible():export.click()
			if screens and index==1 and tab in ['llms','connections']: page.screenshot(path=str(screens/f'{index:02}-{tab}.png'))
			# Keep existing reload and re-entry, with no inherited selection from another tab.
			root.get_by_role('button',name=text['reload'],exact=True).click()
			expect(rows).to_have_count(min(row_count,50))
			assert not errors,errors
			print(f'Round {index} {lang} {width} {tab} PASS',flush=True)
		switch('other')
		expect(page.locator('.mg-bulk-actions')).to_have_count(0)
		page.locator('.base3-tab-control-primary-bar [data-base3-tab-target="llms"]').click()
		expect(panel).to_have_attribute('data-base3-tab-target','llms')
		expect(panel.locator('.mg-bulk-actions [role=status]')).to_have_text(text['cs_grid_noSelection'])
		assert not errors,errors
	finally:context.close()


if __name__=='__main__':
	with tempfile.TemporaryDirectory() as temp:
		base=Path(temp);cache=base/'cache';cache.mkdir()
		if os.environ.get('PROVIDER_SKIP_BACKEND')!='1': backend(base/'backend',cache)
		if os.environ.get('PROVIDER_BACKEND_ONLY')=='1':raise SystemExit(0)
		for catalog in CATALOGS.glob('*.ini'):
			assert all(labels(catalog.stem)[k].strip() for k in ['copied','copy_selected_entries','clear_selection','copy_to_clipboard','preset_export_clipboard_failed','cs_grid_noSelection','export_tab_format','export_tab_data','export_tab_fields','options_json','auth','scope','base_url','timeout_seconds'])
		screens=Path(os.environ['PROVIDER_SCREENSHOTS']) if 'PROVIDER_SCREENSHOTS' in os.environ else None
		if screens:screens.mkdir(parents=True,exist_ok=True)
		rounds=[('de',1440,False,False,True,3),('en',1440,True,True,False,3),('de',900,True,False,True,1),('en',900,False,True,False,1),('de',768,False,True,True,0),('en',768,True,False,False,0),('de',390,True,True,True,121),('en',390,False,False,False,121),('de',1280,True,False,False,3),('en',1280,False,True,True,3)]
		selected={int(x) for x in os.environ.get('PROVIDER_ROUNDS',','.join(str(i) for i in range(1,11))).split(',')}
		with sync_playwright() as pw:
			browser=pw.chromium.launch(executable_path=os.environ.get('CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox','--disable-dev-shm-usage'])
			try:
				for index,args in enumerate(rounds,1):
					if index in selected:run_round(browser,index,*args,base/f'round-{index}',cache,screens)
			finally:browser.close()

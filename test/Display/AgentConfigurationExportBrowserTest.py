# Actual agent displays, ClassMap and JSON SettingsStore, with real TabControl and ClientStack.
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
FIXTURE = Path(__file__).with_name('AgentOrchestratorProfileAdminBrowserFixture.php')
CATALOGS = ROOT / 'plugin/MissionBay/lang/Administration'
TABS = ['agents-list', 'composition-list', 'orchestrators', 'tool-profiles', 'memory-profiles', 'context-profiles']
SECRET = 'never-export-this-secret-1723'

def php(op, lang, data, cache, payload):
	return subprocess.check_output(['php', str(FIXTURE), op, lang, str(data), str(cache)], input=json.dumps(payload), text=True)


def api(op, lang, data, cache, tab, payload, **kw):
	return json.loads(php(op, lang, data, cache, {'tab': tab, 'payload': payload, **kw}))


def labels(lang):
	return json.loads(subprocess.check_output(['php','-r','echo json_encode(parse_ini_file($argv[1],true)["missionbay_admin"], JSON_THROW_ON_ERROR);',str(CATALOGS / (lang + '.ini'))],text=True))


def seed(data, count):
	(data / 'cnf').mkdir(parents=True, exist_ok=True)
	settings = {'service-llm': {'test-llm': {'name':'Fixture LLM','serviceType':'llm','driver':'openai-chat','model':'fixture-model','enabled':True}}}
	for group in ['agent','agent-orchestrator-profile','tool-profile','agent-memory-profile','agent-context-profile']:
		settings[group] = {f'row-{i:03d}': {'id':f'row-{i:03d}', 'label':f'Record {i:03d}', 'enabled':i%2==0} for i in range(count)}
	for row in settings['agent'].values():
		row.update({'accessToken':SECRET,'tool_approval_grants':[{'actor':'fixture','tool':'fixture'}]})
	for row in settings['tool-profile'].values():row.update({'token':SECRET,'type':'mcp','tools':[]})
	for row in settings['agent-memory-profile'].values():row['memories']=[]
	for row in settings['agent-context-profile'].values():row['contexts']=[]
	(data / 'cnf/settings.json').write_text(json.dumps(settings))


def request(scope, fields, **kw):
	return dict(exporter='jsonreportexporter', scope=scope, fields=fields, **kw)


def id_key(tab):return 'agent_id' if tab=='composition-list' else 'id'


def list_page(lang,data,cache,tab,**kw):
	result=api('agent-transfer-json',lang,data,cache,tab,dict(mode='page',page=1,pageSize=50,**kw))
	assert result['status']==200,(tab,result)
	payload=json.loads(result['body'])
	assert payload['ok'],(tab,payload)
	return payload


def backend(data, cache):
	seed(data,121)
	before=(data/'cnf/settings.json').read_bytes()
	for tab in TABS:
		key=id_key(tab)
		fields=[key,'label','enabled']
		fields+= {'agents-list':['settings'],'composition-list':['status','status_detail'],'orchestrators':['capability_selection','optional_stages','model_decision'],'tool-profiles':['token_configured','tools'],'memory-profiles':['memories'],'context-profiles':['contexts']}[tab]
		payload=request('selected',fields,selectedRowIds=['row-000','row-001','row-120'],request={'search':'missing','filters':{'enabled':'0'}})
		result=api('export','en',data,cache,tab,payload)
		assert result['status']==200,(tab,result)
		assert SECRET not in result['body'],tab
		rows=json.loads(result['body'])['rows']
		assert {row[key] for row in rows}=={'row-000','row-001','row-120'},(tab,rows)
		if tab=='agents-list':assert all('tool_approval_grants' not in row['settings'] for row in rows)
		if tab=='tool-profiles':assert all(row['token_configured'] and 'token' not in row for row in rows)
		if tab=='orchestrators':assert all(isinstance(row['capability_selection'],dict) and isinstance(row['model_decision'],dict) for row in rows)
		for bad in [dict(payload,selectedRowIds=['absent']),dict(payload,fields=['token']),dict(payload,fields=[]),dict(payload,exporter='html'),dict(payload,scope='bad')]:
			assert api('export','en',data,cache,tab,bad)['status']==400,(tab,bad)
		for kw in [dict(deny=True),dict(method='GET'),dict(site='cross-site'),dict(header='')]:
			assert api('export','en',data,cache,tab,payload,**kw)['status']==403,(tab,kw)
		filtered=request('filtered',[key],request={'search':'Record','sort':[{'key':'label','dir':'desc'}],'filters':{}})
		result=api('export','en',data,cache,tab,filtered)
		assert result['status']==200 and [row[key] for row in json.loads(result['body'])['rows']]==[f'row-{i:03d}' for i in reversed(range(121))],(tab,result)
		result=api('export','en',data,cache,tab,dict(filtered,scope='all',exporter='csvreportexporter'))
		assert result['status']==200 and len(list(csv.DictReader(io.StringIO(result['body']))))==list_page('en',data,cache,tab)['total'],(tab,result)
		print('Backend:',tab,'PASS',flush=True)
	assert (data/'cnf/settings.json').read_bytes()==before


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
		for name in ['modulargrid','modulardialog']: html=re.sub(r'assets/ClientStack/'+name+r'/index\.js\?t=[a-f0-9]+',urls['@fixture/'+name+'/index.js'],html)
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
			payload=json.loads(body);op='agent-transfer-json'
		else:
			# AjaxAdapter form payload carries PHP-style filters[...].
			params={k:v[-1] for k,v in parse_qs(body or '',keep_blank_values=True).items()}
			params.update({k:v[-1] for k,v in query.items()})
			payload={}; filters={}
			for key,value in params.items():
				if key.startswith('filters['): filters[key[8:-1]]=value
				else: payload[key]=value
			payload['filters']=filters;op='agent-transfer-json'
		requests.append((tab,op,payload))
		result=api(op,lang,data,cache,tab,payload,method=method)
		return [result['status'],result['body']]
	page.expose_binding('fixtureFetch',fetch)
	page.evaluate('''()=>{window.copiedRecords=[];window.failClipboard=false;Object.defineProperty(window,'isSecureContext',{configurable:true,value:true});Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async t=>{if(window.failClipboard)throw new Error('denied');window.copiedRecords.push(t)}}});window.fetch=async(url,o={})=>{if(o.signal?.aborted)throw new DOMException('Aborted','AbortError');const target=new URL(url,'https://fixture.invalid/');const [status,body]=await fixtureFetch(target.href,o.method||'GET',o.body==null?null:String(o.body));if(window.holdExport&&target.searchParams.get('out')==='export'){window.holdExport=false;await new Promise(resolve=>window.releaseExport=resolve)}if(o.signal?.aborted)throw new DOMException('Aborted','AbortError');return new Response(body,{status})}}''')
	try:
		page.evaluate('''html=>{const t=document.createElement('template');t.innerHTML=html;const scripts=[...t.content.querySelectorAll('script')];for(const s of scripts)s.remove();document.querySelector('main').append(t.content);for(const source of scripts){const script=document.createElement('script');script.textContent=source.textContent;document.querySelector('main').append(script)}}''',fragment('tab',{'active':'llms','ajax':initial_ajax}))
		panel=page.locator('[data-base3-tab-panel]')
		def switch(tab):
			if panel.count()==1 and panel.get_attribute('data-base3-tab-target')==tab: return
			bar=page.locator('.base3-tab-control-secondary-bar[data-base3-tab-group="agents"]')
			if tab=='llms':bar=page.locator('.base3-tab-control-primary-bar')
			elif not bar.is_visible():
				page.locator('.base3-tab-control-primary-bar [data-base3-tab-target="orchestrators"]').click()
				if tab=='orchestrators':
					expect(panel).to_have_attribute('data-base3-tab-target',tab)
					return
			link=bar.locator(f'[data-base3-tab-target="{tab}"]:visible')
			if link.count()==0: bar.locator('.base3-tab-control-overflow-toggle:visible').click()
			bar.locator(f'[data-base3-tab-target="{tab}"]:visible').first.click()
			expect(panel).to_have_count(1)
			expect(panel).to_have_attribute('data-base3-tab-target',tab)
			expect(page.locator('[data-base3-tab-control]')).to_have_attribute('aria-busy','false')
		for tab in TABS:
			switch(tab)
			root=panel
			total=list_page(lang,data,cache,tab)['total']
			try:expect(root.locator('.mg-table')).to_be_visible()
			except AssertionError:
				print('INITIALIZATION',tab,root.inner_text(),errors,requests[-3:],flush=True)
				raise
			rows=root.locator('tbody tr.mg-row')
			expect(rows).to_have_count(min(total,50))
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
			if total:
				assert rows.first.locator('td').nth(1).locator('.mg-cell-label svg').count()==1
				rows.first.locator('.mg-selection-toggle input').check()
				if total>1: rows.nth(1).locator('.mg-selection-toggle input').check()
				header_checkbox=root.locator('thead .mg-selection-toggle input')
				expect(header_checkbox).to_have_attribute('aria-checked','true' if total<=2 else 'mixed')
				assert header_checkbox.evaluate('e=>e.indeterminate')==(total>2)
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
				assert len(clipboard)==min(total,2) and all(SECRET not in json.dumps(row) for row in clipboard)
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
				expect(root.locator('.mg-action-status')).to_contain_text(text['preset_export_clipboard_failed'])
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
				expect(separator).to_have_count(0 if tab=='composition-list' else 1)
				if tab!='composition-list':assert separator.bounding_box()['height']==1
				page.locator('.mg-row-action-button:visible').filter(has_text=text['copy_to_clipboard']).click()
				page.wait_for_function(f'window.copiedRecords.length === {before+2}')
				assert json.loads(page.evaluate('window.copiedRecords.at(-1)'))[id_key(tab)] in {row[id_key(tab)] for row in clipboard}
			export.click();popup=page.locator('.mg-export-menu:visible')
			popup.locator('.mg-export-tab').filter(has_text=text['export_tab_format']).click();popup.get_by_text('CSV',exact=True).click()
			popup.locator('.mg-export-tab').filter(has_text=text['export_tab_data']).click();popup.get_by_text(text['export_scope_all'],exact=True).click()
			popup.locator('.mg-export-tab').filter(has_text=text['export_tab_fields']).click()
			fields=popup.locator('.mg-export-field-list input')
			for i in range(1,fields.count()):fields.nth(i).uncheck()
			with page.expect_download() as downloaded:popup.locator('.mg-export-run-button').click()
			assert len(list(csv.DictReader(io.StringIO(Path(downloaded.value.path()).read_text()))))==total
			if popup.is_visible():export.click()
			if screens and index==1: page.screenshot(path=str(screens/f'{index:02}-{tab}.png'))
			# Keep existing reload and re-entry, with no inherited selection from another tab.
			root.get_by_role('button',name=text['reload'],exact=True).click()
			expect(rows).to_have_count(min(total,50))
			# Exercise real TabControl teardown while a successful export response is held.
			before=page.evaluate('window.copiedRecords.length')
			if total:
				rows.first.locator('.mg-selection-toggle input').check()
				page.evaluate('window.holdExport=true')
				frame.get_by_role('button',name=text['copy_selected_entries'],exact=True).click()
				page.wait_for_function('typeof window.releaseExport === "function"')
			switch('llms')
			expect(panel.locator('.mg-bulk-actions [role=status]')).to_have_text(text['cs_grid_noSelection'])
			if total:
				page.evaluate('()=>{const release=window.releaseExport;delete window.releaseExport;release()}')
			switch(tab)
			expect(panel.locator('.mg-bulk-actions [role=status]')).to_have_text(text['cs_grid_noSelection'])
			expect(panel.locator('.mg-bulk-actions')).to_have_count(1)
			expect(panel.locator('tbody tr.mg-row')).to_have_count(min(total,50))
			assert page.evaluate('window.copiedRecords.length')==before
			assert not errors,errors
			print(f'Round {index} {lang} {width} {tab} PASS',flush=True)
		switch('llms')
		expect(panel).to_have_attribute('data-base3-tab-target','llms')
		expect(panel.locator('.mg-bulk-actions [role=status]')).to_have_text(text['cs_grid_noSelection'])
		assert not errors,errors
	finally:context.close()


if __name__=='__main__':
	with tempfile.TemporaryDirectory() as temp:
		base=Path(temp);cache=base/'cache';cache.mkdir()
		if os.environ.get('AGENTS_EXPORT_SKIP_BACKEND')!='1': backend(base/'backend',cache)
		if os.environ.get('AGENTS_EXPORT_BACKEND_ONLY')=='1':raise SystemExit(0)
		for catalog in CATALOGS.glob('*.ini'):
			assert all(labels(catalog.stem)[k].strip() for k in ['copied','copy_selected_entries','clear_selection','copy_to_clipboard','preset_export_clipboard_failed','cs_grid_noSelection','export_tab_format','export_tab_data','export_tab_fields','export_expert_overrides','export_status_detail','export_fixed_bearer_enabled','export_credential_enabled','export_token_configured'])
		screens=Path(os.environ['AGENTS_EXPORT_SCREENSHOTS']) if 'AGENTS_EXPORT_SCREENSHOTS' in os.environ else None
		if screens:screens.mkdir(parents=True,exist_ok=True)
		rounds=[('de',1440,False,False,True,3),('en',1440,True,True,False,3),('de',900,True,False,True,1),('en',900,False,True,False,1),('de',768,False,True,True,0),('en',768,True,False,False,0),('de',390,True,True,True,121),('en',390,False,False,False,121),('de',1280,True,False,False,3),('en',1280,False,True,True,3)]
		selected={int(x) for x in os.environ.get('AGENTS_EXPORT_ROUNDS',','.join(str(i) for i in range(1,11))).split(',')}
		with sync_playwright() as pw:
			browser=pw.chromium.launch(executable_path=os.environ.get('CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox','--disable-dev-shm-usage'])
			try:
				for index,args in enumerate(rounds,1):
					if index in selected:run_round(browser,index,*args,base/f'round-{index}',cache,screens)
			finally:browser.close()

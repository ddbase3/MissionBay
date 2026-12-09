# Browser regression: render the actual PHP template and ClientStack modules with a simulated backend.
# Run: python test/Display/RetrievalCollectionAdminGridTest.py (requires Playwright, Chromium and PHP).
from pathlib import Path
from playwright.sync_api import sync_playwright
import subprocess, json, re, base64, os, shutil
r = Path(__file__).resolve().parents[2]
assets = Path(os.environ.get('CLIENTSTACK_ASSETS', r.parent / 'ClientStack/assets')).resolve()
chromium = os.environ.get('CHROMIUM', shutil.which('chromium') or 'chromium')
html=subprocess.check_output(['php','-r',r'''class Fixture { public array $_; public function loadBricks($name) {} public function run($template,$lang){$this->_=['bricks'=>parse_ini_file($lang,true,INI_SCANNER_RAW),'service'=>'https://test.invalid/endpoint','resolve'=>fn($src)=>'/assets/'.substr($src,strlen('plugin/ClientStack/assets/'))];require $template;}} (new Fixture())->run($argv[1],$argv[2]);''',str(r/'tpl/Display/RetrievalCollectionAdminDisplay.php'),str(r/'lang/Administration/en.ini')],text=True)
# Simulate host substitution of single-brace unknown names in scripts only.
html=re.sub(r'(<script>)(.*?)(</script>)',lambda m:m[1]+re.sub(r'\{\s*[A-Za-z0-9_.-]+\s*\}','',m[2])+m[3],html,flags=re.S)
options = [{'id': 'vector', 'name': 'Qdrant'}]
base = {'definition': 'default', 'vector_store_service': 'vector', 'embedding_service': 'embed', 'dimensions': 1536, 'configuration_state': 'configured'}
expected = {'index_schema': {'dense': {'size': 1536}}, 'expected_payload_schema': {'tags': {'type': 'keyword', 'index': True}}}
actual = {**expected, 'exists': True, 'backend_status': 'green', 'indexed_vectors_count': 0, 'points_count': 0, 'actual_index_schema': {'vectors': {'dense_text_v1': {'size': 1536}}}, 'payload_schema': {'legacy.field': {'data_type': 'keyword'}}, 'qdrant_raw': {'result': {'status': 'green'}}}
rows = [
	{**base, 'key': 'a-empty', 'backend_collection': 'base3xrm', 'backend_state': 'exists', 'points_count': 0, 'backend_info': actual},
	{**base, 'key': 'b-missing', 'backend_collection': 'not_created', 'backend_state': 'missing', 'points_count': None, 'backend_info': expected},
	{**base, 'key': 'c-unavailable', 'backend_collection': 'unreachable', 'backend_state': 'unavailable', 'points_count': None, 'backend_info': expected},
	{**base, 'key': 'd-incomplete', 'backend_collection': 'incomplete', 'configuration_state': 'incomplete', 'backend_state': 'not_checked', 'points_count': None, 'backend_info': {}}
]
boot = {'ok': True, 'collections': rows, 'embedding_services': [{'id': 'embed', 'name': 'Embedding'}], 'vector_store_services': options, 'definitions': [{'id': 'default', 'name': 'Default'}]}
errors = []
with sync_playwright() as pw:
	browser = pw.chromium.launch(executable_path=chromium, headless=True, args=['--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu', '--allow-file-access-from-files'])
	page = browser.new_page(viewport={'width': 1280, 'height': 900})
	page.on('pageerror', lambda e: errors.append(str(e)))
	mock = """window.requests=[];window.boot=BOOT;window.actual=ACTUAL;window.fetch=async(url,request)=>{const p=JSON.parse(request.body);window.requests.push(p);if(p.action==='create'){let row=window.boot.collections.find(r=>r.key===p.collection_key);row.backend_state='exists';row.points_count=0;row.backend_info=window.actual;return new Response(JSON.stringify({ok:true,exists:true}));}if(p.action==='delete'){let row=window.boot.collections.find(r=>r.key===p.collection_key);row.backend_state='missing';row.points_count=null;row.backend_info={index_schema:row.backend_info.index_schema,expected_payload_schema:row.backend_info.expected_payload_schema};return new Response(JSON.stringify({ok:true,exists:false}));}return new Response(JSON.stringify(window.boot),{status:200});};""".replace('BOOT',json.dumps(boot)).replace('ACTUAL',json.dumps(actual))
	# Embed the local, original modules into the test document without network navigation.
	module_urls={}
	for component in ['modulargrid','modulardialog','modulardropdown','modularselect']:
		for module in (assets/component).rglob('*.js'):
			name='@local/'+str(module.relative_to(assets)); source=module.read_text()
			def resolve(m):
				return m[1]+m[2]+'@local/'+str((module.parent/m[3]).resolve().relative_to(assets))+m[2]
			source=re.sub(r"(\bfrom\s*|\bimport\s*|\bimport\(\s*)(['\"])(\.{1,2}/[^'\"]+)\2",resolve,source)
			module_urls[name]='data:text/javascript;base64,'+base64.b64encode(source.encode()).decode()
	html=re.sub(r'<link rel="stylesheet" href="/assets/([^"]+)">',lambda m:'<style>'+re.sub(r'@import[^;]+;','',(assets/m[1]).read_text())+'</style>',html)
	html=html.replace('/assets/modulargrid/index.js',module_urls['@local/modulargrid/index.js']).replace('/assets/modulardialog/index.js',module_urls['@local/modulardialog/index.js'])
	page.set_content('<!doctype html><meta charset="utf-8"><script type="importmap">'+json.dumps({'imports':module_urls})+'</script><style>'+(assets/'modulardropdown/styles/modulardropdown.css').read_text()+'</style><script>'+mock+'</script>'+html)
	try:
		row = lambda key: page.locator('tr.mg-row').filter(has=page.get_by_text(key, exact=True))
		row('a-empty').wait_for(timeout=8000)
		status = lambda key: row(key).locator('[data-mg-column-key=backend_state_label]').inner_text().strip()
		count = lambda key: row(key).locator('[data-mg-column-key=points_count]').inner_text().strip()
		assert status('a-empty') == 'Exists' and count('a-empty') == '0'
		assert status('b-missing') == 'Not created' and count('b-missing') == 'Unknown'
		assert status('c-unavailable') == 'Unavailable' and count('c-unavailable') == 'Unknown'
		assert status('d-incomplete') == 'Not checked'
		assert page.locator('.mg-admin-table-view .mg-table-scroll').first.bounding_box()['height'] == 540
		assert page.locator('.mg-zone').first.inner_text().index('Reload') < page.locator('.mg-zone').first.inner_text().index('Reset')
		row('a-empty').locator('[data-mg-column-key=key]').click()
		detail = page.locator('.retrieval-collection-admin-detail')
		detail.wait_for()
		assert 'Expected vector definition' in detail.inner_text()
		assert 'Expected payload definition' in detail.inner_text()
		assert 'Actual payload indexes' in detail.inner_text()
		assert 'legacy.field' in detail.inner_text() and 'green' in detail.inner_text()
		assert detail.locator('details').last.get_attribute('open') is None
		# Changing the snapshot and using the existing reload updates the open detail.
		page.evaluate("window.boot.collections[0].points_count=17;window.boot.collections[0].backend_info.points_count=17")
		page.get_by_role('button', name='Reload', exact=True).click()
		page.wait_for_function("document.querySelector('tr.mg-row [data-mg-column-key=points_count]').textContent.trim()==='17'")
		assert '17' in detail.inner_text()
		row('b-missing').locator('[data-mg-column-key=key]').click()
		assert 'Expected payload definition' in detail.inner_text() and 'Actual payload indexes' not in detail.inner_text()
		assert 'Not created' in detail.inner_text()
		row('c-unavailable').locator('[data-mg-column-key=key]').click()
		assert 'Unavailable' in detail.inner_text() and 'Expected vector definition' in detail.inner_text()
		# The shared row action also makes expansion accessible without a pointer on a table cell.
		row('d-incomplete').locator('.mg-row-actions-trigger').click()
		page.get_by_role('button', name='Show details', exact=True).click()
		assert 'Not checked' in detail.inner_text()
		# Explicit create/delete confirmation uses the existing mutation endpoint and reloads the real status.
		row('b-missing').locator('.mg-row-actions-trigger').click()
		page.get_by_role('button', name='Create backend collection', exact=True).click()
		page.locator('[data-md-button=confirm]').click()
		page.wait_for_function("Array.from(document.querySelectorAll('tr.mg-row')).some(r=>r.querySelector('[data-mg-column-key=key]').textContent.trim()==='b-missing'&&r.querySelector('[data-mg-column-key=backend_state_label]').textContent.trim()==='Exists')")
		assert count('b-missing') == '0'
		row('b-missing').locator('.mg-row-actions-trigger').click()
		page.get_by_role('button', name='Delete backend collection', exact=True).click()
		page.locator('[data-md-button=confirm]').click()
		page.wait_for_function("Array.from(document.querySelectorAll('tr.mg-row')).some(r=>r.querySelector('[data-mg-column-key=key]').textContent.trim()==='b-missing'&&r.querySelector('[data-mg-column-key=backend_state_label]').textContent.trim()==='Not created')")
		assert count('b-missing') == 'Unknown'
		# At narrow width the grid remains within its normal scroll viewport.
		page.set_viewport_size({'width': 800, 'height': 750})
		assert page.locator('.mg-admin-table-view .mg-table-scroll').first.bounding_box()['height'] == 420
		assert not errors, errors
		assert [req for req in page.evaluate('window.requests') if req['action'] != 'bootstrap'] == [{'action':'create','collection_key':'b-missing','confirm':True}, {'action':'delete','collection_key':'b-missing','confirm':True}]
		print('OK: four collection states, zero vs unknown, expected/actual details, row action, reload, create/delete confirmation, wide/narrow layouts.')
	finally:
		browser.close()

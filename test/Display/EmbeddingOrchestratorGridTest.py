# Browser regression: render the actual PHP template and ClientStack modules with a simulated backend.
# Run: python test/Display/EmbeddingOrchestratorGridTest.py (requires Playwright, Chromium and PHP).
from pathlib import Path
from playwright.sync_api import sync_playwright
import subprocess, json, re, base64, os, shutil
r = Path(__file__).resolve().parents[2]
assets = Path(os.environ.get('CLIENTSTACK_ASSETS', r.parent / 'ClientStack/assets')).resolve()
chromium = os.environ.get('CHROMIUM', shutil.which('chromium') or 'chromium')
html=subprocess.check_output(['php','-r',r'''class Fixture { public array $_; public function loadBricks($name) {} public function run($template,$lang){$this->_=['bricks'=>parse_ini_file($lang,true,INI_SCANNER_RAW),'service'=>'https://test.invalid/endpoint','resolve'=>fn($src)=>'/assets/'.substr($src,strlen('plugin/ClientStack/assets/'))];require $template;}} (new Fixture())->run($argv[1],$argv[2]);''',str(r/'tpl/Display/EmbeddingOrchestratorConfigAdminDisplay.php'),str(r/'lang/Administration/en.ini')],text=True)
# Simulate host substitution of single-brace unknown names in scripts only.
html=re.sub(r'(<script>)(.*?)(</script>)',lambda m:m[1]+re.sub(r'\{\s*[A-Za-z0-9_.-]+\s*\}','',m[2])+m[3],html,flags=re.S)
criteria=[{'id':'kinds','label':'Kinds','source_system':'ilias','schema':{'properties':{'values':{'type':'array','items':{'type':'string','oneOf':[{'const':v,'title':v.title()} for v in ['crs','file','wiki']]}}}}},{'id':'include','label':'Include','source_system':'ilias','schema':{'properties':{'values':{'type':'array','items':{'type':'string'}}}}},{'id':'exclude','label':'Exclude','source_system':'ilias','schema':{'properties':{'values':{'type':'array','items':{'type':'string'}}}}}]
progress={'total':10,'buckets':{'done':4,'error':1,'running':1,'pending_upsert':2,'pending_delete':2},'inventory_pending':False,'inventory_in_progress':False,'inventory_last_completed_at':'2026-12-15 01:45:10'}
rows=[{'id':'default','label':'Alpha','enabled':True,'collection_key':'a','embedding_preset':'embedding','vector_store_preset':'vectors','filters':[{'criterion':'kinds','config':{'values':['crs','file']}}],'progress':progress},{'id':'second','label':'Beta','enabled':False,'collection_key':'b','embedding_preset':'embedding','vector_store_preset':'vectors','filters':[],'progress':{**progress,'inventory_pending':True,'inventory_in_progress':True}}]
boot={'ok':True,'csrf':'test','rows':rows,'criteria':criteria,'collections':[{'key':c,'source_system':'ilias','backend_collection':'backend_'+c} for c in 'abc'],'embedding_presets':[{'id':'embedding','label':'Embedding'}],'vector_store_presets':[{'id':'vectors','label':'Vectors'}],'progress_error':False}
keys='pending_total pending_upsert pending_delete pending_refresh pending_high_prio oldest_pending_age running_total locked_active locked_expired claimed_15m avg_attempts_running oldest_running_age done_15m done_24h created_15m superseded_24h error_total error_24h pending_retries error_max_attempts'.split(); jobs={k:0 for k in keys}
errors=[]
with sync_playwright() as pw:
	browser=pw.chromium.launch(executable_path=chromium,headless=True,args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu','--allow-file-access-from-files'])
	page=browser.new_page(viewport={'width':1280,'height':950});page.on('pageerror',lambda e:errors.append(str(e)));page.on('console',lambda e:print('console',e.text[:1000],flush=True) if e.type=='error' else None)
	mock="""window.requests=[];window.flags={deny:false,reject:true};window.fetch=async(url,request)=>{const p=JSON.parse(request.body);window.requests.push(p);if(window.flags.deny)return new Response('',{status:403});let out;if(p.action==='bootstrap')out=BOOT;else if(p.action==='queue')out={ok:true,queue:{jobs:JOBS,seen:{missing_total:0,missing_with_delete_job:0},badges:{backlog:'ok',running:'ok',throughput:'ok',errors:'ok'},recent_jobs:[{job_id:1,state:'pending',job_type:'upsert',attempts:0,priority:1,source_kind:'file',source_locator:'scope-'+p.id,updated_at:'2026-12-08',error_message:''}]}};else out=window.flags.reject?{ok:false,error:'Rejected'}:{ok:true,message:'Saved'};return new Response(JSON.stringify(out),{status:200});};""".replace('BOOT',json.dumps(boot)).replace('JOBS',json.dumps(jobs))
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
		page.locator('.eoc-progress-track').first.wait_for(timeout=8000)
		assert page.locator('.eoc-progress-track').count()==2
		assert page.get_by_text('Inventory scan in progress (in batches)', exact=True).count()==1
		assert page.get_by_text('Last completed inventory scan: 2026-12-15 01:45:10', exact=True).count()==2
		assert page.get_by_text('Inventory scan pending', exact=True).count()==0
		print('rows ready',flush=True)
		toolbar = page.locator('.mg-zone').first.inner_text()
		assert toolbar.index('New orchestrator') < toolbar.index('Pause live updates') < toolbar.index('Reload') < toolbar.index('Reset')
		assert page.locator('.mg-admin-table-view .mg-table-scroll').first.bounding_box()['height'] == 540
		page.locator('.mg-row-actions-trigger').nth(1).click()
		print('menu',page.locator('.mg-row-action-button').all_text_contents(),flush=True)
		page.get_by_role('button',name='Edit',exact=True).first.click()
		form=page.locator('.eoc-form'); form.wait_for(); f=form.locator('.eoc-filter-row').first
		print('dialog open',flush=True)
		checks=lambda:f.locator('input:checked').evaluate_all('(els)=>els.map(e=>e.value)')
		assert checks()==['crs','file'];f.locator('select').select_option('include');f.locator('textarea').fill('AI');f.locator('select').select_option('kinds');assert checks()==['crs','file'];f.locator('input[value=file]').uncheck();f.locator('input[value=wiki]').check();f.locator('select').select_option('include');assert f.locator('textarea').input_value()=='AI';f.locator('select').select_option('kinds');assert checks()==['crs','wiki']
		page.locator('[data-md-button=save]').click();page.get_by_text('Rejected',exact=True).wait_for(timeout=4000);assert page.evaluate('window.requests.filter(x=>x.action===\"save\").at(-1)')['filters'][0]['config']['values']==['crs','wiki'];page.evaluate('window.flags.reject=false');page.locator('[data-md-button=save]').click();form.wait_for(state='hidden');print('filter and save OK',flush=True)
		# Row detail via the same row action used in production.
		page.locator('.mg-row-actions-trigger').nth(1).click();page.get_by_role('button',name='Queue',exact=True).first.click();page.get_by_text('file / scope-default',exact=True).wait_for(timeout=5000);assert page.locator('.eoc-queue-kpi').count()==4; print('queue OK',flush=True)
		assert page.locator('.mg-admin-table-view').count()==2
		# Parent reload must preserve the detail DOM and scoped data.
		page.locator('.eoc-queue-detail').evaluate('(node)=>node.dataset.testMarker="retained"');page.locator('[data-mg-focus-key=auto-refresh-reload]').first.click();page.wait_for_timeout(500);assert page.locator('.eoc-queue-detail').get_attribute('data-test-marker')=='retained';print('parent refresh OK',flush=True)
		fs=page.get_by_role('button',name='Fullscreen',exact=True);fs.click();page.wait_for_timeout(300);assert page.evaluate('!!document.fullscreenElement')
		assert fs.get_attribute('aria-pressed')=='true'
		# Check actual paint/hit-test order, not just fullscreenElement or aria-pressed.
		def assert_queue_above_parent_header():
			result = page.evaluate("""() => {
				const root = document.fullscreenElement;
				const parentTable = root.querySelector('[data-grid] .mg-table');
				const queue = root.querySelector('.eoc-queue-detail');
				const points = Array.from(parentTable.querySelectorAll(':scope > thead > tr > th')).map(cell => {
					const box = cell.getBoundingClientRect();
					const x = box.left + box.width / 2;
					const y = box.top + box.height / 2;
					if (x < 0 || y < 0 || x >= innerWidth || y >= innerHeight) return null;
					const hit = document.elementFromPoint(x, y);
					return { header: cell.textContent.trim(), covered: queue.contains(hit), hit: hit?.outerHTML.slice(0, 100) };
				}).filter(Boolean);
				return points;
			}""")
			assert result and all(point['covered'] for point in result), result
		assert_queue_above_parent_header()
		# Let the parent auto-refresh in fullscreen; it must not expose its sticky header again.
		bootstrap_count = page.evaluate("window.requests.filter(x => x.action === 'bootstrap').length")
		page.wait_for_function("count => window.requests.filter(x => x.action === 'bootstrap').length > count", arg=bootstrap_count, timeout=7000)
		page.wait_for_timeout(200)
		assert page.evaluate('!!document.fullscreenElement')
		assert_queue_above_parent_header()
		print('fullscreen header paint order and refresh OK', flush=True)
		fs.click();page.wait_for_timeout(300)
		assert not page.evaluate('!!document.fullscreenElement')
		assert fs.get_attribute('aria-pressed')=='false'
		page.locator('.mg-row-actions-trigger').nth(1).click();page.get_by_role('button',name='Queue',exact=True).first.click();page.locator('.eoc-queue-detail').wait_for(state='detached');print('collapse OK',flush=True)
		page.locator('.mg-row-actions-trigger').nth(2).click();page.get_by_role('button',name='Queue',exact=True).first.click();page.get_by_text('file / scope-second',exact=True).wait_for(timeout=5000)
		assert not page.get_by_text('file / scope-default',exact=True).count()
		page.locator('.mg-row-actions-trigger').nth(2).click();page.get_by_role('button',name='Queue',exact=True).first.click();page.locator('.eoc-queue-detail').wait_for(state='detached')
		page.get_by_role('button',name='New orchestrator',exact=True).click();print('options',form.locator('[name=collection_key]').evaluate('(el)=>Array.from(el.options).map(o=>[o.value,o.disabled])'),flush=True);assert form.locator('[name=collection_key] option[value=a]').evaluate('(o)=>o.disabled');assert form.locator('[name=collection_key] option[value=b]').evaluate('(o)=>o.disabled');form.locator('[name=id]').fill('third');form.locator('[name=label]').fill('Gamma');form.locator('[name=embedding_preset]').select_option('embedding');form.locator('[name=vector_store_preset]').select_option('vectors');form.locator('[name=collection_key]').select_option('c');page.locator('[data-md-button=save]').click();form.wait_for(state='hidden');assert any(x.get('action')=='save' and x.get('id')=='third' and x['filters']==[] and x['creating'] for x in page.evaluate('window.requests'));print('create OK',flush=True)
		page.set_viewport_size({'width':550,'height':800});page.wait_for_timeout(150);assert page.locator('.mg-admin-table-view .mg-table-scroll').first.bounding_box()['height'] == 420
		page.evaluate('window.flags.deny=true');page.locator('[data-mg-focus-key=auto-refresh-reload]').first.click();page.locator('.eoc-progress-track').first.wait_for(state='detached');print('denial OK',flush=True)
		assert not errors,errors
		print('PASS',flush=True)
	except Exception as e:
		print('FAIL',repr(e),'pageerrors',errors,flush=True);print(page.locator('body').inner_text()[:5000],flush=True);raise
	finally:browser.close()

// Run with: node test/Display/RetrievalCollectionAdminLifecycleTest.js
// Exercises the template's initialization and cleanup with controlled import timing.
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const template = fileURLToPath(new URL('../../tpl/Display/RetrievalCollectionAdminDisplay.php', import.meta.url));
const fixtureText = {
	error_prefix: 'Error:',
	initialization_failed: 'Initialization failed.',
	last_action: 'Last action:',
	collection_mappings_loaded: 'Collections loaded.',
	the_request_failed_please_try_again: 'Request failed.',
	remove_collection_mapping_confirm: 'Remove mapping {key}?',
	collection_vector_store: 'Vector store',
	backend_collection: 'Backend collection',
	remove_mapping: 'Remove mapping',
	retrieval_collections: 'Collections',
	collection_key: 'Collection key',
	collection_embedding_service: 'Embedding service',
	collection_definition: 'Collection definition',
	cs_grid_showDetails: 'Show details',
	collection_backend_exists: 'Exists',
	collection_backend_missing: 'Not created',
	collection_backend_unavailable: 'Unavailable',
	collection_backend_not_checked: 'Not checked'
};
// Render the actual PHP template, including its JSON encoding, rather than replacing PHP manually.
const html = execFileSync('php', ['-r', `
	class CollectionTemplateFixture {
		public array $_;
		public function loadBricks($name) {}
		public function render($path, $text) {
			$this->_ = [
				'bricks' => ['missionbay_admin' => json_decode($text, true, 512, JSON_THROW_ON_ERROR)],
				'resolve' => static fn($path) => str_contains($path, 'modulardialog') ? '/dialog.js' : '/grid.js',
				'service' => '/endpoint'
			];
			require $path;
		}
	}
	(new CollectionTemplateFixture())->render($argv[1], $argv[2]);
`, template, JSON.stringify(fixtureText)], { encoding: 'utf8' });
const rootId = html.match(/<div id="([^"]+)" class="retrieval-collection-admin">/)[1];
const renderedScript = html.match(/<script>([\s\S]*?)<\/script>/)[1];
// Simulate a host template pass removing unknown single-name placeholders.
// Both callback syntax and translated message placeholders must survive unchanged.
const parsedScript = renderedScript.replace(/\{\s*[A-Za-z0-9_.-]+\s*\}/g, '');
assert.equal(parsedScript, renderedScript);
assert.ok(renderedScript.includes('\\u007bkey\\u007d'));
const script = parsedScript.replace(/\bimport\(/g, 'importModule(');

function deferred() {
	let resolve, reject;
	const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
	return { promise, resolve, reject };
}

function fixture() {
	const calls = { imports: [], dialogs: 0, grids: 0, gridDestroy: 0, dialogDestroy: 0, disconnect: 0, abort: 0 };
	const status = { dataset: {}, textContent: '' };
	const form = { addEventListener() {} };
	const handlers = {};
	const dialogCommands = {};
	let gridOptions;
	const root = {
		id: rootId, dataset: {}, isConnected: true,
		querySelector(selector) {
			if (selector === '[data-status]') return status;
			if (selector === '[data-editor]') return { content: { firstElementChild: { cloneNode: () => form } } };
			return {};
		}
	};
	const gridImport = deferred();
	const dialogImport = deferred();
	const gridInit = deferred();
	const gridModule = {
		AjaxAdapter: class {},
		ModularGrid: class {
			constructor(container, options) {
				calls.grids++;
				gridOptions = options;
				this.events = { on(name, handler) { handlers[name] = handler; } };
			}
			init() { return gridInit.promise; }
			execute(command, value) { calls.detailCommand = { command, value }; }
			destroy() { calls.gridDestroy++; }
		}
	};
	const dialogModule = {
		createStandardDialog() {
			calls.dialogs++;
			return {
				init() {},
				open() {},
				execute(name, value) { dialogCommands[name] = value; },
				destroy() { calls.dialogDestroy++; }
			};
		}
	};
	let observe;
	const context = {
		URL,
		AbortController: class extends AbortController {
			abort() { calls.abort++; super.abort(); }
		},
		document: {
			getElementById(id) { assert.equal(id, rootId); return root; },
			createElement() { return { textContent: '', children: [], append(...children) { this.children.push(...children); } }; },
			baseURI: 'https://fixture.invalid/', body: {}
		},
		window: { addEventListener() {}, removeEventListener() {} },
		MutationObserver: class {
			constructor(callback) { observe = callback; }
			observe() {}
			disconnect() { calls.disconnect++; }
		},
		importModule(url) {
			calls.imports.push(url);
			return url.endsWith('/grid.js') ? gridImport.promise : dialogImport.promise;
		}
	};
	const result = vm.runInNewContext(script, context);
	return {
		calls, status, root, result, gridImport, dialogImport, gridInit, gridModule, dialogModule, handlers, dialogCommands,
		getGridOptions() { return gridOptions; },
		remove() { root.isConnected = false; observe(); },
		duplicate() { return vm.runInNewContext(script, context); }
	};
}

const flush = () => new Promise(resolve => setImmediate(resolve));

// Both exports must finish loading before initialization; duplicate execution is ignored.
const mounted = fixture();
assert.equal(mounted.calls.imports.length, 1);
await mounted.duplicate();
assert.equal(mounted.calls.imports.length, 1);
mounted.gridImport.resolve(mounted.gridModule);
await flush();
assert.equal(mounted.calls.imports.length, 2);
assert.equal(mounted.calls.dialogs, 0);
mounted.dialogImport.resolve(mounted.dialogModule);
await flush();
assert.equal(mounted.calls.dialogs, 1);
assert.equal(mounted.calls.grids, 1);
mounted.handlers['data:loaded']({ result: { payload: {} } });
assert.equal(mounted.status.textContent, 'Last action: Collections loaded.');
mounted.handlers['data:error']({ error: 'Backend unavailable' });
assert.equal(mounted.status.textContent, 'Error: Request failed. Backend unavailable');
const actions = mounted.getGridOptions().pluginOptions.rowActions.items;
const row = { key: 'ilias', backend_collection: 'physical', vector_store_name: 'Qdrant', configuration_state: 'configured', backend_state: 'exists' };
assert.equal(mounted.getGridOptions().pluginOptions.rowDetail.rowIdKey, 'key');
actions.find(action => action.key === 'info').onClick({ row });
assert.equal(mounted.calls.detailCommand.command, 'toggleDetailRow');
assert.equal(mounted.calls.detailCommand.value.rowId, 'ilias');
assert.equal(actions.find(action => action.key === 'create').isDisabled({ row }), true);
assert.equal(actions.find(action => action.key === 'delete').isDisabled({ row: { ...row, backend_state: 'missing' } }), true);
assert.equal(actions.find(action => action.key === 'create').isDisabled({ row: { ...row, backend_state: 'missing' } }), false);
actions.find(action => action.key === 'remove').onClick({ row });
assert.equal(mounted.dialogCommands.setContent.children[0].textContent, 'Remove mapping ilias?');
mounted.gridInit.resolve();
await mounted.result;
mounted.remove();
assert.equal(mounted.calls.gridDestroy, 1);
assert.equal(mounted.calls.dialogDestroy, 1);
assert.equal(mounted.calls.abort, 1);

// Leaving the tab while the grid import is pending never creates a dialog or grid.
const early = fixture();
early.remove();
early.gridImport.resolve(early.gridModule);
await early.result;
assert.equal(early.calls.imports.length, 1);
assert.equal(early.calls.dialogs + early.calls.grids, 0);
assert.equal(early.calls.disconnect, 1);

// Leaving during the dialog import also prevents initialization of a stale instance.
const late = fixture();
late.gridImport.resolve(late.gridModule);
await flush();
late.remove();
late.dialogImport.resolve(late.dialogModule);
await late.result;
assert.equal(late.calls.dialogs + late.calls.grids, 0);
assert.equal(late.calls.abort, 1);

// Leaving during the grid's initial request delegates cancellation to its owner.
const loading = fixture();
loading.gridImport.resolve(loading.gridModule);
await flush();
loading.dialogImport.resolve(loading.dialogModule);
await flush();
loading.remove();
loading.gridInit.resolve();
await loading.result;
assert.equal(loading.calls.gridDestroy, 1);
assert.equal(loading.calls.dialogDestroy, 1);
assert.equal(loading.calls.abort, 1);

// A failed import must be reported while mounted, without a retry or alternate module path.
const failed = fixture();
failed.gridImport.resolve(failed.gridModule);
await flush();
failed.dialogImport.reject(new Error('Module unavailable'));
await failed.result;
assert.match(failed.status.textContent, /Initialization failed\. Module unavailable/);
assert.equal(failed.calls.dialogs + failed.calls.grids, 0);
assert.equal(failed.calls.abort, 1);

console.log('OK: collection initialization, rendered placeholder preservation, grid events, row actions and cleanup (5 lifecycle scenarios)');

// Run with: node test/Display/AgentAdminSaveTransportTest.js
// Exercises the actual editor save function without a browser or ILIAS runtime.
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import {Node} from '../../../ClientStack/test/SchemaForm/Fixture/SchemaFormNode.mjs';

const template = fs.readFileSync(new URL('../../tpl/Display/AgentAdminDisplay.php', import.meta.url), 'utf8');
const begin = template.indexOf('\tasync function saveEditorPayload() {');
const end = template.indexOf('\tasync function deleteAgentById(', begin);
assert.ok(begin >= 0 && end > begin, 'save handler must be present');
const saveFunction = template.slice(begin, end);

async function runScenario(serverBody, options = {}) {
	const calls = { requests: [], statuses: [], closes: 0, refreshes: 0, waited: 0 };
	const form = {
		reportValidity: () => options.valid !== false,
		__base3AgentResourcesFileManager: {
			async waitForUploads() { calls.waited++; }
		}
	};
	const context = {
		FormData,
		URLSearchParams,
		savingAgent: false,
		lifetime: new AbortController(),
		root: { isConnected: true },
		ENDPOINT_URL: '/base3-agent-admin.json',
		getEditorElements: () => ({ form }),
		validateEditorForm: () => 'agent-uuid',
		getFormFieldValue: () => 'agent-uuid',
		prepareConfigFormData: () => {
			const data = new FormData();
			data.set('mode', 'save');
			data.set('agent_id', 'agent-uuid');
			data.set('old_id', 'agent-uuid');
			data.append('tool_profiles[]', 'tools-a');
			data.append('tool_profiles[]', 'tools-b');
			data.append('capability_sources[tools][]', 'tool-1');
			data.set('chatmodel', 'model-1');
			data.set('system_prompt', 'Hello & welcome');
			if (options.file) {
				data.set('unexpected_file', new Blob(['file']), 'file.txt');
			}
			return data;
		},
		setEditorStatus: (msg, type) => calls.statuses.push({ msg, type }),
		setLog: () => undefined,
		log: () => undefined,
		mbText: (key, fallback) => fallback,
		getText: (text) => String(text),
		closeEditor: () => calls.closes++,
		refreshGrid: async () => { calls.refreshes++; },
		fetch: async (url, init) => {
			calls.requests.push({ url, init });
			return { ok: true, json: async () => serverBody };
		}
	};
	vm.runInNewContext(saveFunction + '; globalThis.runSave = saveEditorPayload;', context);
	if (options.concurrent) {
		await Promise.all([context.runSave(), context.runSave()]);
	} else {
		await context.runSave();
	}
	return calls;
}

const ack = { ok: true, mode: 'save', action: 'saved', record: { agent_id: 'agent-uuid' } };
const saved = await runScenario(ack);
assert.equal(saved.closes, 1, 'exact save acknowledgement closes the editor');
assert.equal(saved.refreshes, 1);
assert.equal(saved.waited, 1);
assert.equal(saved.requests.length, 1);
assert.equal(saved.requests[0].init.method, 'POST');
assert.equal(saved.requests[0].init.credentials, 'same-origin');
assert.equal(saved.requests[0].init.headers['X-Requested-With'], 'XMLHttpRequest');
assert.equal(saved.requests[0].init.headers['Content-Type'], undefined, 'browser sets URL-encoded content type');
assert.ok(saved.requests[0].init.body instanceof URLSearchParams);
assert.deepEqual(saved.requests[0].init.body.getAll('tool_profiles[]'), ['tools-a', 'tools-b']);
assert.equal(saved.requests[0].init.body.get('capability_sources[tools][]'), 'tool-1');
assert.equal(saved.requests[0].init.body.get('system_prompt'), 'Hello & welcome');

const concurrent = await runScenario(ack, { concurrent: true });
assert.equal(concurrent.requests.length, 1, 'concurrent submit and button actions send one save');
assert.equal(concurrent.closes, 1);

const mismatchedMode = await runScenario({ ok: true, mode: 'page', data: [] });
assert.equal(mismatchedMode.closes, 0, 'a grid response is not a save acknowledgement');
assert.equal(mismatchedMode.refreshes, 0);
assert.ok(mismatchedMode.statuses.some(({ type }) => type === 'error'));

const mismatchedId = await runScenario({ ok: true, mode: 'save', action: 'saved', record: { agent_id: 'other-agent' } });
assert.equal(mismatchedId.closes, 0, 'a different agent identity cannot acknowledge this save');
assert.ok(mismatchedId.statuses.some(({ type }) => type === 'error'));

const denied = await runScenario({ ok: false, mode: 'save', error: 'Validation failed' });
assert.equal(denied.closes, 0, 'server validation failures keep the editor open');
assert.ok(denied.statuses.some(({ msg }) => msg === 'Validation failed'));

const invalid = await runScenario(ack, { valid: false });
assert.equal(invalid.closes, 0);
assert.equal(invalid.requests.length, 0, 'native required fields are validated before AJAX');

const unexpectedFile = await runScenario(ack, { file: true });
assert.equal(unexpectedFile.closes, 0);
assert.equal(unexpectedFile.requests.length, 0, 'file payloads must not reach the settings endpoint');
assert.ok(unexpectedFile.statuses.some(({ type }) => type === 'error'));

assert.match(template, /<form id="base3_agent_admin_editor_form" method="post" novalidate>/);
assert.match(template, /event\.stopImmediatePropagation\(\);\s*void saveEditorPayload\(\);\s*\}, true\)/);
console.log('OK: agent save transport and acknowledgement checks (7 scenarios)');

// Exercise the actual policy renderer and save preparation with the shared control.
const schemaSource = fs.readFileSync(new URL('../../../ClientStack/assets/schemaform/index.js', import.meta.url), 'utf8');
globalThis.document = {createElement: tag => new Node(tag)};
const sharedSchemaForm = await import('data:text/javascript;base64,' + Buffer.from(schemaSource).toString('base64'));
const form = new Node('form');
form.id = 'agent_test';
form.elements = {namedItem: () => null};
const fieldsRoot = new Node('div');
fieldsRoot.setAttribute('data-base3-agent-fields', '');
const policyFields = new Node('div');
policyFields.setAttribute('data-base3-agent-policy-fields', '');
const json = new Node('input');
json.setAttribute('data-base3-agent-policy-data-json', '');
const b64 = new Node('input');
b64.setAttribute('data-base3-agent-policy-data-b64', '');
fieldsRoot.append(policyFields,json,b64);
form.append(fieldsRoot);
const policyOptions = [{id:'weeklyjobpolicy', schema:{type:'object',properties:{
	weekdays:{type:'array',title:'Weekdays',description:'Select weekdays.',uniqueItems:true,minItems:1,items:{enum:[1,2,3],enumNames:['Monday','Tuesday','Wednesday']}},
	time:{type:'string',title:'Time'}
}}}];
function functionRange(from,to) {
	const start=template.indexOf('\tfunction '+from+'(');
	const end=template.indexOf('\tfunction '+to+'(',start);
	assert.ok(start>=0 && end>start);
	return template.slice(start,end);
}
const policyContext = {
	document: globalThis.document,
	sharedSchemaForm,
	POLICY_OPTIONS: policyOptions,
	SETTINGS_GROUP: 'agent',
	stringifyJson: JSON.stringify,
	encodeUtf8Base64: value => Buffer.from(value).toString('base64'),
	getEditorElements: () => ({form}),
	validateEditorForm: () => 'test-agent',
	mbText: key => key,
	FormData: class extends FormData {
		constructor(source) {
			super();
			for (const input of source.querySelectorAll('input[type="checkbox"]:checked')) this.append(input.name,input.value);
			this.set('policy_data_json',json.value);
		}
	}
};
vm.runInNewContext(functionRange('createElement','createButton') +
	functionRange('getPolicyOptionById','setCheckboxField') +
	functionRange('prepareConfigFormData','buildEditorPayloadPreview'),policyContext);
policyContext.renderAdminPolicyFields(form,'weeklyjobpolicy',{weekdays:[1,3],time:'10:00'});
const group = policyFields.querySelector('[data-base3-schemaform-enum-list]');
assert.ok(group);
assert.equal(group.getAttribute('aria-labelledby'),'agent_test_policy_weekdays_label');
assert.equal(group.getAttribute('aria-describedby'),'agent_test_policy_weekdays_hint');
const checks = group.querySelectorAll('input[type="checkbox"]');
assert.equal(checks.length,3);
assert.deepEqual(JSON.parse(json.value),{weekdays:[1,3],time:'10:00'});
checks[0].checked=false;
checks[1].checked=true;
checks[1].dispatch('change');
assert.deepEqual(JSON.parse(json.value),{weekdays:[2,3],time:'10:00'});
assert.deepEqual(JSON.parse(Buffer.from(b64.value,'base64').toString()),{weekdays:[2,3],time:'10:00'});
const policyPayload=policyContext.prepareConfigFormData(form);
assert.deepEqual(policyPayload.getAll('policy_data[weekdays][]'),['2','3']);
assert.deepEqual(JSON.parse(policyPayload.get('policy_data_json')),{weekdays:[2,3],time:'10:00'});
checks.forEach(check=>check.checked=false);
assert.throws(()=>policyContext.prepareConfigFormData(form),/invalid_timing_configuration/);
assert.equal(group.getAttribute('aria-invalid'),'true');
checks[0].checked=true;
checks[0].dispatch('change');
assert.deepEqual(JSON.parse(policyContext.prepareConfigFormData(form).get('policy_data_json')),{weekdays:[1],time:'10:00'});
console.log('OK: shared checkbox policy rendering, synchronization and save validation');

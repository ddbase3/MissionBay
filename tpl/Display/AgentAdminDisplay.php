<?php

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/

$this->loadBricks('Administration');
$mbUiText = is_array($this->_['bricks']['missionbay_admin'] ?? null) ? $this->_['bricks']['missionbay_admin'] : [];
$mbText = static fn(string $key, string $fallback): string => trim((string)($mbUiText[$key] ?? '')) !== '' ? (string)$mbUiText[$key] : $fallback;
$mbTextEsc = static fn(string $key, string $fallback): string => htmlspecialchars($mbText($key, $fallback), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php
	$resolve = $this->_['resolve'];
	$serviceUrl = (string)($this->_['service'] ?? '');
	$settingsGroup = (string)($this->_['settings_group'] ?? 'agent');
	$policyOptions = is_array($this->_['policy_options'] ?? null) ? $this->_['policy_options'] : [];
	$defaultRecord = is_array($this->_['default_record'] ?? null) ? $this->_['default_record'] : [];
	$modularGridCssUrl = (string)$resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
	$modularGridJsUrl = (string)$resolve('plugin/ClientStack/assets/modulargrid/index.js');
	$modularDialogCssUrl = (string)$resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css');
	$modularDialogJsUrl = (string)$resolve('plugin/ClientStack/assets/modulardialog/index.js');
	$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<link rel="stylesheet" href="<?php echo $e($modularGridCssUrl); ?>" />
<link rel="stylesheet" href="<?php echo $e($modularDialogCssUrl); ?>" />
<link rel="stylesheet" href="<?php echo $e($resolve('plugin/ClientStack/assets/schemaform/styles/schemaform.css')); ?>" />

<style>
	.agent-admin-shell {
		max-width: 1700px;
	}

	.agent-admin-shell h1 {
		margin: 0 0 8px 0;
		font-size: 24px;
		line-height: 1.2;
		font-weight: 600;
	}

	.agent-admin-shell p {
		margin: 0 0 16px 0;
		max-width: 1120px;
		color: #555;
		line-height: 1.45;
	}


	.agent-admin-grid .mg-input,
	.agent-admin-grid .mg-select,
	.agent-admin-grid .mg-button {
		min-height: 28px;
		font-size: 13px;
	}

	.agent-admin-grid input[type="search"].mg-input {
		width: 300px;
	}


	.agent-admin-grid .mg-table thead th {
		position: sticky;
		top: 0;
		z-index: 12;
		background: #fff;
	}

	.agent-admin-grid .mg-table th,
	.agent-admin-grid .mg-table td {
		padding: 6px 8px;
		font-size: 13px;
		vertical-align: top;
	}

	.agent-admin-detail-actions {
		display: inline-flex;
		align-items: center;
		flex-wrap: nowrap;
		gap: 8px;
		flex: 0 0 auto;
	}

	.agent-admin-button {
		appearance: none;
		display: inline-flex;
		align-items: center;
		justify-content: center;
		min-height: 28px;
		padding: 4px 10px;
		border: 1px solid #cfcfcf;
		border-radius: 6px;
		background: #fff;
		color: #222;
		font: inherit;
		font-size: 12px;
		line-height: 1.25;
		cursor: pointer;
		white-space: nowrap;
	}

	.agent-admin-button:hover {
		background: #f5f5f5;
	}

	.agent-admin-button-primary,
	.agent-admin-grid .mg-button.agent-admin-button-primary {
		background: #2f5d91;
		border-color: #2f5d91;
		color: #fff;
	}

	.agent-admin-button-primary:hover:not(:disabled),
	.agent-admin-grid .mg-button.agent-admin-button-primary:hover:not(:disabled) {
		background: #284f7c;
	}

	.agent-admin-button-danger {
		border-color: #c8a2a2;
		color: #8a1f1f;
	}

	.agent-admin-button-danger:hover {
		background: #fff0f0;
	}

	.agent-admin-startup {
		padding: 16px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
		font-size: 13px;
		color: #555;
	}

	.agent-admin-startup-error {
		border-color: #e4b9b9;
		background: #fff8f8;
		color: #8a1f1f;
	}

	.agent-admin-cell-stack {
		display: grid;
		gap: 2px;
		min-width: 0;
	}

	.agent-admin-cell-main {
		font-weight: 600;
		color: #222;
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.agent-admin-cell-sub {
		font-size: 12px;
		color: #666;
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.agent-admin-pill-row {
		display: flex;
		flex-wrap: wrap;
		gap: 4px;
		align-items: center;
	}


	.agent-admin-detail {
		display: grid;
		grid-template-columns: minmax(320px, 1fr) minmax(360px, 1.15fr);
		gap: 14px;
		align-items: start;
		padding: 10px;
		background: #fbfbfb;
	}

	.agent-admin-detail-card {
		min-width: 0;
		padding: 10px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
	}

	.agent-admin-detail-title {
		margin: 0 0 6px 0;
		font-size: 15px;
		font-weight: 600;
		color: #222;
	}

	.agent-admin-detail-row {
		display: grid;
		grid-template-columns: 120px minmax(0, 1fr);
		gap: 6px;
		margin: 0 0 6px 0;
		font-size: 13px;
	}

	.agent-admin-detail-key {
		font-weight: 600;
		color: #444;
	}

	.agent-admin-json,
	.agent-admin-log {
		margin: 0;
		padding: 8px;
		max-height: 360px;
		overflow: auto;
		border: 1px solid #e2e2e2;
		border-radius: 6px;
		background: #fbfbfb;
		white-space: pre-wrap;
		word-break: break-word;
		font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
		font-size: 12px;
		line-height: 1.4;
	}

	.agent-admin-log {
		max-height: 260px;
	}

	.agent-admin-log-details {
		margin-top: 10px;
	}

	.agent-admin-log-details summary {
		padding: 7px 10px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
		cursor: pointer;
		font-size: 13px;
		color: #444;
	}

	.agent-admin-dialog-surface {
		width: min(1180px, 100%);
		max-height: min(900px, 100%);
	}

	.agent-admin-runner-dialog-surface {
		width: min(860px, 100%);
		max-height: min(760px, 100%);
	}

	.agent-admin-editor-content,
	.agent-admin-runner-content {
		display: grid;
		gap: 12px;
		min-width: 0;
	}

	#agent-admin-editor-content[hidden],
	#agent-admin-runner-content[hidden] {
		display: none !important;
	}

	.agent-admin-runner-interactions {
		display: grid;
		gap: 12px;
	}

	.agent-admin-runner-interactions[hidden],
	#agent-admin-runner-resume[hidden] {
		display: none !important;
	}

	.agent-admin-runner-interaction {
		display: grid;
		gap: 8px;
		padding: 12px;
		border: 1px solid #d1d9e0;
		border-radius: 8px;
		background: #f8fafc;
	}

	.agent-admin-runner-interaction h3,
	.agent-admin-runner-interaction p {
		margin: 0;
	}

	.agent-admin-runner-interaction select,
	.agent-admin-runner-interaction textarea {
		width: 100%;
		max-width: 100%;
		box-sizing: border-box;
		padding: 8px;
		font: inherit;
	}

	.agent-admin-runner-interaction textarea {
		min-height: 110px;
		font-family: monospace;
	}

	.agent-admin-runner-interaction details pre {
		white-space: pre-wrap;
		overflow-wrap: anywhere;
		max-height: 220px;
		overflow: auto;
	}

	.agent-admin-dialog-surface .md-shell-body,
	.agent-admin-runner-dialog-surface .md-shell-body {
		min-height: 0;
		overflow: auto;
	}

	.agent-admin-form-header {
		display: grid;
		grid-template-columns: minmax(260px, 520px);
		gap: 12px;
		margin: 0 0 14px;
		padding: 12px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fbfbfb;
	}

	.agent-admin-label {
		display: block;
		margin: 0 0 4px 0;
		font-size: 12px;
		font-weight: 600;
		color: #333;
	}

	.agent-admin-input {
		width: 100%;
		max-width: 100%;
		min-height: 32px;
		padding: 5px 7px;
		border: 1px solid #cfcfcf;
		border-radius: 6px;
		background: #fff;
		color: #222;
		font: inherit;
		font-size: 13px;
		box-sizing: border-box;
	}

	.agent-admin-help {
		margin: 5px 0 0;
		color: #666;
		font-size: 12px;
	}

	.agent-admin-dialog-status {
		min-height: 18px;
		font-size: 12px;
		color: #666;
	}

	.agent-admin-dialog-status-error {
		color: #8a1f1f;
	}

	.agent-admin-dialog-status-ok {
		color: #276028;
	}

	.agent-admin-run-prompt {
		width: 100%;
		min-height: 190px;
		padding: 8px;
		border: 1px solid #cfcfcf;
		border-radius: 6px;
		background: #fff;
		color: #222;
		font: inherit;
		font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
		font-size: 13px;
		line-height: 1.4;
		resize: vertical;
		box-sizing: border-box;
	}

	.agent-admin-run-result {
		margin: 12px 0 0;
		padding: 10px;
		min-height: 120px;
		max-height: 360px;
		overflow: auto;
		border: 1px solid #e2e2e2;
		border-radius: 6px;
		background: #fbfbfb;
		white-space: pre-wrap;
		word-break: break-word;
		font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
		font-size: 12px;
		line-height: 1.4;
	}

	.agent-admin-run-details {
		margin: 12px 0 0;
	}

	.agent-admin-run-details summary {
		padding: 7px 10px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
		cursor: pointer;
		font-size: 13px;
		color: #444;
	}

	.agent-admin-run-details .agent-admin-run-result {
		min-height: 80px;
		max-height: 280px;
	}

	@media (max-width: 980px) {
		.agent-admin-detail,
		.agent-admin-form-header {
			grid-template-columns: 1fr;
		}
	}
</style>

<div class="agent-admin-shell">
	<h1><?php echo $mbTextEsc('agent_admin', 'Agent Admin'); ?></h1>
	<p>
		<?php echo $mbTextEsc('manage_configured_agents_and_select_their_execution_runtime_worker_timing_policies_use_the_same_stored_runtime', 'Manage configured agents and select their execution runtime. Worker timing policies use the same stored runtime selection. The editor stores records in SettingsStore group'); ?> <code><?php echo $e($settingsGroup); ?></code>.
	</p>


	<div class="agent-admin-grid">
		<div id="agent-admin-grid" class="agent-admin-grid-shell">
			<div class="agent-admin-startup"><?php echo $mbTextEsc('loading_agent_admin_display', 'Loading Agent Admin display...'); ?></div>
		</div>
		<div id="agent-admin-output" class="agent-admin-status mg-action-status" role="status"><strong><?php echo $mbTextEsc('last_action', 'Last action:'); ?></strong> <?php echo $mbTextEsc('waiting_for_initialization', 'Waiting for initialization.'); ?></div>
		<details class="agent-admin-log-details" hidden>
			<summary><?php echo $mbTextEsc('debug_log', 'Debug log'); ?></summary>
			<pre id="agent-admin-log" class="agent-admin-log"><?php echo $mbTextEsc('status_log_will_appear_here', 'Status log will appear here.'); ?></pre>
		</details>
	</div>
</div>

<div id="agent-admin-editor-content" class="agent-admin-editor-content" hidden>
	<form id="base3_agent_admin_editor_form" method="post" novalidate>
		<input type="hidden" name="mode" value="save" />
		<input type="hidden" name="old_id" />
		<div class="agent-admin-form-header">
			<div>
				<label class="agent-admin-label"><?php echo $mbTextEsc('agent_id', 'Agent ID'); ?></label>
				<input type="text" name="agent_id" class="agent-admin-input" readonly aria-describedby="agent-admin-id-help" />
				<p id="agent-admin-id-help" class="agent-admin-help"><?php echo $mbTextEsc('agent_id_auto_help', 'The technical ID is generated automatically and cannot be changed. New agents are saved as disabled drafts before files are uploaded.'); ?></p>
			</div>
		</div>
<?php include dirname(__DIR__) . '/Content/AgentFormFields.php'; ?>
	</form>
</div>

<div id="agent-admin-runner-content" class="agent-admin-runner-content" hidden>
	<input type="hidden" id="agent-admin-runner-id" />
	<label class="agent-admin-label" for="agent-admin-runner-prompt"><?php echo $mbTextEsc('user_prompt', 'User prompt'); ?></label>
	<textarea id="agent-admin-runner-prompt" class="agent-admin-run-prompt"></textarea>
	<p class="agent-admin-help"><?php echo $mbTextEsc('the_configured_user_prompt_is_loaded_here_and_can_be_adjusted_for_this_manual_run', 'The configured user prompt is loaded here and can be adjusted for this manual run.'); ?></p>
	<button type="button" id="agent-admin-runner-job-review" class="agent-admin-button"><?php echo $mbTextEsc('hitl_review_scheduled_job', ''); ?></button>
	<button type="button" id="agent-admin-runner-job-reset" class="agent-admin-button" hidden><?php echo $mbTextEsc('hitl_job_reset', ''); ?></button>
	<div id="agent-admin-runner-grants" class="agent-admin-runner-interactions" aria-live="polite"></div>
	<div id="agent-admin-runner-interactions" class="agent-admin-runner-interactions" aria-live="polite" hidden></div>
	<button type="button" id="agent-admin-runner-resume" class="agent-admin-button agent-admin-button-primary" hidden><?php echo $mbTextEsc('hitl_submit_decisions', ''); ?></button>
	<pre id="agent-admin-runner-result" class="agent-admin-run-result"><?php echo $mbTextEsc('result_will_appear_here', 'Result will appear here.'); ?></pre>
	<details class="agent-admin-run-details">
		<summary><?php echo $mbTextEsc('raw_flow_output', 'Raw flow output'); ?></summary>
		<pre id="agent-admin-runner-output" class="agent-admin-run-result"><?php echo $mbTextEsc('raw_output_will_appear_here', 'Raw output will appear here.'); ?></pre>
	</details>
</div>

<script>
(function() {
	const MB_UI_TEXT = <?php echo json_encode($mbUiText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const mbText = (key, fallback, replacements = {}) => {
		let value = String(MB_UI_TEXT[key] || fallback || '');
		Object.entries(replacements).forEach(([name, replacement]) => {
			value = value.split('{' + name + '}').join(String(replacement));
		});
		return value;
	};
	const mbStringSet = (prefix) => Object.fromEntries(
		Object.entries(MB_UI_TEXT)
			.filter(([key, value]) => key.startsWith(prefix) && String(value || '').trim() !== '')
			.map(([key, value]) => [key.slice(prefix.length), value])
	);

	const ENDPOINT_URL = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	let sharedSchemaForm;
const SCHEMA_FORM_URL = <?php echo json_encode($resolve('plugin/ClientStack/assets/schemaform/index.js'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const MODULARGRID_URL = <?php echo json_encode($modularGridJsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const MODULAR_DIALOG_URL = <?php echo json_encode($modularDialogJsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const DEFAULT_ORCHESTRATOR_PROFILE = <?php echo json_encode(\Base3\MissionBay\Orchestrator\Profile\AgentOrchestratorProfileRepository::DEFAULT_PROFILE_ID); ?>;
	const DEFAULT_RECORD = <?php echo json_encode($defaultRecord, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const POLICY_OPTIONS = <?php echo json_encode(array_values($policyOptions), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const SETTINGS_GROUP = <?php echo json_encode($settingsGroup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_SELECTOR = '#agent-admin-grid';
	const LOG_SELECTOR = '#agent-admin-log';
	const OUTPUT_SELECTOR = '#agent-admin-output';
	const BATCH_SIZE = 50;
	const SORT_TYPES = {
		agent_id: 'string',
		label: 'string',
		fixed: 'int',
		enabled: 'int',
		enabled_label: 'string',
		policy_label: 'string',
		agent_runtime: 'string',
		agent_provider: 'string',
		agent_model: 'string',
		tool_profile_count: 'int',
		component_count: 'int',
		user_prompt_preview: 'string'
	};

	let grid = null;
	const root = document.querySelector(GRID_SELECTOR);
	if (!root) return;
	const lifetime = new AbortController();
	let editorDialog = null;
	let runnerDialog = null;
	let runnerPending = null;
	let runnerResumeBusy = false;
	let currentEditorAgentId = '';
	let creatingAgent = false;
	let savingAgent = false;

	const ENABLED_FILTER_OPTIONS = [
		{ value: '', label: MB_UI_TEXT.all_states },
		{ value: '1', label: MB_UI_TEXT.enabled },
		{ value: '0', label: MB_UI_TEXT.disabled }
	];

	const POLICY_FILTER_OPTIONS = [{ value: '', label: mbText('all_policies', 'All policies') }].concat(
		(POLICY_OPTIONS || []).map((option) => ({
			value: String(option.id || ''),
			label: String(option.label || option.id || '')
		})).filter((option) => option.value !== '')
	);

	const layout = {
		type: 'stack',
		className: 'mg-layout-root',
		children: [
			{
				type: 'zone',
				key: 'toolbar',
				className: 'agent-admin-panel agent-admin-panel--main'
			},
			{
				type: 'zone',
				key: 'filters',
				className: 'agent-admin-panel agent-admin-panel--filters'
			},
			{
				type: 'view',
				key: 'main',
				className: 'mg-admin-table-view'
			},
			{
				type: 'zone',
				key: 'footerInfo',
				className: 'agent-admin-panel'
			}
		]
	};

	function log(label, value = undefined) {
		if (lifetime.signal.aborted || !root.isConnected) return;
		const message = value === undefined ? String(label) : String(label) + ' ' + stringifyJson(value);
		const logElement = document.querySelector(LOG_SELECTOR);

		console.log('[AgentAdmin]', label, value === undefined ? '' : value);

		if (logElement) {
			logElement.textContent = (logElement.textContent === mbText('status_log_will_appear_here', 'Status log will appear here.') ? '' : logElement.textContent + '\n') + message;
		}
	}

	function setLog(message) {
		if (lifetime.signal.aborted || !root.isConnected) return;
		const output = document.querySelector(OUTPUT_SELECTOR);

		if (!output) {
			return;
		}

		output.innerHTML = '';
		const label = document.createElement('strong');
		label.textContent = mbText('last_action', 'Last action:');
		output.appendChild(label);
		output.appendChild(document.createTextNode(' ' + message));
	}

	function stringifyJson(value) {
		try {
			return JSON.stringify(value, null, 2);
		} catch (error) {
			return String(value);
		}
	}

	async function copyText(text) {
		if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
			await navigator.clipboard.writeText(String(text || ''));
			return;
		}

		const textarea = document.createElement('textarea');
		textarea.value = String(text || '');
		textarea.setAttribute('readonly', 'readonly');
		textarea.style.position = 'fixed';
		textarea.style.left = '-9999px';
		document.body.appendChild(textarea);
		textarea.select();
		document.execCommand('copy');
		textarea.remove();
	}

	function createElement(className = '', text = '') {
		const element = document.createElement('div');

		if (className) {
			element.className = className;
		}

		if (text !== '') {
			element.textContent = text;
		}

		return element;
	}

	function createButton(className, text) {
		const button = document.createElement('button');
		button.type = 'button';
		button.className = className;
		button.textContent = text;

		return button;
	}

	function getText(value, placeholder = '-') {
		if (value === null || value === undefined || value === '') {
			return placeholder;
		}

		return String(value);
	}

	async function postJson(payload) {
		log('POST JSON start', payload && payload.mode === 'run'
			? { mode: payload.mode, id: payload.id, resume: !!payload.resume }
			: payload);

		/*
		 * CRITICAL: Do not change this request contract.
		 * ModularGrid and the BASE3/ILIAS endpoint currently rely on this exact fetch setup:
		 * POST + Content-Type application/json + JSON.stringify(payload).
		 */
		const response = await fetch(ENDPOINT_URL, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json'
			},
			body: JSON.stringify(payload),
			signal: lifetime.signal
		});

		log('POST JSON response status', response.status);

		if (!response.ok) {
			throw new Error('Request failed with status ' + response.status);
		}

		const json = await response.json();
		if (lifetime.signal.aborted || !root.isConnected) throw new DOMException('Aborted', 'AbortError');
		log('POST JSON response body', payload && payload.mode === 'run'
			? { ok: json.ok, mode: json.mode, status: json.status, action: json.action }
			: json);

		return json;
	}

	async function refreshGrid() {
		if (grid) await grid.reload({ page: 1 });
	}

	function renderPills(value) {
		return cellPresentation.createCellPills(value, { emptyText: '-' });
	}

	function renderAgent(value, row) {
		const wrapper = createElement('agent-admin-cell-stack');
		const main = createElement('agent-admin-cell-main');
		main.appendChild(cellPresentation.createCellLabel(getText(row.label || row.agent_id), { icon: 'robot' }));
		const sub = createElement('agent-admin-cell-sub', getText(row.agent_id) + (row.fixed === true ? ' · ' + MB_UI_TEXT.configuration_fixed_editable : ''));

		wrapper.appendChild(main);
		wrapper.appendChild(sub);

		return wrapper;
	}

	function renderPolicy(value, row) {
		const wrapper = createElement('agent-admin-cell-stack');
		const main = createElement('agent-admin-cell-main', getText(row.policy_label || row.policy));
		const sub = createElement('agent-admin-cell-sub', getText(row.policy_data_text));

		wrapper.appendChild(main);
		wrapper.appendChild(sub);

		return wrapper;
	}

	function renderAgentProfiles(value, row) {
		const wrapper = createElement('agent-admin-cell-stack');
		const main = createElement('agent-admin-cell-main', getText(row.orchestrator_profile, DEFAULT_ORCHESTRATOR_PROFILE));
		const toolText = row.tool_profile_count > 0 ? getText(row.tool_profile_text) : 'no tool profile';
		const memoryText = row.memory_profile ? 'memory: ' + getText(row.memory_profile) : 'memory: legacy';
		const sub = createElement('agent-admin-cell-sub', toolText + ' / ' + memoryText);
		wrapper.appendChild(main);
		wrapper.appendChild(sub);
		return wrapper;
	}

	function buildFilterPayload(filters) {
		const result = {};

		Object.entries(filters || {}).forEach(([key, value]) => {
			if (value === '' || value === null || value === undefined) {
				return;
			}

			result[key] = value;
		});

		return result;
	}

	function getAgentIdFromRow(row) {
		if (!row || typeof row !== 'object') {
			return '';
		}

		return String(row.agent_id || row.id || '').trim();
	}

	async function loadRemoteRecord(row) {
		const id = getAgentIdFromRow(row);

		if (!id) {
			throw new Error('Missing agent id for detail request.');
		}

		const response = await postJson({
			mode: 'record',
			id
		});

		if (!response || !response.ok || !response.record) {
			throw new Error(response && response.error ? response.error : 'No record returned for ' + id);
		}

		return response.record;
	}

	function createDetailLoadingPlaceholder(row) {
		return createElement('agent-admin-startup', 'Loading record for ' + getText(getAgentIdFromRow(row)) + '...');
	}

	function createDetailErrorPlaceholder(row, error) {
		return createElement('agent-admin-startup agent-admin-startup-error', 'Failed to load record for ' + getText(getAgentIdFromRow(row)) + ': ' + getText(error && error.message ? error.message : error));
	}

	function createDetailRow(key, value) {
		const row = createElement('agent-admin-detail-row');
		row.appendChild(createElement('agent-admin-detail-key', key));
		row.appendChild(createElement('', getText(value)));

		return row;
	}

	function renderAgentDetail(context) {
		const record = context && context.payload ? context.payload : null;

		if (!record || typeof record !== 'object') {
			return document.createTextNode(getText(record));
		}

		const wrapper = createElement('agent-admin-detail');
		const left = createElement('agent-admin-detail-card');
		const right = createElement('agent-admin-detail-card');
		const pre = document.createElement('pre');

		left.appendChild(createElement('agent-admin-detail-title', getText(record.label || record.agent_id || record.id)));
		left.appendChild(createDetailRow(mbText('id', 'ID'), record.agent_id || record.id));
		if (record.fixed) {
			left.appendChild(createDetailRow(mbText('agent_type', 'Agent type'), mbText('fixed_agent', 'Fixed agent')));
		}
		left.appendChild(createDetailRow(mbText('label', 'Label'), record.label));
		left.appendChild(createDetailRow(mbText('enabled', 'Enabled'), record.enabled ? 'yes' : 'no'));
		left.appendChild(createDetailRow(mbText('policy', 'Policy'), record.policy_label || record.policy));
		left.appendChild(createDetailRow(mbText('policy_data', 'Policy data'), record.policy_data_text));
		left.appendChild(createDetailRow(mbText('agent_runtime', 'Agent runtime'), record.agent_runtime));
		left.appendChild(createDetailRow(mbText('provider', 'Provider'), record.agent_provider));
		left.appendChild(createDetailRow(mbText('model', 'Model'), record.agent_model));
		left.appendChild(createDetailRow(mbText('orchestrator_profile', 'Orchestrator profile'), record.orchestrator_profile));
		left.appendChild(createDetailRow(mbText('tool_profiles', 'Tool profiles'), record.tool_profile_text || 'none'));
		left.appendChild(createDetailRow(mbText('memory_profile', 'Memory profile'), record.memory_profile || 'none'));
				left.appendChild(createDetailRow(mbText('context_profile', 'Context profile'), record.context_profile || 'none'));
		left.appendChild(createDetailRow(mbText('direct_components', 'Direct components'), record.component_count));
		left.appendChild(createDetailRow(mbText('user_prompt', 'User prompt'), record.user_prompt_preview));

		right.appendChild(createElement('agent-admin-detail-title', 'Settings JSON'));
		pre.className = 'agent-admin-json';
		pre.textContent = record.settings_json || stringifyJson(record);
		right.appendChild(pre);

		wrapper.appendChild(left);
		wrapper.appendChild(right);

		return wrapper;
	}


	function getEditorElements() {
		const content = document.getElementById('agent-admin-editor-content');

		return {
			content,
			form: document.getElementById('base3_agent_admin_editor_form')
		};
	}

	function getRunnerElements() {
		return {
			content: document.getElementById('agent-admin-runner-content'),
			id: document.getElementById('agent-admin-runner-id'),
			prompt: document.getElementById('agent-admin-runner-prompt'),
			result: document.getElementById('agent-admin-runner-result'),
			output: document.getElementById('agent-admin-runner-output'),
			interactions: document.getElementById('agent-admin-runner-interactions'),
			resume: document.getElementById('agent-admin-runner-resume'),
			jobReview: document.getElementById('agent-admin-runner-job-review'),
			jobReset: document.getElementById('agent-admin-runner-job-reset'),
			grants: document.getElementById('agent-admin-runner-grants')
		};
	}


	function setEditorStatus(message, type = '') {
		if (!editorDialog || typeof editorDialog.execute !== 'function') {
			return;
		}

		editorDialog.execute('setStatus', {
			message: message || '',
			type
		});
	}

	function setFormValue(form, name, value) {
		const field = form.elements.namedItem(name);

		if (!field) {
			return;
		}

		field.value = value === null || value === undefined ? '' : String(value);
	}

	function getFormFieldValue(form, name) {
		const field = form.elements.namedItem(name);

		if (!field) {
			return '';
		}

		return String(field.value || '').trim();
	}

	function normalizeTechnicalKey(value) {
		return String(value || '').toLowerCase().trim().replace(/[^a-z0-9._-]+/g, '');
	}


	function encodeUtf8Base64(value) {
		value = String(value === null || value === undefined ? '' : value);

		if (window.TextEncoder) {
			const bytes = new TextEncoder().encode(value);
			let binary = '';
			const chunkSize = 0x8000;

			for (let offset = 0; offset < bytes.length; offset += chunkSize) {
				const chunk = bytes.subarray(offset, offset + chunkSize);
				binary += String.fromCharCode.apply(null, Array.prototype.slice.call(chunk));
			}

			return btoa(binary);
		}

		return btoa(unescape(encodeURIComponent(value)));
	}

	function getPolicyOptionById(policyId) {
		policyId = String(policyId || '');

		for (let i = 0; i < POLICY_OPTIONS.length; i++) {
			if (String(POLICY_OPTIONS[i].id || '') === policyId) {
				return POLICY_OPTIONS[i];
			}
		}

		return null;
	}

	function getPolicySchemaProperties(schema) {
		if (schema && schema.properties && typeof schema.properties === 'object' && !Array.isArray(schema.properties)) {
			return schema.properties;
		}

		if (schema && schema.fields && typeof schema.fields === 'object' && !Array.isArray(schema.fields)) {
			return schema.fields;
		}

		if (schema && schema.data && schema.data.properties && typeof schema.data.properties === 'object' && !Array.isArray(schema.data.properties)) {
			return schema.data.properties;
		}

		return {};
	}

	function getPolicySchemaRequired(schema) {
		if (Array.isArray(schema && schema.required)) {
			return schema.required.map(String);
		}

		if (schema && schema.data && Array.isArray(schema.data.required)) {
			return schema.data.required.map(String);
		}

		return [];
	}

	function getPolicySchemaType(schema) {
		let type = schema && schema.type !== undefined ? schema.type : 'string';

		if (Array.isArray(type)) {
			type = type.find((item) => item !== 'null') || 'string';
		}

		return String(type || 'string');
	}

	function getPolicySchemaDefault(schema) {
		if (schema && Object.prototype.hasOwnProperty.call(schema, 'default')) {
			return schema.default;
		}

		const type = getPolicySchemaType(schema);

		if (type === 'boolean') {
			return false;
		}

		if (type === 'array') {
			return [];
		}

		if (type === 'object') {
			return {};
		}

		return '';
	}

	function markAdminPolicyControl(control, key, type) {
		control.setAttribute('data-base3-agent-policy-key', key);
		control.setAttribute('data-base3-agent-policy-type', type);
		control.addEventListener('input', () => syncAdminPolicyData(getEditorElements().form));
		control.addEventListener('change', () => syncAdminPolicyData(getEditorElements().form));

		return control;
	}

	function createAdminPolicyControl(key, property, value) {
		const type = getPolicySchemaType(property);
		const enumValues = Array.isArray(property && property.enum) ? property.enum : [];
		let control;

		if (sharedSchemaForm.isEnumList(property)) {
			control = sharedSchemaForm.createInput(property, value, {name: 'policy_data[' + key + '][]'});

			return markAdminPolicyControl(control, key, type);
		}

		if (enumValues.length > 0) {
			control = sharedSchemaForm.createInput(property, value);
			control.name = 'policy_data[' + key + ']';
			control.className = 'form-control';

			return markAdminPolicyControl(control, key, type);
		}

		if (type === 'boolean') {
			const label = document.createElement('label');
			const hidden = document.createElement('input');
			const checkbox = document.createElement('input');

			label.className = 'base3-agent-checkbox-row';
			hidden.type = 'hidden';
			hidden.name = 'policy_data[' + key + ']';
			hidden.value = '0';
			checkbox.type = 'checkbox';
			checkbox.name = 'policy_data[' + key + ']';
			checkbox.value = '1';
			checkbox.checked = !!value && String(value) !== '0';
			markAdminPolicyControl(checkbox, key, type);
			label.appendChild(hidden);
			label.appendChild(checkbox);
			label.appendChild(document.createTextNode(' Enabled'));

			return label;
		}

		if (type === 'object' || type === 'array') {
			control = document.createElement('textarea');
			control.name = 'policy_data[' + key + ']';
			control.className = 'form-control base3-agent-json';
			control.value = stringifyJson(value === undefined ? getPolicySchemaDefault(property) : value);

			return markAdminPolicyControl(control, key, type);
		}

		control = sharedSchemaForm.createInput({...property, type}, value);
		control.name = 'policy_data[' + key + ']';
		control.className = 'form-control';

		return markAdminPolicyControl(control, key, type);
	}

	function renderAdminPolicyFields(form, policyId, data = {}) {
		const root = getAgentFieldsRoot(form);
		const policyFields = root ? root.querySelector('[data-base3-agent-policy-fields]') : null;

		if (!policyFields) {
			return;
		}

		policyId = String(policyId || '');
		data = data && typeof data === 'object' && !Array.isArray(data) ? data : {};
		policyFields.replaceChildren();

		const option = getPolicyOptionById(policyId);
		const schema = option && option.schema && typeof option.schema === 'object' ? option.schema : {};
		const properties = getPolicySchemaProperties(schema);
		const required = getPolicySchemaRequired(schema);
		const keys = Object.keys(properties);

		if (keys.length === 0) {
			policyFields.appendChild(createElement('base3-agent-policy-empty', policyId ? 'This policy does not expose configurable fields.' : 'Select a timing policy.'));
			syncAdminPolicyData(form);
			return;
		}

		keys.forEach((key) => {
			const property = properties[key] || {};
			const row = createElement('base3-agent-policy-field' + (required.indexOf(key) !== -1 ? ' base3-agent-policy-field-required' : ''));
			const label = document.createElement(sharedSchemaForm.isEnumList(property) ? 'span' : 'label');
			label.className = 'base3-agent-policy-label';
			label.textContent = property.title || key;
			const controlCell = createElement('base3-agent-policy-control');
			const value = Object.prototype.hasOwnProperty.call(data, key) ? data[key] : getPolicySchemaDefault(property);
			const description = String(property.description || '');

			const control = createAdminPolicyControl(key, property, value);
			if (sharedSchemaForm.isEnumListControl(control)) {
				control.id = form.id + '_policy_' + key;
				label.id = control.id + '_label';
				control.setAttribute('aria-labelledby', label.id);
			} else if (control.matches('input,select,textarea')) {
				control.id = form.id + '_policy_' + key;
				label.htmlFor = control.id;
			}
			controlCell.appendChild(control);

			if (description !== '') {
				const hint = createElement('base3-agent-help', description);
				if (control.id) {
					hint.id = control.id + '_hint';
					control.setAttribute('aria-describedby', hint.id);
				}
				controlCell.appendChild(hint);
			}

			row.appendChild(label);
			row.appendChild(controlCell);
			policyFields.appendChild(row);
		});

		syncAdminPolicyData(form);
	}

	function readAdminPolicyControlValue(control) {
		const type = control.getAttribute('data-base3-agent-policy-type') || 'string';

		if (type === 'boolean') {
			return !!control.checked;
		}

		if (type === 'integer') {
			return control.value === '' ? null : Number(control.value);
		}

		if (type === 'number') {
			return control.value === '' ? null : Number(control.value);
		}

		if (type === 'array' && sharedSchemaForm.isEnumListControl(control)) return sharedSchemaForm.readEnumList(control);

		if (type === 'object' || type === 'array') {
			try {
				return JSON.parse(control.value || (type === 'array' ? '[]' : '{}'));
			} catch (error) {
				return type === 'array' ? [] : {};
			}
		}

		return control.value;
	}

	function syncAdminPolicyData(form) {
		const root = getAgentFieldsRoot(form);

		if (!root) {
			return {};
		}

		const data = {};
		root.querySelectorAll('[data-base3-agent-policy-key]').forEach((control) => {
			const key = control.getAttribute('data-base3-agent-policy-key') || '';

			if (key === '') {
				return;
			}

			data[key] = readAdminPolicyControlValue(control);
		});

		const json = stringifyJson(data) || '{}';
		const jsonField = root.querySelector('[data-base3-agent-policy-data-json]');
		const b64Field = root.querySelector('[data-base3-agent-policy-data-b64]');

		if (jsonField) {
			jsonField.value = json;
		}

		if (b64Field) {
			b64Field.value = encodeUtf8Base64(json);
		}

		return data;
	}

	function getAgentFieldsRoot(form) {
		return form ? form.querySelector('[data-base3-agent-fields]') : null;
	}


	function setCheckboxField(form, name, checked) {
		const field = form.elements.namedItem(name);

		if (field && typeof field.checked === 'boolean') {
			field.checked = !!checked;
		}
	}

	function updateAgentConfigFallback(form, values) {
		const agentRoot = form.querySelector('[data-base3-agent-config-root]');

		if (agentRoot && typeof agentRoot.__base3AgentConfigUpdateValues === 'function') {
			try {
				agentRoot.__base3AgentConfigUpdateValues(values);
				log('agent runtime form helper updated values', { runtime: values.agent_runtime || '' });
			} catch (error) {
				log('agent runtime form helper failed', error && error.message ? error.message : String(error));
			}
		}

		if (agentRoot && typeof agentRoot.__base3AgentConfigPrepareSubmit === 'function') {
			try {
				agentRoot.__base3AgentConfigPrepareSubmit();
			} catch (error) {
				log('agent config prepare helper failed', error && error.message ? error.message : String(error));
			}
		}
	}

	function updateAgentFormFallback(form, values) {
		const policyId = String(values.policy_policy || values.policy || '').trim();
		const policyData = values.policy_data && typeof values.policy_data === 'object' && !Array.isArray(values.policy_data) ? values.policy_data : {};
		const policySelect = form.querySelector('[data-base3-agent-policy-select]');
		const groupField = form.elements.namedItem('agent_config_group');
		const nameField = form.elements.namedItem('agent_config_name');

		setCheckboxField(form, 'enabled', !Object.prototype.hasOwnProperty.call(values, 'enabled') || !!values.enabled);
		setFormValue(form, 'label', values.label || '');
		setFormValue(form, 'user_prompt', values.user_prompt || '');

		if (groupField) {
			groupField.value = SETTINGS_GROUP;
		}

		if (nameField) {
			nameField.value = values.agent_config_name || values.agent_id || values.id || '';
		}

		if (policySelect) {
			policySelect.value = policyId;
			renderAdminPolicyFields(form, policyId, policyData);
		}
		else {
			syncAdminPolicyData(form);
		}

		updateAgentConfigFallback(form, values);
	}


	function buildEditorButtons(isExisting = false, isFixed = false) {
		const buttons = [];

		if (isExisting && !isFixed) {
			buttons.push({
				key: 'delete-agent-current',
				label: mbText('delete', 'Delete'),
				danger: true,
				async action() {
					await deleteCurrentAgentFromEditor();
				}
			});
		}

		buttons.push(
			{
				key: 'copy-payload',
				label: mbText('copy_payload', 'Copy payload'),
				async action() {
					await copyEditorPayload();
				}
			},
			{
				key: 'cancel',
				label: mbText('cancel', 'Cancel'),
				action: 'close'
			},
			{
				key: 'save-agent',
				label: mbText('save', 'Save'),
				primary: true,
				busyLabel: 'Saving...',
				async action() {
					await saveEditorPayload();
				}
			}
		);

		return buttons;
	}

	function initEditorDialog(modularDialogModule) {
		if (editorDialog) {
			return editorDialog;
		}

		if (!modularDialogModule || typeof modularDialogModule.createStandardDialog !== 'function') {
			throw new Error('ModularDialog createStandardDialog export not found.');
		}

		const content = document.getElementById('agent-admin-editor-content');

		if (!content) {
			throw new Error('Agent editor content not found.');
		}

		content.hidden = false;

		editorDialog = modularDialogModule.createStandardDialog({
			strings: mbStringSet('cs_dialog_'),
			id: 'agent-admin-editor-dialog',
			className: 'agent-admin-editor-dialog',
			surfaceClassName: 'agent-admin-dialog-surface',
			size: 'large',
			title: mbText('agent_editor', 'Agent editor'),
			content,
			status: '',
			closeButtonPlugin: {
				label: mbText('close', 'Close')
			},
			statusPlugin: {
				renderEmpty: true
			},
			buttons: buildEditorButtons(false)
		});

		editorDialog.on('afterClose', () => {
			const elements = getEditorElements();
			if (elements.form && typeof elements.form.__base3AgentResourcesClear === 'function') {
				elements.form.__base3AgentResourcesClear();
			}
			currentEditorAgentId = '';
			setEditorStatus('', '');
		});

		editorDialog.init();

		return editorDialog;
	}

	function updateEditorForm(record) {
		const elements = getEditorElements();

		if (!editorDialog || !elements.content || !elements.form) {
			setLog(mbText('agent_editor_elements_not_found', 'Agent editor elements not found.'));
			return;
		}

		const form = elements.form;
		const fieldsRoot = getAgentFieldsRoot(form);
		record = record && typeof record === 'object' ? record : {};

		form.reset();

		const oldId = String(record.old_id || record.agent_id || record.id || '').trim();
		const currentId = String(record.agent_id || record.id || '').trim();
		const isFixed = record.fixed === true;
		currentEditorAgentId = oldId;
		setFormValue(form, 'old_id', oldId);
		setFormValue(form, 'agent_id', currentId);

		const agentIdField = form.elements.namedItem('agent_id');
		if (agentIdField) {
			agentIdField.readOnly = true;
		}

		const values = Object.assign({}, DEFAULT_RECORD, record, {
			agent_config_group: SETTINGS_GROUP,
			agent_config_name: currentId
		});

		if (fieldsRoot && typeof fieldsRoot.__base3AgentUpdateValues === 'function') {
			try {
				fieldsRoot.__base3AgentUpdateValues(values);
				log('agent form helper updated values', { id: currentId, policy: values.policy_policy || values.policy || '' });
			} catch (error) {
				log('agent form helper failed', error && error.message ? error.message : String(error));
			}
		}
		else {
			log('agent form helper missing; using admin fallback hydration');
		}

		updateAgentFormFallback(form, values);

		const labelField = fieldsRoot ? fieldsRoot.querySelector('[name="label"]') : null;
		if (labelField) {
			labelField.readOnly = isFixed;
		}

		if (typeof form.__base3AgentResourcesConfigure === 'function') {
			form.__base3AgentResourcesConfigure(currentId);
		}
		editorDialog.execute('setTitle', record.is_new_draft === true
			? mbText('add_agent', 'Add agent') : mbText('edit_agent', 'Edit agent'));
		editorDialog.execute('setButtons', buildEditorButtons(oldId !== '', isFixed));
		setEditorStatus(record.is_new_draft === true
			? mbText('agent_draft_ready', 'A disabled agent draft was created. Files can now be uploaded.')
			: mbText('agent_editor_ready', 'Editor opened. Save is enabled.'), 'ok');
		editorDialog.open({ source: 'agentEditor', agentId: currentId });
		setLog(mbText('opened_editor_for_prefix', 'Opened editor for ') + getText(currentId, 'new agent'));
	}

	async function openNewEditor() {
		if (creatingAgent) {
			return;
		}

		creatingAgent = true;
		setLog(mbText('agent_creating', 'Creating an inactive agent draft...'));
		try {
			const response = await postJson({ mode: 'create' });
			if (!response || !response.ok || !response.record || !response.record.agent_id) {
				throw new Error(response && response.error ? response.error : mbText('agent_create_failed', 'Agent draft could not be created.'));
			}
			updateEditorForm(response.record);
			try {
				await refreshGrid();
			} catch (error) {
				log('draft created; grid refresh failed', error && error.message ? error.message : String(error));
			}
		} catch (error) {
			setLog(mbText('agent_create_failed', 'Agent draft could not be created.') + ' ' + getText(error && error.message ? error.message : error));
		} finally {
			creatingAgent = false;
		}
	}

	function closeEditor() {
		if (!editorDialog) {
			return;
		}

		editorDialog.close({ source: 'agentEditor' });
		setLog(mbText('closed_editor', 'Closed editor.'));
	}

	async function openEditorFromRow(row) {
		try {
			setLog(mbText('loading_record_for_editor_prefix', 'Loading record for editor: ') + getText(getAgentIdFromRow(row)));
			const record = await loadRemoteRecord(row);
			updateEditorForm(record);
		} catch (error) {
			setLog(mbText('could_not_open_editor_prefix', 'Could not open editor: ') + getText(error && error.message ? error.message : error));
		}
	}


	function setRunnerStatus(message, type = '') {
		if (!runnerDialog || typeof runnerDialog.execute !== 'function') {
			return;
		}

		runnerDialog.execute('setStatus', {
			message: message || '',
			type
		});
	}

	function initRunnerDialog(modularDialogModule) {
		if (runnerDialog) {
			return runnerDialog;
		}

		if (!modularDialogModule || typeof modularDialogModule.createStandardDialog !== 'function') {
			throw new Error('ModularDialog createStandardDialog export not found.');
		}

		const content = document.getElementById('agent-admin-runner-content');

		if (!content) {
			throw new Error('Agent runner content not found.');
		}

		content.hidden = false;

		runnerDialog = modularDialogModule.createStandardDialog({
			strings: mbStringSet('cs_dialog_'),
			id: 'agent-admin-runner-dialog',
			className: 'agent-admin-runner-dialog',
			surfaceClassName: 'agent-admin-runner-dialog-surface',
			size: 'large',
			title: mbText('run_agent', 'Run agent'),
			content,
			status: 'Ready.',
			closeButtonPlugin: {
				label: mbText('close', 'Close')
			},
			statusPlugin: {
				renderEmpty: true
			},
			buttons: [
				{
					key: 'close-runner',
					label: mbText('close', 'Close'),
					action: 'close'
				},
				{
					key: 'run-agent',
					label: mbText('run_agent', 'Run agent'),
					primary: true,
					busyLabel: mbText('running', 'Running...'),
					async action() {
						await runAgentFromDialog();
					}
				}
			]
		});

		runnerDialog.init();
		const reviewButton = document.getElementById('agent-admin-runner-job-review');
		if (reviewButton) {
			reviewButton.addEventListener('click', reviewScheduledAgentFromDialog);
		}
		const resetButton = document.getElementById('agent-admin-runner-job-reset');
		if (resetButton) {
			resetButton.addEventListener('click', resetScheduledAgentFromDialog);
		}
		const resumeButton = document.getElementById('agent-admin-runner-resume');
		if (resumeButton) {
			resumeButton.addEventListener('click', resumeAgentFromDialog);
		}

		return runnerDialog;
	}

	function updateRunnerForm(record) {
		const elements = getRunnerElements();
		record = record && typeof record === 'object' ? record : {};

		if (!runnerDialog || !elements.content || !elements.id || !elements.prompt || !elements.result) {
			setLog(mbText('agent_runner_elements_not_found', 'Agent runner elements not found.'));
			return;
		}

		const id = String(record.agent_id || record.id || '').trim();
		const label = String(record.label || id || 'agent');

		renderRunnerApprovalGrants(record);
		if (elements.jobReset) elements.jobReset.hidden = true;
		runnerPending = null;
		renderRunnerInteractions(elements, null);
		elements.id.value = id;
		elements.prompt.value = String(record.user_prompt || '');
		elements.result.textContent = mbText('result_will_appear_here', 'Result will appear here.');

		if (elements.output) {
			elements.output.textContent = mbText('raw_output_will_appear_here', 'Raw output will appear here.');
		}

		runnerDialog.execute('setTitle', 'Run agent: ' + getText(label));
		setRunnerStatus('Ready.', 'ok');
		runnerDialog.open({ source: 'agentRunner', agentId: id });
		setLog(mbText('opened_runner_for_prefix', 'Opened runner for ') + getText(id));
	}

	async function openRunnerFromRow(row) {
		try {
			setLog(mbText('loading_record_for_runner_prefix', 'Loading record for runner: ') + getText(getAgentIdFromRow(row)));
			const record = await loadRemoteRecord(row);
			updateRunnerForm(record);
		} catch (error) {
			setLog(mbText('could_not_open_runner_prefix', 'Could not open runner: ') + getText(error && error.message ? error.message : error));
		}
	}

	function closeRunner() {
		if (!runnerDialog) {
			return;
		}

		runnerDialog.close({ source: 'agentRunner' });
		setLog(mbText('closed_runner', 'Closed runner.'));
	}

	async function runAgentFromDialog() {
		const elements = getRunnerElements();

		if (!elements.id || !elements.prompt || !elements.result) {
			setLog(mbText('run_failed_agent_runner_elements_not_found', 'Run failed: agent runner elements not found.'));
			return;
		}

		const id = String(elements.id.value || '').trim();

		if (!id) {
			setRunnerStatus('Agent ID is missing.', 'error');
			return;
		}

		elements.result.textContent = mbText('running', 'Running...');
		setRunnerStatus('Running agent...', '');
		setLog(mbText('running_agent_prefix', 'Running agent ') + id);

		try {
			const response = await postJson({
				mode: 'run',
				id,
				user_prompt: elements.prompt.value || ''
			});

			if (!response) {
				throw new Error('Run failed without a response.');
			}

			renderRunnerResponse(elements, response);
			if (!response.ok) {
				const message = String(response.result_text || response.flow_error || response.error || 'Run failed.');
				setRunnerStatus(message, 'error');
				setLog(mbText('run_failed_for_prefix', 'Run failed for ') + id + ': ' + message);
				return;
			}

			if (response.action === 'interaction_required') {
				setRunnerStatus(mbText('hitl_awaiting_decision', ''), '');
				return;
			}
			setRunnerStatus('Agent response received.', 'ok');
			setLog(mbText('agent_response_received_for_prefix', 'Agent response received for ') + id + '.');
		} catch (error) {
			const message = getText(error && error.message ? error.message : error);
			elements.result.textContent = message;

			if (elements.output) {
				elements.output.textContent = '';
			}

			setRunnerStatus(message, 'error');
			setLog(mbText('run_failed_prefix', 'Run failed: ') + message);
		}
	}

	async function reviewScheduledAgentFromDialog() {
		const elements = getRunnerElements();
		if (!elements.id || !elements.result || runnerResumeBusy) return;
		setRunnerStatus(mbText('hitl_job_loading', ''), '');
		try {
			const response = await postJson({ mode: 'job_review', id: elements.id.value });
			renderRunnerResponse(elements, response);
			if (elements.jobReset) elements.jobReset.hidden = response.action !== 'expired_hold';
			setRunnerStatus(response.action === 'interaction_required'
				? mbText('hitl_awaiting_decision', '')
				: response.action === 'expired_hold' ? mbText('hitl_job_expired_hold', '')
				: String(response.message_text || response.error || ''), response.ok ? 'ok' : 'error');
		} catch (error) {
			setRunnerStatus(String(error && error.message ? error.message : error), 'error');
		}
	}


	async function resetScheduledAgentFromDialog() {
		const elements = getRunnerElements();
		if (!elements.id || !elements.jobReset || runnerResumeBusy) return;
		if (!window.confirm(mbText('hitl_job_reset_confirm', ''))) return;
		elements.jobReset.disabled = true;
		try {
			const response = await postJson({ mode: 'job_reset', id: elements.id.value });
			if (!response.ok) throw new Error(String(response.error || mbText('hitl_job_reset_failed', '')));
			elements.jobReset.hidden = true;
			setRunnerStatus(mbText('hitl_job_reset_success', ''), 'ok');
		} catch (error) {
			setRunnerStatus(String(error && error.message ? error.message : error), 'error');
		} finally {
			elements.jobReset.disabled = false;
		}
	}

	function renderRunnerApprovalGrants(record) {
		const elements = getRunnerElements();
		if (!elements.grants) return;
		elements.grants.replaceChildren();
		const grants = record && record.tool_approval_grants && typeof record.tool_approval_grants === 'object'
			? record.tool_approval_grants : {};
		const names = Object.keys(grants).filter(name => grants[name] && grants[name].scope === 'agent');
		if (names.length === 0) {
			elements.grants.hidden = true;
			return;
		}
		elements.grants.hidden = false;
		const heading = document.createElement('h3');
		heading.textContent = mbText('hitl_agent_grants_title', '');
		elements.grants.appendChild(heading);
		names.forEach(name => {
			const item = createElement('agent-admin-runner-interaction');
			const label = document.createElement('p');
			label.textContent = name;
			item.appendChild(label);
			const remove = document.createElement('button');
			remove.type = 'button';
			remove.className = 'agent-admin-button';
			remove.textContent = mbText('hitl_revoke_agent_approval', '');
			remove.addEventListener('click', async () => {
				if (!window.confirm(mbText('hitl_revoke_agent_confirm', ''))) return;
				remove.disabled = true;
				try {
					const response = await postJson({ mode: 'revoke_approval', id: elements.id.value, tool_name: name });
					if (!response.ok) throw new Error(String(response.error || mbText('hitl_agent_approval_revoke_failed', '')));
					renderRunnerApprovalGrants(response.record);
					setRunnerStatus(mbText('hitl_approval_revoked', ''), 'ok');
				} catch (error) {
					remove.disabled = false;
					setRunnerStatus(String(error && error.message ? error.message : error), 'error');
				}
			});
			item.appendChild(remove);
			elements.grants.appendChild(item);
		});
	}

	async function refreshRunnerApprovalGrants() {
		const elements = getRunnerElements();
		if (!elements.id || !elements.id.value) return;
		const response = await postJson({ mode: 'record', id: elements.id.value });
		if (response && response.ok) renderRunnerApprovalGrants(response.record);
	}

	function renderRunnerInteractions(elements, response) {
		if (!elements.interactions || !elements.resume) {
			return;
		}
		elements.interactions.replaceChildren();
		const requests = response && response.action === 'interaction_required'
			&& Array.isArray(response.interaction_requests) ? response.interaction_requests : [];
		const handle = response && typeof response.resume_handle === 'string'
			? response.resume_handle.trim() : '';
		runnerPending = handle && requests.length ? { handle, requests, mode: response.mode === 'job_review' ? 'job_review' : 'run' } : null;
		elements.interactions.hidden = !runnerPending;
		elements.resume.hidden = !runnerPending;
		elements.resume.disabled = false;
		if (!runnerPending) {
			return;
		}

		requests.forEach((request, index) => {
			const panel = createElement('agent-admin-runner-interaction');
			const title = document.createElement('h3');
			title.textContent = String(request.title || mbText('hitl_review_title', ''));
			panel.appendChild(title);
			const message = document.createElement('p');
			message.textContent = String(request.message || '');
			panel.appendChild(message);
			const risk = document.createElement('p');
			risk.textContent = mbText('risk', '') + ': ' + mbText(String(request.risk || 'medium'), String(request.risk || 'medium'));
			panel.appendChild(risk);

			const action = request.action && typeof request.action === 'object' ? request.action : {};
			const details = document.createElement('details');
			const summary = document.createElement('summary');
			summary.textContent = mbText('hitl_action_details', '');
			details.appendChild(summary);
			const detailContent = document.createElement('pre');
			detailContent.textContent = stringifyJson({
				risk: request.risk || '',
				tool: action.name || '',
				arguments: action.input || {},
				review: request.summary || {},
				expires_at: response.expires_at || ''
			});
			details.appendChild(detailContent);
			panel.appendChild(details);

			const selectionId = 'agent-admin-hitl-choice-' + index;
			const label = document.createElement('label');
			label.htmlFor = selectionId;
			label.textContent = mbText('hitl_decision_label', '');
			panel.appendChild(label);
			const select = document.createElement('select');
			select.id = selectionId;
			select.dataset.requestId = String(request.id || '');
			select.dataset.kind = String(request.kind || '');
			const choices = [
				['', mbText('hitl_select_decision', '')],
				['deny', mbText('hitl_deny', '')]
			];
			if (request.kind === 'approval') {
				choices.splice(1, 0, ['approve', mbText('hitl_approve_once', '')]);
				if (runnerPending.mode === 'run') {
					choices.splice(2, 0, ['approve_agent', mbText('hitl_approve_agent', '')]);
				}
			} else {
				choices.splice(1, 0, ['submit', mbText('hitl_submit_input', '')]);
			}
			choices.forEach(([value, labelText]) => {
				const option = document.createElement('option');
				option.value = value;
				option.textContent = labelText;
				select.appendChild(option);
			});
			panel.appendChild(select);

			if (request.kind !== 'approval') {
				const inputLabel = document.createElement('label');
				const inputId = 'agent-admin-hitl-input-' + index;
				inputLabel.htmlFor = inputId;
				inputLabel.textContent = mbText('hitl_arguments_label', '');
				panel.appendChild(inputLabel);
				const input = document.createElement('textarea');
				input.id = inputId;
				input.dataset.requestInput = String(request.id || '');
				input.value = stringifyJson(action.input || {});
				input.hidden = true;
				panel.appendChild(input);
				inputLabel.hidden = true;
				select.addEventListener('change', () => {
					input.hidden = select.value !== 'submit';
					inputLabel.hidden = input.hidden;
				});
			}

			elements.interactions.appendChild(panel);
		});
		const firstSelect = elements.interactions.querySelector('select');
		if (firstSelect) {
			firstSelect.focus();
		}
	}

	async function resumeAgentFromDialog() {
		const elements = getRunnerElements();
		if (!runnerPending || runnerResumeBusy || !elements.id || !elements.interactions || !elements.resume) {
			return;
		}
		const pending = runnerPending;
		const selections = [...elements.interactions.querySelectorAll('select[data-request-id]')];
		const responses = [];
		if (selections.length !== pending.requests.length) {
			setRunnerStatus(mbText('hitl_response_required', ''), 'error');
			return;
		}
		try {
			selections.forEach((select) => {
				const requestId = select.dataset.requestId || '';
				const decision = select.value;
				if (!requestId || !decision) {
					throw new Error(mbText('hitl_response_required', ''));
				}
				const response = {
					request_id: requestId,
					decision: decision === 'approve_agent' ? 'approve' : decision,
					input: {},
					metadata: decision === 'approve_agent' ? { approval_scope: 'agent' } : {}
				};
				if (decision === 'submit') {
					const input = elements.interactions.querySelectorAll('textarea[data-request-input]');
					const field = [...input].find((candidate) => candidate.dataset.requestInput === requestId);
					let values;
					try {
						values = JSON.parse(field ? field.value : '{}');
					} catch (error) {
						throw new Error(mbText('hitl_invalid_arguments', ''));
					}
					if (!values || typeof values !== 'object' || Array.isArray(values)) {
						throw new Error(mbText('hitl_invalid_arguments', ''));
					}
					response.input = values;
				}
				responses.push(response);
			});
		} catch (error) {
			setRunnerStatus(String(error.message || error), 'error');
			return;
		}

		runnerResumeBusy = true;
		elements.resume.disabled = true;
		setRunnerStatus(mbText('hitl_resuming', ''), '');
		try {
			const response = await postJson({
				mode: pending.mode,
				id: elements.id.value,
				resume: { resume_handle: pending.handle, responses }
			});
			renderRunnerResponse(elements, response);
			if (!response.ok) {
				setRunnerStatus(String(response.error || response.flow_error || mbText('hitl_resume_failed', '')), 'error');
				return;
			}
			await refreshRunnerApprovalGrants();
			setRunnerStatus(response.action === 'interaction_required'
				? mbText('hitl_awaiting_decision', '')
				: mbText('hitl_resumed', ''), response.action === 'interaction_required' ? '' : 'ok');
		} catch (error) {
			setRunnerStatus(String(error && error.message ? error.message : error), 'error');
		} finally {
			runnerResumeBusy = false;
			elements.resume.disabled = false;
		}
	}

	function renderRunnerResponse(elements, response) {
		renderRunnerInteractions(elements, response);
		const messageText = String(response.message_text || '');
		const resultText = String(response.result_text || '');

		if (response.action === 'interaction_required') {
			elements.result.textContent = mbText('hitl_awaiting_decision', '');
		}
		else if (messageText !== '') {
			elements.result.textContent = messageText;
		}
		else if (resultText !== '') {
			elements.result.textContent = resultText;
		}
		else {
			elements.result.textContent = stringifyJson(response.output || response);
		}

		if (elements.output) {
			elements.output.textContent = stringifyJson({
				assistant_node_id: response.assistant_node_id || '',
				message: response.message || null,
				flow_error: response.flow_error || '',
				status: response.status || '',
				warnings: response.warnings || [],
				agent_result: response.agent_result || null,
				output: response.output || {}
			});
		}
	}

	function validateEditorForm(form) {
		const id = normalizeTechnicalKey(getFormFieldValue(form, 'agent_id'));

		if (!id) {
			throw new Error('Agent ID is required.');
		}

		return id;
	}

	function prepareConfigFormData(form) {
		const id = validateEditorForm(form);
		const nameField = form.elements.namedItem('agent_config_name');
		const groupField = form.elements.namedItem('agent_config_group');
		const modeField = form.elements.namedItem('mode');
		const fieldsRoot = getAgentFieldsRoot(form);

		if (fieldsRoot) {
			for (const control of fieldsRoot.querySelectorAll('[data-base3-agent-policy-key]')) {
				if (sharedSchemaForm.isEnumListControl(control) && !sharedSchemaForm.validateEnumList(control)) {
					throw new Error(mbText('invalid_timing_configuration', ''));
				}
			}
		}

		if (fieldsRoot && typeof fieldsRoot.__base3AgentPrepareSubmit === 'function') {
			try {
				fieldsRoot.__base3AgentPrepareSubmit();
			} catch (error) {
				log('agent prepare helper failed', error && error.message ? error.message : String(error));
			}
		}

		syncAdminPolicyData(form);

		const agentRoot = form.querySelector('[data-base3-agent-config-root]');
		if (agentRoot && typeof agentRoot.__base3AgentConfigPrepareSubmit === 'function') {
			try {
				agentRoot.__base3AgentConfigPrepareSubmit();
			} catch (error) {
				log('agent config prepare helper failed', error && error.message ? error.message : String(error));
			}
		}

		if (nameField) {
			nameField.value = id;
		}

		if (groupField) {
			groupField.value = SETTINGS_GROUP;
		}

		if (modeField) {
			modeField.value = 'save';
		}

		const formData = new FormData(form);
		formData.set('mode', 'save');
		formData.set('agent_id', id);
		formData.set('agent_config_group', SETTINGS_GROUP);
		formData.set('agent_config_name', id);

		return formData;
	}

	function buildEditorPayloadPreview() {
		const elements = getEditorElements();
		const form = elements.form;

		if (!form) {
			throw new Error('Agent editor form not found.');
		}

		const id = validateEditorForm(form);
		const formData = prepareConfigFormData(form);
		const payload = {};

		formData.forEach((value, key) => {
			if (payload[key] === undefined) {
				payload[key] = value;
				return;
			}

			if (!Array.isArray(payload[key])) {
				payload[key] = [payload[key]];
			}

			payload[key].push(value);
		});

		payload.agent_id = id;
		payload.old_id = getFormFieldValue(form, 'old_id');

		return payload;
	}

	async function copyEditorPayload() {
		try {
			const payload = buildEditorPayloadPreview();
			await copyText(stringifyJson(payload));
			setEditorStatus('Payload copied.', 'ok');
			setLog(mbText('copied_editor_payload_for_prefix', 'Copied editor payload for ') + getText(payload.agent_id, 'new agent'));
		} catch (error) {
			setEditorStatus(error && error.message ? error.message : String(error), 'error');
		}
	}

	async function saveEditorPayload() {
		if (savingAgent) {
			return;
		}
		savingAgent = true;
		try {
			const elements = getEditorElements();

			if (!elements.form) {
				throw new Error('Agent editor form not found.');
			}

			// The dialog performs its own asynchronous save. Validate the
			// controls explicitly instead of allowing a host form submit.
			if (typeof elements.form.reportValidity === 'function' && !elements.form.reportValidity()) {
				return;
			}

			const id = validateEditorForm(elements.form);
			const oldId = getFormFieldValue(elements.form, 'old_id');

			if (oldId !== '' && oldId !== id) {
				throw new Error('Renaming agents is not supported in this editor. Duplicate/create a new record and delete the old one if needed.');
			}

			const resourcesManager = elements.form.__base3AgentResourcesFileManager;
			if (resourcesManager) {
				await resourcesManager.waitForUploads();
			}
			const formData = prepareConfigFormData(elements.form);
			// File resources have their own upload endpoint. The agent
			// settings contain only scalar fields, including PHP-style
			// bracket names. Encode them as a normal form POST rather
			// than multipart/form-data for embedded hosts.
			const body = new URLSearchParams();
			formData.forEach((value, name) => {
				if (typeof value !== 'string') {
					throw new Error(mbText('agent_save_invalid_form_field', 'The agent form contains an unexpected file field.'));
				}
				body.append(name, value);
			});

			setEditorStatus('Saving agent...', '');
			setLog(mbText('saving_agent_prefix', 'Saving agent ') + id);

			const response = await fetch(ENDPOINT_URL, {
				method: 'POST',
				body,
				signal: lifetime.signal,
				credentials: 'same-origin',
				headers: {
					'X-Requested-With': 'XMLHttpRequest'
				}
			});

			if (!response.ok) {
				throw new Error('Save failed with status ' + response.status);
			}

			const json = await response.json();
			if (lifetime.signal.aborted || !root.isConnected) return;
			log('Save response body', json);

			if (!json || json.ok !== true) {
				throw new Error(json && json.error ? json.error : mbText('agent_save_response_invalid', 'The server did not confirm that the agent was saved.'));
			}
			if (json.mode !== 'save' || json.action !== 'saved' ||
				!json.record || String(json.record.agent_id || '') !== id) {
				throw new Error(mbText('agent_save_response_invalid', 'The server did not confirm that the agent was saved.'));
			}

			setEditorStatus('Agent saved. Updating grid...', 'ok');
			closeEditor();
			await refreshGrid();
			setLog(mbText('saved_agent_prefix', 'Saved agent ') + id + '.');
		} catch (error) {
			setEditorStatus(error && error.message ? error.message : String(error), 'error');
			setLog(mbText('save_failed_prefix', 'Save failed: ') + getText(error && error.message ? error.message : error));
		} finally {
			savingAgent = false;
		}
	}

	async function deleteAgentById(id) {
		id = String(id || '').trim();

		if (!id) {
			throw new Error('Missing agent id.');
		}

		const response = await postJson({
			mode: 'delete',
			id
		});

		if (!response || !response.ok) {
			throw new Error(response && response.error ? response.error : 'Delete failed.');
		}

		return response;
	}

	async function deleteAgentFromRow(row) {
		try {
			const id = getAgentIdFromRow(row);

			if (row && row.fixed) {
				throw new Error(mbText('fixed_agent_cannot_be_deleted', 'Fixed agent cannot be deleted: {id}', {id}));
			}

			if (!id) {
				throw new Error('Missing agent id.');
			}

			if (!window.confirm(mbText('delete_agent_confirm', 'Delete agent \"{id}\"?', {id}))) {
				setLog(mbText('delete_cancelled_for_prefix', 'Delete cancelled for ') + id);
				return;
			}

			setLog(mbText('deleting_agent_prefix', 'Deleting agent ') + id);
			const response = await deleteAgentById(id);
			setLog(mbText('deleted_agent_prefix', 'Deleted agent ') + getText(response.id || id, id) + '. Updating grid...');
			await refreshGrid();
			setLog(mbText('deleted_agent_prefix', 'Deleted agent ') + getText(response.id || id, id) + '.');
		} catch (error) {
			setLog(mbText('delete_failed_prefix', 'Delete failed: ') + getText(error && error.message ? error.message : error));
		}
	}

	async function deleteCurrentAgentFromEditor() {
		const elements = getEditorElements();
		const id = currentEditorAgentId || (elements.form ? getFormFieldValue(elements.form, 'old_id') : '');

		if (!id) {
			setEditorStatus('Only existing agents can be deleted from the editor.', 'error');
			return;
		}

		if (!window.confirm(mbText('delete_agent_confirm', 'Delete agent \"{id}\"?', {id}))) {
			setEditorStatus('Delete cancelled.', '');
			return;
		}

		try {
			setEditorStatus('Deleting agent...', '');
			const response = await deleteAgentById(id);
			closeEditor();
			await refreshGrid();
			setLog(mbText('deleted_agent_prefix', 'Deleted agent ') + getText(response.id || id, id) + '.');
		} catch (error) {
			setEditorStatus(getText(error && error.message ? error.message : error), 'error');
		}
	}

	async function reloadStore() {
		try {
			setLog(mbText('reloading_agent_store', 'Reloading agent store.'));
			const response = await postJson({
				mode: 'reload'
			});

			if (!response || !response.ok) {
				throw new Error(response && response.error ? response.error : 'Reload failed.');
			}

			await refreshGrid();
			setLog(mbText('agent_store_reloaded', 'Agent store reloaded.'));
		} catch (error) {
			setLog(mbText('reload_failed_prefix', 'Reload failed: ') + getText(error && error.message ? error.message : error));
		}
	}


	function bindEditorEvents() {
		const elements = getEditorElements();

		if (elements.form) {
			elements.form.addEventListener('submit', (event) => {
				// Prevent native and delegated host submits from
				// navigating away from the editor in embedded UIs.
				event.preventDefault();
				event.stopImmediatePropagation();
				void saveEditorPayload();
			}, true);

			const policySelect = elements.form.querySelector('[data-base3-agent-policy-select]');
			if (policySelect) {
				policySelect.addEventListener('change', () => {
					renderAdminPolicyFields(elements.form, policySelect.value, {});
					setLog(mbText('timing_policy_form_rendered_for_prefix', 'Timing policy form rendered for ') + getText(policySelect.value));
				});
			}
		}

		log('editor events bound');
	}

	function createAgentAdminActionsPlugin() {
		return {
			name: 'agentAdminActions',

			layoutContributions() {
				return [
					{
						zone: 'toolbar',
						order: 5,
						render() {
							const wrapper = document.createElement('div');
							wrapper.className = 'mg-inline-buttons';

							const addButton = createButton(
								'mg-button agent-admin-button-primary',
								MB_UI_TEXT.add_agent
							);

							const reloadButton = createButton(
								'mg-button',
								MB_UI_TEXT.reload
							);

							addButton.addEventListener('click', (event) => {
								event.preventDefault();
								openNewEditor();
							});

							reloadButton.addEventListener('click', (event) => {
								event.preventDefault();
								reloadStore();
							});

							wrapper.append(cellPresentation.addControlIcon(addButton, 'plus-lg'), cellPresentation.addControlIcon(reloadButton, 'arrow-clockwise'));

							return wrapper;
						}
					}
				];
			}
		};
	}

	let cellPresentation;

	async function initGrid(modularGridModule, modularDialogModule) {
		cellPresentation = modularGridModule;
		log('initGrid start');
		initEditorDialog(modularDialogModule);
		initRunnerDialog(modularDialogModule);
		bindEditorEvents();

		const {
			AjaxAdapter,
			ColumnVisibilityPlugin,
			FiltersPlugin,
			HeaderMenuPlugin,
			InfoPlugin,
			ActionStatusPlugin,
			InfiniteScrollPlugin,
			ModularGrid,
			ResetPlugin,
			RowActionsPlugin,
			RowDetailPlugin,
			SearchPlugin
		} = modularGridModule;

		if (!AjaxAdapter || !ModularGrid) {
			throw new Error('ModularGrid module was loaded, but AjaxAdapter or ModularGrid export is missing.');
		}

		const adapter = new AjaxAdapter({
			url: ENDPOINT_URL,
			method: 'POST',
			fetchOptions: { signal: lifetime.signal },
			rowsPath: 'data',
			totalPath: 'total',
			mapRequest(request) {
				const state = grid ? grid.getState() : {};
				const filters = buildFilterPayload(state.filters || {});
				const sortKey = request.sortKey || 'agent_id';
				const sortDirection = request.sortDirection || 'asc';
				const payload = {
					mode: 'page',
					page: request.page || 1,
					pageSize: request.pageSize || BATCH_SIZE,
					search: request.search || '',
					sort: [
						{
							key: sortKey,
							dir: sortDirection,
							type: SORT_TYPES[sortKey] || 'string'
						}
					],
					filters
				};

				log('mapRequest payload', payload);

				return payload;
			}
		});

		log('selected exports', {
			AjaxAdapter: !!AjaxAdapter,
			ColumnVisibilityPlugin: !!ColumnVisibilityPlugin,
			FiltersPlugin: !!FiltersPlugin,
			HeaderMenuPlugin: !!HeaderMenuPlugin,
			InfoPlugin: !!InfoPlugin,
			InfiniteScrollPlugin: !!InfiniteScrollPlugin,
			ModularGrid: !!ModularGrid,
			ResetPlugin: !!ResetPlugin,
			RowActionsPlugin: !!RowActionsPlugin,
			RowDetailPlugin: !!RowDetailPlugin,
			SearchPlugin: !!SearchPlugin
		});

		log('adapter created');

<?php require __DIR__ . '/ProviderConfigTransfer.php'; ?>
		const { providerTransferOptions, copyProviderAction } = createConfigurationRecordTransfer(state => adapter.buildQueryObject(state.query), key => MB_UI_TEXT[key], setLog);
		grid = new ModularGrid(root, {
			strings: mbStringSet('cs_grid_'),
			layout,
			adapter,
			dataMode: 'server',
			server: {
				searchDebounceMs: 220,
				watchStateKeys: ['query', 'filters']
			},
			features: {
				paging: false
			},
			pageSize: BATCH_SIZE,
			sort: {
				key: 'agent_id',
				direction: 'asc'
			},
			plugins: [
				createAgentAdminActionsPlugin(),
				SearchPlugin,
				FiltersPlugin,
				HeaderMenuPlugin,
				InfoPlugin,
				ActionStatusPlugin,
				ColumnVisibilityPlugin,
				ResetPlugin,
				RowActionsPlugin,
				RowDetailPlugin,
				InfiniteScrollPlugin,
				modularGridModule.SelectionPlugin,
				modularGridModule.BulkActionsPlugin,
				modularGridModule.ExportPlugin
			].filter(Boolean),
			pluginOptions: {
				...providerTransferOptions,
				search: {
					zone: 'toolbar',
					order: 10,
					label: mbText('search', 'Search'),
					placeholder: mbText('search_agent_id_policy_or_prompt', 'Search agent id, policy or prompt')
				},
				filters: {
					zone: 'filters',
					order: 10,
					stateKey: 'filters',
					showClearButton: true,
					clearLabel: 'Clear filters',
					fields: [
						{
							key: 'fixed',
							label: MB_UI_TEXT.configuration_origin,
							type: 'select',
							options: [
								{ value: '', label: MB_UI_TEXT.configuration_all_origins },
								{ value: '1', label: MB_UI_TEXT.configuration_fixed },
								{ value: '0', label: MB_UI_TEXT.configuration_custom }
							]
						},
						{
							key: 'enabled',
							label: MB_UI_TEXT.status,
							type: 'select',
							options: ENABLED_FILTER_OPTIONS
						},
						{
							key: 'policy',
							label: mbText('policy', 'Policy'),
							type: 'select',
							options: POLICY_FILTER_OPTIONS
						},
						{
							key: 'model',
							label: mbText('provider_model', 'Provider / model'),
							type: 'text',
							placeholder: mbText('provider_or_model', 'Provider or model'),
							width: 220
						}
					]
				},
				headerMenu: {
					showSortActions: true,
					showClearSortAction: true,
					showHideColumnAction: true
				},
				columnVisibility: {
					zone: ''
				},
				reset: {
					zone: 'toolbar',
					order: 20,
					label: mbText('reset', 'Reset'),
					sections: ['query', 'filters', 'columns', 'detailView', 'selection']
				},
				info: {
					zone: 'footerInfo',
					order: 10,
					displayMode: 'loaded'
				},
				actionStatus: {
					zone: 'footerInfo',
					element: document.querySelector(OUTPUT_SELECTOR)
				},
				rowActions: {
					headerMenu: {
						enabled: true,
						items: [
							{
								type: 'columnVisibility',
								label: mbText('columns', 'Columns'),
								showReset: true,
								resetLabel: 'Reset columns'
							}
						]
					},
					items: [
						{
							key: 'run-agent',
							label: mbText('run_agent', 'Run agent'),
							onClick(context) {
								openRunnerFromRow(context && context.row ? context.row : null);
							}
						},
						{
							key: 'edit-agent',
							label: mbText('edit_agent', 'Edit agent'),
							onClick(context) {
								openEditorFromRow(context && context.row ? context.row : null);
							}
						},
						{
							key: 'delete-agent',
							label: mbText('delete_agent', 'Delete agent'),
							isVisible(context) {
								return !(context && context.row && context.row.fixed);
							},
							onClick(context) {
								deleteAgentFromRow(context && context.row ? context.row : null);
							}
						},
						copyProviderAction
					]
				},
				rowDetail: {
					rowIdKey: 'agent_id',
					clearOnDataReload: true,
					asyncDetail: {
						load(context) {
							log('row detail load', context && context.row ? context.row : null);
							return loadRemoteRecord(context.row);
						},
						renderLoading(context) {
							return createDetailLoadingPlaceholder(context.row);
						},
						renderError(context) {
							return createDetailErrorPlaceholder(context.row, context.error);
						},
						render(context) {
							return renderAgentDetail(context);
						}
					}
				},
				infiniteScroll: {
					threshold: 180,
					pageSize: BATCH_SIZE,
					containerSelector: '.mg-table-scroll'
				}
			},
			columns: [
				{
					key: 'agent_id',
					label: mbText('agent', 'Agent'),
					width: 300,
					headerMenu: {
						defaultSortKey: 'label',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'label', label: mbText('label', 'Label') },
							{ key: 'agent_id', label: mbText('agent_id', 'Agent ID') },
							{ key: 'fixed', label: MB_UI_TEXT.configuration_origin }
						]
					},
					render(value, row) {
						return renderAgent(value, row);
					}
				},
				{
					key: 'enabled',
					label: MB_UI_TEXT.status,
					width: 155,
					visible: true,
					headerMenu: {
						defaultSortKey: 'enabled',
						defaultSortDirection: 'asc',
						sortOptions: [{ key: 'enabled', label: MB_UI_TEXT.status }]
					},
					render(value) {
						const status = value === true ? 'enabled' : 'disabled';
						return cellPresentation.createStatusPill(MB_UI_TEXT[status], status);
					}
				},
				{
					key: 'policy_label',
					label: mbText('timing_policy', 'Timing policy'),
					width: 300,
					headerMenu: {
						defaultSortKey: 'policy_label',
						defaultSortDirection: 'asc'
					},
					render(value, row) {
						return renderPolicy(value, row);
					}
				},
				{
					key: 'agent_runtime',
					label: mbText('runtime', 'Runtime'),
					width: 150,
					headerMenu: {
						defaultSortKey: 'agent_runtime',
						defaultSortDirection: 'asc'
					},
					render(value) {
						return renderPills(value);
					}
				},
				{
					key: 'agent_model',
					label: mbText('model', 'Model'),
					width: 180,
					render(value) {
						return renderPills(value);
					}
				},
				{
					key: 'tool_profile_count',
					label: mbText('profiles', 'Profiles'),
					width: 280,
					headerMenu: {
						defaultSortKey: 'tool_profile_count',
						defaultSortDirection: 'desc'
					},
					render(value, row) {
						return renderAgentProfiles(value, row);
					}
				},
				{
					key: 'user_prompt_preview',
					label: mbText('user_prompt', 'User prompt'),
					width: 420,
					render(value) {
						return createElement('agent-admin-cell-sub', getText(value));
					}
				}
			]
		});

		log('grid created');

		if (typeof grid.on === 'function') {
			grid.on('data:loaded', (event) => {
				log('event data:loaded', event);
			});

			grid.on('data:appended', (event) => {
				log('event data:appended', event);
			});

			grid.on('detail:loaded', (event) => {
				log('event detail:loaded', event);
				setLog(mbText('loaded_detail_for_prefix', 'Loaded detail for ') + getText(event && event.rowId));
			});

			grid.on('detail:error', (event) => {
				log('event detail:error', event);
				setLog(mbText('failed_to_load_detail_prefix', 'Failed to load detail: ') + getText(event && event.error));
			});
		}

		log('grid.init start');
		await grid.init();
		log('grid.init finished');
		setLog(mbText('agent_admin_loaded', 'Agent Admin loaded.'));
	}

	async function importFirst(url, moduleLabel) {
		log('import start: ' + moduleLabel, url);

		try {
			const absoluteUrl = new URL(url, document.baseURI).href;
			const module = await import(absoluteUrl);
			log('import success: ' + moduleLabel, Object.keys(module || {}));
			return module;
		} catch (error) {
			log('import failed: ' + moduleLabel, error && error.message ? error.message : String(error));
			throw error;
		}
	}

	function setStartupStatus(message, details = '', isError = false) {
		if (lifetime.signal.aborted || !root.isConnected) return;
		if (isError && grid) {
			grid.destroy();
			grid = null;
		}

		
		log('startup: ' + message, details || undefined);

		if (!root) {
			return;
		}

		const box = createElement('agent-admin-startup' + (isError ? ' agent-admin-startup-error' : ''));
		box.appendChild(document.createTextNode(message));

		if (details) {
			const pre = document.createElement('pre');
			pre.textContent = details;
			box.appendChild(pre);
		}

		root.replaceChildren(box);
	}

	function destroy() {
		if (lifetime.signal.aborted) return;
		lifetime.abort();
		observer.disconnect();
		window.removeEventListener('pagehide', destroy);
		panel?.removeEventListener('base3:tab-control:unload', destroy);
		grid?.destroy();
		editorDialog?.destroy();
		runnerDialog?.destroy();
		grid = null;
	}
	const panel = root.closest('[data-base3-tab-panel]');
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.body, { childList: true, subtree: true });
	panel?.addEventListener('base3:tab-control:unload', destroy, { once: true });
	window.addEventListener('pagehide', destroy, { once: true });

	(async function boot() {

		log('bootstrap start', {
			rootFound: !!root,
			initialized: root ? root.dataset.initialized || '' : null,
			endpoint: ENDPOINT_URL,
			modularGridUrl: MODULARGRID_URL,
			modularDialogUrl: MODULAR_DIALOG_URL
		});

		if (!root || root.dataset.initialized === '1') {
			return;
		}

		root.dataset.initialized = '1';
		setStartupStatus(mbText('loading_modulargrid_module', 'Loading ModularGrid module.'));

		try {
			if (!ENDPOINT_URL) {
				throw new Error('Missing Agent Admin endpoint URL.');
			}

			sharedSchemaForm = await import(new URL(SCHEMA_FORM_URL, document.baseURI).href);
			const modularGridModule = await importFirst(MODULARGRID_URL, 'ModularGrid');
			if (lifetime.signal.aborted || !root.isConnected) return;
			const modularDialogModule = await importFirst(MODULAR_DIALOG_URL, 'ModularDialog');
			if (lifetime.signal.aborted || !root.isConnected) return;
			setStartupStatus(mbText('initializing_agent_grid', 'Initializing agent grid.'));
			await initGrid(modularGridModule, modularDialogModule);
		} catch (error) {
			if (lifetime.signal.aborted || !root.isConnected) return;
			const message = error && error.message ? error.message : String(error);
			setStartupStatus(mbText('agent_admin_could_not_be_initialized', 'Agent Admin could not be initialized.'), message, true);
			setLog(mbText('initialization_failed_prefix', 'Initialization failed: ') + message);
			console.error(error);
		}
	})();
})();
</script>

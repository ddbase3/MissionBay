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

$serviceUrl = (string) ($this->_['service'] ?? '');
$settingsGroup = (string) ($this->_['settings_group'] ?? 'tool-profile');
$toolPresetOptions = is_array($this->_['tool_preset_options'] ?? null) ? $this->_['tool_preset_options'] : [];
$modularGridCssUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
$modularGridJsUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/index.js');
$modularDialogCssUrl = (string) $resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css');
$modularDialogJsUrl = (string) $resolve('plugin/ClientStack/assets/modulardialog/index.js');
$timestamp = date('c');
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<link rel="stylesheet" href="<?php echo $e($modularGridCssUrl); ?>" />
<link rel="stylesheet" href="<?php echo $e($modularDialogCssUrl); ?>" />

<style>
	.tool-profile-admin-shell {
		max-width: 1700px;
	}

	.tool-profile-admin-shell h1 {
		margin: 0 0 8px 0;
		font-size: 24px;
		line-height: 1.2;
		font-weight: 600;
	}

	.tool-profile-admin-shell p {
		margin: 0 0 16px 0;
		max-width: 1120px;
		color: #555;
		line-height: 1.45;
	}









	.tool-profile-admin-grid .mg-row-actions-cell,
	.tool-profile-admin-grid .mg-row-actions-header {
		width: 54px;
		min-width: 54px;
		text-align: center;
	}

	.tool-profile-admin-top-actions {
		display: inline-flex;
		align-items: center;
		gap: 8px;
		flex: 0 0 auto;
	}

	.tool-profile-admin-cell-stack {
		display: grid;
		gap: 2px;
		min-width: 0;
	}

	.tool-profile-admin-cell-main {
		font-weight: 600;
		color: #222;
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.tool-profile-admin-cell-sub {
		font-size: 12px;
		color: #666;
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.tool-profile-admin-pill-row {
		display: flex;
		flex-wrap: wrap;
		gap: 4px;
		align-items: center;
	}




	.tool-profile-admin-button {
		appearance: none;
		border: 1px solid #cfcfcf;
		border-radius: 4px;
		background: #fff;
		color: #222;
		cursor: pointer;
		font: inherit;
		font-size: 13px;
		line-height: 1.3;
		min-height: 28px;
		padding: 4px 10px;
		white-space: nowrap;
	}

	.tool-profile-admin-button:hover {
		background: #f5f5f5;
	}

	.tool-profile-admin-button-primary {
		background: #2f5d91;
		border-color: #2f5d91;
		color: #fff;
	}

	.tool-profile-admin-button-primary:hover {
		background: #284f7c;
	}

	.tool-profile-admin-startup {
		margin-top: 12px;
		padding: 8px 10px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
		font-size: 13px;
		color: #555;
	}

	.tool-profile-admin-startup {
		margin-top: 0;
	}

	.tool-profile-admin-startup-error {
		border-color: #e4b9b9;
		background: #fff0f0;
		color: #8a1f1f;
	}

	.tool-profile-admin-startup pre {
		margin: 8px 0 0 0;
		white-space: pre-wrap;
		word-break: break-word;
	}

	.tool-profile-admin-log-details {
		margin-top: 8px;
	}

	.tool-profile-admin-log {
		max-height: 180px;
		overflow: auto;
		padding: 8px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fafafa;
		font-size: 12px;
		white-space: pre-wrap;
	}

	.tool-profile-admin-detail {
		display: grid;
		grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
		gap: 12px;
		padding: 12px;
		background: #fafafa;
		border-top: 1px solid #e7e7e7;
	}

	.tool-profile-admin-detail-card {
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
		padding: 10px;
		min-width: 0;
	}

	.tool-profile-admin-detail-title {
		font-weight: 600;
		margin-bottom: 8px;
		color: #222;
	}

	.tool-profile-admin-detail-row {
		display: grid;
		grid-template-columns: 120px minmax(0, 1fr);
		gap: 8px;
		margin: 0 0 5px 0;
		font-size: 13px;
	}

	.tool-profile-admin-detail-key {
		color: #666;
	}

	.tool-profile-admin-detail-value {
		overflow-wrap: anywhere;
	}

	.tool-profile-admin-json {
		margin: 0;
		max-height: 320px;
		overflow: auto;
		font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
		font-size: 12px;
		line-height: 1.45;
		white-space: pre-wrap;
		word-break: break-word;
	}

	.tool-profile-admin-dialog-surface {
		width: min(760px, 100%);
		max-height: min(760px, 100%);
	}

	.tool-profile-admin-dialog-surface .md-shell-body {
		display: grid;
		gap: 12px;
	}

	.tool-profile-admin-dialog-surface .md-close-button {
		width: auto;
		min-height: 28px;
		padding: 4px 10px;
		font-size: 13px;
		line-height: 1.3;
	}

	.tool-profile-admin-editor-content {
		display: grid;
		gap: 12px;
		min-width: 0;
	}

	.tool-profile-admin-form {
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 12px;
	}

	.tool-profile-admin-field-full {
		grid-column: 1 / -1;
	}

	.tool-profile-admin-label {
		display: block;
		margin-bottom: 5px;
		color: #555;
		font-size: 12px;
		font-weight: 600;
		line-height: 1.3;
	}

	.tool-profile-admin-input,
	.tool-profile-admin-select {
		width: 100%;
		border: 1px solid #cfcfcf;
		border-radius: 4px;
		background: #fff;
		color: #222;
		font: inherit;
		font-size: 13px;
		line-height: 1.4;
		padding: 7px 9px;
	}

	.tool-profile-admin-token-row {
		display: flex;
		gap: 8px;
		align-items: stretch;
	}

	.tool-profile-admin-token-row .tool-profile-admin-input {
		flex: 1 1 auto;
		min-width: 0;
	}

	.tool-profile-admin-token-row .tool-profile-admin-button {
		flex: 0 0 auto;
		min-height: 34px;
	}

	.tool-profile-admin-checkbox-list {
		display: grid;
		gap: 4px;
		max-height: 280px;
		overflow: auto;
		padding: 8px;
		border: 1px solid #cfcfcf;
		border-radius: 4px;
		background: #fff;
	}

	.tool-profile-admin-tool-checkbox {
		display: flex;
		align-items: flex-start;
		gap: 8px;
		padding: 5px 6px;
		border-radius: 4px;
		cursor: pointer;
		font-size: 13px;
		line-height: 1.35;
	}

	.tool-profile-admin-tool-checkbox:hover {
		background: #f6f6f6;
	}

	.tool-profile-admin-tool-checkbox input {
		margin-top: 2px;
		flex: 0 0 auto;
	}

	.tool-profile-admin-tool-checkbox-text {
		display: grid;
		gap: 2px;
		min-width: 0;
	}

	.tool-profile-admin-tool-checkbox-main {
		font-weight: 600;
		color: #222;
	}

	.tool-profile-admin-tool-checkbox-sub {
		font-size: 12px;
		color: #666;
		overflow-wrap: anywhere;
	}

	.tool-profile-admin-checkbox-row {
		display: flex;
		align-items: center;
		gap: 6px;
		min-height: 34px;
		font-size: 13px;
		color: #333;
	}

	.tool-profile-admin-form-hint {
		margin-top: 4px;
		color: #666;
		font-size: 12px;
		line-height: 1.35;
	}

	@media (max-width: 900px) {
		.tool-profile-admin-form,
		.tool-profile-admin-detail {
			grid-template-columns: 1fr;
		}

	}
</style>

<div class="tool-profile-admin-shell">
	<h1><?php echo $mbTextEsc('tool_profiles_2', 'Tool Profiles'); ?></h1>
	<p>
		Manage reusable tool profiles for internal MissionBay agents, MCP exposure, or both. Profiles reference already configured tool Component Presets. Memory and context are configured in their own profile displays.
	</p>

	<div class="tool-profile-admin-grid">
		<div id="tool-profile-admin-grid" class="tool-profile-admin-grid-shell">
			<div class="tool-profile-admin-startup"><?php echo $mbTextEsc('loading_tool_profile_admin_display', 'Loading Tool Profile Admin display...'); ?></div>
		</div>
		<div id="tool-profile-admin-output" class="tool-profile-admin-status mg-action-status" role="status"><strong><?php echo $mbTextEsc('last_action', 'Last action:'); ?></strong> <?php echo $mbTextEsc('waiting_for_initialization', 'Waiting for initialization.'); ?></div>
		<details class="tool-profile-admin-log-details" hidden>
			<summary><?php echo $mbTextEsc('debug_log', 'Debug log'); ?></summary>
			<pre id="tool-profile-admin-log" class="tool-profile-admin-log"><?php echo $mbTextEsc('status_log_will_appear_here', 'Status log will appear here.'); ?></pre>
		</details>
	</div>
</div>

<template id="tool-profile-admin-editor-template">
	<div id="tool-profile-admin-editor-content" class="tool-profile-admin-editor-content">
		<form id="tool-profile-admin-form" class="tool-profile-admin-form">
			<input type="hidden" name="old_id" />

			<div>
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('profile_id', 'Profile ID'); ?></label>
				<input type="text" name="id" class="tool-profile-admin-input" />
			</div>

			<div>
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('label', 'Label'); ?></label>
				<input type="text" name="label" class="tool-profile-admin-input" />
			</div>

			<div class="tool-profile-admin-field-full">
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('description', 'Description'); ?></label>
				<textarea name="description" class="tool-profile-admin-input" rows="3"></textarea>
				<div class="tool-profile-admin-form-hint"><?php echo $mbTextEsc('short_description_profile_resource_hint', 'Short description exposed as missionbay://profile resource. Do not include secrets.'); ?></div>
			</div>

			<div>
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('profile_use', 'Profile use'); ?></label>
				<label class="tool-profile-admin-checkbox-row"><input type="checkbox" name="internal_enabled" value="1" /> <?php echo $mbTextEsc('available_to_internal_agents', 'available to internal agents'); ?></label>
				<label class="tool-profile-admin-checkbox-row"><input type="checkbox" name="mcp_enabled" value="1" /> <?php echo $mbTextEsc('expose_through_mcp', 'expose through MCP'); ?></label>
			</div>

			<div>
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('enabled', 'Enabled'); ?></label>
				<label class="tool-profile-admin-checkbox-row"><input type="checkbox" name="enabled" value="1" /> <?php echo $mbTextEsc('enabled_lowercase', 'enabled'); ?></label>
			</div>

			<div class="tool-profile-admin-field-full" data-mcp-auth-section>
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('mcp_authentication', 'MCP authentication'); ?></label>
				<label class="tool-profile-admin-checkbox-row"><input type="checkbox" name="mcp_fixed_bearer_enabled" value="1" /> <?php echo $mbTextEsc('fixed_bearer_token', 'fixed bearer token'); ?></label>
				<label class="tool-profile-admin-checkbox-row"><input type="checkbox" name="mcp_credential_enabled" value="1" /> <?php echo $mbTextEsc('personal_credentials_through_credentialfoundation', 'personal credentials through CredentialFoundation'); ?></label>
				<div class="tool-profile-admin-form-hint"><?php echo $mbTextEsc('personal_credentials_publish_hint', 'Personal credentials publish the stable service missionbay:mcp:<profile-id> to KeyHarbor or another CredentialFoundation implementation.'); ?></div>
			</div>

			<div class="tool-profile-admin-field-full" data-mcp-token-section>
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('fixed_bearer_token_2', 'Fixed bearer token'); ?></label>
				<div class="tool-profile-admin-token-row">
					<input type="text" name="token" class="tool-profile-admin-input" autocomplete="off" spellcheck="false" />
					<button type="button" class="tool-profile-admin-button" data-action="generate-token"><?php echo $mbTextEsc('generate', 'Generate'); ?></button>
					<button type="button" class="tool-profile-admin-button" data-action="copy-token"><?php echo $mbTextEsc('copy', 'Copy'); ?></button>
				</div>
				<div class="tool-profile-admin-form-hint"><?php echo $mbTextEsc('shared_technical_token_used_only_when_fixed_bearer_access_is_enabled', 'Shared technical token used only when fixed bearer access is enabled.'); ?></div>
			</div>

			<div class="tool-profile-admin-field-full">
				<label class="tool-profile-admin-label"><?php echo $mbTextEsc('tool_presets', 'Tool presets'); ?></label>
				<div class="tool-profile-admin-checkbox-list" data-tool-checkbox-list>
<?php foreach($toolPresetOptions as $toolPresetOption): ?>
<?php
	$toolPresetId = is_array($toolPresetOption) ? (string)($toolPresetOption['id'] ?? '') : (string)$toolPresetOption;
	$toolPresetLabel = is_array($toolPresetOption) ? (string)($toolPresetOption['label'] ?? $toolPresetId) : $toolPresetId;
	$toolPresetType = is_array($toolPresetOption) ? (string)($toolPresetOption['type'] ?? '') : '';
	$toolPresetCapabilities = is_array($toolPresetOption) ? (string)($toolPresetOption['capability_text'] ?? '') : '';
	$toolPresetEnabled = !is_array($toolPresetOption) || (bool)($toolPresetOption['enabled'] ?? true);
	if($toolPresetId === '') {
		continue;
	}
	$subText = $toolPresetId;
	if($toolPresetType !== '') {
		$subText .= ' - ' . $toolPresetType;
	}
	if($toolPresetCapabilities !== '') {
		$subText .= ' - ' . $toolPresetCapabilities;
	}
	if(!$toolPresetEnabled) {
		$subText .= ' - disabled';
	}
?>
					<label class="tool-profile-admin-tool-checkbox">
						<input type="checkbox" name="tools[]" value="<?php echo $e($toolPresetId); ?>" />
						<span class="tool-profile-admin-tool-checkbox-text">
							<span class="tool-profile-admin-tool-checkbox-main"><?php echo $e($toolPresetLabel); ?></span>
							<span class="tool-profile-admin-tool-checkbox-sub"><?php echo $e($subText); ?></span>
						</span>
					</label>
<?php endforeach; ?>
				</div>
				<div class="tool-profile-admin-form-hint"><?php echo $mbTextEsc('select_already_configured_tool_component_presets_for_this_profile_their_saved_configuration_is_used_unchanged', 'Select already configured tool Component Presets for this profile. Their saved configuration is used unchanged.'); ?></div>
			</div>
		</form>
	</div>
</template>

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

console.log('[ToolProfileAdmin] script entered');

const ENDPOINT_URL = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const MODULARGRID_URL = <?php echo json_encode($modularGridJsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const MODULARDIALOG_URL = <?php echo json_encode($modularDialogJsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const TOOL_PRESET_OPTIONS = <?php echo json_encode($toolPresetOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const BOOLEAN_FILTER_OPTIONS = [
	{ value: '', label: mbText('all', 'All') },
	{ value: '1', label: mbText('yes_label', 'Yes') },
	{ value: '0', label: mbText('no_label', 'No') }
];
const ENABLED_FILTER_OPTIONS = [
	{ value: '', label: mbText('all_states', 'All states') },
	{ value: '1', label: mbText('enabled', 'Enabled') },
	{ value: '0', label: mbText('disabled', 'Disabled') }
];
const GRID_SELECTOR = '#tool-profile-admin-grid';
const LOG_SELECTOR = '#tool-profile-admin-log';
const OUTPUT_SELECTOR = '#tool-profile-admin-output';
const BATCH_SIZE = 50;
const SORT_TYPES = {
	profile_id: 'string',
	label: 'string',
	usage_text: 'string',
	enabled_label: 'string',
	tool_count: 'int',
	tool_text: 'string'
};

let grid = null;
	const root = document.querySelector(GRID_SELECTOR);
	if (!root) return;
	const lifetime = new AbortController();
let editorDialog = null;
let editorContent = null;
let currentEditorProfileId = '';

const layout = {
	type: 'stack',
	className: 'mg-layout-root',
	children: [
		{
			type: 'zone',
			key: 'toolbar',
			className: 'tool-profile-admin-panel tool-profile-admin-panel--main'
		},
		{
			type: 'zone',
			key: 'filters',
			className: 'tool-profile-admin-panel tool-profile-admin-panel--filters'
		},
		{
			type: 'view',
			key: 'main',
			className: 'mg-admin-table-view'
		},
		{
			type: 'zone',
			key: 'footerInfo',
			className: 'tool-profile-admin-panel'
		}
	]
};

function log(label, value = undefined) {
	if (lifetime.signal.aborted || !root.isConnected) return;
	const message = value === undefined ? String(label) : String(label) + ' ' + stringifyJson(value);
	const logElement = document.querySelector(LOG_SELECTOR);

	console.log('[ToolProfileAdmin]', label, value === undefined ? '' : value);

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

function getText(value, placeholder = '-') {
	if (value === null || value === undefined || value === '') {
		return placeholder;
	}

	return String(value);
}

function createElement(className = '', text = '') {
	const element = document.createElement('div');

	if (className) {
		element.className = className;
	}

	if (text !== '') {
		element.textContent = String(text);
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

function renderPills(value) {
	return cellPresentation.createCellPills(value, { emptyText: '-' });
}

function renderProfile(value, row) {
	const wrapper = createElement('tool-profile-admin-cell-stack');
	const main = createElement('tool-profile-admin-cell-main');
	main.appendChild(cellPresentation.createCellLabel(getText(row.label || row.profile_id), { icon: 'wrench' }));
	const sub = createElement('tool-profile-admin-cell-sub', getText(row.profile_id));

	wrapper.appendChild(main);
	wrapper.appendChild(sub);

	return wrapper;
}

function renderUsage(value, row) {
	const wrapper = createElement('tool-profile-admin-cell-stack');
	const main = renderPills([row.internal_enabled ? 'internal' : '', row.mcp_enabled ? 'MCP' : ''].filter(Boolean));
	const sub = createElement('tool-profile-admin-cell-sub');
	sub.appendChild(cellPresentation.createStatusPill(mbText(row.enabled ? 'enabled' : 'disabled', row.enabled ? 'Enabled' : 'Disabled'), row.enabled ? 'enabled' : 'disabled'));
	wrapper.appendChild(main);
	wrapper.appendChild(sub);
	return wrapper;
}

function renderTools(value, row) {
	const wrapper = createElement('tool-profile-admin-cell-stack');
	const main = createElement('tool-profile-admin-cell-main', String(row.tool_count || 0) + ' tool preset' + (Number(row.tool_count || 0) === 1 ? '' : 's'));
	const sub = createElement('tool-profile-admin-cell-sub', getText(row.tool_text, 'No tool presets selected'));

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

function generateMcpToken() {
	const bytes = new Uint8Array(32);

	if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
		window.crypto.getRandomValues(bytes);
	} else {
		for (let i = 0; i < bytes.length; i++) {
			bytes[i] = Math.floor(Math.random() * 256);
		}
	}

	return 'mb-mcp-' + Array.from(bytes).map((byte) => byte.toString(16).padStart(2, '0')).join('');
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

async function postJson(payload) {
	log('POST JSON start', payload);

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
	log('POST JSON response body', json);

	return json;
}

async function refreshGrid() {
	if (!grid) {
		setLog(mbText('grid_is_not_initialized_refresh_skipped', 'Grid is not initialized; refresh skipped.'));
		return;
	}

	const commands = ['reloadData', 'reload', 'refreshData', 'refresh'];

	if (typeof grid.execute === 'function') {
		for (const commandName of commands) {
			try {
				const result = grid.execute(commandName);

				if (result && typeof result.then === 'function') {
					await result;
				}

				return;
			} catch (error) {}
		}
	}

	for (const methodName of commands) {
		if (typeof grid[methodName] === 'function') {
			const result = grid[methodName]();

			if (result && typeof result.then === 'function') {
				await result;
			}

			return;
		}
	}

	setLog(mbText('grid_refresh_is_not_available_please_refresh_the_page_manually', 'Grid refresh is not available. Please refresh the page manually.'));
}

function getProfileIdFromRow(row) {
	if (!row || typeof row !== 'object') {
		return '';
	}

	return String(row.profile_id || row.id || '').trim();
}

async function loadRemoteRecord(row) {
	const id = getProfileIdFromRow(row);

	if (!id) {
		throw new Error('Missing profile id for detail request.');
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
	return createElement('tool-profile-admin-startup', 'Loading record for ' + getText(getProfileIdFromRow(row)) + '...');
}

function createDetailErrorPlaceholder(row, error) {
	return createElement('tool-profile-admin-startup tool-profile-admin-startup-error', 'Failed to load record for ' + getText(getProfileIdFromRow(row)) + ': ' + getText(error && error.message ? error.message : error));
}

function createDetailRow(key, value) {
	const row = createElement('tool-profile-admin-detail-row');
	const keyElement = createElement('tool-profile-admin-detail-key', key);
	const valueElement = createElement('tool-profile-admin-detail-value', getText(value));

	row.appendChild(keyElement);
	row.appendChild(valueElement);

	return row;
}

function renderProfileDetail(context) {
	const record = context && context.payload ? context.payload : null;

	if (!record || typeof record !== 'object') {
		return createElement('tool-profile-admin-startup tool-profile-admin-startup-error', 'No profile detail payload returned.');
	}

	const wrapper = createElement('tool-profile-admin-detail');
	const left = createElement('tool-profile-admin-detail-card');
	const right = createElement('tool-profile-admin-detail-card');
	const pre = document.createElement('pre');

	left.appendChild(createElement('tool-profile-admin-detail-title', getText(record.label || record.profile_id)));
	left.appendChild(createDetailRow(mbText('id', 'ID'), record.profile_id || record.id));
	left.appendChild(createDetailRow(mbText('use', 'Use'), record.usage_text));
	left.appendChild(createDetailRow(mbText('enabled', 'Enabled'), record.enabled ? 'yes' : 'no'));
	left.appendChild(createDetailRow(mbText('mcp_authentication', 'MCP authentication'), record.mcp_enabled ? getText(record.authentication_text, 'missing') : 'not used'));
	left.appendChild(createDetailRow(mbText('credential_service', 'Credential service'), record.credential_service_id || 'not published'));
	left.appendChild(createDetailRow(mbText('fixed_token', 'Fixed token'), record.fixed_bearer_enabled ? (record.token_configured ? 'configured' : 'missing') : 'disabled'));
	left.appendChild(createDetailRow(mbText('tools', 'Tools'), record.tool_text));

	right.appendChild(createElement('tool-profile-admin-detail-title', 'Record JSON'));
	pre.className = 'tool-profile-admin-json';
	pre.textContent = record.profile_json || stringifyJson(record);
	right.appendChild(pre);

	wrapper.appendChild(left);
	wrapper.appendChild(right);

	return wrapper;
}

function createEditorContent() {
	if (editorContent) {
		return editorContent;
	}

	const template = document.getElementById('tool-profile-admin-editor-template');

	if (!template || !template.content) {
		throw new Error('Tool profile editor template not found.');
	}

	const fragment = template.content.cloneNode(true);
	const content = fragment.querySelector('#tool-profile-admin-editor-content');

	if (!content) {
		throw new Error('Tool profile editor content not found.');
	}

	editorContent = content;

	return editorContent;
}

function getEditorElements() {
	const root = editorContent;

	return {
		root,
		form: root ? root.querySelector('#tool-profile-admin-form') : null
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

function ensureSelectOption(form, name, value, label = '') {
	const field = form.elements.namedItem(name);
	const normalizedValue = value === null || value === undefined ? '' : String(value);

	if (!(field instanceof HTMLSelectElement) || normalizedValue === '') {
		return;
	}

	const exists = Array.from(field.options).some((option) => option.value === normalizedValue);

	if (exists) {
		return;
	}

	const option = document.createElement('option');
	option.value = normalizedValue;
	option.textContent = label || normalizedValue;
	option.dataset.generated = '1';
	field.appendChild(option);
}

function setSelectValue(form, name, value) {
	const field = form.elements.namedItem(name);
	const normalizedValue = value === null || value === undefined ? '' : String(value);

	if (!(field instanceof HTMLSelectElement)) {
		setFormValue(form, name, normalizedValue);
		return;
	}

	ensureSelectOption(form, name, normalizedValue);
	field.value = normalizedValue;
}

function setCheckboxValue(form, name, value) {
	const field = form.elements.namedItem(name);
	if (field) field.checked = value === true;
}

function updateMcpAuthenticationVisibility(form) {
	const authSection = form.querySelector('[data-mcp-auth-section]');
	const tokenSection = form.querySelector('[data-mcp-token-section]');
	const mcpEnabled = form.elements.namedItem('mcp_enabled');
	const fixedBearerEnabled = form.elements.namedItem('mcp_fixed_bearer_enabled');
	const showAuthentication = !!(mcpEnabled && mcpEnabled.checked);

	if (authSection) authSection.hidden = !showAuthentication;
	if (tokenSection) tokenSection.hidden = !(showAuthentication && fixedBearerEnabled && fixedBearerEnabled.checked);
}

function setToolCheckboxValues(form, values) {
	const selected = Array.isArray(values) ? values.map((value) => String(value || '').trim()).filter(Boolean) : [];
	const selectedSet = new Set(selected);

	form.querySelectorAll('input[name="tools[]"]').forEach((field) => {
		field.checked = selectedSet.has(String(field.value || '').trim());
	});
}

function buildEditorButtons(isExisting = false) {
	const buttons = [
		{
			key: 'copy-payload',
			label: mbText('copy_payload', 'Copy payload'),
			async action() {
				await copyEditorPayload();
			}
		},
		{
			key: 'save',
			label: mbText('save', 'Save'),
			primary: true,
			busyLabel: 'Saving...',
			async action() {
				await saveEditorPayload();
			}
		}
	];

	if (isExisting) {
		buttons.unshift({
			key: 'delete-current-profile',
			label: mbText('delete', 'Delete'),
			danger: true,
			busyLabel: 'Deleting...',
			async action() {
				await deleteCurrentProfileFromEditor();
			}
		});
	}

	return buttons;
}

function initEditorDialog(modularDialogModule) {
	if (editorDialog) {
		return editorDialog;
	}

	if (!modularDialogModule || typeof modularDialogModule.createStandardDialog !== 'function') {
		throw new Error('ModularDialog createStandardDialog export not found.');
	}

	const content = createEditorContent();

	editorDialog = modularDialogModule.createStandardDialog({
			strings: mbStringSet('cs_dialog_'),
		id: 'tool-profile-admin-editor-dialog',
		className: 'tool-profile-admin-dialog',
		surfaceClassName: 'tool-profile-admin-dialog-surface',
		size: 'large',
		title: mbText('tool_profile_editor', 'Tool profile editor'),
		content,
		status: 'Save is enabled.',
		closeButtonPlugin: {
			label: mbText('close', 'Close')
		},
		statusPlugin: {
			renderEmpty: false
		},
		buttons: buildEditorButtons()
	});

	editorDialog.on('afterClose', () => {
		currentEditorProfileId = '';
		setLog(mbText('closed_editor', 'Closed editor.'));
	});

	editorDialog.init();

	return editorDialog;
}

function openProfileEditor(record) {
	const elements = getEditorElements();

	if (!editorDialog || !elements.form) {
		setLog(mbText('tool_profile_editor_is_not_available', 'Tool profile editor is not available.'));
		return;
	}

	const form = elements.form;
	form.reset();

	record = record && typeof record === 'object' ? record : {};

	const oldIdValue = Object.prototype.hasOwnProperty.call(record, 'old_id') ? record.old_id : (record.profile_id || record.id || '');
	currentEditorProfileId = String(oldIdValue || '').trim();
	setFormValue(form, 'old_id', oldIdValue);
	setFormValue(form, 'id', record.profile_id || record.id || '');
	const idField = form.elements.namedItem('id');
	if (idField) idField.readOnly = currentEditorProfileId !== '';
	setFormValue(form, 'label', record.label || '');
	setFormValue(form, 'description', record.description || '');
	setCheckboxValue(form, 'internal_enabled', record.internal_enabled !== false);
	setCheckboxValue(form, 'mcp_enabled', record.mcp_enabled === true);
	setCheckboxValue(form, 'mcp_fixed_bearer_enabled', record.fixed_bearer_enabled === true);
	setCheckboxValue(form, 'mcp_credential_enabled', record.credential_enabled === true);
	updateMcpAuthenticationVisibility(form);
	setFormValue(form, 'token', record.token || '');
	setToolCheckboxValues(form, Array.isArray(record.tools) ? record.tools : []);

	const enabled = form.elements.namedItem('enabled');
	if (enabled) {
		enabled.checked = record.enabled !== false;
	}

	editorDialog.execute('setTitle', record.profile_id || record.id ? 'Edit tool profile' : 'Add tool profile');
	editorDialog.execute('setButtons', buildEditorButtons(currentEditorProfileId !== ''));
	setEditorStatus('Editor opened. Save is enabled.', 'ok');
	editorDialog.open({ source: 'toolProfileEditor', record });

	window.setTimeout(() => {
		const idField = form.elements.namedItem('id');

		if (idField && idField.value === '') {
			idField.focus();
			return;
		}

		const labelField = form.elements.namedItem('label');
		if (labelField) {
			labelField.focus();
		}
	}, 0);

	setLog(mbText('opened_editor_for_prefix', 'Opened editor for ') + getText(record.profile_id || record.id, 'new profile'));
}

function openNewProfileEditor() {
	openProfileEditor({
		profile_id: '',
		id: '',
		label: '',
		description: '',
		internal_enabled: true,
		mcp_enabled: false,
		fixed_bearer_enabled: false,
		credential_enabled: false,
		enabled: true,
		token: '',
		tools: []
	});
}

async function openEditorFromRow(row) {
	if (!row) {
		openNewProfileEditor();
		return;
	}

	try {
		setLog(mbText('loading_profile_prefix', 'Loading profile ') + getText(getProfileIdFromRow(row)) + ' for editor...');
		const record = await loadRemoteRecord(row);
		openProfileEditor(record);
	} catch (error) {
		setLog(mbText('failed_to_load_profile_for_editor_prefix', 'Failed to load profile for editor: ') + getText(error && error.message ? error.message : error));
	}
}

function createDuplicateProfileRecord(record) {
	record = record && typeof record === 'object' ? record : {};

	const sourceId = String(record.profile_id || record.id || '').trim();
	const sourceLabel = String(record.label || sourceId || '').trim();
	const duplicateId = sourceId ? sourceId + '_copy' : '';
	const duplicate = Object.assign({}, record);

	duplicate.old_id = '';
	duplicate.profile_id = duplicateId;
	duplicate.id = duplicateId;
	duplicate.label = sourceLabel ? 'Copy of ' + sourceLabel : '';

	return duplicate;
}

async function openDuplicateEditorFromRow(row) {
	if (!row) {
		return;
	}

	try {
		setLog(mbText('loading_profile_prefix', 'Loading profile ') + getText(getProfileIdFromRow(row)) + ' for duplication...');
		const record = await loadRemoteRecord(row);
		openProfileEditor(createDuplicateProfileRecord(record));
	} catch (error) {
		setLog(mbText('failed_to_duplicate_profile_prefix', 'Failed to duplicate profile: ') + getText(error && error.message ? error.message : error));
	}
}

function closeProfileEditor() {
	if (!editorDialog) {
		return;
	}

	editorDialog.close({ source: 'toolProfileEditor' });
}

function getFormFieldValue(form, name) {
	const field = form.elements.namedItem(name);

	if (!field) {
		return '';
	}

	return String(field.value || '').trim();
}

function getSelectedTools(form) {
	return Array.from(form.querySelectorAll('input[name="tools[]"]:checked'))
		.map((field) => String(field.value || '').trim())
		.filter(Boolean);
}

function validateEditorRequiredFields(form) {
	const id = getFormFieldValue(form, 'id');
	const label = getFormFieldValue(form, 'label');
	const internalEnabled = !!form.elements.namedItem('internal_enabled').checked;
	const mcpEnabled = !!form.elements.namedItem('mcp_enabled').checked;
	const fixedBearerEnabled = !!form.elements.namedItem('mcp_fixed_bearer_enabled').checked;
	const credentialEnabled = !!form.elements.namedItem('mcp_credential_enabled').checked;

	if (!id) {
		throw new Error('Profile ID is required.');
	}

	if (!label) {
		throw new Error('Label is required.');
	}

	if (!internalEnabled && !mcpEnabled) {
		throw new Error('Enable internal agent use, MCP exposure, or both.');
	}

	if (mcpEnabled && !fixedBearerEnabled && !credentialEnabled) {
		throw new Error('Enable fixed bearer or personal credentials for MCP exposure.');
	}

	if (mcpEnabled && fixedBearerEnabled && !getFormFieldValue(form, 'token')) {
		throw new Error('A fixed bearer token is required.');
	}
}

function buildEditorPayload(options = {}) {
	const settings = Object.assign({ validateRequired: false }, options || {});
	const elements = getEditorElements();
	const form = elements.form;

	if (!form) {
		throw new Error('Tool profile editor form not found.');
	}

	if (settings.validateRequired) {
		validateEditorRequiredFields(form);
	}

	return {
		mode: 'save',
		old_id: getFormFieldValue(form, 'old_id'),
		id: getFormFieldValue(form, 'id'),
		label: getFormFieldValue(form, 'label'),
		description: getFormFieldValue(form, 'description'),
		internal_enabled: form.elements.namedItem('internal_enabled').checked,
		mcp_enabled: form.elements.namedItem('mcp_enabled').checked,
		mcp_fixed_bearer_enabled: form.elements.namedItem('mcp_fixed_bearer_enabled').checked,
		mcp_credential_enabled: form.elements.namedItem('mcp_credential_enabled').checked,
		enabled: form.elements.namedItem('enabled').checked,
		token: getFormFieldValue(form, 'token'),
		tools: getSelectedTools(form)
	};
}

async function copyEditorPayload() {
	try {
		const payload = buildEditorPayload({ validateRequired: false });
		await copyText(stringifyJson(payload));
		setEditorStatus('Payload copied.', 'ok');
		setLog(mbText('copied_editor_payload_for_prefix', 'Copied editor payload for ') + getText(payload.id, 'new profile'));
	} catch (error) {
		setEditorStatus(error && error.message ? error.message : String(error), 'error');
	}
}

async function saveEditorPayload() {
	try {
		const payload = buildEditorPayload({ validateRequired: true });

		setEditorStatus('Saving profile...', '');
		setLog(mbText('saving_profile_prefix', 'Saving profile ') + getText(payload.id, 'new profile'));

		const response = await postJson(payload);

		if (!response || !response.ok) {
			throw new Error(response && response.error ? response.error : 'Save failed.');
		}

		setEditorStatus('Profile saved. Updating grid...', 'ok');
		closeProfileEditor();
		await refreshGrid();

		const record = response.record || payload;
		setLog(mbText('saved_profile_prefix', 'Saved profile ') + getText(record.profile_id || record.id || payload.id, payload.id) + '.');
	} catch (error) {
		setEditorStatus(error && error.message ? error.message : String(error), 'error');
		setLog(mbText('save_failed_prefix', 'Save failed: ') + getText(error && error.message ? error.message : error));
	}
}

async function deleteProfileById(id) {
	id = String(id || '').trim();

	if (!id) {
		throw new Error('Missing profile id.');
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

async function deleteCurrentProfileFromEditor() {
	const elements = getEditorElements();
	const form = elements.form;
	const id = form ? getFormFieldValue(form, 'old_id') || getFormFieldValue(form, 'id') : currentEditorProfileId;

	if (!id) {
		setEditorStatus('Cannot delete a profile without id.', 'error');
		return;
	}

	if (!window.confirm(mbText('delete_tool_profile_confirm', 'Delete tool profile \"{id}\"?', {id}))) {
		return;
	}

	try {
		setEditorStatus('Deleting profile...', '');
		await deleteProfileById(id);
		closeProfileEditor();
		await refreshGrid();
		setLog(mbText('deleted_profile_prefix', 'Deleted profile ') + id + '.');
	} catch (error) {
		setEditorStatus(error && error.message ? error.message : String(error), 'error');
		setLog(mbText('delete_failed_prefix', 'Delete failed: ') + getText(error && error.message ? error.message : error));
	}
}

async function deleteProfileFromRow(row) {
	const id = getProfileIdFromRow(row);

	if (!id) {
		setLog(mbText('cannot_delete_row_without_profile_id', 'Cannot delete row without profile id.'));
		return;
	}

	if (!window.confirm(mbText('delete_tool_profile_confirm', 'Delete tool profile \"{id}\"?', {id}))) {
		return;
	}

	try {
		setLog(mbText('deleting_profile_prefix', 'Deleting profile ') + id + '...');
		await deleteProfileById(id);
		await refreshGrid();
		setLog(mbText('deleted_profile_prefix', 'Deleted profile ') + id + '.');
	} catch (error) {
		setLog(mbText('delete_failed_prefix', 'Delete failed: ') + getText(error && error.message ? error.message : error));
	}
}

async function reloadProfileStore() {
	try {
		setLog(mbText('reloading_profile_store', 'Reloading profile store...'));
		const response = await postJson({ mode: 'reload' });

		if (!response || !response.ok) {
			throw new Error(response && response.error ? response.error : 'Reload failed.');
		}

		await refreshGrid();
		setLog(mbText('profile_store_reloaded', 'Profile store reloaded.'));
	} catch (error) {
		setLog(mbText('reload_failed_prefix', 'Reload failed: ') + getText(error && error.message ? error.message : error));
	}
}

function bindEditorEvents() {
	const elements = getEditorElements();
	const form = elements.form;

	if (!form) {
		return;
	}

	form.addEventListener('change', (event) => {
		if (event.target && ['mcp_enabled', 'mcp_fixed_bearer_enabled'].includes(event.target.name)) updateMcpAuthenticationVisibility(form);
	});

	form.addEventListener('keydown', (event) => {
		if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
			event.preventDefault();
			saveEditorPayload();
		}
	});

	form.addEventListener('click', async (event) => {
		const button = event.target && typeof event.target.closest === 'function' ? event.target.closest('[data-action]') : null;

		if (!button) {
			return;
		}

		const action = button.getAttribute('data-action');

		if (action === 'generate-token') {
			event.preventDefault();
			setFormValue(form, 'token', generateMcpToken());
			setEditorStatus('Token generated. Save the profile to keep it.', 'ok');
			return;
		}

		if (action === 'copy-token') {
			event.preventDefault();
			await copyText(getFormFieldValue(form, 'token'));
			setEditorStatus('Token copied.', 'ok');
		}
	});
}

function createProfileActionsPlugin(addControlIcon) {
	return {
		name: 'toolProfileActions',

		layoutContributions() {
			return [
				{
					zone: 'toolbar',
					order: 5,
					render() {
						const wrapper = document.createElement('div');
						wrapper.className = 'mg-inline-buttons';

						const addButton = createButton('mg-button tool-profile-admin-button-primary', mbText('add_custom_profile', 'Add profile'));
						addControlIcon(addButton, 'plus-lg');
						addButton.addEventListener('click', () => openNewProfileEditor());

						const reloadButton = createButton('mg-button', mbText('reload', 'Reload'));
						addControlIcon(reloadButton, 'arrow-clockwise');
						reloadButton.addEventListener('click', () => reloadProfileStore());

						wrapper.appendChild(addButton);
						wrapper.appendChild(reloadButton);

						return wrapper;
					}
				}
			];
		}
	};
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

	const box = createElement('tool-profile-admin-startup' + (isError ? ' tool-profile-admin-startup-error' : ''));
	box.appendChild(document.createTextNode(message));

	if (details) {
		const pre = document.createElement('pre');
		pre.textContent = details;
		box.appendChild(pre);
	}

	root.replaceChildren(box);
}

async function importFirst(url, moduleLabel) {
	log('import start: ' + moduleLabel, url);

	try {
		const absoluteUrl = new URL(url, document.baseURI).href;
		log('import attempt: ' + moduleLabel, absoluteUrl);
		const module = await import(absoluteUrl);
		log('import success: ' + moduleLabel, Object.keys(module || {}));
		return module;
	} catch (error) {
		log('import failed: ' + moduleLabel, error && error.message ? error.message : String(error));
		throw error;
	}
}

let cellPresentation;

async function initGrid(modularGridModule) {
	cellPresentation = modularGridModule;
	log('initGrid start');

	let editorInitializationError = '';

	try {
		const modularDialogModule = await importFirst(MODULARDIALOG_URL, 'ModularDialog');
		if (lifetime.signal.aborted || !root.isConnected) return;
		initEditorDialog(modularDialogModule);
		bindEditorEvents();
	} catch (error) {
		if (lifetime.signal.aborted || !root.isConnected) return;
		console.error('Tool Profile editor dialog failed:', error);
		editorInitializationError = 'Tool profile editor failed: ' + getText(error && error.message ? error.message : error);
		setLog(editorInitializationError);
	}

	const {
		addControlIcon,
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
			const sortKey = request.sortKey || 'profile_id';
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
			key: 'profile_id',
			direction: 'asc'
		},
		plugins: [
			createProfileActionsPlugin(addControlIcon),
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
				placeholder: mbText('search_profile_id_label_or_tools', 'Search profile id, label or tools')
			},
			filters: {
				zone: 'filters',
				order: 10,
				stateKey: 'filters',
				showClearButton: true,
				clearLabel: mbStringSet('cs_grid_').clearFilters,
				fields: [
					{
						key: 'internal_enabled',
						label: mbText('internal', 'Internal'),
						type: 'select',
						options: BOOLEAN_FILTER_OPTIONS.map(option => ({ ...option, label: mbText('internal', 'Internal') + ': ' + option.label }))
					},
					{
						key: 'mcp_enabled',
						label: mbText('mcp', 'MCP'),
						type: 'select',
						options: BOOLEAN_FILTER_OPTIONS.map(option => ({ ...option, label: mbText('mcp', 'MCP') + ': ' + option.label }))
					},
					{
						key: 'enabled',
						label: mbText('state', 'State'),
						type: 'select',
						options: ENABLED_FILTER_OPTIONS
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
							resetLabel: mbStringSet('cs_grid_').resetColumns
						}
					]
				},
				items: [
					{
						key: 'edit-profile',
						label: mbText('edit_profile', 'Edit profile'),
						onClick(context) {
							openEditorFromRow(context && context.row ? context.row : null);
						}
					},
					{
						key: 'duplicate-profile',
						label: mbText('duplicate_profile', 'Duplicate profile'),
						onClick(context) {
							openDuplicateEditorFromRow(context && context.row ? context.row : null);
						}
					},
					{
						key: 'delete-profile',
						label: mbText('delete_profile', 'Delete profile'),
						onClick(context) {
							deleteProfileFromRow(context && context.row ? context.row : null);
						}
					},
					copyProviderAction
				]
			},
			rowDetail: {
				rowIdKey: 'profile_id',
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
						log('row detail render', context && context.payload ? context.payload.profile_id || context.payload.id : null);
						return renderProfileDetail(context);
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
				key: 'profile_id',
				label: mbText('profile', 'Profile'),
				width: 320,
				headerMenu: {
					defaultSortKey: 'profile_id',
					defaultSortDirection: 'asc',
					sortOptions: [
						{ key: 'profile_id', label: mbText('profile_id', 'Profile ID') },
						{ key: 'label', label: mbText('label', 'Label') }
					]
				},
				render(value, row) {
					return renderProfile(value, row);
				}
			},
			{
				key: 'usage_text',
				label: mbText('use', 'Use'),
				width: 210,
				headerMenu: {
					defaultSortKey: 'usage_text',
					defaultSortDirection: 'asc',
					sortOptions: [
						{ key: 'usage_text', label: mbText('use', 'Use') },
						{ key: 'enabled_label', label: mbText('state', 'State') }
					]
				},
				render(value, row) {
					return renderUsage(value, row);
				}
			},
			{
				key: 'token_configured_label',
				label: mbText('token', 'Token'),
				width: 120,
				render(value, row) {
					return renderPills(row.mcp_enabled ? value : 'not used');
				}
			},
			{
				key: 'tool_text',
				label: mbText('tool_presets', 'Tool presets'),
				width: 520,
				headerMenu: {
					defaultSortKey: 'tool_text',
					defaultSortDirection: 'asc',
					sortOptions: [
						{ key: 'tool_text', label: mbText('tool_presets', 'Tool presets') },
						{ key: 'tool_count', label: mbText('tool_count', 'Tool count') }
					]
				},
				render(value, row) {
					return renderTools(value, row);
				}
			},
			{
				key: 'enabled_label',
				label: mbText('enabled', 'Enabled'),
				width: 120,
				visible: false,
				render(value, row) {
					return cellPresentation.createStatusPill(mbText(row.enabled ? 'enabled' : 'disabled', row.enabled ? 'Enabled' : 'Disabled'), row.enabled ? 'enabled' : 'disabled');
				}
			},
			{
				key: 'tool_count',
				label: mbText('tools', 'Tools'),
				width: 110,
				visible: false
			}
		]
	});

	log('grid created');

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

	log('grid.init start');
	await grid.init();
	log('grid.init finished');
	if (editorInitializationError !== '') {
		setLog(editorInitializationError);
		return;
	}

	setLog(mbText('tool_profile_admin_loaded_column_visibility_and_infinite_scroll_are_enabled', 'Tool Profile Admin loaded. Column visibility and infinite scroll are enabled.'));
}

	function destroy() {
		if (lifetime.signal.aborted) return;
		lifetime.abort();
		observer.disconnect();
		window.removeEventListener('pagehide', destroy);
		panel?.removeEventListener('base3:tab-control:unload', destroy);
		grid?.destroy();
		editorDialog?.destroy();
		grid = null;
	}
	const panel = root.closest('[data-base3-tab-panel]');
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.body, { childList: true, subtree: true });
	panel?.addEventListener('base3:tab-control:unload', destroy, { once: true });
	window.addEventListener('pagehide', destroy, { once: true });

(async function() {

	log('bootstrap start', {
		rootFound: !!root,
		initialized: root ? root.dataset.initialized || '' : null,
		endpoint: ENDPOINT_URL,
		modularGridUrl: MODULARGRID_URL,
		modularDialogUrl: MODULARDIALOG_URL,
		settingsGroup: <?php echo json_encode($settingsGroup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
		toolPresetCount: TOOL_PRESET_OPTIONS.length,
		renderedAt: <?php echo json_encode($timestamp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
	});

	if (!root || root.dataset.initialized === '1') {
		return;
	}

	root.dataset.initialized = '1';
	setStartupStatus(mbText('loading_modulargrid_module', 'Loading ModularGrid module.'));

	try {
		const modularGridModule = await importFirst(MODULARGRID_URL, 'ModularGrid');
		if (lifetime.signal.aborted || !root.isConnected) return;
		setStartupStatus(mbText('initializing_tool_profile_grid', 'Initializing tool profile grid.'));
		await initGrid(modularGridModule);
	} catch (error) {
		if (lifetime.signal.aborted || !root.isConnected) return;
		const message = error && error.message ? error.message : String(error);
		setStartupStatus(mbText('tool_profile_admin_could_not_be_initialized', 'Tool Profile Admin could not be initialized.'), message, true);
		setLog(mbText('initialization_failed_prefix', 'Initialization failed: ') + message);
		console.error(error);
	}
})();

	})();
</script>

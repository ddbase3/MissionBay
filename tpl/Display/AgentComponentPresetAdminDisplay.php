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
$resourceOptions = is_array($this->_['resource_options'] ?? null) ? $this->_['resource_options'] : [];
$presetOptions = is_array($this->_['preset_options'] ?? null) ? $this->_['preset_options'] : [];
$openPresetId = (string)($this->_['open_preset_id'] ?? '');
$secretValueMarker = (string)($this->_['secret_value_marker'] ?? '__missionbay_secret_configured__');
$capabilityOptions = ['memory', 'context', 'tool', 'chatmodel'];
$modularGridCssUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
$modularGridJsUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/index.js');
$modularDialogCssUrl = (string) $resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css');
$modularDialogJsUrl = (string) $resolve('plugin/ClientStack/assets/modulardialog/index.js');
$timestamp = date('c');
$rootId = 'agent-component-presets-' . bin2hex(random_bytes(8));
$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<link rel="stylesheet" href="<?php echo $e($modularGridCssUrl); ?>" />
<link rel="stylesheet" href="<?php echo $e($modularDialogCssUrl); ?>" />

<style>
	.agent-component-preset-step5-shell {
		max-width: 1700px;
	}

	.agent-component-preset-step5-shell h3 {
		margin: 0 0 8px 0;
		font-size: 24px;
		line-height: 1.2;
		font-weight: 600;
	}

	.agent-component-preset-step5-shell p {
		margin: 0 0 16px 0;
		max-width: 1120px;
		color: #555;
		line-height: 1.45;
	}


	.agent-component-preset-step5-grid .mg-input,
	.agent-component-preset-step5-grid .mg-select,
	.agent-component-preset-step5-grid .mg-button {
		min-height: 28px;
		font-size: 13px;
	}

	.agent-component-preset-step5-grid input[type="search"].mg-input {
		width: 300px;
	}

	.agent-component-preset-step5-grid .mg-select {
		width: auto;
		min-width: 96px;
	}


	.agent-component-preset-step5-grid .mg-table thead th {
		position: sticky;
		top: 0;
		z-index: 12;
		background: #fff;
	}

	.agent-component-preset-step5-grid .mg-table thead th.mg-cell-pinned {
		z-index: 14;
	}

	.agent-component-preset-step5-grid .mg-table th,
	.agent-component-preset-step5-grid .mg-table td {
		padding: 6px 8px;
		font-size: 13px;
		vertical-align: top;
	}

	.agent-component-preset-step5-grid .mg-row-actions-cell,
	.agent-component-preset-step5-grid .mg-row-actions-header {
		width: 54px;
		min-width: 54px;
		text-align: center;
	}

	.agent-component-preset-step5-top-actions {
		display: inline-flex;
		align-items: center;
		gap: 8px;
		flex: 0 0 auto;
	}

	.agent-component-preset-step5-detail-actions {
		display: flex;
		align-items: center;
		flex-wrap: wrap;
		gap: 8px;
	}

	.agent-component-preset-step5-cell-stack {
		display: grid;
		gap: 2px;
		min-width: 0;
	}

	.agent-component-preset-step5-cell-main {
		font-weight: 600;
		color: #222;
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.agent-component-preset-step5-cell-sub {
		font-size: 12px;
		color: #666;
		min-width: 0;
		overflow-wrap: anywhere;
	}

	.agent-component-preset-step5-pill-row {
		display: flex;
		flex-wrap: wrap;
		gap: 4px;
		align-items: center;
	}


	.agent-component-preset-step5-startup {
		padding: 16px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
		font-size: 13px;
		color: #555;
	}

	.agent-component-preset-step5-startup-error {
		border-color: #e4b9b9;
		background: #fff8f8;
		color: #8a1f1f;
	}

	.agent-component-preset-step5-startup pre {
		white-space: pre-wrap;
		word-break: break-word;
		margin: 8px 0 0 0;
		font-size: 12px;
	}

	.agent-component-preset-step5-detail {
		min-width: 0;
	}

	.agent-component-preset-step5-detail-layout,
	.agent-component-preset-step5-detail {
		display: grid;
		grid-template-columns: minmax(320px, 1fr) minmax(360px, 1.15fr);
		gap: 14px;
		align-items: start;
		padding: 10px;
		background: #fbfbfb;
	}

	.agent-component-preset-step5-detail-card {
		min-width: 0;
		padding: 10px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
	}

	.agent-component-preset-step5-detail-title {
		margin: 0 0 6px 0;
		font-size: 15px;
		font-weight: 600;
		color: #222;
	}

	.agent-component-preset-step5-detail-row {
		display: grid;
		grid-template-columns: 120px minmax(0, 1fr);
		gap: 6px;
		margin: 0 0 6px 0;
		font-size: 13px;
	}

	.agent-component-preset-step5-detail-key {
		font-weight: 600;
		color: #444;
	}

	.agent-component-preset-step5-json,
	.agent-component-preset-step5-log {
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

	.agent-component-preset-step5-log {
		max-height: 260px;
	}

	.agent-component-preset-step5-log-details {
		margin-top: 10px;
	}

	.agent-component-preset-step5-log-details summary {
		padding: 7px 10px;
		border: 1px solid #e2e2e2;
		border-radius: 8px;
		background: #fff;
		cursor: pointer;
		font-size: 13px;
		color: #444;
	}

	.agent-component-preset-step5-button {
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

	.agent-component-preset-step5-button:hover {
		background: #f5f5f5;
	}

	.agent-component-preset-step5-button:focus-visible {
		outline: 2px solid #86a8cf;
		outline-offset: 2px;
	}

	.agent-component-preset-step5-button-primary {
		background: #2f5d91;
		border-color: #2f5d91;
		color: #fff;
	}

	.agent-component-preset-step5-button-primary:hover {
		background: #284f7c;
	}

	.agent-component-preset-step5-button-danger {
		border-color: #c8a2a2;
		color: #8a1f1f;
	}

	.agent-component-preset-step5-button-danger:hover {
		background: #fff0f0;
	}

	.agent-component-preset-step5-dialog-surface {
		width: min(1120px, 100%);
		max-height: min(860px, 100%);
	}

	.agent-component-preset-step5-dialog-surface .md-shell-body {
		min-height: 0;
		overflow: auto;
	}

	.agent-component-preset-step5-editor-content {
		min-width: 0;
	}

	.agent-component-preset-step5-form {
		display: grid;
		grid-template-columns: repeat(2, minmax(260px, 1fr));
		gap: 12px;
	}

	.agent-component-preset-step5-field-full {
		grid-column: 1 / -1;
	}

	.agent-component-preset-step5-label {
		display: block;
		margin: 0 0 4px 0;
		font-size: 12px;
		font-weight: 600;
		color: #333;
	}

	.agent-component-preset-step5-input,
	.agent-component-preset-step5-select,
	.agent-component-preset-step5-textarea {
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

	.agent-component-preset-step5-dock-choices {
		max-height: 240px;
		overflow-y: auto;
		border: 1px solid #cfcfcf;
		border-radius: 6px;
		padding: 4px 8px;
		background: #fff;
	}

	.agent-component-preset-step5-dock-choices .agent-component-preset-step5-checkbox-row {
		min-height: 32px;
		margin: 0;
		padding: 2px 0;
		cursor: pointer;
		overflow-wrap: anywhere;
	}

	.agent-component-preset-step5-dock-choices input[type="checkbox"] {
		flex: 0 0 auto;
		margin: 0;
	}

	.agent-component-preset-step5-textarea {
		min-height: 110px;
		font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
		font-size: 12px;
		line-height: 1.4;
		resize: vertical;
	}

	.agent-component-preset-step5-checkbox-row {
		display: flex;
		align-items: center;
		gap: 10px;
		min-height: 32px;
		font-size: 13px;
	}

	.agent-component-preset-step5-resource-info {
		margin-top: 6px;
		padding: 7px 8px;
		border: 1px solid #e2e2e2;
		border-radius: 6px;
		background: #fbfbfb;
		font-size: 12px;
		color: #555;
		line-height: 1.4;
	}

	.agent-component-preset-step5-resource-info code {
		color: #222;
		background: transparent;
		font-size: 12px;
	}

	.agent-component-preset-step5-definition-fields {
		display: grid;
		gap: 10px;
	}

	.agent-component-preset-step5-definition-empty,
	.agent-component-preset-step5-definition-help {
		color: #666;
		font-size: 12px;
		line-height: 1.4;
	}

	.agent-component-preset-step5-definition-row {
		display: grid;
		grid-template-columns: minmax(180px, 260px) minmax(0, 1fr);
		gap: 8px 12px;
		align-items: start;
		padding: 8px;
		border: 1px solid #e2e2e2;
		border-radius: 6px;
		background: #fbfbfb;
	}

	.agent-component-preset-step5-definition-row-required .agent-component-preset-step5-definition-label::after {
		content: " *";
		color: #8a1f1f;
	}

	.agent-component-preset-step5-definition-label {
		font-size: 12px;
		font-weight: 600;
		color: #333;
		overflow-wrap: anywhere;
	}

	.agent-component-preset-step5-definition-control {
		display: grid;
		gap: 4px;
		min-width: 0;
	}

	.agent-component-preset-step5-definition-hint {
		color: #666;
		font-size: 11px;
		line-height: 1.35;
		overflow-wrap: anywhere;
	}

	.agent-component-preset-step5-hidden-contract-field {
		display: none !important;
	}

	@media (max-width: 980px) {
		.agent-component-preset-step5-detail,
		.agent-component-preset-step5-form,
		.agent-component-preset-step5-definition-row {
			grid-template-columns: 1fr;
		}
	}

	@media (max-width: 720px) {
		.agent-component-preset-step5-shell h3 {
			font-size: 21px;
		}

	}
</style>

<div id="<?php echo $e($rootId); ?>" class="agent-component-preset-step5-shell">
	<h3><?php echo $mbTextEsc('agent_component_preset_admin', 'Agent Component Preset Admin'); ?></h3>
	<p>
		<?php echo $mbTextEsc('component_presets_description', 'Manage reusable components. Configuration and docks depend on the selected resource type. Capabilities are derived automatically.'); ?>
	</p>

	<div class="agent-component-preset-step5-grid">
		<div data-preset-grid class="agent-component-preset-step5-grid-shell">
			<div class="agent-component-preset-step5-startup"><?php echo $mbTextEsc('loading_agent_component_preset_admin_display', 'Loading Agent Component Preset Admin display...'); ?></div>
		</div>
		<div data-preset-output class="agent-component-preset-step5-status mg-action-status" role="status"><strong><?php echo $mbTextEsc('last_action', 'Last action:'); ?></strong> <?php echo $mbTextEsc('waiting_for_initialization', 'Waiting for initialization.'); ?></div>
		<details class="agent-component-preset-step5-log-details" hidden>
			<summary><?php echo $mbTextEsc('debug_log', 'Debug log'); ?></summary>
			<pre data-preset-log class="agent-component-preset-step5-log"><?php echo $mbTextEsc('status_log_will_appear_here', 'Status log will appear here.'); ?></pre>
		</details>
	</div>

<template data-preset-editor>
	<div data-preset-editor-content class="agent-component-preset-step5-editor-content">
		<form data-preset-form class="agent-component-preset-step5-form">
			<input type="hidden" name="old_id" />

			<div>
			<label for="<?php echo $e($rootId . '-id'); ?>" class="agent-component-preset-step5-label"><?php echo $mbTextEsc('preset_id', 'Preset ID'); ?></label>
			<input type="text" id="<?php echo $e($rootId . '-id'); ?>" name="id" class="agent-component-preset-step5-input" />
			</div>

			<div>
			<label for="<?php echo $e($rootId . '-label'); ?>" class="agent-component-preset-step5-label"><?php echo $mbTextEsc('label', 'Label'); ?></label>
			<input type="text" id="<?php echo $e($rootId . '-label'); ?>" name="label" class="agent-component-preset-step5-input" />
			</div>

			<div>
			<label for="<?php echo $e($rootId . '-type'); ?>" class="agent-component-preset-step5-label"><?php echo $mbTextEsc('resource_type', 'Resource type'); ?></label>
			<select id="<?php echo $e($rootId . '-type'); ?>" name="type" class="agent-component-preset-step5-select">
				<option value=""><?php echo $mbTextEsc('select_resource_type', 'Select resource type'); ?></option>
<?php foreach($resourceOptions as $resourceOption): ?>
<?php
	$resourceId = is_array($resourceOption) ? (string)($resourceOption['id'] ?? '') : (string)$resourceOption;
	$resourceClass = is_array($resourceOption) ? (string)($resourceOption['class'] ?? '') : '';
	if($resourceId === '') {
		continue;
	}
?>
				<option value="<?php echo $e($resourceId); ?>" title="<?php echo $e($resourceClass); ?>"><?php echo $e($resourceOption['label'] ?? $resourceId); ?></option>
<?php endforeach; ?>
			</select>
			<div data-preset-resource-info class="agent-component-preset-step5-resource-info"><?php echo $mbTextEsc('no_resource_type_selected', 'No resource type selected.'); ?></div>
			</div>

			<div>
			<label class="agent-component-preset-step5-label"><?php echo $mbTextEsc('enabled', 'Enabled'); ?></label>
			<label class="agent-component-preset-step5-checkbox-row"><input type="checkbox" name="enabled" value="1" /> <?php echo $mbTextEsc('enabled', 'Enabled'); ?></label>
			</div>

			<div class="agent-component-preset-step5-field-full">
			<label for="<?php echo $e($rootId . '-description'); ?>" class="agent-component-preset-step5-label"><?php echo $mbTextEsc('description', 'Description'); ?></label>
			<textarea id="<?php echo $e($rootId . '-description'); ?>" name="description" class="agent-component-preset-step5-textarea"></textarea>
			</div>

			<div class="agent-component-preset-step5-field-full">
			<label class="agent-component-preset-step5-label"><?php echo $mbTextEsc('configuration', 'Configuration'); ?></label>
			<div data-preset-config-fields class="agent-component-preset-step5-definition-fields"></div>
			<textarea name="config_json" class="agent-component-preset-step5-hidden-contract-field" hidden></textarea>
			</div>

			<div class="agent-component-preset-step5-field-full">
			<label class="agent-component-preset-step5-label"><?php echo $mbTextEsc('docks', 'Docks'); ?></label>
			<div data-preset-dock-fields class="agent-component-preset-step5-definition-fields"></div>
			<textarea name="docks_json" class="agent-component-preset-step5-hidden-contract-field" hidden></textarea>
			</div>

		</form>
	</div>
</template>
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

console.log('[AgentComponentPresetAdmin] script entered');

const ENDPOINT_URL = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const EXPORT_URL = <?php echo json_encode($this->_['export_url'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES); ?>;
const EXPORT_OPTIONS = <?php echo json_encode($this->_['export_options'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const CAN_COPY_PRESETS = EXPORT_OPTIONS.exporters.some(item => item.name === 'jsonreportexporter');
let sharedSchemaForm;
const SCHEMA_FORM_URL = <?php echo json_encode($resolve('plugin/ClientStack/assets/schemaform/index.js'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const MODULARGRID_URL = <?php echo json_encode($modularGridJsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const MODULARDIALOG_URL = <?php echo json_encode($modularDialogJsUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const RESOURCE_OPTIONS = <?php echo json_encode($resourceOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const SECRET_VALUE_MARKER = <?php echo json_encode($secretValueMarker, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
let PRESET_OPTIONS = <?php echo json_encode($presetOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const OPEN_PRESET_ID = <?php echo json_encode($openPresetId, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
const RESOURCE_TYPE_FILTER_OPTIONS = [
	{ value: '', label: mbText('all_resource_types', 'All resource types') },
	...RESOURCE_OPTIONS
		.map((entry) => ({ value: String(entry && entry.id ? entry.id : ''), label: String(entry && (entry.label || entry.id) ? (entry.label || entry.id) : '') }))
		.filter((entry) => entry.value !== '')
];
const CAPABILITY_FILTER_OPTIONS = [
	{ value: '', label: mbText('all_capabilities', 'All capabilities') },
	...<?php echo json_encode($capabilityOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>.map((value) => ({ value, label: value }))
];
const ENABLED_FILTER_OPTIONS = [
	{ value: '', label: MB_UI_TEXT.all_states },
	{ value: '1', label: MB_UI_TEXT.enabled },
	{ value: '0', label: MB_UI_TEXT.disabled }
];
const root = document.getElementById(<?php echo json_encode($rootId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
if (!root || !root.isConnected || root.dataset.ready === '1') return;
root.dataset.ready = '1';
const lifetime = new AbortController();
let destroyed = false;
let observer = null;
const GRID_SELECTOR = '[data-preset-grid]';
const LOG_SELECTOR = '[data-preset-log]';
const OUTPUT_SELECTOR = '[data-preset-output]';
const BATCH_SIZE = 50;
const SORT_TYPES = {
	preset_id: 'string',
	label: 'string',
	fixed: 'int',
	enabled: 'int',
	type: 'string',
	type_label: 'string',
	capability_text: 'string',
	interface_text: 'string'
};

let grid = null;
let editorDialog = null;
let editorContent = null;
let currentEditorPresetId = '';
let currentEditorFixed = false;
let currentEditorEditable = true;
let confirmationDialog = null;

const layout = {
	type: 'stack',
	className: 'mg-layout-root',
	children: [
		{
			type: 'zone',
			key: 'toolbar',
			className: 'agent-component-preset-step5-panel agent-component-preset-step5-panel--main'
		},
		{
			type: 'zone',
			key: 'filters',
			className: 'agent-component-preset-step5-panel agent-component-preset-step5-panel--filters'
		},
		{
			type: 'view',
			key: 'main',
			className: 'mg-admin-table-view'
		},
		{
			type: 'zone',
			key: 'footerInfo',
			className: 'agent-component-preset-step5-panel'
		}
	]
};

function log(label, value = undefined) {
	if (destroyed) return;
	// Do not retain request payloads or full records in browser logs.
	value = undefined;
	const message = value === undefined ? String(label) : String(label) + ' ' + stringifyJson(value);
	const logElement = root.querySelector(LOG_SELECTOR);

	console.log('[AgentComponentPresetAdminStep5]', label, value === undefined ? '' : value);

	if (logElement) {
		logElement.textContent = (logElement.textContent === mbText('status_log_will_appear_here', 'Status log will appear here.') ? '' : logElement.textContent + '\n') + message;
	}
}

function setLog(message) {
	if (destroyed) return;
	const output = root.querySelector(OUTPUT_SELECTOR);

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
	try {
		if (!document.execCommand('copy')) throw new Error(MB_UI_TEXT.preset_export_clipboard_failed);
	} finally {
		textarea.remove();
	}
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

function getText(value, placeholder = '-') {
	if (value === null || value === undefined || value === '') {
		return placeholder;
	}

	return String(value);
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

function getResourceOption(type) {
	const key = String(type || '').trim();

	return (Array.isArray(RESOURCE_OPTIONS) ? RESOURCE_OPTIONS : []).find((item) => item && String(item.id || '') === key) || null;
}

function getCurrentResource(form) {
	return getResourceOption(getFormFieldValue(form, 'type'));
}

function getDerivedCapabilitiesForType(type) {
	const resource = getResourceOption(type);
	const capabilities = resource && Array.isArray(resource.capabilities) ? resource.capabilities : [];

	return capabilities.map((item) => String(item || '').trim()).filter(Boolean);
}

function getSelectedCapabilities(form) {
	return getDerivedCapabilitiesForType(getFormFieldValue(form, 'type'));
}

function renderResourceInfo(form) {
	const info = form.querySelector('[data-preset-resource-info]');

	if (!info) {
		return;
	}

	const resource = getCurrentResource(form);

	if (!resource) {
		info.textContent = mbText('no_resource_type_selected', 'No resource type selected.');
		return;
	}

	const dockCount = Array.isArray(resource.docks) ? resource.docks.length : 0;
	const schemaProperties = resource.schema && resource.schema.properties && typeof resource.schema.properties === 'object'
		? Object.keys(resource.schema.properties).length
		: 0;
	const capabilities = Array.isArray(resource.capabilities) ? resource.capabilities : [];

	info.innerHTML = '';
	info.appendChild(document.createTextNode(mbText('class_prefix', 'Class: ')));

	const classCode = document.createElement('code');
	classCode.textContent = getText(resource.class);
	info.appendChild(classCode);

	if (resource.description) {
		info.appendChild(document.createElement('br'));
		info.appendChild(document.createTextNode(resource.description));
	}

	info.appendChild(document.createElement('br'));
	info.appendChild(document.createTextNode(mbText('capabilities_prefix', 'Capabilities: ') + (capabilities.length > 0 ? capabilities.join(', ') : '-')));
	info.appendChild(document.createElement('br'));
	info.appendChild(document.createTextNode(mbText('config_fields_prefix', 'Config fields: ') + String(schemaProperties)));
	info.appendChild(document.createElement('br'));
	info.appendChild(document.createTextNode(mbText('dock_definitions_prefix', 'Dock definitions: ') + String(dockCount)));

	if (dockCount > 0) {
		const dockNames = resource.docks
			.map((dock) => dock && dock.name ? String(dock.name) : '')
			.filter(Boolean);

		if (dockNames.length > 0) {
			info.appendChild(document.createElement('br'));
			info.appendChild(document.createTextNode(mbText('docks_prefix', 'Docks: ') + dockNames.join(', ')));
		}
	}
}

function renderResourceEditor(form, record = null) {
	renderResourceInfo(form);

	const config = readPlainObjectPayload(form, record, 'config', 'config_json', 'Config JSON');
	const docks = readPlainObjectPayload(form, record, 'docks', 'docks_json', 'Docks JSON');

	renderConfigControls(form, config);
	renderDockControls(form, docks, getPresetIdFromForm(form));
	syncDefinitionFields(form);
}

function readPlainObjectPayload(form, record, recordKey, fieldName, label) {
	if (record && Object.prototype.hasOwnProperty.call(record, recordKey)) {
		return normalizePlainObjectPayload(record[recordKey], label);
	}

	return parseEditorJsonField(form, fieldName, label, true);
}

function normalizePlainObjectPayload(value, label = 'JSON value') {
	if (value && typeof value === 'object' && !Array.isArray(value)) {
		return value;
	}

	if (Array.isArray(value) && value.length === 0) {
		return {};
	}

	if (value === null || value === undefined || value === '') {
		return {};
	}

	throw new Error(label + ' must be a JSON object. Empty legacy arrays are accepted as empty objects.');
}

function normalizeJsonObjectString(value, label = 'JSON value') {
	if (value === null || value === undefined || value === '') {
		return '{}';
	}

	if (typeof value === 'string') {
		const trimmed = value.trim();

		if (trimmed === '') {
			return '{}';
		}

		try {
			return stringifyJson(normalizePlainObjectPayload(JSON.parse(trimmed), label));
		} catch (error) {
			return '{}';
		}
	}

	try {
		return stringifyJson(normalizePlainObjectPayload(value, label));
	} catch (error) {
		return '{}';
	}
}

function getPresetIdFromForm(form) {
	return getFormFieldValue(form, 'id') || getFormFieldValue(form, 'old_id');
}

function getResourceSchema(form) {
	const resource = getCurrentResource(form);

	if (!resource || !resource.schema || typeof resource.schema !== 'object' || Array.isArray(resource.schema)) {
		return {};
	}

	return resource.schema;
}

function getSchemaProperties(schema) {
	return schema && schema.properties && typeof schema.properties === 'object' && !Array.isArray(schema.properties)
		? schema.properties
		: {};
}

function getSchemaRequiredSet(schema) {
	return new Set(Array.isArray(schema && schema.required) ? schema.required.map(String) : []);
}

function getSchemaType(schema) {
	const type = schema && schema.type !== undefined ? schema.type : 'string';

	if (Array.isArray(type)) {
		return String(type.find((item) => item !== 'null') || 'string');
	}

	return String(type || 'string');
}

function getSchemaDefault(schema) {
	if (schema && Object.prototype.hasOwnProperty.call(schema, 'default')) {
		return schema.default;
	}

	const type = getSchemaType(schema);

	if (type === 'boolean') {
		return false;
	}

	if (type === 'integer' || type === 'number') {
		return '';
	}

	if (type === 'array') {
		return [];
	}

	if (type === 'object') {
		return {};
	}

	return '';
}

function getRawConfigValue(config, key, schema) {
	if (config && Object.prototype.hasOwnProperty.call(config, key)) {
		return config[key];
	}

	return getSchemaDefault(schema);
}

function unwrapConfigValue(value) {
	if (value === SECRET_VALUE_MARKER) {
		return {
			value: '',
			mode: '',
			secretConfigured: true
		};
	}

	if (value && typeof value === 'object' && !Array.isArray(value) && Object.prototype.hasOwnProperty.call(value, 'mode') && Object.prototype.hasOwnProperty.call(value, 'value')) {
		return {
			value: value.value,
			mode: String(value.mode || ''),
			secretConfigured: false
		};
	}

	return {
		value,
		mode: '',
		secretConfigured: false
	};
}

function createDefinitionRow(labelText, required = false) {
	const row = createElement('agent-component-preset-step5-definition-row' + (required ? ' agent-component-preset-step5-definition-row-required' : ''));
	const label = createElement('agent-component-preset-step5-definition-label', labelText);
	const control = createElement('agent-component-preset-step5-definition-control');

	row.appendChild(label);
	row.appendChild(control);

	return {
		row,
		label,
		control
	};
}

function createConfigControl(key, schema, value, mode, required = false, secretConfigured = false) {
	const type = getSchemaType(schema);
	const ui = schema && schema['x-ui'] && typeof schema['x-ui'] === 'object' && !Array.isArray(schema['x-ui'])
		? schema['x-ui']
		: {};
	const uiControl = String(ui.control || '').toLowerCase();
	const isSensitive = uiControl === 'password' || ui.sensitive === true;
	let control;

	if (Array.isArray(schema && schema.enum) && schema.enum.length > 0) {
		control = document.createElement('select');
		control.className = 'agent-component-preset-step5-select';
		const choices = Array.from(new Set(schema.enum.map(String)));
		const current = value === null || value === undefined ? '' : String(value);
		if (required || current === '' || choices.includes('')) {
			const empty = document.createElement('option');
			empty.value = '';
			empty.textContent = mbText('select', 'Select...');
			control.appendChild(empty);
		}
		choices.filter(item => item !== '').forEach((item) => {
			const option = document.createElement('option');
			option.value = item;
			option.textContent = item;
			control.appendChild(option);
		});
		// Do not silently replace an unavailable stored enum value with an empty selection.
		if (current !== '' && !choices.includes(current)) {
			const unavailable = document.createElement('option');
			unavailable.value = current;
			unavailable.textContent = current;
			control.appendChild(unavailable);
		}
		control.value = current;
	} else if (type === 'boolean' || type === 'integer' || type === 'number') {
		control = sharedSchemaForm.createInput({...schema, type}, type === 'boolean' ? !!value : value);
		if (type !== 'boolean') control.className = 'agent-component-preset-step5-input';
	} else if (type === 'string' && isSensitive) {
		control = document.createElement('input');
		control.type = 'password';
		control.className = 'agent-component-preset-step5-input';
		control.autocomplete = String(ui.autocomplete || 'new-password');
		control.value = '';
		control.placeholder = secretConfigured ? 'Stored value unchanged' : '';
		control.dataset.configSecret = '1';
		control.dataset.configSecretConfigured = secretConfigured ? '1' : '0';
	} else if (type === 'object' || type === 'array' || (type === 'string' && uiControl === 'textarea')) {
		control = document.createElement('textarea');
		control.className = 'agent-component-preset-step5-textarea';
		control.rows = Math.max(2, Math.min(40, Number(ui.rows || (type === 'string' ? 8 : 5)) || 5));
		control.value = type === 'string'
			? (value === null || value === undefined ? '' : String(value))
			: stringifyJson(value === undefined ? getSchemaDefault(schema) : value);
	} else {
		control = sharedSchemaForm.createInput({...schema,type},value);
		control.className = 'agent-component-preset-step5-input';
	}

	control.setAttribute('aria-label', String(schema.title || key));
	control.dataset.configKey = key;
	control.dataset.configType = type;
	control.dataset.configMode = mode || '';
	control.setAttribute('aria-required', required ? 'true' : 'false');
	if (required && type !== 'boolean' && !secretConfigured) {
		control.required = true;
	}
	control.addEventListener('input', () => syncDefinitionFields(control.form || getEditorElements().form));
	control.addEventListener('change', () => syncDefinitionFields(control.form || getEditorElements().form));

	return control;
}

function renderConfigControls(form, config) {
	const root = form.querySelector('[data-preset-config-fields]');

	if (!root) {
		return;
	}

	root.replaceChildren();

	const schema = getResourceSchema(form);
	const properties = getSchemaProperties(schema);
	const required = getSchemaRequiredSet(schema);
	const keys = Object.keys(properties);

	if (keys.length === 0) {
		root.appendChild(createElement('agent-component-preset-step5-definition-empty', MB_UI_TEXT.preset_no_configuration_schema));
		return;
	}

	keys.forEach((key) => {
		const propertySchema = properties[key] || {};
		const raw = getRawConfigValue(config, key, propertySchema);
		const unwrapped = unwrapConfigValue(raw);
		const parts = createDefinitionRow(key, required.has(key));
		const control = createConfigControl(key, propertySchema, unwrapped.value, unwrapped.mode, required.has(key), unwrapped.secretConfigured);

		parts.control.appendChild(control);

		const hints = [];
		if (propertySchema.description) {
			hints.push(String(propertySchema.description));
		}
		hints.push('Type: ' + getSchemaType(propertySchema));
		if (unwrapped.mode) {
			hints.push('Stored as ConfigValue mode "' + unwrapped.mode + '"; the mode will be preserved.');
		}
		if (unwrapped.secretConfigured) {
			hints.push('A secret value is configured. Leave the field empty to keep it unchanged.');
		}

		parts.control.appendChild(createElement('agent-component-preset-step5-definition-hint', hints.join(' ')));
		root.appendChild(parts.row);
	});
}

function readConfigControlValue(control) {
	const type = control.dataset.configType || 'string';

	if (control.dataset.configSecret === '1' && control.value === '' && control.dataset.configSecretConfigured === '1') {
		return SECRET_VALUE_MARKER;
	}

	let value;

	if (type === 'boolean') {
		value = control.checked;
	} else if (type === 'integer') {
		value = control.value === '' ? null : parseInt(control.value, 10);
	} else if (type === 'number') {
		value = control.value === '' ? null : Number(control.value);
	} else if (type === 'object' || type === 'array') {
		value = JSON.parse(control.value || (type === 'array' ? '[]' : '{}'));
	} else {
		value = control.value;
	}

	if ((type === 'integer' || type === 'number') && value !== null && !Number.isFinite(value)) {
		throw new Error('Config field "' + control.dataset.configKey + '" must be numeric.');
	}

	if (control.dataset.configMode) {
		return {
			mode: control.dataset.configMode,
			value
		};
	}

	return value;
}

function buildConfigJsonFromControls(form) {
	const controls = Array.from(form.querySelectorAll('[data-config-key]'));

	if (controls.length === 0) {
		return null;
	}

	const configField = form.elements.namedItem('config_json');
	const result = configField
		? parseEditorJsonField(form, 'config_json', 'Config JSON', true)
		: {};

	controls.forEach((control) => {
		const key = control.dataset.configKey || '';

		if (!key) {
			return;
		}

		result[key] = readConfigControlValue(control);
	});

	return result;
}

function candidateMatchesDock(preset, dock) {
	if (!preset || !dock) {
		return false;
	}

	if (preset.enabled === false) {
		return false;
	}

	const requiredInterface = String(dock.interface || '').trim();

	if (requiredInterface === '') {
		return true;
	}

	const interfaces = Array.isArray(preset.interfaces) ? preset.interfaces.map(String) : [];

	return interfaces.indexOf(requiredInterface) !== -1;
}

function getDockTargetValues(docks, dockName) {
	const value = docks && typeof docks === 'object' ? docks[dockName] : [];

	if (Array.isArray(value)) {
		return value.map((item) => String(item || '').trim()).filter(Boolean);
	}

	const single = String(value || '').trim();

	return single ? [single] : [];
}

function renderDockControls(form, docks, currentPresetId = '') {
	const root = form.querySelector('[data-preset-dock-fields]');

	if (!root) {
		return;
	}

	root.replaceChildren();

	const resource = getCurrentResource(form);
	const definitions = resource && Array.isArray(resource.docks) ? resource.docks : [];

	if (definitions.length === 0) {
		root.appendChild(createElement('agent-component-preset-step5-definition-empty', mbText('dock_no_definitions', '')));
		return;
	}

	definitions.forEach((dock, index) => {
		const dockName = String(dock.name || '').trim();

		if (!dockName) {
			return;
		}

		const maxConnections = dock.maxConnections === null || dock.maxConnections === undefined ? null : Number(dock.maxConnections);
		const isMultiple = maxConnections === null || maxConnections !== 1;
		const selectedValues = Array.from(new Set(getDockTargetValues(docks, dockName)));
		const parts = createDefinitionRow(dockName, !!dock.required);
		const candidates = PRESET_OPTIONS.filter((preset) => String(preset.id || '') !== String(currentPresetId || '') && candidateMatchesDock(preset, dock));
		const choices = candidates.map((preset) => ({
			value: String(preset.id || ''),
			label: String((preset.label || preset.id || '') + ' (' + (preset.type_label || preset.type || '-') + ')'),
			title: String(preset.class || '')
		}));

		selectedValues.forEach((value) => {
			if (!choices.some((choice) => choice.value === value)) {
				choices.push({value, label: mbText('current_value', 'Current value: {value}', {value}), title: ''});
			}
		});

		parts.label.id = 'agent-component-preset-dock-label-' + index;
		let control;
		if (isMultiple) {
			control = createElement('agent-component-preset-step5-dock-choices');
			control.setAttribute('role', 'group');
			control.dataset.dockRequired = dock.required ? '1' : '0';
			control.dataset.dockMax = maxConnections === null ? '' : String(maxConnections);
			// Keep the order of existing connections; append other choices in catalogue order.
			const orderedChoices = selectedValues.map((value) => choices.find((choice) => choice.value === value))
				.concat(choices.filter((choice) => !selectedValues.includes(choice.value)));
			orderedChoices.forEach((choice) => {
				const label = document.createElement('label');
				label.className = 'agent-component-preset-step5-checkbox-row';
				label.title = choice.title;
				const checkbox = document.createElement('input');
				checkbox.type = 'checkbox';
				checkbox.value = choice.value;
				checkbox.checked = selectedValues.includes(choice.value);
				label.append(checkbox, document.createTextNode(choice.label));
				control.appendChild(label);
			});
			if (orderedChoices.length === 0) {
				control.appendChild(createElement('agent-component-preset-step5-definition-empty', mbText('dock_no_compatible_targets', '')));
			}
		} else {
			control = document.createElement('select');
			control.className = 'agent-component-preset-step5-select';
			control.required = !!dock.required;
			const empty = document.createElement('option');
			empty.value = '';
			empty.textContent = dock.required ? mbText('select_required_dock_target', 'Select required dock target') : mbText('no_dock_target', 'No dock target');
			control.appendChild(empty);
			choices.forEach((choice) => {
				const option = document.createElement('option');
				option.value = choice.value;
				option.textContent = choice.label;
				option.title = choice.title;
				control.appendChild(option);
			});
			control.value = selectedValues[0] || '';
		}

		control.dataset.dockName = dockName;
		control.setAttribute('aria-labelledby', parts.label.id);
		control.addEventListener('change', () => syncDefinitionFields(form));
		parts.control.appendChild(control);

		const hintParts = [];
		if (dock.description) {
			hintParts.push(String(dock.description));
		}
		if (dock.interface) {
			hintParts.push(mbText('dock_requires_interface', '', {interface: dock.interface}));
		}
		if (dock.required) {
			hintParts.push(mbText('dock_required', ''));
		}
		hintParts.push(maxConnections === null ? mbText('dock_multiple_targets', '') : mbText('dock_max_targets', '', {max: maxConnections}));
		const hint = createElement('agent-component-preset-step5-definition-hint', hintParts.join(' '));
		hint.id = 'agent-component-preset-dock-hint-' + index;
		control.setAttribute('aria-describedby', hint.id);
		parts.control.appendChild(hint);
		root.appendChild(parts.row);
	});
}

function getSelectedDockValues(control) {
	const selected = control instanceof HTMLSelectElement
		? Array.from(control.selectedOptions)
		: Array.from(control.querySelectorAll('input[type="checkbox"]:checked'));
	return selected.map((item) => String(item.value || '').trim()).filter(Boolean);
}

function buildDocksJsonFromControls(form) {
	const controls = Array.from(form.querySelectorAll('[data-dock-name]'));

	if (controls.length === 0) {
		return null;
	}

	const result = {};

	controls.forEach((control) => {
		const name = control.dataset.dockName || '';
		const values = getSelectedDockValues(control);

		if (name && values.length > 0) {
			result[name] = values;
		}
	});

	return result;
}

function validateMultiDockControls(form) {
	for (const control of form.querySelectorAll('[data-dock-required]')) {
		const count = getSelectedDockValues(control).length;
		const name = control.dataset.dockName;
		const max = control.dataset.dockMax;
		let error = '';
		if (control.dataset.dockRequired === '1' && count === 0) {
			error = mbText('dock_selection_required', '', {dock: name});
		} else if (max !== '' && count > Number(max)) {
			error = mbText('dock_selection_limit', '', {dock: name, max});
		}
		if (error) {
			const checkbox = control.querySelector('input[type="checkbox"]');
			if (checkbox) checkbox.focus();
			throw new Error(error);
		}
	}
}

function syncDefinitionFields(form) {
	if (!form) {
		return;
	}

	const configField = form.elements.namedItem('config_json');
	const docksField = form.elements.namedItem('docks_json');

	if (configField) {
		const config = buildConfigJsonFromControls(form);

		if (config !== null) {
			configField.value = stringifyJson(config);
		}
	}

	if (docksField) {
		const docks = buildDocksJsonFromControls(form);

		if (docks !== null) {
			docksField.value = stringifyJson(docks);
		}
	}
}

function setStartupStatus(message, details = '', isError = false) {
	if (isError && grid) {
		grid.destroy();
		grid = null;
	}

	const gridRoot = root.querySelector(GRID_SELECTOR);

	log('startup: ' + message, details || undefined);

	if (destroyed || !gridRoot) return;

	const box = createElement('agent-component-preset-step5-startup' + (isError ? ' agent-component-preset-step5-startup-error' : ''));
	box.appendChild(document.createTextNode(message));

	if (details) {
		const pre = document.createElement('pre');
		pre.textContent = details;
		box.appendChild(pre);
	}

	gridRoot.replaceChildren(box);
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

async function postJson(payload) {
	if (destroyed) throw new DOMException('Aborted', 'AbortError');

	/*
	 * CRITICAL: Do not change this request contract.
	 * ModularGrid and the BASE3/ILIAS endpoint currently rely on this exact fetch setup:
	 * POST + Content-Type application/json + JSON.stringify(payload).
	 * Do not add credentials, mode, cache, FormData, query params, CSRF handling,
	 * wrappers, adapter changes, or any other request architecture here.
	 * Any change to this block requires an explicit user request and a separate runtime test.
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
	if (destroyed || !root.isConnected) throw new DOMException('Aborted', 'AbortError');

	return json;
}

async function requestPresetExport({ exporter, scope, fields, selectedRowIds }) {
	if (destroyed || !root.isConnected) throw new DOMException('Aborted', 'AbortError');
	const state = grid.getState();
	const response = await fetch(EXPORT_URL, {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify({
			exporter, scope, fields, selectedRowIds,
			request: {
				search: state.query.search,
				sort: [{ key: state.query.sortKey, dir: state.query.sortDirection }],
				filters: buildFilterPayload(state.filters || {})
			}
		}),
		signal: lifetime.signal
	});
	if (!response.ok) throw new Error(MB_UI_TEXT.export_failed);
	if (destroyed || !root.isConnected) throw new DOMException('Aborted', 'AbortError');
	return response;
}

async function downloadPresetExport(request) {
	const response = await requestPresetExport(request);
	const blob = await response.blob();
	if (destroyed || !root.isConnected) return;
	const objectUrl = URL.createObjectURL(blob);
	const link = document.createElement('a');
	link.href = objectUrl;
	link.download = 'component-presets.' + (request.exporter === 'csvreportexporter' ? 'csv' : 'json');
	document.body.appendChild(link);
	try { link.click(); } finally { link.remove(); URL.revokeObjectURL(objectUrl); }
}

async function copyPresetRecords(ids, single = false) {
	let text;
	try {
		const response = await requestPresetExport({ exporter: 'jsonreportexporter', scope: 'selected', fields: EXPORT_OPTIONS.defaultFields, selectedRowIds: ids });
		const payload = await response.json();
		if (destroyed || !root.isConnected) return false;
		if (!Array.isArray(payload.rows) || payload.rows.length !== ids.length) throw new Error(MB_UI_TEXT.export_failed);
		text = JSON.stringify(single ? payload.rows[0] : payload.rows, null, 2);
	} catch (error) {
		if (!destroyed && root.isConnected) setLog(MB_UI_TEXT.export_failed);
		return false;
	}
	try {
		await copyText(text);
		if (destroyed || !root.isConnected) return false;
		setLog(MB_UI_TEXT.copied);
		return true;
	} catch (error) {
		if (!destroyed && root.isConnected) setLog(MB_UI_TEXT.preset_export_clipboard_failed);
		return false;
	}
}

async function refreshGrid() {
	if (!destroyed && grid) await grid.reload({ page: 1 });
}

function renderPreset(value, row) {
	const wrapper = createElement('agent-component-preset-step5-cell-stack');
	const main = createElement('agent-component-preset-step5-cell-main');
	main.appendChild(cellPresentation.createCellLabel(getText(row.label || row.preset_id), { icon: 'boxes' }));
	const sub = createElement('agent-component-preset-step5-cell-sub', getText(row.preset_id) + (row.fixed === true ? ' · ' + MB_UI_TEXT[row.editable === true ? 'configuration_fixed_editable' : 'configuration_fixed_readonly'] : ''));

	wrapper.appendChild(main);
	wrapper.appendChild(sub);

	return wrapper;
}

function renderType(value, row) {
	const wrapper = createElement('agent-component-preset-step5-cell-stack');
	const main = createElement('agent-component-preset-step5-cell-main', getText(row.type_label || row.type));
	wrapper.appendChild(main);

	return wrapper;
}

function renderPills(value) {
	return cellPresentation.createCellPills(value, { emptyText: '-' });
}

function renderCapabilities(value, row) {
	const wrapper = createElement('agent-component-preset-step5-cell-stack');
	const interfaces = getDisplayInterfaceText(row);
	const interfaceLine = createElement('agent-component-preset-step5-cell-sub', getText(interfaces));

	wrapper.appendChild(renderPills(value));
	wrapper.appendChild(interfaceLine);

	return wrapper;
}

function getDisplayInterfaceText(row) {
	if (!row || typeof row !== 'object') {
		return '';
	}

	if (Array.isArray(row.display_interfaces)) {
		return row.display_interfaces.map((item) => String(item || '').trim()).filter(Boolean).join(', ');
	}

	return String(row.interface_text || '').trim();
}

function getPresetIdFromRow(row) {
	if (!row || typeof row !== 'object') {
		return '';
	}

	return String(row.preset_id || row.id || '').trim();
}

async function loadRemoteRecord(row) {
	const id = getPresetIdFromRow(row);

	if (!id) {
		throw new Error('Missing preset id for detail request.');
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
	return createElement('agent-component-preset-step5-startup', 'Loading record for ' + getText(getPresetIdFromRow(row)) + '...');
}

function createDetailErrorPlaceholder(row, error) {
	return createElement('agent-component-preset-step5-startup agent-component-preset-step5-startup-error', 'Failed to load record for ' + getText(getPresetIdFromRow(row)) + ': ' + getText(error && error.message ? error.message : error));
}

function createDetailRow(key, value) {
	const row = createElement('agent-component-preset-step5-detail-row');
	row.appendChild(createElement('agent-component-preset-step5-detail-key', key));
	row.appendChild(createElement('', getText(value)));

	return row;
}

function renderPresetDetail(context) {
	const record = context && context.payload ? context.payload : null;

	if (!record || typeof record !== 'object') {
		return document.createTextNode(getText(record));
	}

	const wrapper = createElement('agent-component-preset-step5-detail');
	const left = createElement('agent-component-preset-step5-detail-card');
	const right = createElement('agent-component-preset-step5-detail-card');
	const pre = document.createElement('pre');

	left.appendChild(createElement('agent-component-preset-step5-detail-title', getText(record.label || record.preset_id)));
	left.appendChild(createDetailRow(mbText('id', 'ID'), record.preset_id || record.id));
	left.appendChild(createDetailRow(mbText('type', 'Type'), record.type_label || record.type));
	left.appendChild(createDetailRow(mbText('enabled', 'Enabled'), record.enabled ? 'yes' : 'no'));
	left.appendChild(createDetailRow(mbText('capabilities', 'Capabilities'), record.capability_text));
	left.appendChild(createDetailRow(mbText('interfaces', 'Interfaces'), getDisplayInterfaceText(record)));
	left.appendChild(createDetailRow(mbText('description', 'Description'), record.description));

	right.appendChild(createElement('agent-component-preset-step5-detail-title', 'Record JSON'));
	pre.className = 'agent-component-preset-step5-json';
	pre.textContent = record.preset_json || stringifyJson(record);
	right.appendChild(pre);

	wrapper.appendChild(left);
	wrapper.appendChild(right);

	return wrapper;
}


function createEditorContent() {
	if (editorContent) {
		return editorContent;
	}

	const template = root.querySelector('[data-preset-editor]');

	if (!template || !template.content) {
		throw new Error('Preset editor template not found.');
	}

	const fragment = template.content.cloneNode(true);
	const content = fragment.querySelector('[data-preset-editor-content]');

	if (!content) {
		throw new Error('Preset editor content not found.');
	}

	editorContent = content;

	return editorContent;
}

function getEditorElements() {
	const root = editorContent;

	return {
		root,
		form: root ? root.querySelector('[data-preset-form]') : null
	};
}

function setEditorStatus(message, type = '') {
	if (destroyed) return;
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

function setSelectValue(form, name, value, label = '') {
	const field = form.elements.namedItem(name);
	const normalizedValue = value === null || value === undefined ? '' : String(value);

	if (!(field instanceof HTMLSelectElement)) {
		setFormValue(form, name, normalizedValue);
		return;
	}

	ensureSelectOption(form, name, normalizedValue, label);
	field.value = normalizedValue;
}

function buildEditorButtons(isExisting = false) {
	if (!currentEditorEditable) return [];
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
			busyLabel: MB_UI_TEXT.saving,
			async action() {
				await saveEditorPayload();
			}
		}
	];

	if (isExisting && !currentEditorFixed) {
		buttons.unshift({
			key: 'delete-current-preset',
			label: mbText('delete', 'Delete'),
			danger: true,
			busyLabel: MB_UI_TEXT.deleting_preset_prefix,
			async action() {
				await deleteCurrentPresetFromEditor();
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
		id: root.id + '-editor',
		className: 'agent-component-preset-step5-dialog',
		surfaceClassName: 'agent-component-preset-step5-dialog-surface',
		size: 'large',
		title: mbText('preset_editor', 'Preset editor'),
		content,
		status: mbText('ready', 'Ready'),
		closeButtonPlugin: {
			label: mbText('close', 'Close')
		},
		statusPlugin: {
			renderEmpty: false
		},
		buttons: buildEditorButtons()
	});

	editorDialog.on('afterClose', () => {
		currentEditorPresetId = '';
		currentEditorFixed = false;
		currentEditorEditable = true;
		const form = getEditorElements().form;
		form.reset();
		form.querySelector('[data-preset-config-fields]').replaceChildren();
		form.querySelector('[data-preset-dock-fields]').replaceChildren();
		setLog(mbText('closed_editor', 'Closed editor.'));
	});

	editorDialog.init();

	return editorDialog;
}

function openPresetEditor(record) {
	if (destroyed || !root.isConnected) return;
	const elements = getEditorElements();

	if (!editorDialog || !elements.form) {
		setLog(mbText('preset_editor_is_not_available', 'Preset editor is not available.'));
		return;
	}

	const form = elements.form;
	form.reset();
	for (const control of form.elements) { control.disabled = false; if ('readOnly' in control) control.readOnly = false; }

	record = record && typeof record === 'object' ? record : {};

	const oldIdValue = Object.prototype.hasOwnProperty.call(record, 'old_id') ? record.old_id : (record.preset_id || record.id || '');
	currentEditorPresetId = String(oldIdValue || '').trim();
	currentEditorFixed = record.fixed === true;
	currentEditorEditable = record.editable !== false;
	setFormValue(form, 'old_id', oldIdValue);
	setFormValue(form, 'id', record.preset_id || record.id || '');
	setFormValue(form, 'label', record.label || '');
	setSelectValue(form, 'type', record.type || '', record.type_label || '');
	setFormValue(form, 'description', record.description || '');
	setFormValue(form, 'config_json', normalizeJsonObjectString(Object.prototype.hasOwnProperty.call(record, 'config') ? record.config : record.config_json, 'Config JSON'));
	setFormValue(form, 'docks_json', normalizeJsonObjectString(Object.prototype.hasOwnProperty.call(record, 'docks') ? record.docks : record.docks_json, 'Docks JSON'));

	const enabled = form.elements.namedItem('enabled');
	if (enabled) {
		enabled.checked = record.enabled !== false;
	}

	let renderError = null;

	try {
		renderResourceEditor(form, record);
	} catch (error) {
		renderError = error;
		renderResourceInfo(form);
		const configRoot = form.querySelector('[data-preset-config-fields]');
		const dockRoot = form.querySelector('[data-preset-dock-fields]');

		if (configRoot) {
			configRoot.replaceChildren(createElement('agent-component-preset-step5-definition-empty', 'Configuration controls could not be rendered: ' + getText(error && error.message, String(error))));
		}

		if (dockRoot) {
			dockRoot.replaceChildren(createElement('agent-component-preset-step5-definition-empty', 'Dock controls could not be rendered.'));
		}

		setEditorStatus(getText(error && error.message, String(error)), 'error');
		setLog(mbText('editor_render_failed_prefix', 'Editor render failed: ') + getText(error && error.message, String(error)));
	}

	if (currentEditorFixed) {
		form.elements.namedItem('id').readOnly = true;
		form.elements.namedItem('label').readOnly = true;
		form.elements.namedItem('type').disabled = true;
	}
	if (!currentEditorEditable) for (const control of form.elements) {
		if (control.type !== 'hidden') control.disabled = true;
	}
	editorDialog.execute('setTitle', !currentEditorEditable ? MB_UI_TEXT.open_preset : currentEditorPresetId ? mbText('edit_preset', 'Edit preset') : mbText('add_preset', 'Add preset'));
	editorDialog.execute('setButtons', buildEditorButtons(currentEditorPresetId !== ''));

	if (renderError) {
		setEditorStatus('Editor opened, but generated controls need attention: ' + getText(renderError && renderError.message, String(renderError)), 'error');
	} else {
		setEditorStatus(currentEditorFixed ? MB_UI_TEXT[currentEditorEditable ? 'configuration_fixed_editable' : 'configuration_fixed_readonly'] : '', 'ok');
	}

	editorDialog.open({ source: 'agentComponentPresetEditor', record });

	setLog(mbText('opened_editor_for_prefix', 'Opened editor for ') + getText(record.preset_id || record.id, 'new preset'));
}

function openNewPresetEditor() {
	openPresetEditor({
		preset_id: '',
		id: '',
		label: '',
		type: '',
		enabled: true,
		capabilities: ['tool'],
		description: '',
		config_json: '{}',
		docks_json: '{}'
	});
}

function createDuplicatePresetRecord(record) {
	record = record && typeof record === 'object' ? record : {};

	const sourceId = String(record.preset_id || record.id || '').trim();
	const sourceLabel = String(record.label || sourceId || '').trim();
	const duplicateId = sourceId ? sourceId + '_copy' : '';
	const duplicate = Object.assign({}, record);

	duplicate.fixed = false;
	duplicate.editable = true;
	duplicate.old_id = '';
	duplicate.preset_id = duplicateId;
	duplicate.id = duplicateId;
	duplicate.label = sourceLabel ? 'Copy of ' + sourceLabel : '';

	return duplicate;
}

function closePresetEditor() {
	if (!editorDialog) {
		return;
	}

	editorDialog.close({ source: 'agentComponentPresetEditor' });
}

function getFormFieldValue(form, name) {
	const field = form.elements.namedItem(name);

	if (!field) {
		return '';
	}

	return String(field.value || '').trim();
}

function parseEditorJsonField(form, fieldName, label, requirePlainObject = false) {
	const field = form.elements.namedItem(fieldName);
	const value = field ? String(field.value || '').trim() : '';
	let decoded;

	try {
		decoded = JSON.parse(value || '{}');
	} catch (error) {
		throw new Error(label + ': ' + (error && error.message ? error.message : String(error)));
	}

	if (decoded === null || typeof decoded !== 'object') {
		throw new Error(label + ' must decode to a JSON object or array.');
	}

	if (requirePlainObject) {
		if (Array.isArray(decoded) && decoded.length === 0) {
			return {};
		}

		if (Array.isArray(decoded)) {
			throw new Error(label + ' must decode to a JSON object. Empty legacy arrays are accepted.');
		}
	}

	return decoded;
}

function validateEditorRequiredFields(form, capabilities) {
	validateMultiDockControls(form);
	if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
		throw new Error('Complete all required preset fields.');
	}

	const id = getFormFieldValue(form, 'id');
	const label = getFormFieldValue(form, 'label');
	const type = getFormFieldValue(form, 'type');

	if (!id) {
		throw new Error('Preset ID is required.');
	}

	if (!label) {
		throw new Error('Label is required.');
	}

	if (!type) {
		throw new Error('Resource type is required.');
	}

}

function buildEditorPayload(options = {}) {
	const settings = Object.assign({ validateRequired: false }, options || {});
	const elements = getEditorElements();
	const form = elements.form;

	if (!form) {
		throw new Error('Preset editor form not found.');
	}

	const capabilities = getSelectedCapabilities(form);

	syncDefinitionFields(form);
	parseEditorJsonField(form, 'config_json', 'Config JSON');
	parseEditorJsonField(form, 'docks_json', 'Docks JSON');

	if (settings.validateRequired) {
		validateEditorRequiredFields(form, capabilities);
	}

	return {
		mode: 'save',
		old_id: getFormFieldValue(form, 'old_id'),
		id: getFormFieldValue(form, 'id'),
		label: getFormFieldValue(form, 'label'),
		type: getFormFieldValue(form, 'type'),
		enabled: form.elements.namedItem('enabled').checked,
		capabilities,
		description: getFormFieldValue(form, 'description'),
		config_json: form.elements.namedItem('config_json').value,
		docks_json: form.elements.namedItem('docks_json').value
	};
}

async function copyEditorPayload() {
	try {
		const payload = buildEditorPayload({ validateRequired: false });
		await copyText(stringifyJson(payload));
		setEditorStatus(mbText('copied', 'Copied'), 'ok');
		setLog(mbText('copied_editor_payload_for_prefix', 'Copied editor payload for ') + getText(payload.id, 'new preset'));
	} catch (error) {
		setEditorStatus(error && error.message ? error.message : String(error), 'error');
	}
}

async function saveEditorPayload() {
	if (destroyed || !currentEditorEditable) return;
	try {
		const payload = buildEditorPayload({ validateRequired: true });

		setEditorStatus('Saving preset...', '');
		setLog(mbText('saving_preset_prefix', 'Saving preset ') + getText(payload.id, 'new preset'));

		const response = await postJson(payload);

		if (!response || !response.ok) {
			throw new Error(response && response.error ? response.error : 'Save failed.');
		}

		setEditorStatus('Preset saved. Updating grid...', 'ok');
		closePresetEditor();
		await refreshGrid();

		const record = response.record || payload;
		setLog(mbText('saved_preset_prefix', 'Saved preset ') + getText(record.preset_id || record.id || payload.id, payload.id) + '.');
	} catch (error) {
		setEditorStatus(error && error.message ? error.message : String(error), 'error');
		setLog(mbText('save_failed_prefix', 'Save failed: ') + getText(error && error.message ? error.message : error));
	}
}

async function deletePresetById(id) {
	id = String(id || '').trim();

	if (!id) {
		throw new Error('Missing preset id.');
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

let pendingConfirmation = null;
function initConfirmationDialog(modularDialogModule) {
	confirmationDialog = modularDialogModule.createStandardDialog({
		id: root.id + '-confirm', strings: mbStringSet('cs_dialog_'),
		title: MB_UI_TEXT.delete, closeButtonPlugin: { label: MB_UI_TEXT.close },
		statusPlugin: { renderEmpty: false }, buttons: []
	});
	confirmationDialog.on('afterClose', () => {
		if (pendingConfirmation) { pendingConfirmation(false); pendingConfirmation = null; }
	});
	confirmationDialog.init();
}
function confirmAction(message, label, danger = false) {
	if (destroyed || pendingConfirmation || !confirmationDialog) return Promise.resolve(false);
	return new Promise(resolve => {
		pendingConfirmation = resolve;
		const content = document.createElement('p');
		content.textContent = message;
		confirmationDialog.execute('setTitle', label);
		confirmationDialog.execute('setContent', content);
		confirmationDialog.execute('setButtons', [
			{ key: 'cancel', label: MB_UI_TEXT.cancel, action() { confirmationDialog.close(); } },
			{ key: 'confirm', label, primary: !danger, danger, action() {
				pendingConfirmation = null;
				confirmationDialog.close();
				resolve(!destroyed);
			} }
		]);
		confirmationDialog.open();
	});
}

async function deleteCurrentPresetFromEditor() {
	if (destroyed || currentEditorFixed) return;
	const elements = getEditorElements();
	const form = elements.form;

	if (!form) {
		setLog(mbText('delete_failed_preset_editor_form_not_found', 'Delete failed: preset editor form not found.'));
		return;
	}

	const id = String(currentEditorPresetId || getFormFieldValue(form, 'old_id') || getFormFieldValue(form, 'id') || '').trim();

	if (!id) {
		setEditorStatus('Missing preset id.', 'error');
		return;
	}

	if (!await confirmAction(mbText('delete_preset_confirm', 'Delete preset \"{id}\"?', {id}), MB_UI_TEXT.delete, true)) {
		setLog(mbText('delete_cancelled_for_prefix', 'Delete cancelled for ') + id);
		return;
	}

	try {
		setEditorStatus('Deleting preset...', '');
		setLog(mbText('deleting_preset_prefix', 'Deleting preset ') + id);

		const response = await deletePresetById(id);

		closePresetEditor();
		await refreshGrid();
		setLog(mbText('deleted_preset_prefix', 'Deleted preset ') + getText(response.id || id, id) + '.');
	} catch (error) {
		setEditorStatus(error && error.message ? error.message : String(error), 'error');
		setLog(mbText('delete_failed_prefix', 'Delete failed: ') + getText(error && error.message ? error.message : error));
	}
}

async function deletePresetFromRow(row) {
	if (destroyed || row?.fixed === true) return;
	try {
		const id = getPresetIdFromRow(row);

		if (!id) {
			throw new Error('Missing preset id.');
		}

		if (!await confirmAction(mbText('delete_preset_confirm', 'Delete preset \"{id}\"?', {id}), MB_UI_TEXT.delete, true)) {
			setLog(mbText('delete_cancelled_for_prefix', 'Delete cancelled for ') + id);
			return;
		}

		setLog(mbText('deleting_preset_prefix', 'Deleting preset ') + id);
		const response = await deletePresetById(id);
		setLog(mbText('deleted_preset_prefix', 'Deleted preset ') + getText(response.id || id, id) + '. Updating grid...');
		await refreshGrid();
		setLog(mbText('deleted_preset_prefix', 'Deleted preset ') + getText(response.id || id, id) + '.');
	} catch (error) {
		setLog(mbText('delete_failed_prefix', 'Delete failed: ') + getText(error && error.message ? error.message : error));
	}
}

async function reloadPresetDefaults() {
	try {
		if (!await confirmAction(mbText('reload_preset_defaults_from_settingsstore', 'Reload preset defaults from SettingsStore?'), MB_UI_TEXT.reload_defaults)) {
			setLog(mbText('reload_defaults_cancelled', 'Reload defaults cancelled.'));
			return;
		}

		setLog(mbText('reloading_preset_defaults', 'Reloading preset defaults.'));
		setLog(mbText('available_resource_options', 'Available resource options'), RESOURCE_OPTIONS);

		const response = await postJson({
			mode: 'reload'
		});

		if (!response || !response.ok) {
			throw new Error(response && response.error ? response.error : 'Reload failed.');
		}

		PRESET_OPTIONS = response.preset_options;
		setLog(mbText('preset_defaults_reloaded', 'Preset defaults reloaded.'));
		setLog(mbText('reload_response', 'Reload response'), response);

		await refreshGrid();
	} catch (error) {
		setLog(mbText('reload_defaults_failed_prefix', 'Reload defaults failed: ') + getText(error && error.message ? error.message : error));
	}
}

async function openEditorById(id) {
	id = String(id || '').trim();
	if (!id) {
		return;
	}

	try {
		setLog(mbText('loading_preset_from_direct_link_prefix', 'Loading preset from direct link: ') + id);
		const record = await loadRemoteRecord({ preset_id: id });
		openPresetEditor(record);
	} catch (error) {
		setLog(mbText('could_not_open_linked_preset_prefix', 'Could not open linked preset: ') + getText(error && error.message ? error.message : error));
	}
}

async function openEditorFromRow(row) {
	try {
		setLog(mbText('loading_record_for_editor_prefix', 'Loading record for editor: ') + getText(getPresetIdFromRow(row)));
		const record = await loadRemoteRecord(row);
		openPresetEditor(record);
	} catch (error) {
		setLog(mbText('could_not_open_editor_prefix', 'Could not open editor: ') + getText(error && error.message ? error.message : error));
	}
}

async function openDuplicateEditorFromRow(row) {
	try {
		setLog(mbText('loading_record_for_duplicate_prefix', 'Loading record for duplicate: ') + getText(getPresetIdFromRow(row)));
		const record = await loadRemoteRecord(row);
		const duplicate = createDuplicatePresetRecord(record);

		openPresetEditor(duplicate);
		setEditorStatus('Duplicate opened. Review the preset id, then save as a new preset.', 'ok');
		setLog(mbText('opened_duplicate_editor_for_prefix', 'Opened duplicate editor for ') + getText(record.preset_id || record.id));
	} catch (error) {
		setLog(mbText('could_not_duplicate_preset_prefix', 'Could not duplicate preset: ') + getText(error && error.message ? error.message : error));
	}
}

function bindEditorEvents() {
	const elements = getEditorElements();

	if (elements.form) {
		elements.form.addEventListener('submit', (event) => {
			event.preventDefault();
			saveEditorPayload();
		});
	}

	if (elements.form && elements.form.elements.namedItem('type')) {
		elements.form.elements.namedItem('type').addEventListener('change', () => {
			try {
				setFormValue(elements.form, 'config_json', '{}');
				setFormValue(elements.form, 'docks_json', '{}');
				renderResourceEditor(elements.form);
			} catch (error) {
				setEditorStatus(error && error.message ? error.message : String(error), 'error');
			}
		});
	}

	log('editor events bound');
}

function createPresetActionsPlugin() {
	return {
		name: 'agentComponentPresetActions',

		layoutContributions() {
			return [
				{
					zone: 'toolbar',
					order: 5,
					render() {
						const wrapper = document.createElement('div');
						wrapper.className = 'mg-inline-buttons';

						const addButton = document.createElement('button');
						addButton.type = 'button';
						addButton.className = 'mg-button agent-component-preset-step5-button-primary';
						addButton.textContent = mbText('add_preset', 'Add preset');
						addButton.addEventListener('click', () => openNewPresetEditor());

						const reloadButton = document.createElement('button');
						reloadButton.type = 'button';
						reloadButton.className = 'mg-button';
						reloadButton.textContent = MB_UI_TEXT.reload;
						reloadButton.addEventListener('click', () => reloadPresetDefaults());

						wrapper.append(cellPresentation.addControlIcon(addButton, 'plus-lg'), cellPresentation.addControlIcon(reloadButton, 'arrow-clockwise'));

						return wrapper;
					}
				}
			];
		}
	};
}

let cellPresentation;

async function initGrid(modularGridModule) {
	cellPresentation = modularGridModule;
	log('initGrid start');

	const modularDialogModule = await importFirst(MODULARDIALOG_URL, 'ModularDialog');
	if (destroyed || !root.isConnected) return;
	initEditorDialog(modularDialogModule);
	bindEditorEvents();
	initConfirmationDialog(modularDialogModule);

	const {
		AjaxAdapter,
		SelectionPlugin,
		BulkActionsPlugin,
		ExportPlugin,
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
		mapResponse(response) {
			if (!response?.ok || !Array.isArray(response.data) || !Number.isInteger(response.total)) throw new Error(response?.error || MB_UI_TEXT.the_server_response_could_not_be_read);
			return { rows: response.data, total: response.total };
		},
		mapRequest(request) {
			const state = grid ? grid.getState() : {};
			const filters = buildFilterPayload(state.filters || {});
			const sortKey = request.sortKey || 'preset_id';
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

	grid = new ModularGrid(root.querySelector(GRID_SELECTOR), {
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
			key: 'preset_id',
			direction: 'asc'
		},
		plugins: [
			createPresetActionsPlugin(),
			SearchPlugin,
			FiltersPlugin,
			HeaderMenuPlugin,
			InfoPlugin,
			ActionStatusPlugin,
			ColumnVisibilityPlugin,
			ResetPlugin,
			SelectionPlugin,
			BulkActionsPlugin,
			ExportPlugin,
			RowActionsPlugin,
			RowDetailPlugin,
			InfiniteScrollPlugin
		].filter(Boolean),
		pluginOptions: {
			search: {
				zone: 'toolbar',
				order: 10,
				label: mbText('search', 'Search'),
				placeholder: mbText('search_preset_id_label_or_type', 'Search preset id, label or type')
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
						key: 'type',
						label: mbText('type', 'Type'),
						type: 'select',
						options: RESOURCE_TYPE_FILTER_OPTIONS
					},
					{
						key: 'capability',
						label: mbText('capability', 'Capability'),
						type: 'select',
						options: CAPABILITY_FILTER_OPTIONS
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
				element: root.querySelector(OUTPUT_SELECTOR)
			},
			selection: {
				rowIdKey: 'preset_id',
				showSummary: false,
				selectPageLabel: MB_UI_TEXT.preset_select_loaded,
				rowLabel: row => MB_UI_TEXT.cs_grid_selected + ': ' + row.preset_id
			},
			bulkActions: {
				zone: 'toolbar', order: 30, rowIdKey: 'preset_id',
				items: [
					{ key: 'copy-selected-clipboard', label: MB_UI_TEXT.copy_selected_entries, successLabel: MB_UI_TEXT.copied, icon: 'copy', visible: CAN_COPY_PRESETS, requiresLoadedRows: false, onClick: context => copyPresetRecords(context.selectedRowIds) },
					{ key: 'clear-selection', label: MB_UI_TEXT.clear_selection, icon: 'x-circle-fill', command: 'clearSelection' }
				]
			},
			export: {
				...EXPORT_OPTIONS, zone: 'toolbar', order: 100,
				buttonLabel: MB_UI_TEXT.cs_grid_export,
				scopes: [
					{ key: 'selected', label: MB_UI_TEXT.export_scope_selected },
					{ key: 'filtered', label: MB_UI_TEXT.export_scope_filtered },
					{ key: 'all', label: MB_UI_TEXT.export_scope_all }
				],
				defaultScope: 'selected',
				labels: {
					formatTab: MB_UI_TEXT.export_tab_format,
					dataTab: MB_UI_TEXT.export_tab_data,
					fieldsTab: MB_UI_TEXT.export_tab_fields,
					run: MB_UI_TEXT.export_run,
					working: MB_UI_TEXT.export_working,
					failed: MB_UI_TEXT.export_failed,
					noFields: MB_UI_TEXT.export_no_fields,
					noSelection: MB_UI_TEXT.export_no_selection
				},
				onExport: downloadPresetExport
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
						key: 'edit-preset',
						label: mbText('edit_preset', 'Edit preset'),
						isVisible: context => context.row.editable === true,
						onClick(context) {
							openEditorFromRow(context && context.row ? context.row : null);
						}
					},
					{
						key: 'open-preset',
						label: MB_UI_TEXT.open_preset,
						icon: 'eye',
						isVisible: context => context.row.editable === false,
						onClick(context) { openEditorFromRow(context.row); }
					},
					{
						key: 'duplicate-preset',
						label: mbText('duplicate_preset', 'Duplicate preset'),
						onClick(context) {
							openDuplicateEditorFromRow(context && context.row ? context.row : null);
						}
					},
					{
						key: 'delete-preset',
						label: mbText('delete_preset', 'Delete preset'),
						isVisible: context => context.row.fixed === false,
						onClick(context) {
							deletePresetFromRow(context && context.row ? context.row : null);
						}
					},
					{ key: 'copy-clipboard', group: 'export', label: MB_UI_TEXT.copy_to_clipboard, icon: 'copy', visible: CAN_COPY_PRESETS, onClick: context => copyPresetRecords([context.row.preset_id], true) }
				]
			},
			rowDetail: {
				rowIdKey: 'preset_id',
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
						log('row detail render', context && context.payload ? context.payload.preset_id || context.payload.id : null);
						return renderPresetDetail(context);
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
				key: 'preset_id',
				label: mbText('preset', 'Preset'),
				width: 300,
				headerMenu: {
					defaultSortKey: 'preset_id',
					defaultSortDirection: 'asc',
					sortOptions: [
						{ key: 'preset_id', label: mbText('preset_id', 'Preset ID') },
						{ key: 'label', label: mbText('label', 'Label') },
						{ key: 'fixed', label: MB_UI_TEXT.configuration_origin }
					]
				},
				render(value, row) {
					return renderPreset(value, row);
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
				key: 'type',
				label: mbText('type', 'Type'),
				width: 300,
				headerMenu: {
					defaultSortKey: 'type_label',
					defaultSortDirection: 'asc',
					sortOptions: [
						{ key: 'type_label', label: mbText('type', 'Type') }
					]
				},
				render(value, row) {
					return renderType(value, row);
				}
			},
			{
				key: 'capability_text',
				label: mbText('capabilities', 'Capabilities'),
				width: 240,
				headerMenu: {
					defaultSortKey: 'capability_text',
					defaultSortDirection: 'asc',
					sortOptions: [
						{ key: 'capability_text', label: mbText('capabilities', 'Capabilities') },
						{ key: 'interface_text', label: mbText('interfaces', 'Interfaces') }
					]
				},
				render(value, row) {
					return renderCapabilities(value, row);
				}
			},
			{
				key: 'description',
				label: mbText('description', 'Description'),
				width: 380,
				visible: false,
				textDisplay: {
					strategy: 'clamp',
					lines: 3,
					expandable: true
				}
			},
			{
				key: 'config_count',
				label: mbText('config', 'Config'),
				width: 110,
				visible: false
			},
			{
				key: 'dock_count',
				label: mbText('docks', 'Docks'),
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
	if (destroyed || !root.isConnected) return;
	log('grid.init finished');

	setLog(mbText('agent_component_preset_admin_loaded_column_visibility_and_infinite_scroll_are_enabled', 'Agent Component Preset Admin loaded. Column visibility and infinite scroll are enabled.'));
	if (OPEN_PRESET_ID !== '') {
		await openEditorById(OPEN_PRESET_ID);
	}
}

function destroy() {
	if (destroyed) return;
	destroyed = true;
	lifetime.abort();
	observer?.disconnect();
	window.removeEventListener('pagehide', destroy);
	if (pendingConfirmation) { pendingConfirmation(false); pendingConfirmation = null; }
	grid?.destroy();
	editorDialog?.destroy();
	confirmationDialog?.destroy();
	editorContent?.querySelector('[data-preset-form]')?.reset();
	grid = editorDialog = confirmationDialog = editorContent = null;
}

(async function() {
	observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.body, { childList: true, subtree: true });
	window.addEventListener('pagehide', destroy, { once: true });
	setStartupStatus(mbText('loading_modulargrid_module', 'Loading ModularGrid module.'));
	try {
		sharedSchemaForm = await import(new URL(SCHEMA_FORM_URL, document.baseURI).href);
		const modularGridModule = await importFirst(MODULARGRID_URL, 'ModularGrid');
		if (destroyed || !root.isConnected) { destroy(); return; }
		setStartupStatus(mbText('initializing_preset_grid', 'Initializing preset grid.'));
		await initGrid(modularGridModule);
	} catch (error) {
		if (destroyed) return;
		const message = error && error.message ? error.message : String(error);
		setStartupStatus(mbText('agent_component_preset_admin_could_not_be_initialized', 'Agent Component Preset Admin could not be initialized.'), message, true);
		destroy();
	}
})();

	})();
</script>

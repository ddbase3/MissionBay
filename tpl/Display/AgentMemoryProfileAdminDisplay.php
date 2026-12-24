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
$serviceUrl = (string)($this->_['service'] ?? '');
$profileKind = (string)($this->_['profile_kind'] ?? 'memory');
$profileTitle = (string)($this->_['profile_title'] ?? 'Memory Profiles');
$profileDescription = (string)($this->_['profile_description'] ?? '');
$presetLabel = (string)($this->_['preset_label'] ?? 'Configured presets');
$emptyPresetText = (string)($this->_['empty_preset_text'] ?? 'No presets are available.');
$componentPresetAdminUrl = (string)($this->_['component_preset_admin_url'] ?? '');
$presetOptions = is_array($this->_['preset_options'] ?? null) ? $this->_['preset_options'] : [];
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$resolve = $this->_['resolve'];
$gridCss = $resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
$gridJs = $resolve('plugin/ClientStack/assets/modulargrid/index.js');
$dialogCss = $resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css');
$dialogJs = $resolve('plugin/ClientStack/assets/modulardialog/index.js');
?>
<link rel="stylesheet" href="<?php echo $e($gridCss); ?>" />
<link rel="stylesheet" href="<?php echo $e($dialogCss); ?>" />
<style>
.agent-preset-profile-admin-shell { max-width:1700px; }
.agent-preset-profile-admin-shell * { box-sizing:border-box; }
.agent-preset-profile-admin-shell h1 { margin:0 0 8px; font-size:24px; line-height:1.2; font-weight:600; }
.agent-preset-profile-admin-shell > p { margin:0 0 16px; max-width:1120px; color:#555; line-height:1.45; }
.agent-preset-profile-admin-input,.agent-preset-profile-admin-button,.agent-preset-profile-admin-textarea { min-height:28px; padding:4px 10px; border:1px solid #cfcfcf; border-radius:4px; background:#fff; color:#222; font:inherit; font-size:13px; line-height:1.3; }
.agent-preset-profile-admin-button { appearance:none; display:inline-flex; align-items:center; justify-content:center; cursor:pointer; white-space:nowrap; text-decoration:none; }
.agent-preset-profile-admin-button:hover { background:#f5f5f5; text-decoration:none; }
.agent-preset-profile-admin-grid .mg-button.agent-preset-profile-admin-button-primary { background:#2f5d91; border-color:#2f5d91; color:#fff; }
.agent-preset-profile-admin-grid .mg-button.agent-preset-profile-admin-button-primary:hover { background:#284f7c; color:#fff; }
.agent-preset-profile-admin-cell-stack { display:grid; gap:2px; min-width:0; }
.agent-preset-profile-admin-cell-main { font-weight:600; color:#222; min-width:0; overflow-wrap:anywhere; }
.agent-preset-profile-admin-cell-sub { font-size:12px; color:#666; min-width:0; overflow-wrap:anywhere; }



.agent-preset-profile-admin-empty { padding:18px; text-align:center; color:#666; }
.agent-preset-profile-admin-status[data-error="1"] { color:#8a1f1f; }
.agent-preset-profile-admin-dialog-surface { width:min(760px,100%); max-height:min(760px,100%); }
.agent-preset-profile-admin-dialog-surface .md-close-button { width:auto; min-height:28px; padding:4px 10px; font-size:13px; line-height:1.3; }
.agent-preset-profile-admin-form { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
.agent-preset-profile-admin-field-full { grid-column:1/-1; min-width:0; }
.agent-preset-profile-admin-preset-fieldset { border:0; margin:0; padding:0; min-width:0; }
.agent-preset-profile-admin-label { display:block; margin-bottom:5px; color:#555; font-size:12px; font-weight:600; line-height:1.3; }
.agent-preset-profile-admin-form > label { min-width:0; }
.agent-preset-profile-admin-dialog-surface .agent-preset-profile-admin-input,.agent-preset-profile-admin-dialog-surface .agent-preset-profile-admin-textarea { width:100%; min-height:34px; padding:7px 9px; margin:0; }
.agent-preset-profile-admin-textarea { min-height:90px; resize:vertical; }
.agent-preset-profile-admin-checkbox-list { display:grid; gap:4px; max-height:280px; overflow:auto; padding:8px; border:1px solid #cfcfcf; border-radius:4px; background:#fff; }
.agent-preset-profile-admin-preset-checkbox { display:flex; align-items:flex-start; gap:8px; padding:5px 6px; border-radius:4px; cursor:pointer; font-size:13px; line-height:1.35; }
.agent-preset-profile-admin-preset-checkbox:hover { background:#f6f6f6; }
.agent-preset-profile-admin-preset-checkbox input { margin-top:2px; flex:0 0 auto; }
.agent-preset-profile-admin-preset-text { display:grid; gap:2px; min-width:0; }
.agent-preset-profile-admin-preset-main { font-weight:600; overflow-wrap:anywhere; }
.agent-preset-profile-admin-preset-sub { color:#666; font-size:12px; overflow-wrap:anywhere; }
.agent-preset-profile-admin-help { margin:5px 0 0; color:#666; font-size:12px; line-height:1.4; }
@media(max-width:900px){
	.agent-preset-profile-admin-form { grid-template-columns:1fr; }
}
</style>

<div class="agent-preset-profile-admin-shell" data-agent-preset-profile-admin data-profile-kind="<?php echo $e($profileKind); ?>">
	<h1><?php echo $e($profileTitle); ?></h1>
	<p><?php echo $e($profileDescription); ?></p>
	<div class="agent-preset-profile-admin-grid" data-grid></div>
	<div class="agent-preset-profile-admin-status mg-action-status" data-status role="status"><strong><?php echo $mbTextEsc('last_action', 'Last action:'); ?></strong> <?php echo $mbTextEsc('waiting_for_initialization', 'Waiting for initialization.'); ?></div>
</div>

<template data-agent-preset-profile-admin-editor data-profile-kind="<?php echo $e($profileKind); ?>">
	<form data-form>
		<input type="hidden" name="old_id" value="">
		<div class="agent-preset-profile-admin-form">
			<label><span class="agent-preset-profile-admin-label"><?php echo $mbTextEsc('technical_id', 'Technical ID'); ?></span><input class="agent-preset-profile-admin-input" name="id" required pattern="[a-z0-9._\-]+"></label>
			<label><span class="agent-preset-profile-admin-label"><?php echo $mbTextEsc('label', 'Label'); ?></span><input class="agent-preset-profile-admin-input" name="label"></label>
			<div class="agent-preset-profile-admin-field-full"><label><input type="checkbox" name="enabled" checked> <?php echo $mbTextEsc('enabled_lowercase', 'enabled'); ?></label></div>
			<label class="agent-preset-profile-admin-field-full"><span class="agent-preset-profile-admin-label"><?php echo $mbTextEsc('description', 'Description'); ?></span><textarea class="agent-preset-profile-admin-textarea" name="description"></textarea></label>
			<fieldset class="agent-preset-profile-admin-field-full agent-preset-profile-admin-preset-fieldset">
				<legend class="agent-preset-profile-admin-label"><?php echo $e($presetLabel); ?></legend>
				<div class="agent-preset-profile-admin-checkbox-list" data-preset-list></div>
				<p class="agent-preset-profile-admin-help"><?php echo $mbTextEsc('only_already_configured_component_presets_are_listed_their_saved_configuration_is_used_unchanged_at_runtime', 'Only already configured Component Presets are listed. Their saved configuration is used unchanged at runtime.'); ?></p>
			</fieldset>
		</div>
	</form>
</template>

<script>
(async function() {
	const MB_UI_TEXT = <?php echo json_encode($mbUiText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const mbText = (key) => MB_UI_TEXT[key];
	const strings = Object.fromEntries(Object.entries(MB_UI_TEXT)
		.filter(([key, value]) => key.startsWith('cs_grid_') && String(value || '').trim() !== '')
		.map(([key, value]) => [key.slice('cs_grid_'.length), value]));
	const ENDPOINT = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_JS = <?php echo json_encode($gridJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const DIALOG_JS = <?php echo json_encode($dialogJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const COMPONENT_PRESETS_URL = <?php echo json_encode($componentPresetAdminUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const EMPTY_PRESET_TEXT = <?php echo json_encode($emptyPresetText, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const PROFILE_KIND = <?php echo json_encode($profileKind, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	let presets = <?php echo json_encode(array_values($presetOptions), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const root = Array.from(document.querySelectorAll('[data-agent-preset-profile-admin]')).find(node => node.dataset.profileKind === PROFILE_KIND && node.dataset.ready !== '1');
	const template = Array.from(document.querySelectorAll('[data-agent-preset-profile-admin-editor]')).find(node => node.dataset.profileKind === PROFILE_KIND && node.dataset.ready !== '1');
	if (!root || !template) return;
	root.dataset.ready = '1';
	template.dataset.ready = '1';
	const gridRoot = root.querySelector('[data-grid]');
	const status = root.querySelector('[data-status]');
	const form = template.content.querySelector('[data-form]').cloneNode(true);
	const presetList = form.querySelector('[data-preset-list]');
	let grid = null;
	let dialog = null;
	let addControlIcon;
	const lifetime = new AbortController();

	function setStatus(message, error = false) {
		if (lifetime.signal.aborted || !root.isConnected) return;
		status.dataset.error = error ? '1' : '0';
		const strong = document.createElement('strong');
		strong.textContent = error ? mbText('error_prefix') : mbText('last_action');
		status.replaceChildren(strong, document.createTextNode(' ' + String(message || '')));
	}

	async function post(payload) {
		const response = await fetch(ENDPOINT, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(payload),
			signal: lifetime.signal
		});
		if (!response.ok) throw new Error(mbText('the_request_failed_please_try_again') + ' (' + response.status + ')');
		const json = await response.json();
		if (lifetime.signal.aborted || !root.isConnected) throw new DOMException('Aborted', 'AbortError');
		if (!json || json.ok !== true) throw new Error(json?.error || mbText('the_request_failed_please_try_again'));
		return json;
	}

	function element(tag, className, text = '') {
		const node = document.createElement(tag);
		node.className = className;
		node.textContent = String(text ?? '');
		return node;
	}

	function cell(main, sub) {
		const wrapper = element('div', 'agent-preset-profile-admin-cell-stack');
		const primary = element('div', 'agent-preset-profile-admin-cell-main');
		primary.append(main);
		wrapper.appendChild(primary);
		if (sub) wrapper.appendChild(element('div', 'agent-preset-profile-admin-cell-sub', sub));
		return wrapper;
	}

	function renderPresetList(selected) {
		presetList.replaceChildren();
		const selectedSet = new Set((Array.isArray(selected) ? selected : []).map(String));
		if (presets.length === 0) {
			presetList.appendChild(element('div', 'agent-preset-profile-admin-empty', EMPTY_PRESET_TEXT));
			return;
		}
		presets.forEach(preset => {
			const label = element('label', 'agent-preset-profile-admin-preset-checkbox');
			const input = document.createElement('input');
			input.type = 'checkbox';
			input.value = String(preset.id || '');
			input.checked = selectedSet.has(input.value);
			input.dataset.preset = '1';
			const text = element('span', 'agent-preset-profile-admin-preset-text');
			text.appendChild(element('span', 'agent-preset-profile-admin-preset-main', String(preset.label || preset.id) + ' (' + String(preset.id || '') + ')'));
			const parts = [preset.type, preset.config_summary, preset.description].filter(Boolean);
			text.appendChild(element('span', 'agent-preset-profile-admin-preset-sub', parts.join(' / ')));
			label.append(input, text);
			presetList.appendChild(label);
		});
	}

	function collectPresets() {
		return Array.from(presetList.querySelectorAll('[data-preset]:checked'), input => input.value);
	}

	function fillForm(record = {}, copy = false) {
		form.reset();
		form.elements.old_id.value = copy ? '' : String(record.profile_id || record.id || '');
		form.elements.id.value = copy ? '' : String(record.profile_id || record.id || '');
		form.elements.label.value = copy ? String(record.label || '') + ' ' + mbText('copy') : String(record.label || '');
		form.elements.description.value = String(record.description || '');
		form.elements.enabled.checked = record.enabled !== false;
		renderPresetList(record.presets || []);
		const existing = !copy && !!record.profile_id;
		dialog.execute('setTitle', mbText(existing ? 'edit_profile' : 'new_profile'));
		dialog.execute('setButtons', editorButtons(existing));
		dialog.execute('clearStatus');
		dialog.open({ source: 'presetProfileEditor' });
		form.elements.id.focus();
	}

	async function openRecord(id, copy = false) {
		try {
			const json = await post({ mode: 'record', id });
			if (Array.isArray(json.preset_options)) presets = json.preset_options;
			fillForm(json.record || {}, copy);
		} catch (error) {
			setStatus(error.message, true);
		}
	}

	function editorButtons(existing) {
		const buttons = [
			{ key: 'cancel', label: mbText('cancel'), action: 'close' },
			{ key: 'save', label: mbText('save'), primary: true, action: save }
		];
		if (existing) buttons.unshift({ key: 'delete', label: mbText('delete'), danger: true, action: remove });
		return buttons;
	}

	async function save() {
		if (!form.reportValidity()) return;
		const payload = {
			mode: 'save',
			old_id: form.elements.old_id.value,
			id: form.elements.id.value,
			label: form.elements.label.value,
			description: form.elements.description.value,
			enabled: form.elements.enabled.checked,
			presets: collectPresets()
		};
		try {
			await post(payload);
			dialog.close();
			setStatus(mbText('saved_profile_prefix') + payload.id);
			await grid.reload({ page: 1 });
		} catch (error) {
			setStatus(error.message, true);
			if (dialog.getState().open) dialog.execute('setStatus', { message: error.message, type: 'error' });
		}
	}

	async function remove() {
		const id = form.elements.old_id.value;
		if (!id || !window.confirm(mbText('delete_profile') + ': ' + id + '?')) return;
		try {
			await post({ mode: 'delete', id });
			dialog.close();
			setStatus(mbText('profile_deleted'));
			await grid.reload({ page: 1 });
		} catch (error) {
			setStatus(error.message, true);
			if (dialog.getState().open) dialog.execute('setStatus', { message: error.message, type: 'error' });
		}
	}

	async function reloadProfiles() {
		try {
			const json = await post({ mode: 'reload' });
			if (Array.isArray(json.preset_options)) presets = json.preset_options;
			setStatus(mbText('profile_store_reloaded'));
			await grid.reload({ page: 1 });
		} catch (error) {
			setStatus(error.message, true);
		}
	}

	// Only the domain actions are custom. The grid owns all list controls and state.
	const ProfileActionsPlugin = {
		name: 'presetProfileActions',
		layoutContributions: [{
			zone: 'toolbar',
			order: 5,
			render() {
				const wrapper = element('div', 'mg-inline-buttons');
				const add = element('button', 'mg-button agent-preset-profile-admin-button-primary', mbText('new_profile'));
				add.type = 'button';
				add.addEventListener('click', () => fillForm());
				const reload = element('button', 'mg-button', mbText('reload'));
				reload.type = 'button';
				reload.addEventListener('click', reloadProfiles);
				const link = element('a', 'mg-button agent-preset-profile-admin-button', mbText('component_presets'));
				link.href = COMPONENT_PRESETS_URL;
				wrapper.append(addControlIcon(add, 'plus-lg'), addControlIcon(reload, 'arrow-clockwise'), addControlIcon(link, 'gear'));
				return wrapper;
			}
		}]
	};

	function destroy() {
		if (lifetime.signal.aborted) return;
		lifetime.abort();
		observer.disconnect();
		window.removeEventListener('pagehide', destroy);
		panel?.removeEventListener('base3:tab-control:unload', destroy);
		grid?.destroy();
		dialog?.destroy();
		grid = null;
	}
	const panel = root.closest('[data-base3-tab-panel]');
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.body, { childList: true, subtree: true });
	panel?.addEventListener('base3:tab-control:unload', destroy, { once: true });
	window.addEventListener('pagehide', destroy, { once: true });

	try {
		const [{ createStatusPill, createCellLabel, addControlIcon: decorate, ModularGrid, AjaxAdapter, SearchPlugin, FiltersPlugin, ResetPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, ColumnVisibilityPlugin, InfiniteScrollPlugin, RowActionsPlugin, SelectionPlugin, BulkActionsPlugin, ExportPlugin }, { createStandardDialog }] = await Promise.all([
			import(new URL(GRID_JS, document.baseURI).href),
			import(new URL(DIALOG_JS, document.baseURI).href)
		]);
		if (lifetime.signal.aborted || !root.isConnected) return;
		addControlIcon = decorate;
		dialog = createStandardDialog({
			strings: Object.fromEntries(Object.entries(MB_UI_TEXT).filter(([key]) => key.startsWith('cs_dialog_')).map(([key, value]) => [key.slice('cs_dialog_'.length), value])),
			id: 'agent-preset-profile-admin-editor-' + PROFILE_KIND,
			surfaceClassName: 'agent-preset-profile-admin-dialog-surface',
			size: 'large',
			title: mbText('new_profile'),
			content: form,
			closeButtonPlugin: { label: mbText('close') },
			statusPlugin: { renderEmpty: false },
			buttons: editorButtons(false)
		});
		dialog.init();
		form.addEventListener('submit', event => { event.preventDefault(); dialog.execute('clickButton', 'save'); });
		const adapter = new AjaxAdapter({
			url: ENDPOINT,
			method: 'POST',
			fetchOptions: { signal: lifetime.signal },
			mapRequest(request) {
				return {
					mode: 'page',
					page: request.page,
					pageSize: request.pageSize,
					search: request.search,
					sort: [{ key: request.sortKey || 'profile_id', dir: request.sortDirection || 'asc' }],
					filters: grid.getState().filters || {}
				};
			},
			mapResponse(response) {
				if (!response || response.ok !== true || !Array.isArray(response.data)) throw new Error(response?.error || mbText('unable_to_load_profiles'));
				return { rows: response.data, total: response.total };
			}
		});
<?php require __DIR__ . '/ProviderConfigTransfer.php'; ?>
		const { providerTransferOptions, copyProviderAction } = createConfigurationRecordTransfer(state => adapter.buildQueryObject(state.query), key => MB_UI_TEXT[key], setStatus);
		grid = new ModularGrid(gridRoot, {
			strings,
			layout: { type: 'stack', children: [
				{ type: 'zone', key: 'toolbar' },
				{ type: 'zone', key: 'filters' },
				{ type: 'view', key: 'main', className: 'mg-admin-table-view' },
				{ type: 'zone', key: 'footerInfo' }
			] },
			adapter,
			dataMode: 'server',
			server: { searchDebounceMs: 220, watchStateKeys: ['query', 'filters'] },
			features: { paging: false },
			pageSize: 50,
			sort: { key: 'profile_id', direction: 'asc' },
			plugins: [ProfileActionsPlugin, SearchPlugin, FiltersPlugin, ResetPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, ColumnVisibilityPlugin, InfiniteScrollPlugin, RowActionsPlugin, SelectionPlugin, BulkActionsPlugin, ExportPlugin],
			pluginOptions: {
				...providerTransferOptions,
				search: { zone: 'toolbar', order: 10, label: mbText('search'), placeholder: mbText('id_label_or_preset') },
				reset: { zone: 'toolbar', order: 20, sections: ['query', 'filters', 'columns', 'selection'] },
				filters: {
					zone: 'filters',
					showClearButton: true,
					fields: [{ key: 'enabled', label: mbText('status'), type: 'select', options: [
						{ value: '', label: mbText('all_states') },
						{ value: '1', label: mbText('enabled') },
						{ value: '0', label: mbText('disabled') }
					] }]
				},
				columnVisibility: { zone: '' },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' },
				actionStatus: { zone: 'footerInfo', order: 20, element: status },
				infiniteScroll: { threshold: 180, pageSize: 50, containerSelector: '.mg-table-scroll' },
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: strings.columns, showReset: true, resetLabel: strings.resetColumns }] },
					items: [
					{ key: 'edit', label: mbText('edit_profile'), onClick(context) { return openRecord(context.row.profile_id); } },
					{ key: 'copy', label: mbText('copy'), onClick(context) { return openRecord(context.row.profile_id, true); } },
					copyProviderAction
				] }
			},
			columns: [
				{ key: 'profile_id', label: mbText('profile'), width: 280, render(value, row) { return cell(createCellLabel(row.label || value, { icon: PROFILE_KIND === 'context' ? 'file-earmark-text' : 'database' }), value); } },
				{ key: 'enabled_label', label: mbText('status'), width: 130, render(value, row) { return createStatusPill(mbText(row.enabled ? 'enabled' : 'disabled'), row.enabled ? 'enabled' : 'disabled'); } },
				{ key: 'preset_count', label: mbText('configured_presets'), width: 340, render(value, row) { return cell(value ?? 0, row.preset_text || ''); } },
				{ key: 'description', label: mbText('description'), width: 340 }
			]
		});
		grid.events.on('data:error', ({ error }) => setStatus(mbText('unable_to_load_profiles') + ' ' + error, true));
		setStatus(mbText('initialized'));
		await grid.init();
	} catch (error) {
		if (grid) grid.destroy();
		if (dialog) dialog.destroy();
		setStatus(mbText('unable_to_load_profiles') + ' ' + error.message, true);
	}
})();
</script>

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
$mbUiText = $this->_['bricks']['missionbay_admin'];
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$text = static fn(string $key): string => $e($mbUiText[$key]);
$resolve = $this->_['resolve'];
$gridCss = $resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
$gridJs = $resolve('plugin/ClientStack/assets/modulargrid/index.js');
$dialogCss = $resolve('plugin/ClientStack/assets/modulardialog/styles/modulardialog.css');
$dialogJs = $resolve('plugin/ClientStack/assets/modulardialog/index.js');
$id = $this->_['instanceId'];
$json = static function ($value): string {
	$encoded = json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
	return preg_replace_callback('/\{(\s*[A-Za-z0-9_.-]+\s*)\}/', static fn(array $match): string => '\u007b' . $match[1] . '\u007d', $encoded);
};
?>
<link rel="stylesheet" href="<?php echo $e($gridCss); ?>">
<link rel="stylesheet" href="<?php echo $e($dialogCss); ?>">
<div id="<?php echo $e($id); ?>" class="connection-config-admin">
	<h3><?php echo $text('connections'); ?></h3>
	<p><?php echo $text('connections_contain_endpoint_authentication_header_and_secret'); ?></p>
	<div data-grid></div>
	<div data-status role="status"></div>
	<span data-meta></span>
	<template data-editor>
		<form class="connection-config-form" autocomplete="off">
			<fieldset>
				<legend><?php echo $text('connection_general'); ?></legend>
				<label><span><?php echo $text('connection_id'); ?></span><input name="id" required pattern="[a-z0-9._\-]+" aria-describedby="<?php echo $e($id); ?>_id_hint"></label>
				<label><span><?php echo $text('name'); ?></span><input name="name" required></label>
				<p class="connection-field-full connection-hint" data-id-hint id="<?php echo $e($id); ?>_id_hint"></p>
				<label><span><?php echo $text('driver'); ?></span><select name="driver" required></select></label>
				<label><span><?php echo $text('type'); ?></span><input name="type" readonly></label>
				<label class="connection-field-full"><span><?php echo $text('base_url'); ?></span><input name="baseUrl"></label>
			</fieldset>
			<fieldset>
				<legend><?php echo $text('connection_authentication'); ?></legend>
				<label><span><?php echo $text('auth_type'); ?></span><select name="authType"><option value="none">none</option><option value="bearer">bearer</option><option value="api-key">api-key</option><option value="basic">basic</option></select></label>
				<label><span><?php echo $text('auth_header_name'); ?></span><input name="authHeaderName"></label>
				<div class="connection-field-full" data-secret-section>
					<label><span><?php echo $text('secret_source'); ?></span><select name="secretMode" required aria-describedby="<?php echo $e($id); ?>_secret_hint"></select></label>
					<label class="connection-checkbox" data-keep-wrap hidden><input type="checkbox" name="keepSecret"><span><?php echo $text('keep_existing_fixed_secret'); ?></span></label>
					<div data-secret-fields></div>
				</div>
				<p class="connection-field-full connection-hint" data-secret-hint id="<?php echo $e($id); ?>_secret_hint"></p>
				<p class="connection-field-full connection-hint" data-basic-hint hidden><?php echo $text('connection_basic_hint'); ?></p>
			</fieldset>
			<fieldset>
				<legend><?php echo $text('connection_advanced'); ?></legend>
				<label><span><?php echo $text('timeout_seconds'); ?></span><input type="number" min="1" step="1" name="timeoutSeconds" required></label>
				<label><span><?php echo $text('scope'); ?></span><input name="scope"></label>
				<label class="connection-field-full"><span><?php echo $text('options_json'); ?></span><textarea name="options" rows="4" spellcheck="false" aria-describedby="<?php echo $e($id); ?>_options_hint"></textarea></label>
				<p class="connection-field-full connection-hint" id="<?php echo $e($id); ?>_options_hint"><?php echo $text('optional_connection_driver_options_secrets_are_stored_only_in_the_auth_block_above'); ?></p>
				<label class="connection-checkbox"><input type="checkbox" name="enabled"><span><?php echo $text('enabled'); ?></span></label>
			</fieldset>
		</form>
	</template>
</div>
<style>
	.connection-config-admin .connection-button-primary {
		background: #2f5d91;
		border-color: #2f5d91;
		color: #fff;
	}
	.connection-config-admin .connection-button-primary:hover:not(:disabled) { background: #284f7c; }
	.connection-config-form fieldset {
		border: 1px solid #cfcfcf;
		border-radius: 4px;
		padding: 12px;
		margin: 0 0 12px;
		min-width: 0;
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 12px;
	}
	.connection-config-form legend { font-weight: 600; padding: 0 5px; }
	.connection-config-form label { display: block; margin: 0; min-width: 0; }
	.connection-config-form label > span { display: block; margin-bottom: 5px; font-size: 12px; font-weight: 600; }
	.connection-config-form label > input:not([type="checkbox"]), .connection-config-form select, .connection-config-form textarea {
		box-sizing: border-box;
		width: 100%;
		min-width: 0;
		margin: 0;
		border: 1px solid #777;
		border-radius: 4px;
		background: #fff;
		color: #222;
		font: inherit;
		padding: 7px 9px;
	}
	.connection-config-form input[readonly], .connection-config-form input:disabled { background: #f2f2f2; }
	.connection-config-form .connection-checkbox { display: flex; align-items: center; gap: 8px; }
	.connection-config-form .connection-checkbox > span { margin: 0; }
	.connection-config-form [hidden] { display: none !important; }
	.connection-field-full { grid-column: 1 / -1; }
	.connection-config-form .connection-hint { color: #555; font-size: 12px; margin: 0; overflow-wrap: anywhere; }
	.connection-config-form [data-secret-fields], .connection-config-form [data-secret-section] { display: grid; gap: 10px; min-width: 0; }
	.connection-cell { display: grid; gap: 3px; min-width: 0; overflow-wrap: anywhere; }
	.connection-cell > small { color: #555; }
	@media (max-width: 620px) { .connection-config-form fieldset { grid-template-columns: minmax(0, 1fr); } }
</style>
<script>
(async function() {
	const root = document.getElementById(<?php echo $json($id); ?>);
	if (!root || root.dataset.ready === '1') return;
	root.dataset.ready = '1';
	const translations = <?php echo $json($mbUiText); ?>;
	const text = (key, replacements = {}) => {
		let value = String(translations[key]);
		for (const [name, replacement] of Object.entries(replacements)) value = value.split('{' + name + '}').join(String(replacement));
		return value;
	};
	const strings = prefix => Object.fromEntries(Object.entries(translations).filter(([key]) => key.startsWith(prefix)).map(([key, value]) => [key.slice(prefix.length), value]));
	const endpoint = <?php echo $json($this->_['endpoint']); ?>;
	const initialDrivers = <?php echo $json($this->_['drivers']); ?>;
	const status = root.querySelector('[data-status]');
	const meta = root.querySelector('[data-meta]');
	const form = root.querySelector('[data-editor]').content.firstElementChild.cloneNode(true);
	const field = name => form.elements.namedItem(name);
	const secretFields = form.querySelector('[data-secret-fields]');
	const keepWrap = form.querySelector('[data-keep-wrap]');
	const lifetime = new AbortController();
	const authTypes = ['none', 'bearer', 'api-key', 'basic'];
	let grid = null;
	let dialog = null;
	let observer = null;
	let metadata = null;
	let editRecord = null;
	let secretBase = {};
	let addButton = null;
	let pending = false;
	let destroyed = false;

	function element(tag, value = '') {
		const node = document.createElement(tag);
		node.textContent = value;
		return node;
	}
	function object(value) { return value !== null && typeof value === 'object' && !Array.isArray(value); }
	function jsonObject(raw, invalidKey, objectKey) {
		let value;
		try { value = JSON.parse(raw.trim() || '{}'); } catch (error) { throw new Error(text(invalidKey)); }
		if (!object(value)) throw new Error(text(objectKey));
		return value;
	}
	function formatObject(value) { return JSON.stringify(object(value) ? value : {}, null, 2); }
	function setStatus(message, error = false) {
		if (destroyed) return;
		status.dataset.error = error ? '1' : '0';
		status.textContent = text(error ? 'error_prefix' : 'last_action') + ' ' + message;
	}
	function setPending(value) {
		pending = value;
		if (addButton) addButton.disabled = value || !metadata;
	}
	async function post(payload) {
		let response;
		try { response = await fetch(endpoint, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
			body: JSON.stringify(payload), signal: lifetime.signal
		}); } catch (error) { throw new Error(text('the_request_failed_please_try_again')); }
		if (response.status === 403) throw new Error(text('connection_request_denied'));
		if (!response.ok) throw new Error(text('the_request_failed_please_try_again'));
		let result;
		try { result = await response.json(); } catch (error) { throw new Error(text('the_server_response_could_not_be_read')); }
		if (result?.status !== 'ok') throw new Error(result?.message || text('the_request_failed_please_try_again'));
		return result.data;
	}
<?php require __DIR__ . '/ProviderConfigTransfer.php'; ?>
	const { providerTransferOptions, copyProviderAction } = createConfigurationRecordTransfer(state => ({
		search: state.query.search, sort: state.query.sortKey, direction: state.query.sortDirection, filters: state.filters || {}
	}), text, setStatus);
	function openDialog(title, content, buttons) {
		dialog.execute('setTitle', title);
		dialog.execute('setContent', content);
		dialog.execute('setButtons', buttons);
		dialog.execute('clearStatus');
		dialog.open();
	}
	const cancel = () => ({ key: 'cancel', label: text('cancel'), action: 'close' });
	function modes() {
		return [...new Set([...metadata.modes, ...Object.keys(metadata.schemas)].filter(mode => typeof mode === 'string' && mode !== ''))];
	}
	function fillModes(selected) {
		const choices = modes();
		if (selected && !choices.includes(selected)) choices.push(selected);
		field('secretMode').replaceChildren(...choices.map(mode => new Option(mode, mode)));
		field('secretMode').value = selected || choices[0] || '';
	}
	function originalSecret() {
		return object(editRecord?.authSecretConfig) ? editRecord.authSecretConfig : {};
	}
	function updateSecretHint() {
		const mode = field('secretMode').value;
		const noAuth = field('authType').value === 'none';
		const hints = {
			fixed: field('keepSecret').checked ? 'connection_secret_keep_hint' : 'connection_secret_fixed_hint',
			env: 'enter_the_environment_variable_name_the_runtime_resolves_it_when_the_connection_is_used',
			configuration: 'enter_the_base3_configuration_group_and_key_the_runtime_resolves_the_value_through_the_configuration_service',
			file: 'enter_the_file_path_the_runtime_reads_the_secret_from_this_file'
		};
		form.querySelector('[data-secret-hint]').textContent = text(noAuth ? 'no_secret_is_used_when_auth_type_is_none' : (hints[mode] || 'this_secret_source_is_provided_by_a_config_value_mode_resolver'));
		form.querySelector('[data-basic-hint]').hidden = field('authType').value !== 'basic';
	}
	function syncAuth() {
		const noAuth = field('authType').value === 'none';
		form.querySelector('[data-secret-section]').hidden = noAuth;
		field('authHeaderName').disabled = noAuth;
		field('secretMode').disabled = noAuth;
		field('keepSecret').disabled = noAuth || keepWrap.hidden;
		for (const control of secretFields.querySelectorAll('input, select, textarea')) {
			control.disabled = noAuth || (field('secretMode').value === 'fixed' && control.dataset.secretField === 'value' && field('keepSecret').checked);
		}
		if (field('authType').value === 'bearer' && !field('authHeaderName').value) field('authHeaderName').value = 'Authorization';
		updateSecretHint();
	}
	function renderSecret(config, keep = false) {
		fillModes(config.mode);
		const mode = field('secretMode').value;
		secretBase = { ...config, mode };
		delete secretBase.configured;
		secretFields.replaceChildren();
		const canKeep = mode === 'fixed' && editRecord?.authSecretMode === 'fixed' && editRecord.authSecretConfigured;
		keepWrap.hidden = !canKeep;
		field('keepSecret').checked = Boolean(canKeep && keep);
		const schema = metadata.schemas[mode];
		const properties = Object.entries(object(schema?.properties) ? schema.properties : {}).filter(([key]) => key !== 'mode');
		if (!properties.length) {
			const label = element('label');
			const area = element('textarea');
			const payload = Object.assign({}, secretBase);
			delete payload.mode;
			area.dataset.secretJson = '1';
			area.rows = 4;
			area.spellcheck = false;
			area.value = formatObject(payload);
			label.append(element('span', text('mode_payload_json')), area);
			secretFields.append(label);
		}
		for (const [key, property] of properties) {
			const label = element('label');
			const builtin = { 'fixed.value': 'connection_secret_value', 'env.name': 'name', 'configuration.group': 'group', 'configuration.key': 'key', 'file.path': 'connection_file_path', 'file.trim': 'connection_file_trim' };
			const labelKey = builtin[mode + '.' + key];
			const caption = element('span', labelKey ? text(labelKey) : (property.title || property.label || key));
			const required = (Array.isArray(schema.required) ? schema.required : []).includes(key) || property.required === true;
			const value = config[key] ?? property.default;
			let input;
			if (property.type === 'boolean') {
				input = element('input');
				input.type = 'checkbox';
				input.checked = value === true || value === '1' || value === 1 || value === 'true';
				label.className = 'connection-checkbox';
				label.append(input, caption);
			} else {
				if (Array.isArray(property.enum)) {
					input = element('select');
					input.replaceChildren(new Option(text('select'), ''), ...property.enum.map(item => new Option(String(item), String(item))));
					if (value != null && !property.enum.some(item => String(item) === String(value))) input.add(new Option(String(value), String(value)));
					input.value = value == null ? '' : String(value);
				} else if (property.type === 'object' || property.type === 'array') {
					input = element('textarea');
					input.rows = 3;
					input.value = value == null ? '' : JSON.stringify(value, null, 2);
				} else {
					input = element('input');
					input.type = (mode === 'fixed' && key === 'value') || property.format === 'password' ? 'password' : 'text';
					input.autocomplete = input.type === 'password' ? 'new-password' : 'off';
					input.value = mode === 'fixed' && key === 'value' && canKeep ? '' : String(value ?? '');
				}
				input.required = required;
				label.append(caption, input);
			}
			input.dataset.secretField = key;
			if (required) input.setAttribute('aria-required', 'true');
			if (!labelKey && property.description) label.append(element('small', property.description));
			secretFields.append(label);
		}
		syncAuth();
	}
	function readSecret() {
		if (field('authType').value === 'none') return {};
		const mode = field('secretMode').value;
		if (!mode) throw new Error(text('connection_secret_required'));
		if (mode === 'fixed' && field('keepSecret').checked) return { mode, configured: true };
		const area = secretFields.querySelector('[data-secret-json]');
		if (area) return { ...jsonObject(area.value, 'secret_payload_must_be_valid_json', 'secret_payload_must_be_a_json_object'), mode };
		const config = { ...secretBase, mode };
		const schema = metadata.schemas[mode];
		for (const input of secretFields.querySelectorAll('[data-secret-field]')) {
			const key = input.dataset.secretField;
			const property = schema.properties[key];
			let value = input.type === 'checkbox' ? input.checked : input.value;
			if (input.type !== 'checkbox' && value === '' && !input.required) { delete config[key]; continue; }
			if (property.type === 'integer' || property.type === 'number') {
				value = Number(value);
				if (!Number.isFinite(value) || (property.type === 'integer' && !Number.isInteger(value))) throw new Error(text('connection_secret_required'));
			} else if (property.type === 'object' || property.type === 'array') {
				try { value = JSON.parse(value); } catch (error) { throw new Error(text('secret_payload_must_be_valid_json')); }
				if (property.type === 'object' ? !object(value) : !Array.isArray(value)) throw new Error(text('secret_payload_must_be_a_json_object'));
			} else if (Array.isArray(property.enum)) {
				value = property.enum.find(item => String(item) === value) ?? value;
			}
			config[key] = value;
		}
		return config;
	}
	function openEditor(record = null) {
		if (pending || !metadata || record?.editable === false) return;
		editRecord = record;
		form.reset();
		const drivers = metadata.drivers;
		const driverId = record?.driver || drivers[0]?.driver || '';
		const driver = drivers.find(item => item.driver === driverId);
		const defaults = driver?.defaultConfig || {};
		const auth = defaults.auth || {};
		field('driver').replaceChildren(...drivers.map(item => new Option(item.label + ' (' + item.type + ')', item.driver)));
		if (driverId && !driver) field('driver').add(new Option(driverId, driverId));
		if (!field('driver').options.length) field('driver').add(new Option(text('no_drivers_available'), ''));
		field('driver').value = driverId;
		field('id').value = record?.id || '';
		field('id').readOnly = Boolean(record);
		form.querySelector('[data-id-hint]').textContent = text(record ? 'connection_id_fixed_hint' : 'connection_id_hint');
		field('name').value = record?.name || '';
		field('name').readOnly = record?.fixed === true;
		field('type').value = record?.type || driver?.type || defaults.type || '';
		field('baseUrl').value = record?.baseUrl ?? defaults.baseUrl ?? '';
		field('baseUrl').required = field('type').value === 'http';
		field('authType').value = record?.authType || auth.type || 'bearer';
		field('authHeaderName').value = record?.authHeaderName ?? auth.headerName ?? '';
		field('timeoutSeconds').value = record?.timeoutSeconds ?? defaults.timeoutSeconds ?? 60;
		field('scope').value = record?.scope ?? defaults.scope ?? 'global';
		field('options').value = formatObject(record?.options ?? defaults.options);
		field('enabled').checked = record?.enabled ?? defaults.enabled ?? true;
		const config = record ? originalSecret() : (object(auth.secret) ? auth.secret : {});
		renderSecret({ ...config, mode: config.mode || record?.authSecretMode || auth.secretMode || (modes().includes('fixed') ? 'fixed' : modes()[0]) }, record?.authSecretConfigured === true);
		openDialog(text(record ? 'connection_edit' : 'new_connection'), form, [cancel(), {
			key: 'save', label: text('save_connection'), primary: true,
			action: async () => {
				if (!form.reportValidity()) return;
				const options = jsonObject(field('options').value, 'options_must_be_valid_json', 'options_must_be_a_json_object');
				const secret = readSecret();
				await mutate({
					action: 'save', creating: !editRecord, id: field('id').value, name: field('name').value,
					driver: field('driver').value, type: field('type').value, baseUrl: field('baseUrl').value,
					authType: field('authType').value, authHeaderName: field('authHeaderName').value,
					timeoutSeconds: field('timeoutSeconds').value, scope: field('scope').value, enabled: field('enabled').checked,
					options: JSON.stringify(options), secretConfig: JSON.stringify(secret), keepSecret: secret.mode === 'fixed' && field('keepSecret').checked
				}, 'connection_saved');
			}
		}]);
	}
	async function mutate(payload, message) {
		if (pending) return;
		setPending(true);
		try {
			await post(payload);
			if (destroyed) return;
			setStatus(text(message));
			await grid.reload({ page: 1 });
			if (destroyed) return;
			setPending(false);
			dialog.close();
		} finally { setPending(false); }
	}
	function remove(row) {
		if (pending || row.fixed === true) return;
		openDialog(text('delete_connection'), element('p', text('connection_delete_confirm', { id: row.id })), [cancel(), {
			key: 'delete', label: text('delete_connection'), danger: true,
			action: () => mutate({ action: 'remove', id: row.id }, 'connection_deleted')
		}]);
	}
	function clearEditor() {
		form.reset();
		secretFields.replaceChildren();
		secretBase = {};
		editRecord = null;
	}
	function destroy() {
		if (destroyed) return;
		destroyed = true;
		lifetime.abort();
		observer?.disconnect();
		window.removeEventListener('pagehide', destroy);
		clearEditor();
		grid?.destroy();
		dialog?.destroy();
	}
	try {
		observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
		observer.observe(document.body, { childList: true, subtree: true });
		window.addEventListener('pagehide', destroy, { once: true });
		const gridModule = await import(new URL(<?php echo $json($gridJs); ?>, document.baseURI).href);
		if (destroyed || !root.isConnected) { destroy(); return; }
		const dialogModule = await import(new URL(<?php echo $json($dialogJs); ?>, document.baseURI).href);
		if (destroyed || !root.isConnected) { destroy(); return; }
		dialog = dialogModule.createStandardDialog({
			id: root.id + '_dialog', strings: strings('cs_dialog_'), size: 'large', title: text('new_connection'),
			content: form, closeButtonPlugin: { label: text('close') }, statusPlugin: { renderEmpty: false }, buttons: []
		});
		dialog.init();
		dialog.events.on('beforeClose', event => { if (pending) event.preventDefault(); });
		dialog.events.on('afterClose', clearEditor);
		form.addEventListener('submit', event => { event.preventDefault(); dialog.execute('clickButton', 'save'); });
		field('id').addEventListener('input', () => {
			if (!field('id').readOnly) field('id').value = field('id').value.toLowerCase().replace(/[^a-z0-9._-]/g, '');
		});
		field('driver').addEventListener('change', () => {
			const driver = metadata.drivers.find(item => item.driver === field('driver').value);
			if (driver) field('type').value = driver.type;
			field('baseUrl').required = field('type').value === 'http';
		});
		field('authType').addEventListener('change', syncAuth);
		field('keepSecret').addEventListener('change', syncAuth);
		field('secretMode').addEventListener('change', () => {
			const mode = field('secretMode').value;
			const original = originalSecret();
			renderSecret(original.mode === mode ? original : { mode: mode }, original.mode === mode && editRecord?.authSecretConfigured);
		});
		const gridStrings = strings('cs_grid_');
		const actions = {
			name: 'connectionActions',
			layoutContributions: [{ zone: 'toolbar', order: 5, render() {
				const wrapper = element('div');
				wrapper.className = 'mg-inline-buttons';
				addButton = element('button', text('new_connection'));
				const reload = element('button', text('reload'));
				addButton.type = reload.type = 'button';
				addButton.className = 'mg-button connection-button-primary';
				addButton.disabled = pending || !metadata;
				reload.className = 'mg-button';
				addButton.addEventListener('click', () => openEditor());
				reload.addEventListener('click', () => grid.reload({ page: 1 }));
				wrapper.append(gridModule.addControlIcon(addButton, 'plus-lg'), gridModule.addControlIcon(reload, 'arrow-clockwise'));
				return wrapper;
			} }, { zone: 'footerInfo', order: 30, render: () => meta }]
		};
		const adapter = new gridModule.AjaxAdapter({
			url: endpoint, method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, fetchOptions: { credentials: 'same-origin', signal: lifetime.signal },
			mapRequest(request) { return { action: 'list', page: request.page, pageSize: request.pageSize, search: request.search, sort: request.sortKey, direction: request.sortDirection, filters: grid.getState().filters || {} }; },
			mapResponse(response) {
				if (response?.status !== 'ok' || !Array.isArray(response.data?.connections) || !Array.isArray(response.data.drivers) || !Array.isArray(response.data.configValueModes)) throw new Error(response?.message || text('connections_could_not_be_loaded'));
				return { rows: response.data.connections, total: response.data.total };
			}
		});
		function cell(main, sub = '') {
			const node = element('div');
			node.className = 'connection-cell';
			node.append(main);
			if (sub) node.append(element('small', sub));
			return node;
		}
		const sortOptions = fields => ({ sortOptions: fields.map(pair => ({ key: pair[0], label: text(pair[1]) })) });
		const selectOptions = (all, items) => [{ value: '', label: text(all) }, ...items];
		grid = new gridModule.ModularGrid(root.querySelector('[data-grid]'), {
			strings: gridStrings,
			layout: { type: 'stack', children: [{ type: 'zone', key: 'toolbar' }, { type: 'zone', key: 'filters' }, { type: 'view', key: 'main', className: 'mg-admin-table-view' }, { type: 'zone', key: 'footerInfo' }] },
			adapter, dataMode: 'server', server: { searchDebounceMs: 220, watchStateKeys: ['query', 'filters'] },
			features: { paging: false }, pageSize: 50, sort: { key: 'name', direction: 'asc' },
			plugins: [actions, gridModule.SearchPlugin, gridModule.FiltersPlugin, gridModule.HeaderMenuPlugin, gridModule.InfoPlugin, gridModule.ActionStatusPlugin, gridModule.ColumnVisibilityPlugin, gridModule.ResetPlugin, gridModule.RowActionsPlugin, gridModule.SelectionPlugin, gridModule.BulkActionsPlugin, gridModule.ExportPlugin, gridModule.InfiniteScrollPlugin],
			pluginOptions: {
				...providerTransferOptions,
				search: { zone: 'toolbar', order: 10, label: text('search'), placeholder: gridStrings.searchPlaceholder },
				reset: { zone: 'toolbar', order: 20, label: text('reset'), sections: ['query', 'filters', 'columns', 'selection'] },
				filters: { zone: 'filters', order: 10, stateKey: 'filters', showClearButton: true, clearLabel: gridStrings.clearFilters, fields: [
					{ key: 'driver', label: text('driver'), type: 'select', options: selectOptions('connection_all_drivers', initialDrivers.map(driver => ({ value: driver.driver, label: driver.label }))) },
					{ key: 'authType', label: text('auth_type'), type: 'select', options: selectOptions('connection_all_auth_types', authTypes.map(type => ({ value: type, label: type }))) },
					{ key: 'enabled', label: text('status'), type: 'select', options: selectOptions('all_states', [{ value: '1', label: text('enabled') }, { value: '0', label: text('disabled') }]) },
					{ key: 'fixed', label: text('configuration_origin'), type: 'select', options: selectOptions('configuration_all_origins', [{ value: '1', label: text('configuration_fixed') }, { value: '0', label: text('configuration_custom') }]) }
				] },
				columnVisibility: { zone: '' },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' },
				actionStatus: { zone: 'footerInfo', order: 20, element: status },
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: gridStrings.columns, showReset: true, resetLabel: gridStrings.resetColumns }] },
					items: [
						{ key: 'edit', label: text('edit'), isVisible: context => context.row.editable !== false, onClick: context => openEditor(context.row) },
						{ key: 'delete', label: text('delete_connection'), isVisible: context => context.row.fixed !== true, onClick: context => remove(context.row) },
						copyProviderAction
					]
				},
				infiniteScroll: { threshold: 180, pageSize: 50, containerSelector: '.mg-table-scroll' }
			},
			columns: [
				{ key: 'name', label: text('connection'), width: 210, headerMenu: sortOptions([['name', 'name'], ['id', 'id'], ['fixed', 'configuration_origin']]), render(value, row) { return cell(gridModule.createCellLabel(value, { icon: 'link-45deg' }), row.id + (row.fixed === true ? ' · ' + text(row.editable ? 'configuration_fixed_editable' : 'configuration_fixed_readonly') : '')); } },
				{ key: 'driverLabel', label: text('driver'), width: 130, headerMenu: sortOptions([['driverLabel', 'driver'], ['type', 'type']]), render(value, row) { return cell(gridModule.createCellPills([value]), row.type); } },
				{ key: 'baseUrl', label: text('base_url'), width: 250 },
				{ key: 'authType', label: text('auth'), width: 155, headerMenu: sortOptions([['authType', 'auth_type'], ['authHeaderName', 'auth_header_name']]), render(value, row) { return cell(gridModule.createCellPills([value]), row.authHeaderName); } },
				{ key: 'authSecretMode', label: text('secret'), width: 210, render(value, row) { return cell(gridModule.createCellPills([value || 'none']), row.authSecretMode === 'fixed' && row.authSecretConfigured ? text('connection_secret_stored') : row.authSecretSummary); } },
				{ key: 'enabled', label: text('status'), width: 115, render(value) { return gridModule.createStatusPill(text(value ? 'enabled' : 'disabled'), value ? 'enabled' : 'disabled'); } },
				{ key: 'scope', label: text('scope'), width: 130, visible: false },
				{ key: 'timeoutSeconds', label: text('timeout_seconds'), width: 140, visible: false }
			]
		});
		grid.events.on('data:loaded', event => {
			const response = event.result.payload;
			metadata = { drivers: response.data.drivers, modes: response.data.configValueModes, schemas: response.data.configValueModeSchemas || {} };
			setPending(pending);
			meta.textContent = text('settings_group') + ' ' + response.data.group + ' | ' + text('last_update') + ' ' + new Date(response.timestamp).toLocaleString();
		});
		grid.events.on('data:error', event => {
			if (event.status === 401 || event.status === 403) {
				metadata = null;
				meta.textContent = '';
				setPending(pending);
				if (!pending) dialog.close();
			}
			setStatus(text('connections_could_not_be_loaded'), true);
		});
		await grid.init();
	} catch (error) {
		setStatus(text('initialization_failed'), true);
		destroy();
	}
})();
</script>

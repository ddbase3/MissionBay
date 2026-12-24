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
$fields = $serviceUi['fields'];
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
<div id="<?php echo $e($id); ?>" class="service-config-admin <?php echo $e($serviceUi['prefix']); ?>-config-admin">
	<h3><?php echo $text($serviceUi['title']); ?></h3>
	<p><?php echo $text($serviceUi['description']); ?></p>
	<div data-grid></div>
	<div data-status role="status"></div>
	<span data-meta></span>
	<template data-editor>
		<form class="service-config-form <?php echo $e($serviceUi['prefix']); ?>-config-form" autocomplete="off">
			<fieldset>
				<legend><?php echo $text('connection_general'); ?></legend>
				<label><span><?php echo $text($serviceUi['idLabel']); ?></span><input name="id" required pattern="[a-z0-9._\-]+" aria-describedby="<?php echo $e($id); ?>_id_hint" placeholder="<?php echo $e($serviceUi['idPlaceholder']); ?>"></label>
				<label><span><?php echo $text('name'); ?></span><input name="name" required placeholder="<?php echo $e($serviceUi['namePlaceholder']); ?>"></label>
				<p class="service-field-full service-hint" data-id-hint id="<?php echo $e($id); ?>_id_hint"></p>
				<label><span><?php echo $text('connection'); ?></span><select name="connection" required aria-describedby="<?php echo $e($id); ?>_connection_hint"></select></label>
				<label><span><?php echo $text('driver'); ?></span><select name="driver" required></select></label>
				<p class="service-field-full service-hint" data-connection-hint id="<?php echo $e($id); ?>_connection_hint"></p>
				<?php if (isset($serviceUi['internalModel'])): ?>
					<input type="hidden" name="model" value="<?php echo $e($serviceUi['internalModel']); ?>">
				<?php else: ?>
					<label class="service-field-full"><span><?php echo $text($serviceUi['modelLabel'] ?? 'model'); ?></span><input name="model" required placeholder="<?php echo $e($serviceUi['modelPlaceholder']); ?>"<?php if (!empty($serviceUi['driverModelRequirement'])) echo ' aria-describedby="' . $e($id) . '_model_hint"'; ?>><?php if (!empty($serviceUi['driverModelRequirement'])): ?><small class="service-hint" data-model-hint id="<?php echo $e($id); ?>_model_hint"></small><?php endif; ?></label>
				<?php endif; ?>
				<label class="service-checkbox"><input type="checkbox" name="enabled"><span><?php echo $text('enabled'); ?></span></label>
			</fieldset>
			<fieldset data-service-parameters>
				<legend><?php echo $text('params'); ?></legend>
				<?php foreach ($fields as $option): ?>
					<?php
					$fieldKey = $e($option['key']);
					$fieldId = $e($id . '_' . $option['key'] . '_hint');
					$placeholder = isset($option['placeholderKey']) ? $text($option['placeholderKey']) : $e($option['placeholder'] ?? '');
					$required = !empty($option['required']) ? ' required' : '';
					$described = isset($option['hint']) ? ' aria-describedby="' . $fieldId . '"' : '';
					?>
					<?php if ($option['type'] === 'checkbox'): ?>
						<label class="service-checkbox" data-service-field="<?php echo $fieldKey; ?>"><input type="checkbox" name="<?php echo $fieldKey; ?>"><span><?php echo $text($option['label']); ?></span></label>
					<?php else: ?>
						<label<?php if ($option['type'] === 'textarea') echo ' class="service-field-full"'; ?> data-service-field="<?php echo $fieldKey; ?>">
							<span><?php echo $text($option['label']); ?></span>
							<?php if ($option['type'] === 'select'): ?>
								<select name="<?php echo $fieldKey; ?>"<?php echo $required . $described; ?>>
									<?php foreach ($option['choices'] as $value => $label): ?>
										<option value="<?php echo $e($value); ?>"><?php echo $label === null ? $e($value) : $text($label); ?></option>
									<?php endforeach; ?>
								</select>
							<?php elseif ($option['type'] === 'textarea'): ?>
								<textarea name="<?php echo $fieldKey; ?>" rows="3"<?php if (($option['spellcheck'] ?? true) === false) echo ' spellcheck="false"'; ?> placeholder="<?php echo $placeholder; ?>"<?php echo $required . $described; ?>></textarea>
							<?php else: ?>
								<input name="<?php echo $fieldKey; ?>" inputmode="<?php echo $e($option['type']); ?>" placeholder="<?php echo $placeholder; ?>"<?php echo $required . $described; ?>>
							<?php endif; ?>
							<?php if (isset($option['hint'])): ?><small class="service-hint" id="<?php echo $fieldId; ?>"><?php echo $text($option['hint']); ?></small><?php endif; ?>
						</label>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if (isset($serviceUi['paramsHint'])): ?><p class="service-field-full service-hint"><?php echo $text($serviceUi['paramsHint']); ?></p><?php endif; ?>
			</fieldset>
			<fieldset>
				<legend><?php echo $text('connection_advanced'); ?></legend>
				<label class="service-field-full"><span><?php echo $text('advanced_options_json'); ?></span><textarea name="options" rows="5" spellcheck="false" aria-describedby="<?php echo $e($id); ?>_options_hint"></textarea></label>
				<p class="service-field-full service-hint" id="<?php echo $e($id); ?>_options_hint"><?php echo $text($serviceUi['optionsHint'] ?? 'llm_options_hint'); ?></p>
			</fieldset>
			<?php if (isset($serviceUi['test'])): ?>
				<section data-test-result hidden aria-label="<?php echo $text($serviceUi['test']); ?>">
					<h4><?php echo $text($serviceUi['test']); ?></h4>
					<p data-test-meta role="status"></p>
					<pre data-test-preview tabindex="0"></pre>
				</section>
			<?php endif; ?>
		</form>
	</template>
</div>
<style>
	.service-config-admin .service-button-primary {
		background: #2f5d91;
		border-color: #2f5d91;
		color: #fff;
	}
	.service-config-admin .service-button-primary:hover:not(:disabled) { background: #284f7c; }
	.service-config-form fieldset {
		border: 1px solid #cfcfcf;
		border-radius: 4px;
		padding: 12px;
		margin: 0 0 12px;
		min-width: 0;
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 12px;
	}
	.service-config-form legend { font-weight: 600; padding: 0 5px; }
	.service-config-form label { display: block; margin: 0; min-width: 0; }
	.service-config-form label > span { display: block; margin-bottom: 5px; font-size: 12px; font-weight: 600; }
	.service-config-form label > input:not([type="checkbox"]), .service-config-form select, .service-config-form textarea {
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
	.service-config-form input[readonly], .service-config-form input:disabled { background: #f2f2f2; }
	.service-config-form .service-checkbox { display: flex; align-items: center; gap: 8px; }
	.service-config-form .service-checkbox > span { margin: 0; }
	.service-config-form [hidden] { display: none !important; }
	.service-field-full { grid-column: 1 / -1; }
	.service-config-form .service-hint { color: #555; font-size: 12px; margin: 0; overflow-wrap: anywhere; }
	.service-config-form [data-test-result] { min-width: 0; }
	.service-config-form [data-test-meta] { overflow-wrap: anywhere; }
	.service-config-form [data-test-preview] { max-height: 240px; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere; margin: 0; }
	.service-cell { display: grid; gap: 3px; min-width: 0; overflow-wrap: anywhere; }
	.service-cell > small { color: #555; }
	@media (max-width: 620px) { .service-config-form fieldset { grid-template-columns: minmax(0, 1fr); } }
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
	const initialConnections = <?php echo $json($this->_['connections']); ?>;
	const status = root.querySelector('[data-status]');
	const meta = root.querySelector('[data-meta]');
	const form = root.querySelector('[data-editor]').content.firstElementChild.cloneNode(true);
	const field = name => form.elements.namedItem(name);
	const testPanel = form.querySelector('[data-test-result]');
	const lifetime = new AbortController();
	const ui = <?php echo $json($serviceUi); ?>;
	const valueFields = ui.fields.filter(option => option.type !== 'checkbox');
	const summaryFields = valueFields.filter(option => option.summary !== false);
	const checkboxFields = ui.fields.filter(option => option.type === 'checkbox');
	let grid = null;
	let dialog = null;
	let observer = null;
	let metadata = null;
	let addButton = null;
	let pending = false;
	let destroyed = false;

	function element(tag, value = '') {
		const node = document.createElement(tag);
		node.textContent = value;
		return node;
	}
	function object(value) { return value !== null && typeof value === 'object' && !Array.isArray(value); }
	function driverDefinition(driver) {
		return (metadata?.drivers || initialDrivers).find(item => item.driver === driver);
	}
	function schemaFields(driver) {
		if (!ui.schemaFields) return [];
		const properties = driverDefinition(driver)?.configSchema?.properties;
		if (!object(properties)) return [];
		const reserved = new Set(['id', 'name', 'connection', 'driver', 'model', 'enabled', 'options', 'action', ...ui.fields.map(option => option.key)]);
		return Object.entries(properties).filter(([key, property]) => !reserved.has(key) && object(property));
	}
	function schemaLabel(key, property) {
		return Object.hasOwn(ui.schemaLabels || {}, key) ? text(ui.schemaLabels[key]) : String(property.label || key);
	}
	function extraOptions(row) {
		const options = row?.[ui.advancedKey || 'options'];
		const extra = Object.assign({}, object(options) ? options : {});
		if (!ui.advancedKey) {
			for (const option of ui.fields) delete extra[option.key];
			for (const [key] of schemaFields(row?.driver)) delete extra[key];
		}
		return extra;
	}
	function setStatus(message, error = false) {
		if (destroyed) return;
		status.dataset.error = error ? '1' : '0';
		status.textContent = text(error ? 'error_prefix' : 'last_action') + ' ' + message;
	}
	function setPending(value) {
		pending = value;
		if (addButton) addButton.disabled = value || !metadata;
		if (!destroyed && dialog) dialog.execute('setBusy', value);
		for (const fieldset of form.querySelectorAll('fieldset')) fieldset.disabled = value;
	}
	async function post(payload) {
		let response;
		try { response = await fetch(endpoint, {
			method: 'POST', credentials: 'same-origin', cache: 'no-store',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
			body: new URLSearchParams(payload).toString(), signal: lifetime.signal
		}); } catch (error) { throw new Error(text('the_request_failed_please_try_again')); }
		if (response.status === 403) throw new Error(text('service_request_denied'));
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
	function connectionLabel(connection) {
		return (connection.name || connection.id) + (connection.type ? ' (' + connection.type + ')' : '') + (!connection.enabled ? ' [' + text('disabled') + ']' : '');
	}
	function selectRecords(control, items, key, label, selected, emptyLabel) {
		control.replaceChildren(new Option(text(emptyLabel), ''), ...items.map(item => new Option(label(item), item[key])));
		if (selected && !items.some(item => item[key] === selected)) control.append(new Option(selected, selected));
		control.value = selected || '';
	}
	function updateConnectionHint() {
		const connection = metadata?.connections.find(item => item.id === field('connection').value);
		const hint = form.querySelector('[data-connection-hint]');
		if (!connection) {
			hint.textContent = text('connections_contain_endpoint_and_authentication_data');
			return;
		}
		hint.textContent = [text('type') + ': ' + (connection.type || text('unknown')), text('driver') + ': ' + (connection.driver || text('unknown')), ...(ui.connectionAuthHeader ? [text('auth_header_name') + ': ' + (connection.authHeaderName || text('default'))] : []), text('base_url') + ': ' + (connection.baseUrl || text('unknown')), !connection.enabled ? text('connection_off') : ''].filter(Boolean).join(' | ');
	}
	function appliesToDriver(option, driver) {
		return !option.drivers || option.drivers.includes(driver);
	}
	function selectConnections(selected, preserveSelected = true) {
		const supported = driverDefinition(field('driver').value)?.supportedConnectionTypes || [];
		const connections = ui.filterConnections && supported.length ? metadata.connections.filter(item => supported.includes(item.type)) : metadata.connections;
		if (!preserveSelected && !connections.some(item => item.id === selected)) selected = '';
		selectRecords(field('connection'), connections, 'id', connectionLabel, selected, connections.length ? 'select_connection' : 'no_connections_configured');
		updateConnectionHint();
	}
	function updateModelState() {
		if (!ui.driverModelRequirement) return;
		const required = driverDefinition(field('driver').value)?.modelRequired === true;
		field('model').required = required;
		field('model').placeholder = required ? ui.modelPlaceholder : text('optional');
		form.querySelector('[data-model-hint]').textContent = text(required ? 'model_is_required_for_the_selected_driver' : 'search_model_optional_hint');
	}
	function renderSchemaFields(values, useDefaults) {
		if (!ui.schemaFields) return;
		const container = form.querySelector('[data-service-parameters]');
		for (const node of container.querySelectorAll('[data-schema-field]')) node.remove();
		const driver = field('driver').value;
		const defaults = driverDefinition(driver)?.defaultConfig?.options || {};
		for (const [key, property] of schemaFields(driver)) {
			const type = String(property.type || 'string').toLowerCase();
			const label = element('label');
			label.dataset.schemaField = key;
			const caption = element('span', schemaLabel(key, property));
			let control;
			const value = Object.hasOwn(values, key) ? values[key] : ((useDefaults ? defaults[key] : undefined) ?? property.default);
			if (type === 'boolean') {
				control = element('input');
				control.type = 'checkbox';
				control.checked = value === true || value === 1 || ['1', 'true', 'yes', 'on'].includes(value);
				label.className = 'service-checkbox';
				label.append(control, caption);
			} else {
				if (Array.isArray(property.enum) && property.enum.length) {
					control = element('select');
					if (!property.required) control.append(new Option(text('default'), ''));
					for (const entry of property.enum) control.append(new Option(String(entry), String(entry)));
					// Keep an existing value visible even if the driver definition has changed.
					if (value != null && value !== '' && !property.enum.some(entry => String(entry) === String(value))) control.append(new Option(String(value), String(value)));
				} else {
					control = element('input');
					control.type = type === 'integer' || type === 'number' ? 'number' : 'text';
					if (type === 'number') control.step = 'any';
					if (property.minimum !== undefined) control.min = String(property.minimum);
					if (property.maximum !== undefined) control.max = String(property.maximum);
				}
				control.required = !!property.required;
				control.value = value ?? '';
				label.append(caption, control);
			}
			control.name = key;
			if (property.description) {
				const hint = element('small', String(property.description));
				hint.className = 'service-hint';
				hint.id = root.id + '_schema_' + key + '_hint';
				control.setAttribute('aria-describedby', hint.id);
				label.append(hint);
			}
			container.append(label);
		}
	}
	function updateDriverFields() {
		for (const option of ui.fields) {
			const visible = appliesToDriver(option, field('driver').value);
			const control = field(option.key);
			control.closest('[data-service-field]').hidden = !visible;
			control.disabled = !visible;
		}
	}
	function setFieldValue(option, value) {
		const control = field(option.key);
		if (option.type === 'checkbox') control.checked = !!value;
		else control.value = Array.isArray(value) ? value.join('\n') : (value ?? '');
	}
	function applyDriverDefaults() {
		const driverId = field('driver').value;
		updateDriverFields();
		const driver = driverDefinition(driverId);
		updateModelState();
		if (ui.filterConnections) selectConnections(field('connection').value, false);
		if (ui.schemaFields) renderSchemaFields({}, true);
		if (!driver) return;
		const defaults = driver.defaultConfig || {};
		const options = defaults.options || {};
		const replace = ui.replaceDriverDefaults === true;
		if (replace || !field('model').value) field('model').value = defaults.model || (ui.schemaFields ? driver.configSchema?.properties?.model?.default : '') || ui.internalModel || '';
		for (const option of ui.fields) {
			if (!option.driverDefault || (!replace && field(option.key).value)) continue;
			const key = option.defaultKeys ? option.defaultKeys[driverId] : option.key;
			const value = appliesToDriver(option, driverId) ? (options[key] ?? option.default) : undefined;
			setFieldValue(option, value);
		}
		if (replace) field('options').value = JSON.stringify(extraOptions({options, driver: driverId}), null, 2);
	}
	function clearTestResult() {
		if (!testPanel) return;
		testPanel.hidden = true;
		testPanel.querySelector('[data-test-meta]').textContent = '';
		testPanel.querySelector('[data-test-preview]').textContent = '';
	}
	function renderTestResult(result) {
		if (ui.testFormat === 'parser') {
			testPanel.querySelector('[data-test-meta]').textContent = text('parser_test_meta', {driver: result.driver, connection: result.connectionId, input: result.inputName || result.inputType, duration: result.durationMs, parsed: result.textLength});
			testPanel.querySelector('[data-test-preview]').textContent = result.preview;
			testPanel.hidden = false;
			return;
		}
		const details = object(result.details) ? result.details : {};
		const summary = [text('status') + ': ' + text(result.ok ? 'service_test_succeeded' : 'service_test_failed'), text('driver') + ': ' + (details.driver || ''), text('connection') + ': ' + (details.connectionId || ''), text('model') + ': ' + (details.realtimeModel || details.model || details.resolvedModel || ''), text('duration') + ': ' + String(details.durationMs ?? '') + ' ms'];
		testPanel.querySelector('[data-test-meta]').textContent = summary.join(' | ');
		const extra = Object.assign({}, details);
		delete extra.preview;
		testPanel.querySelector('[data-test-preview]').textContent = [result.message, details.preview, Object.keys(extra).length ? JSON.stringify(extra, null, 2) : ''].filter(Boolean).join('\n\n');
		testPanel.hidden = false;
	}
	function requestFromForm(action) {
		if (!form.reportValidity()) return null;
		let options;
		try { options = JSON.parse(field('options').value.trim() || '{}'); }
		catch (error) { throw new Error(text('advanced_options_must_be_valid_json')); }
		if (!object(options)) throw new Error(text('advanced_options_must_be_a_json_object'));
		const payload = Object.fromEntries(new FormData(form));
		payload.action = action;
		payload.creating = field('id').readOnly ? '0' : '1';
		payload.enabled = field('enabled').checked ? '1' : '0';
		for (const option of checkboxFields) if (!field(option.key).disabled) payload[option.key] = field(option.key).checked ? '1' : '0';
		for (const [key] of schemaFields(field('driver').value)) {
			const control = field(key);
			if (control.type === 'checkbox') payload[key] = control.checked ? '1' : '0';
		}
		payload.options = JSON.stringify(options);
		return payload;
	}
	async function testCurrent() {
		if (pending) return;
		dialog.execute('clearStatus');
		clearTestResult();
		const payload = requestFromForm('test');
		if (!payload) return;
		setPending(true);
		dialog.execute('setStatus', { message: text('testing'), type: 'loading' });
		try {
			const data = await post(payload);
			if (destroyed) return;
			if (ui.testFormat === 'parser') {
				if (!object(data?.test) || typeof data.test.preview !== 'string' || !Number.isInteger(data.test.textLength) || !Number.isInteger(data.test.durationMs)) throw new Error(text('parser_test_returned_no_result'));
				renderTestResult(data.test);
				dialog.execute('setStatus', { message: text('parser_connection_and_service_test_succeeded'), type: 'ok' });
				return;
			}
			if (!object(data?.test) || typeof data.test.ok !== 'boolean') throw new Error(text('service_test_returned_no_result'));
			renderTestResult(data.test);
			dialog.execute('setStatus', { message: text(data.test.ok ? 'service_test_succeeded' : 'service_test_failed'), type: data.test.ok ? 'ok' : 'error' });
		} finally { setPending(false); }
	}
	async function mutate(payload, message) {
		if (pending) return;
		setPending(true);
		try {
			const data = await post(payload);
			if (destroyed) return;
			if ((payload.action === 'save' ? data?.[ui.singleKey]?.id : data?.id) !== payload.id) throw new Error(text('the_server_response_could_not_be_read'));
			setStatus(text(message));
			await grid.reload({ page: 1 });
			if (destroyed) return;
			setPending(false);
			dialog.close();
		} finally { setPending(false); }
	}
	function openEditor(row = null, runTest = false) {
		if (pending || !metadata || row?.editable === false) return;
		form.reset();
		clearTestResult();
		field('id').readOnly = !!row;
		field('id').value = row?.id || '';
		field('name').value = row?.name || '';
		field('name').readOnly = row?.fixed === true;
		field('model').value = row?.model || ui.internalModel || '';
		for (const option of ui.fields) setFieldValue(option, row?.[option.key] === '' || row?.[option.key] == null ? option.default : row[option.key]);
		field('enabled').checked = row ? !!row.enabled : true;
		field('options').value = JSON.stringify(extraOptions(row), null, 2);
		selectRecords(field('driver'), metadata.drivers, 'driver', driver => driver.label || driver.driver, row?.driver, metadata.drivers.length ? 'select_driver' : ui.noDrivers);
		selectConnections(row?.connection);
		form.querySelector('[data-id-hint]').textContent = text(row ? ui.fixedIdHint : ui.newIdHint);
		updateDriverFields();
		updateModelState();
		renderSchemaFields(row?.options || {}, false);
		openDialog(text(row ? ui.edit : ui.add), form, [cancel(), ...(ui.test ? [{
			key: 'test', label: text(ui.test), action: testCurrent
		}] : []), {
			key: 'save', label: text(ui.save), primary: true, action: async () => {
				const payload = requestFromForm('save');
				if (payload) await mutate(payload, ui.saved);
			}
		}]);
		if (runTest && ui.test) dialog.execute('clickButton', 'test');
	}
	function remove(row) {
		if (pending || row.fixed === true) return;
		openDialog(text(ui.delete), element('p', text(ui.deleteConfirm, { id: row.id })), [cancel(), {
			key: 'delete', label: text(ui.delete), danger: true,
			action: () => mutate({ action: 'remove', id: row.id }, ui.deleted)
		}]);
	}
	function clearEditor() {
		form.reset();
		for (const node of form.querySelectorAll('[data-schema-field]')) node.remove();
		clearTestResult();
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
			id: root.id + '_dialog', strings: strings('cs_dialog_'), size: 'large', title: text(ui.add),
			content: form, closeButtonPlugin: { label: text('close') }, statusPlugin: { renderEmpty: false }, buttons: []
		});
		dialog.init();
		dialog.events.on('beforeClose', event => { if (pending) event.preventDefault(); });
		dialog.events.on('afterClose', clearEditor);
		form.addEventListener('submit', event => { event.preventDefault(); dialog.execute('clickButton', 'save'); });
		field('id').addEventListener('input', () => {
			if (!field('id').readOnly) field('id').value = field('id').value.toLowerCase().replace(/[^a-z0-9._-]/g, '');
		});
		field('connection').addEventListener('change', updateConnectionHint);
		field('driver').addEventListener('change', applyDriverDefaults);
		form.addEventListener('input', clearTestResult);
		form.addEventListener('change', clearTestResult);
		const gridStrings = strings('cs_grid_');
		const actions = {
			name: 'serviceActions',
			layoutContributions: [{ zone: 'toolbar', order: 5, render() {
				const wrapper = element('div');
				wrapper.className = 'mg-inline-buttons';
				addButton = element('button', text(ui.add));
				const reload = element('button', text('reload'));
				addButton.type = reload.type = 'button';
				addButton.className = 'mg-button service-button-primary';
				addButton.disabled = pending || !metadata;
				reload.className = 'mg-button';
				addButton.addEventListener('click', () => openEditor());
				reload.addEventListener('click', () => grid.reload({ page: 1 }));
				wrapper.append(gridModule.addControlIcon(addButton, 'plus-lg'), gridModule.addControlIcon(reload, 'arrow-clockwise'));
				return wrapper;
			} }, { zone: 'footerInfo', order: 30, render: () => meta }]
		};
		const adapter = new gridModule.AjaxAdapter({
			url: endpoint, method: 'GET', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, fetchOptions: { credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal },
			mapRequest(request) {
				const filters = grid.getState().filters || {};
				// The fixed list action comes from ILinkTargetService, not the dynamic query.
				return { page: request.page, pageSize: request.pageSize, search: request.search, sort: request.sortKey, direction: request.sortDirection, 'filters[driver]': filters.driver, 'filters[connection]': filters.connection, 'filters[status]': filters.status };
			},
			mapResponse(response) {
				if (response?.status !== 'ok' || !Array.isArray(response.data?.[ui.listKey]) || !Array.isArray(response.data.drivers) || !Array.isArray(response.data.connections) || !Number.isInteger(response.data.total)) throw new Error(response?.message || text(ui.loadFailed));
				return { rows: response.data[ui.listKey], total: response.data.total };
			}
		});
		function cell(main, sub = '') {
			const node = element('div');
			node.className = 'service-cell';
			node.append(main);
			if (sub) node.append(element('small', sub));
			return node;
		}
		const sortOptions = fields => ({ sortOptions: fields.map(pair => ({ key: pair[0], label: text(pair[1]) })) });
		const selectOptions = (all, items) => [{ value: '', label: text(all) }, ...items];
		const statusKey = row => !row.enabled ? 'disabled' : (!row.connectionEnabled ? 'connection_off' : 'enabled');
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
					{ key: 'connection', label: text('connection'), type: 'select', options: selectOptions('service_all_connections', initialConnections.map(connection => ({ value: connection.id, label: connectionLabel(connection) }))) },
					{ key: 'driver', label: text('driver'), type: 'select', options: selectOptions('connection_all_drivers', initialDrivers.map(driver => ({ value: driver.driver, label: driver.label }))) },
					{ key: 'status', label: text('status'), type: 'select', options: selectOptions('all_states', ['enabled', 'disabled', 'connection_off'].map(key => ({ value: key, label: text(key) }))) },
					{ key: 'fixed', label: text('configuration_origin'), type: 'select', options: selectOptions('configuration_all_origins', [{ value: '1', label: text('configuration_fixed') }, { value: '0', label: text('configuration_custom') }]) }
				] },
				columnVisibility: { zone: '' },
				info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' },
				actionStatus: { zone: 'footerInfo', order: 20, element: status },
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: gridStrings.columns, showReset: true, resetLabel: gridStrings.resetColumns }] },
					items: [
						{ key: 'edit', label: text('edit'), isVisible: context => context.row.editable !== false, onClick: context => openEditor(context.row) },
						...(ui.test ? [{ key: 'test', label: text(ui.test), isVisible: context => context.row.editable !== false, onClick: context => openEditor(context.row, true) }] : []),
						{ key: 'delete', label: text(ui.delete), isVisible: context => context.row.fixed !== true, onClick: context => remove(context.row) },
						copyProviderAction
					]
				},
				infiniteScroll: { threshold: 180, pageSize: 50, containerSelector: '.mg-table-scroll' }
			},
			columns: [
				{ key: 'name', label: text('name'), width: 200, headerMenu: sortOptions([['name', 'name'], ['id', 'id'], ['fixed', 'configuration_origin']]), render(value, row) { return cell(gridModule.createCellLabel(value, { icon: 'gear' }), row.id + (row.fixed === true ? ' · ' + text(row.editable ? 'configuration_fixed_editable' : 'configuration_fixed_readonly') : '')); } },
				{ key: 'connection', label: text('connection'), width: 180, headerMenu: sortOptions([['connectionName', 'name'], ['connection', 'id'], ['connectionType', 'type']]), render(value, row) { return cell(gridModule.createCellPills([row.connectionName || value]), [value, row.connectionType].filter(Boolean).join(' | ')); } },
				{ key: 'driverLabel', label: text('driver'), width: 160, headerMenu: sortOptions([['driverLabel', 'name'], ['driver', 'id']]), render(value, row) { return cell(gridModule.createCellPills([value || row.driver]), row.driver); } },
				...(ui.internalModel ? [] : [{ key: 'model', label: text('model'), width: 190 }]),
				{ key: summaryFields[0].sortKey || summaryFields[0].key, label: text('params'), width: 250, headerMenu: sortOptions(summaryFields.map(option => [option.sortKey || option.key, option.label])), render(value, row) {
					const parts = summaryFields.filter(option => appliesToDriver(option, row.driver) && row[option.key] !== '' && row[option.key] !== null && row[option.key] !== undefined).map(option => {
						const value = row[option.key];
						const label = option.choices?.[value];
						return text(option.label) + ': ' + (label ? text(label) : String(value).replace(/\n+/g, ', '));
					});
					for (const option of checkboxFields) if (appliesToDriver(option, row.driver)) parts.push(text(option.label) + ': ' + text(row[option.key] ? 'enabled' : 'disabled'));
					for (const [key, property] of schemaFields(row.driver)) {
						const value = row.options?.[key];
						if (value !== null && value !== undefined && value !== '') parts.push(schemaLabel(key, property) + ': ' + (typeof value === 'boolean' ? text(value ? 'enabled' : 'disabled') : String(value)));
					}
					const count = Object.keys(extraOptions(row)).length;
					if (count) parts.push(text('service_extra_options', { count: count }));
					return gridModule.createCellPills(parts, { emptyText: text('default') });
				} },
				{ key: 'enabled', label: text('status'), width: 155, render(value, row) {
					const key = statusKey(row);
					return gridModule.createStatusPill(text(key), key === 'connection_off' ? 'warning' : key);
				} }
			]
		});
		grid.events.on('data:loaded', event => {
			const response = event.result.payload;
			metadata = { drivers: response.data.drivers, connections: response.data.connections };
			setPending(pending);
			meta.textContent = text('settings_group') + ' ' + response.data.group + ' | ' + text('connection_group') + ' ' + response.data.connectionGroup + ' | ' + text('last_update') + ' ' + new Date(response.timestamp).toLocaleString();
		});
		grid.events.on('data:error', event => {
			if (event.status === 401 || event.status === 403) {
				metadata = null;
				meta.textContent = '';
				setPending(pending);
				if (!pending) dialog.close();
			}
			setStatus(text(ui.loadFailed), true);
		});
		await grid.init();
	} catch (error) {
		setStatus(text('initialization_failed'), true);
		destroy();
	}
})();
</script>

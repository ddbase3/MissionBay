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
$id = 'retrieval_collections_' . str_replace('.', '_', uniqid('', true));
$json = static function ($value): string {
	$encoded = json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
	// Preserve translation placeholders when the host parses the rendered HTML as a template.
	return preg_replace_callback('/\{(\s*[A-Za-z0-9_.-]+\s*)\}/', static fn(array $match): string => '\u007b' . $match[1] . '\u007d', $encoded);
};
?>
<link rel="stylesheet" href="<?php echo $e($gridCss); ?>">
<link rel="stylesheet" href="<?php echo $e($dialogCss); ?>">
<div id="<?php echo $e($id); ?>" class="retrieval-collection-admin">
	<h3><?php echo $text('retrieval_collections'); ?></h3>
	<div data-grid></div>
	<div data-status role="status"></div>
	<template data-editor>
		<form class="retrieval-collection-admin-form">
			<input type="hidden" name="old_key">
			<label>
				<span><?php echo $text('collection_key'); ?></span>
				<input type="text" name="collection_key" required pattern="[a-z0-9._\-]+" maxlength="190">
			</label>
			<label>
				<span><?php echo $text('backend_collection'); ?></span>
				<input type="text" name="backend_collection" required>
			</label>
			<label>
				<span><?php echo $text('collection_vector_store'); ?></span>
				<select name="vector_store_service" required></select>
			</label>
			<label>
				<span><?php echo $text('collection_embedding_service'); ?></span>
				<select name="embedding_service" required></select>
			</label>
			<label class="retrieval-collection-admin-field-full">
				<span><?php echo $text('collection_definition'); ?></span>
				<select name="definition" required></select>
			</label>
		</form>
	</template>
</div>
<style>
	.retrieval-collection-admin .retrieval-collection-admin-button-primary {
		background: #2f5d91;
		border-color: #2f5d91;
		color: #fff;
	}

	.retrieval-collection-admin .retrieval-collection-admin-button-primary:hover {
		background: #284f7c;
	}

	.retrieval-collection-admin-dialog-surface {
		width: min(760px, 100%);
		max-height: min(760px, 100%);
	}

	.retrieval-collection-admin-dialog-surface .md-shell-body {
		display: grid;
		gap: 12px;
	}

	.retrieval-collection-admin-form {
		display: grid;
		grid-template-columns: repeat(2, minmax(0, 1fr));
		gap: 12px;
		min-width: 0;
	}

	.retrieval-collection-admin-form label {
		display: block;
		min-width: 0;
		margin: 0;
	}

	.retrieval-collection-admin-field-full {
		grid-column: 1 / -1;
	}

	.retrieval-collection-admin-form label > span {
		display: block;
		margin-bottom: 5px;
		color: #555;
		font-size: 12px;
		font-weight: 600;
		line-height: 1.3;
	}

	.retrieval-collection-admin-form input:not([type="hidden"]),
	.retrieval-collection-admin-form select {
		box-sizing: border-box;
		width: 100%;
		min-width: 0;
		margin: 0;
		border: 1px solid #cfcfcf;
		border-radius: 4px;
		background: #fff;
		color: #222;
		font: inherit;
		font-size: 13px;
		line-height: 1.4;
		padding: 7px 9px;
	}

	@media (max-width: 900px) {
		.retrieval-collection-admin-form {
			grid-template-columns: 1fr;
		}
	}
	.retrieval-collection-admin-detail { display: grid; gap: 8px; min-width: 0; }
	.retrieval-collection-admin-detail h4 { margin: 0; font-size: 14px; }
	.retrieval-collection-admin-detail dl { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 4px 12px; margin: 0; }
	.retrieval-collection-admin-detail dt { font-weight: 600; }
	.retrieval-collection-admin-detail dd { margin: 0; overflow-wrap: anywhere; }
	.retrieval-collection-admin-detail pre { white-space: pre-wrap; overflow-wrap: anywhere; max-height: 360px; overflow: auto; margin: 4px 0 0; }
</style>
<script>
(async function() {
	const root = document.getElementById(<?php echo $json($id); ?>);
	if (!root || root.dataset.ready === '1') return;
	root.dataset.ready = '1';
	const MB_UI_TEXT = <?php echo $json($mbUiText); ?>;
	const mbText = (key, replacements = {}) => {
		let value = String(MB_UI_TEXT[key]);
		for (const [name, replacement] of Object.entries(replacements)) {
			value = value.split('{' + name + '}').join(String(replacement));
		}
		return value;
	};
	const strings = prefix => Object.fromEntries(Object.entries(MB_UI_TEXT)
		.filter(([key]) => key.startsWith(prefix))
		.map(([key, value]) => [key.slice(prefix.length), value]));
	const endpoint = <?php echo $json((string)$this->_['service']); ?>;
	const status = root.querySelector('[data-status]');
	const form = root.querySelector('[data-editor]').content.firstElementChild.cloneNode(true);
	const lifetime = new AbortController();
	let gridModule = null;
	let grid = null;
	let dialog = null;
	let observer = null;
	let options = null;
	let pending = false;
	let destroyed = false;

	function setStatus(message, error = false) {
		if (destroyed) return;
		status.dataset.error = error ? '1' : '0';
		status.textContent = mbText(error ? 'error_prefix' : 'last_action') + ' ' + message;
	}
	function element(tag, text = '') {
		const node = document.createElement(tag);
		node.textContent = text;
		return node;
	}
	async function post(payload) {
		const response = await fetch(endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(payload),
			signal: lifetime.signal
		});
		if (!response.ok) throw new Error(mbText('the_request_failed_please_try_again') + ' (' + response.status + ')');
		const json = await response.json();
		if (!json || json.ok !== true) throw new Error(mbText('the_request_failed_please_try_again') + (json?.error ? ' ' + json.error : ''));
		return json;
	}
	function optionName(choices, id) {
		if (!id) return '';
		return choices.find(choice => choice.id === id)?.name ?? (id + ' (' + mbText('unknown') + ')');
	}
	function fillSelect(select, choices, selected) {
		select.replaceChildren(new Option(mbText('select'), ''));
		choices.forEach(choice => select.add(new Option(choice.name, choice.id)));
		if (selected && !choices.some(choice => choice.id === selected)) {
			const option = new Option(selected + ' (' + mbText('unknown') + ')', selected);
			option.disabled = true;
			select.add(option);
		}
		select.value = selected || '';
	}
	function openDialog(title, content, buttons) {
		if (pending || destroyed) return;
		dialog.execute('setTitle', title);
		dialog.execute('setContent', content);
		dialog.execute('setButtons', buttons);
		dialog.execute('clearStatus');
		dialog.open({ source: 'collectionAdmin' });
	}
	const cancel = () => ({ key: 'cancel', label: mbText('cancel'), action: 'close' });
	function edit(record = {}) {
		if (!options || pending) return;
		form.reset();
		form.elements.old_key.value = record.key || '';
		form.elements.collection_key.value = record.key || '';
		form.elements.collection_key.readOnly = !!record.key;
		form.elements.backend_collection.value = record.backend_collection || '';
		fillSelect(form.elements.vector_store_service, options.vector_store_services, record.vector_store_service);
		fillSelect(form.elements.embedding_service, options.embedding_services, record.embedding_service);
		fillSelect(form.elements.definition, options.definitions, record.definition);
		openDialog(mbText(record.key ? 'edit' : 'new_mapping'), form, [cancel(), {
			key: 'save', label: mbText('save'), primary: true,
			action: async () => {
				if (!form.reportValidity()) return;
				// A disabled option represents a provider/definition that no longer exists.
				const fields = Object.fromEntries(new FormData(form));
				if (!fields.vector_store_service || !fields.embedding_service || !fields.definition) {
					throw new Error(mbText('collection_configuration_incomplete'));
				}
				await mutate({ action: 'save', ...fields }, 'saved');
			}
		}]);
	}
	async function mutate(payload, message) {
		if (pending) return;
		pending = true;
		try {
			await post(payload);
			if (destroyed) return;
			dialog.close();
			await grid.reload({ page: 1 });
			setStatus(mbText(message));
		} finally {
			pending = false;
		}
	}
	function confirmAction(row, action, label, prompt, message) {
		const content = element('div');
		content.append(element('p', mbText(prompt, { key: row.key })), element('p', mbText('collection_vector_store') + ': ' + row.vector_store_name), element('p', mbText('backend_collection') + ': ' + row.backend_collection));
		openDialog(mbText(label), content, [cancel(), {
			key: 'confirm', label: mbText(label), danger: action !== 'create', primary: action === 'create',
			action: () => mutate({ action, collection_key: row.key, confirm: true }, message)
		}]);
	}
	const backendLabels = {
		exists: 'collection_backend_exists', missing: 'collection_backend_missing',
		unavailable: 'collection_backend_unavailable', not_checked: 'collection_backend_not_checked'
	};
	const backendTones = { exists: 'ok', missing: 'missing', unavailable: 'error', not_checked: 'unknown' };
	function renderBackendStatus(value, row) {
		return gridModule.createStatusPill(mbText(backendLabels[row.backend_state]), backendTones[row.backend_state]);
	}
	function renderDetails(row) {
		const detail = element('section');
		detail.className = 'retrieval-collection-admin-detail';
		detail.append(element('h4', mbText('collection_definition') + ': ' + row.definition_name));
		const summary = element('dl');
		const data = row.backend_info || {};
		const add = (label, value) => summary.append(element('dt', mbText(label)), element('dd', String(value ?? mbText('unknown'))));
		add('backend_collection', row.backend_collection);
		add('backend_status', mbText(backendLabels[row.backend_state]));
		add('collection_points_count', row.points_count);
		if (row.backend_state === 'exists') {
			add('collection_backend_health', data.backend_status);
			add('collection_indexed_vectors', data.indexed_vectors_count);
		}
		detail.append(summary);
		function section(label, value, open = true) {
			if (value === undefined || value === null) return;
			const block = element('details');
			block.open = open;
			const pre = element('pre', JSON.stringify(value, null, 2));
			pre.tabIndex = 0;
			block.append(element('summary', mbText(label)), pre);
			detail.append(block);
		}
		section('collection_expected_index_schema', data.index_schema);
		section('collection_expected_payload_schema', data.expected_payload_schema);
		if (row.backend_state === 'exists') {
			section('collection_actual_vector_config', data.actual_index_schema);
			section('collection_actual_payload_schema', data.payload_schema);
			section('collection_backend_raw', data.qdrant_raw, false);
		}
		return detail;
	}
	function destroy() {
		if (destroyed) return;
		destroyed = true;
		lifetime.abort();
		observer?.disconnect();
		window.removeEventListener('pagehide', destroy);
		grid?.destroy();
		dialog?.destroy();
	}
	try {
		observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
		observer.observe(document.body, { childList: true, subtree: true });
		window.addEventListener('pagehide', destroy, { once: true });

		gridModule = await import(new URL(<?php echo $json($gridJs); ?>, document.baseURI).href);
		if (destroyed || !root.isConnected) { destroy(); return; }
		const dialogModule = await import(new URL(<?php echo $json($dialogJs); ?>, document.baseURI).href);
		if (destroyed || !root.isConnected) { destroy(); return; }
		dialog = dialogModule.createStandardDialog({
			id: root.id + '_dialog',
			surfaceClassName: 'retrieval-collection-admin-dialog-surface',
			strings: strings('cs_dialog_'),
			size: 'large',
			title: mbText('new_mapping'),
			content: form,
			closeButtonPlugin: { label: mbText('close') },
			statusPlugin: { renderEmpty: false },
			buttons: []
		});
		dialog.init();
		form.addEventListener('submit', event => { event.preventDefault(); dialog.execute('clickButton', 'save'); });
		const gridStrings = strings('cs_grid_');
		const actions = {
			name: 'collectionActions',
			layoutContributions: [{
				zone: 'toolbar', order: 5,
				render() {
					const wrapper = element('div');
					wrapper.className = 'mg-inline-buttons';
					const add = element('button', mbText('new_mapping'));
					const reload = element('button', mbText('reload'));
					for (const control of [add, reload]) {
						control.type = 'button';
						control.className = 'mg-button';
					}
					add.classList.add('retrieval-collection-admin-button-primary');
					add.addEventListener('click', () => edit());
					reload.addEventListener('click', () => grid.reload({ page: 1 }));
					wrapper.append(gridModule.addControlIcon(add, 'plus-lg'), gridModule.addControlIcon(reload, 'arrow-clockwise'));
					return wrapper;
				}
			}]
		};
		const adapter = new gridModule.AjaxAdapter({
			url: endpoint, method: 'POST',
			mapRequest: () => ({ action: 'bootstrap' }),
			mapResponse(response) {
				if (!response || response.ok !== true || !Array.isArray(response.collections)) {
					throw new Error(mbText('the_request_failed_please_try_again') + (response?.error ? ' ' + response.error : ''));
				}
				const rows = response.collections.map(row => ({
					...row,
					vector_store_name: optionName(response.vector_store_services, row.vector_store_service),
					embedding_service_name: optionName(response.embedding_services, row.embedding_service),
					definition_name: optionName(response.definitions, row.definition),
					backend_state_label: mbText(backendLabels[row.backend_state])
				}));
				return { rows, total: rows.length };
			}
		});
		const unavailable = context => context.row.configuration_state !== 'configured';
		grid = new gridModule.ModularGrid(root.querySelector('[data-grid]'), {
			strings: gridStrings,
			layout: { type: 'stack', children: [
				{ type: 'zone', key: 'toolbar' },
				{ type: 'view', key: 'main', className: 'mg-admin-table-view' },
				{ type: 'zone', key: 'footerInfo' }
			] },
			adapter,
			features: { paging: false },
			sort: { key: 'key', direction: 'asc' },
			plugins: [actions, gridModule.SearchPlugin, gridModule.ResetPlugin, gridModule.HeaderMenuPlugin, gridModule.InfoPlugin, gridModule.ActionStatusPlugin, gridModule.ColumnVisibilityPlugin, gridModule.RowActionsPlugin, gridModule.RowDetailPlugin],
			pluginOptions: {
				search: { zone: 'toolbar', order: 10, label: mbText('search'), placeholder: gridStrings.searchPlaceholder },
				reset: { zone: 'toolbar', order: 20, sections: ['query', 'columns', 'detailView'] },
				columnVisibility: { zone: '' },
				info: { zone: 'footerInfo', order: 10 },
				actionStatus: { zone: 'footerInfo', order: 20, element: status },
				rowDetail: { rowIdKey: 'key', clearOnDataReload: false, detailRenderer: renderDetails },
				rowActions: {
					headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: gridStrings.columns, showReset: true, resetLabel: gridStrings.resetColumns }] },
					items: [
						{ key: 'edit', label: mbText('edit'), onClick: context => edit(context.row) },
						{ key: 'info', icon: 'info-circle', label: gridStrings.showDetails, onClick: context => grid.execute('toggleDetailRow', { row: context.row, rowId: context.row.key }) },
						{ key: 'create', icon: 'plus-lg', label: mbText('create_backend_collection'), isDisabled: context => unavailable(context) || context.row.backend_state === 'exists', onClick: context => confirmAction(context.row, 'create', 'create_backend_collection', 'create_backend_collection_confirm', 'created') },
						{ key: 'delete', label: mbText('delete_backend_collection'), isDisabled: context => unavailable(context) || context.row.backend_state === 'missing', onClick: context => confirmAction(context.row, 'delete', 'delete_backend_collection', 'delete_backend_collection_confirm', 'deleted') },
						{ key: 'remove', icon: 'trash', label: mbText('remove_mapping'), onClick: context => confirmAction(context.row, 'remove', 'remove_mapping', 'remove_collection_mapping_confirm', 'removed') }
					]
				}
			},
			columns: [
				{ key: 'key', label: mbText('collection_key'), width: 185 },
				{ key: 'backend_collection', label: mbText('backend_collection'), width: 200 },
				{ key: 'backend_state_label', label: mbText('backend_status'), width: 175, render: renderBackendStatus },
				{ key: 'points_count', label: mbText('collection_points_count'), width: 100, render(value) { return value ?? mbText('unknown'); } },
				{ key: 'vector_store_name', label: mbText('collection_vector_store'), width: 200 },
				{ key: 'embedding_service_name', label: mbText('collection_embedding_service'), width: 200 },
				{ key: 'definition_name', label: mbText('collection_definition'), width: 260 },
				{ key: 'dimensions', label: mbText('dimensions'), width: 100 },
				{ key: 'configuration_state', label: mbText('configuration_state'), width: 180, render(value, row) {
					return gridModule.createStatusPill(mbText(row.configuration_state === 'configured' ? 'collection_configuration_complete' : 'collection_configuration_incomplete'), row.configuration_state === 'configured' ? 'configured' : 'missing');
				} }
			]
		});
		// Use named event objects: bare single-member destructuring can be removed by host templates.
		grid.events.on('data:loaded', event => {
			options = event.result.payload;
			setStatus(mbText('collection_mappings_loaded'));
		});
		grid.events.on('data:error', event => setStatus(mbText('the_request_failed_please_try_again') + ' ' + event.error, true));
		await grid.init();
	} catch (error) {
		setStatus(mbText('initialization_failed') + ' ' + error.message, true);
		destroy();
	}
})();
</script>

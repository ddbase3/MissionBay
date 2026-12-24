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
$id = 'embedding_orchestrators_' . str_replace('.', '_', uniqid('', true));
$json = static function ($value): string {
	$encoded = json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
	// Preserve translation placeholders when the host parses the rendered HTML as a template.
	return preg_replace_callback('/\{(\s*[A-Za-z0-9_.-]+\s*)\}/', static fn(array $match): string => '\u007b' . $match[1] . '\u007d', $encoded);
};
?>
<link rel="stylesheet" href="<?php echo $e($gridCss); ?>">
<link rel="stylesheet" href="<?php echo $e($dialogCss); ?>">
<div id="<?php echo $e($id); ?>" class="embedding-orchestrator-admin">
	<h3><?php echo $text('embedding_orchestrators'); ?></h3>
	<div data-grid></div>
	<div data-status role="status"></div>
	<template data-editor>
		<form class="eoc-form">
			<label>
				<span><?php echo $text('id'); ?></span>
				<input name="id" required pattern="[a-z0-9._\-]+" maxlength="190">
			</label>
			<label>
				<span><?php echo $text('name'); ?></span>
				<input name="label" maxlength="190">
			</label>
			<label>
				<span><?php echo $text('embedding_resource_preset'); ?></span>
				<select name="embedding_preset" required></select>
			</label>
			<label>
				<span><?php echo $text('vector_store_resource_preset'); ?></span>
				<select name="vector_store_preset" required></select>
			</label>
			<label>
				<span><?php echo $text('collection_key'); ?></span>
				<select name="collection_key" required></select>
			</label>
			<div class="eoc-field">
				<span><?php echo $text('backend_collection'); ?></span>
				<output data-role="backend-collection"></output>
			</div>
			<div class="eoc-field">
				<span><?php echo $text('source'); ?></span>
				<output data-role="source-system"></output>
			</div>
			<label class="eoc-check"><input type="checkbox" name="enabled"><span><?php echo $text('enabled'); ?></span></label>
			<fieldset class="eoc-full eoc-filters">
				<legend><?php echo $text('embedding_filter_criteria'); ?></legend>
				<p><?php echo $text('embedding_filter_help'); ?></p>
				<p data-role="no-filters"><?php echo $text('embedding_filter_no_filters'); ?></p>
				<div data-role="filters"></div>
				<button class="mg-button" type="button" data-role="add-filter"><?php echo $text('add_filter'); ?></button>
			</fieldset>
			<label class="eoc-full eoc-check" data-role="migration-warning" hidden>
				<input type="checkbox" name="reviewed">
				<span><?php echo $text('embedding_filter_migration_required'); ?></span>
			</label>
		</form>
	</template>
</div>
<style>
	.embedding-orchestrator-admin .eoc-button-primary {
		background: #2f5d91;
		border-color: #2f5d91;
		color: #fff;
	}
	.embedding-orchestrator-admin .eoc-button-primary:hover { background: #284f7c; }
	.eoc-dialog-surface { width: min(860px, 100%); max-height: min(840px, 100%); }
	.eoc-dialog-surface .md-shell-body { display: grid; gap: 12px; }
	.eoc-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; min-width: 0; }
	.eoc-form label, .eoc-field { display: block; min-width: 0; margin: 0; }
	.eoc-full { grid-column: 1 / -1; min-width: 0; }
	.eoc-form label > span, .eoc-field > span {
		display: block; margin-bottom: 5px; color: #555; font-size: 12px; font-weight: 600; line-height: 1.3;
	}
	.eoc-form input:not([type="checkbox"]), .eoc-form select, .eoc-form textarea, .eoc-field output {
		box-sizing: border-box; width: 100%; min-width: 0; margin: 0; border: 1px solid #cfcfcf; border-radius: 4px;
		background: #fff; color: #222; font: inherit; font-size: 13px; line-height: 1.4; padding: 7px 9px;
	}
	.eoc-field output { display: block; min-height: 34px; overflow-wrap: anywhere; background: #f8f9fa; }
	.eoc-form .eoc-check, .eoc-filter-values label { display: flex; gap: 8px; align-items: center; }
	.eoc-form .eoc-check > span { margin: 0; }
	.eoc-form [hidden] { display: none !important; }
	.eoc-filters, .eoc-filter-row { border: 1px solid #ddd; border-radius: 4px; padding: 10px; margin: 0; min-width: 0; }
	.eoc-filters legend, .eoc-filter-row legend, .eoc-filter-values legend { width: auto; font-size: 13px; font-weight: 600; padding: 0 5px; margin: 0; }
	.eoc-filters p { margin: 0 0 8px; font-size: 13px; color: #555; }
	.eoc-filter-row { display: grid; gap: 8px; margin-bottom: 8px; }
	.eoc-filter-row > button { justify-self: start; }
	.eoc-filter-values { border: 0; margin: 0; padding: 0; display: grid; gap: 5px; min-width: 0; }
	.eoc-filter-values label { margin: 0; font-size: 13px; font-weight: normal; }
	.eoc-progress { min-width: 0; display: grid; gap: 4px; }
	.eoc-progress-track { display: flex; width: 100%; height: 12px; overflow: hidden; border-radius: 4px; background: #e6e8eb; }
	.eoc-progress-track > span { height: 100%; flex: 0 0 auto; }
	.eoc-progress-summary { font-size: 12px; color: #444; overflow-wrap: anywhere; white-space: normal; }
	.eoc-queue-detail { min-width: 0; background: #fff; padding: 8px; }
	.eoc-queue-overview { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-bottom: 8px; }
	.eoc-queue-kpi { border: 1px solid #ddd; border-radius: 4px; padding: 10px; min-width: 0; font-size: 12px; overflow-wrap: anywhere; }
	.eoc-queue-kpi h4 { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px; font-size: 13px; margin: 0 0 8px; }
	.eoc-queue-kpi dl { display: grid; grid-template-columns: minmax(0, 1fr) auto; column-gap: 6px; row-gap: 4px; margin: 0; }
	.eoc-queue-kpi dt, .eoc-queue-kpi dd { margin: 0; font-weight: normal; }
	.eoc-queue-kpi dd { font-weight: 600; text-align: end; }
	.eoc-queue-kpi p { margin: 8px 0 0; }
	.eoc-queue-detail h4[data-queue-title] { margin: 0 0 8px; font-size: 14px; }
	.eoc-queue-detail { --mg-table-max-height: 340px; --mg-table-max-height-narrow: 300px; }
	.embedding-orchestrator-admin:fullscreen { background: #fff; padding: 16px; overflow: auto; }
	/* Cover the parent grid, including sticky headers and raised row action cells. */
	.embedding-orchestrator-admin:fullscreen .eoc-queue-detail { position: fixed; inset: 0; padding: 16px; overflow: auto; z-index: 200; --mg-table-max-height: 540px; --mg-table-max-height-narrow: 420px; }
	@media (max-width: 900px) {
		.eoc-form { grid-template-columns: 1fr; }
		.eoc-queue-overview { grid-template-columns: repeat(2, minmax(0, 1fr)); }
	}
	@media (max-width: 520px) { .eoc-queue-overview { grid-template-columns: 1fr; } }
</style>
<script>
(async function() {
	const root = document.getElementById(<?php echo $json($id); ?>);
	if (!root || root.dataset.ready === '1') return;
	root.dataset.ready = '1';
	const MB_UI_TEXT = <?php echo $json($mbUiText); ?>;
	const mbText = key => String(MB_UI_TEXT[key]);
	const strings = prefix => Object.fromEntries(Object.entries(MB_UI_TEXT)
		.filter(([key]) => key.startsWith(prefix)).map(([key, value]) => [key.slice(prefix.length), value]));
	const gridStrings = strings('cs_grid_');
	const endpoint = <?php echo $json((string)$this->_['service']); ?>;
	const status = root.querySelector('[data-status]');
	const lifetime = new AbortController();
	const form = root.querySelector('[data-editor]').content.firstElementChild.cloneNode(true);
	const node = role => form.querySelector('[data-role="' + role + '"]');
	const number = value => Number(value).toLocaleString();
	const bucketColors = { done: '#2f9e44', error: '#d64545', running: '#2f7dd1', pending_upsert: '#9aa3ad', pending_delete: '#f08c00' };
	const buckets = Object.keys(bucketColors);
	let gridModule, grid, dialog, observer, options, editorOptions, detail;
	let creating = false;
	let pending = false;
	let destroyed = false;

	function element(tag, text = '', className = '') {
		const el = document.createElement(tag);
		el.textContent = text;
		if (className) el.className = className;
		return el;
	}
	function button(key, handler, icon = '') {
		const el = element('button', mbText(key), 'mg-button');
		el.type = 'button';
		el.addEventListener('click', event => { event.stopPropagation(); handler(); });
		return icon ? gridModule.addControlIcon(el, icon) : el;
	}
	function setStatus(message, error = false) {
		if (destroyed) return;
		status.dataset.error = error ? '1' : '0';
		status.textContent = message;
	}
	function validateResponse(response) {
		if (!response || response.ok !== true) throw new Error(response?.error || mbText('the_request_failed_please_try_again'));
		return response;
	}
	async function post(payload) {
		const response = await fetch(endpoint, {
			method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload), signal: lifetime.signal
		});
		if (!response.ok) throw new Error(mbText('the_request_failed_please_try_again') + ' (' + response.status + ')');
		return validateResponse(await response.json());
	}
	function choiceName(choices, id) {
		return choices.find(choice => choice.id === id)?.label ?? id;
	}
	function fillSelect(select, choices, value) {
		select.replaceChildren(new Option(mbText('select'), ''));
		choices.forEach(choice => {
			const option = new Option(choice.label, choice.id);
			option.disabled = choice.disabled === true;
			select.add(option);
		});
		if (value && !choices.some(choice => choice.id === value)) {
			const unavailable = new Option(value + ' (' + mbText('unknown') + ')', value);
			unavailable.disabled = true;
			select.add(unavailable);
		}
		select.value = value || '';
	}
	function activeCollection() {
		return editorOptions.collections.find(row => row.key === form.elements.collection_key.value);
	}
	function availableCriteria() {
		const collection = activeCollection();
		return editorOptions.criteria.filter(criterion => criterion.source_system === collection?.source_system);
	}
	function updateFilterEmpty() {
		node('no-filters').hidden = node('filters').children.length !== 0;
		node('add-filter').disabled = availableCriteria().length === 0;
	}
	function addFilter(filter) {
		const row = element('fieldset', '', 'eoc-filter-row');
		row.append(element('legend', mbText('embedding_filter_type')));
		const select = element('select');
		select.required = true;
		select.setAttribute('aria-label', mbText('embedding_filter_type'));
		fillSelect(select, availableCriteria(), filter?.criterion || '');
		row.append(select);
		const values = element('fieldset', '', 'eoc-filter-values');
		row.append(values);
		let renderedCriterion = select.value;
		const drafts = new Map();
		function currentValues() {
			const textarea = values.querySelector('textarea');
			return textarea ? textarea.value : Array.from(values.querySelectorAll('input:checked')).map(input => input.value);
		}
		function renderValues(current) {
			values.replaceChildren(element('legend', mbText('embedding_filter_values')));
			const criterion = availableCriteria().find(item => item.id === select.value);
			if (!criterion) return;
			const schema = criterion.schema.properties.values;
			const choices = schema.items.oneOf;
			if (Array.isArray(choices)) {
				const selected = Array.isArray(current) ? current : [];
				const allowed = choices.slice();
				selected.filter(value => !allowed.some(option => option.const === value)).forEach(value => allowed.push({ const: value, title: value }));
				allowed.forEach(option => {
					const label = element('label');
					const checkbox = element('input');
					checkbox.type = 'checkbox';
					checkbox.value = option.const;
					checkbox.checked = selected.includes(option.const);
					label.append(checkbox, document.createTextNode(option.title));
					values.append(label);
				});
			} else {
				const textarea = element('textarea');
				textarea.rows = 3;
				textarea.setAttribute('aria-label', mbText('embedding_filter_values'));
				textarea.placeholder = mbText('embedding_filter_placeholder');
				textarea.value = typeof current === 'string' ? current : current.join('\n');
				values.append(textarea);
			}
		}
		const initial = Array.isArray(filter?.config?.values) ? filter.config.values : [];
		drafts.set(renderedCriterion, initial);
		renderValues(initial);
		select.addEventListener('change', () => {
			drafts.set(renderedCriterion, currentValues());
			renderedCriterion = select.value;
			renderValues(drafts.get(renderedCriterion) ?? []);
		});
		// Only the transient record editor owns criterion drafts, never another persisted filter list.
		row.addEventListener('sourcechange', () => {
			if (values.querySelector('input,textarea')) drafts.set(renderedCriterion, currentValues());
			fillSelect(select, availableCriteria(), renderedCriterion);
			renderValues(drafts.get(renderedCriterion) ?? []);
		});
		row.append(button('remove_this_filter', () => { row.remove(); updateFilterEmpty(); node('add-filter').focus(); }, 'trash'));
		node('filters').append(row);
		updateFilterEmpty();
		return select;
	}
	function updateCollection() {
		const collection = activeCollection();
		node('backend-collection').textContent = collection?.backend_collection || '';
		node('source-system').textContent = collection?.source_system || '';
		Array.from(node('filters').children).forEach(row => row.dispatchEvent(new Event('sourcechange')));
		updateFilterEmpty();
	}
	function readFilters() {
		return Array.from(node('filters').children).map(row => {
			const criterion = row.querySelector('select').value;
			if (!availableCriteria().some(item => item.id === criterion)) throw new Error(mbText('embedding_filter_invalid'));
			const textarea = row.querySelector('textarea');
			const values = textarea ? textarea.value.split(/\r?\n/).map(value => value.trim()).filter(Boolean) : Array.from(row.querySelectorAll('input:checked')).map(input => input.value);
			return { criterion, config: { values: values } };
		});
	}
	function edit(record = null) {
		if (!options || pending || destroyed) return;
		creating = record === null;
		editorOptions = options;
		form.reset();
		form.elements.id.value = record?.id || '';
		form.elements.id.readOnly = !creating;
		form.elements.label.value = record?.label || '';
		form.elements.enabled.checked = record?.enabled ?? true;
		fillSelect(form.elements.embedding_preset, editorOptions.embedding_presets, record?.embedding_preset);
		fillSelect(form.elements.vector_store_preset, editorOptions.vector_store_presets, record?.vector_store_preset);
		const used = new Set(editorOptions.rows.filter(row => row.id !== record?.id).map(row => row.collection_key));
		fillSelect(form.elements.collection_key, editorOptions.collections.map(row => ({ id: row.key, label: row.key, disabled: used.has(row.key) })), record?.collection_key);
		form.elements.collection_key.disabled = !creating && !!record.collection_key;
		node('filters').replaceChildren();
		if (Array.isArray(record?.filters)) record.filters.forEach(addFilter);
		const review = !creating && record.filters === null;
		node('migration-warning').hidden = !review;
		form.elements.reviewed.required = review;
		updateCollection();
		dialog.execute('setTitle', mbText(creating ? 'embedding_orchestrator_add' : 'embedding_orchestrator_edit'));
		dialog.execute('setContent', form);
		dialog.execute('setButtons', [
			{ key: 'cancel', label: mbText('cancel'), action: 'close' },
			{ key: 'save', label: mbText('save'), primary: true, action: save }
		]);
		dialog.execute('clearStatus');
		dialog.open({ source: 'embeddingOrchestratorAdmin' });
	}
	async function save() {
		if (pending || !form.reportValidity()) return;
		if (!activeCollection() || !editorOptions.embedding_presets.some(item => item.id === form.elements.embedding_preset.value)
			|| !editorOptions.vector_store_presets.some(item => item.id === form.elements.vector_store_preset.value)) {
			throw new Error(mbText('embedding_orchestrator_references_invalid'));
		}
		pending = true;
		try {
			const response = await post({
				action: 'save', csrf: editorOptions.csrf, creating: creating, id: form.elements.id.value, label: form.elements.label.value,
				enabled: form.elements.enabled.checked, embedding_preset: form.elements.embedding_preset.value,
				vector_store_preset: form.elements.vector_store_preset.value, collection_key: form.elements.collection_key.value,
				filters: readFilters()
			});
			if (destroyed) return;
			dialog.close();
			await grid.reload();
			setStatus(response.message);
		} finally { pending = false; }
	}
	function renderProgress(value, row) {
		if (!row.progress) return element('span', mbText('embedding_progress_unavailable'));
		const progress = row.progress;
		const wrapper = element('div', '', 'eoc-progress');
		const total = Number(progress.total);
		const summary = total > 0 ? buckets.map(bucket => mbText('embedding_bucket_' + bucket) + ': ' + number(progress.buckets[bucket])).join(', ') : mbText('embedding_progress_empty');
		const track = element('div', '', 'eoc-progress-track');
		track.setAttribute('role', 'img');
		track.setAttribute('aria-label', summary);
		track.title = summary;
		if (total > 0) buckets.forEach(bucket => {
			const count = Number(progress.buckets[bucket]);
			if (count <= 0) return;
			const segment = element('span');
			segment.style.width = (100 * count / total) + '%';
			segment.style.background = bucketColors[bucket];
			segment.setAttribute('aria-hidden', 'true');
			track.append(segment);
		});
		const done = total > 0 ? Math.round(1000 * Number(progress.buckets.done) / total) / 10 : null;
		const caption = total > 0 ? number(done) + '% · ' + number(progress.buckets.done) + '/' + number(total) + ' ' + mbText('embedding_bucket_done') : mbText('embedding_progress_empty');
		wrapper.append(track, element('div', caption, 'eoc-progress-summary'));
		if (total > 0) wrapper.append(element('div', buckets.filter(bucket => bucket !== 'done' && Number(progress.buckets[bucket]) > 0).map(bucket => mbText('embedding_bucket_' + bucket) + ': ' + number(progress.buckets[bucket])).join(' · '), 'eoc-progress-summary'));
		if (progress.inventory_in_progress) wrapper.append(element('div', mbText('embedding_inventory_in_progress'), 'eoc-progress-summary'));
		else if (progress.inventory_pending) wrapper.append(element('div', mbText('embedding_inventory_pending'), 'eoc-progress-summary'));
		if (progress.inventory_last_completed_at) wrapper.append(element('div', mbText('embedding_inventory_last_completed') + ': ' + progress.inventory_last_completed_at, 'eoc-progress-summary'));
		return wrapper;
	}
	function renderIdentity(value, row) {
		const wrapper = element('div');
		wrapper.append(gridModule.createCellLabel(row.display_name, { icon: 'diagram-3' }));
		if (row.label && row.label !== row.id) wrapper.append(element('div', row.id, 'eoc-progress-summary'));
		return wrapper;
	}
	const queueText = key => mbText('embedding_queue_' + key);
	const statusTone = { ok: 'ok', backlog: 'warning', jam: 'error', stuck: 'error', active: 'running', slow: 'warning', errors: 'warning', alarm: 'error' };
	const age = seconds => number(seconds) + ' ' + queueText('seconds');
	function renderQueueOverview(target, queue) {
		const jobs = queue.jobs;
		const seen = queue.seen;
		const card = (title, badge, metrics, note = '') => {
			const panel = element('section', '', 'eoc-queue-kpi');
			const heading = element('h4');
			heading.append(element('span', queueText(title)), gridModule.createStatusPill(queueText('badge_' + badge), statusTone[badge]));
			const dl = element('dl');
			metrics.forEach(metric => { dl.append(element('dt', queueText(metric[0])), element('dd', String(metric[1]))); });
			panel.append(heading, dl);
			if (note) panel.append(element('p', note));
			return panel;
		};
		target.replaceChildren(
			card('backlog', queue.badges.backlog, [
				['pending', number(jobs.pending_total)], ['upsert', number(jobs.pending_upsert)], ['delete', number(jobs.pending_delete)], ['refresh', number(jobs.pending_refresh)],
				['oldest_pending', age(jobs.oldest_pending_age)], ['high_priority_pending', number(jobs.pending_high_prio)],
				['seen_missing_since', number(seen.missing_total)], ['delete_jobs_linked', number(seen.missing_with_delete_job)]
			]),
			card('running_locks', queue.badges.running, [
				['running', number(jobs.running_total)], ['locked_active', number(jobs.locked_active)], ['stuck_locks_expired', number(jobs.locked_expired)],
				['oldest_running', age(jobs.oldest_running_age)], ['claimed_last_15m', number(jobs.claimed_15m)], ['average_attempts_running', number(jobs.avg_attempts_running)]
			]),
			card('throughput', queue.badges.throughput, [
				['done_15m', number(jobs.done_15m)], ['done_24h', number(jobs.done_24h)], ['superseded_24h', number(jobs.superseded_24h)], ['created_15m', number(jobs.created_15m)]
			], queueText('throughput_signal')),
			card('errors_retries', queue.badges.errors, [
				['error_total', number(jobs.error_total)], ['error_24h', number(jobs.error_24h)], ['retry_pending', number(jobs.pending_retries)], ['max_attempts_errors', number(jobs.error_max_attempts)]
			], jobs.last_error_at ? queueText('last_error') + ': ' + jobs.last_error_at + ' ' + (jobs.last_error_message || '') : '')
		);
	}
	const layout = () => ({ type: 'stack', children: [
		{ type: 'zone', key: 'toolbar' }, { type: 'view', key: 'main', className: 'mg-admin-table-view' }, { type: 'zone', key: 'footerInfo' }
	] });
	const headerMenu = () => ({ enabled: true, items: [{ type: 'columnVisibility', label: gridStrings.columns, showReset: true, resetLabel: gridStrings.resetColumns }] });
	const sharedPlugins = () => [gridModule.SearchPlugin, gridModule.ResetPlugin, gridModule.HeaderMenuPlugin, gridModule.InfoPlugin, gridModule.ActionStatusPlugin, gridModule.ColumnVisibilityPlugin, gridModule.RowActionsPlugin, gridModule.AutoRefreshPlugin];
	const sharedOptions = statusElement => ({
		search: { zone: 'toolbar', order: 10, label: mbText('search'), placeholder: gridStrings.searchPlaceholder },
		reset: { zone: 'toolbar', order: 20, sections: ['query', 'columns'] },
		columnVisibility: { zone: '' },
		info: { zone: 'footerInfo', order: 10 },
		actionStatus: { zone: 'footerInfo', order: 20, element: statusElement },
		autoRefresh: { zone: 'toolbar', order: 6, statusZone: 'footerInfo', statusOrder: 30, interval: 3000, autoStart: true }
	});
	function disposeDetail() {
		if (!detail) return;
		if (document.fullscreenElement === root) void document.exitFullscreen().catch(() => {});
		detail.grid?.destroy();
		detail = null;
	}
	async function toggleFullscreen(statusElement) {
		try {
			if (document.fullscreenElement === root) await document.exitFullscreen();
			else if (typeof root.requestFullscreen === 'function') await root.requestFullscreen();
			else throw new Error(mbText('fullscreen_api_is_not_supported_by_this_browser'));
		} catch (error) { statusElement.textContent = mbText('could_not_open_fullscreen_prefix') + ' ' + error.message; }
	}
	function renderQueue(row) {
		// The child is the actual queue grid, not a shadow table. Reattach its root
		// on parent redraws so a progress refresh does not reset its controls.
		if (detail?.id === row.id) {
			detail.root.querySelector('[data-queue-title]').textContent = queueText('queue') + ': ' + row.display_name;
			return detail.root;
		}
		disposeDetail();
		const container = element('section', '', 'eoc-queue-detail');
		const title = element('h4', queueText('queue') + ': ' + row.display_name);
		title.dataset.queueTitle = '1';
		const overview = element('div', '', 'eoc-queue-overview');
		const gridRoot = element('div');
		const feedback = element('div');
		feedback.setAttribute('role', 'status');
		container.append(title, overview, element('p', queueText('recent_jobs'), 'eoc-progress-summary'), gridRoot, feedback);
		const current = { id: row.id, root: container, grid: null };
		detail = current;
		const actions = {
			name: 'embeddingQueueActions',
			layoutContributions: [{ zone: 'toolbar', order: 5, render() {
				const control = button('fullscreen', () => toggleFullscreen(feedback));
				control.dataset.queueFullscreen = '1';
				control.setAttribute('aria-pressed', String(document.fullscreenElement === root));
				return control;
			} }]
		};
		const adapter = new gridModule.AjaxAdapter({
			url: endpoint, method: 'POST', mapRequest: () => ({ action: 'queue', id: row.id }),
			mapResponse(response) {
				const queue = validateResponse(response).queue;
				if (!queue || !Array.isArray(queue.recent_jobs)) throw new Error(mbText('the_request_failed_please_try_again'));
				const rows = queue.recent_jobs.map(job => ({ ...job, source_label: [job.source_kind, job.source_locator].filter(Boolean).join(' / ') }));
				return { rows: rows, total: rows.length };
			}
		});
		const childGrid = new gridModule.ModularGrid(gridRoot, {
			strings: gridStrings, layout: layout(), adapter, features: { paging: false }, sort: { key: 'updated_at', direction: 'desc' },
			plugins: [actions, ...sharedPlugins()],
			pluginOptions: { ...sharedOptions(feedback), rowActions: { headerMenu: headerMenu(), items: [] } },
			columns: [
				{ key: 'job_id', label: queueText('job_id'), width: 90, type: 'number' },
				{ key: 'state', label: queueText('state'), width: 120, render(value) { return gridModule.createStatusPill(queueText('state_' + value), value); } },
				{ key: 'job_type', label: queueText('type'), width: 120, render(value) { return queueText('job_type_' + value); } },
				{ key: 'attempts', label: queueText('attempts'), width: 100 },
				{ key: 'priority', label: queueText('priority'), width: 100 },
				{ key: 'source_label', label: queueText('source'), width: 260 },
				{ key: 'updated_at', label: queueText('updated_at'), width: 180 },
				{ key: 'error_message', label: queueText('error'), width: 260 }
			]
		});
		current.grid = childGrid;
		childGrid.events.on('data:loaded', event => {
			if (detail !== current || destroyed) return;
			renderQueueOverview(overview, event.result.payload.queue);
			feedback.textContent = '';
		});
		childGrid.events.on('data:error', event => {
			feedback.textContent = mbText('the_request_failed_please_try_again');
			if (event.status === 401 || event.status === 403) overview.replaceChildren();
		});
		queueMicrotask(() => { if (detail === current && container.isConnected && !destroyed) void childGrid.init().catch(error => { if (detail === current) feedback.textContent = mbText('initialization_failed') + ' ' + error.message; }); });
		return container;
	}
	function updateFullscreenButtons() {
		root.querySelectorAll('[data-queue-fullscreen]').forEach(control => control.setAttribute('aria-pressed', String(document.fullscreenElement === root)));
	}
	function destroy() {
		if (destroyed) return;
		destroyed = true;
		lifetime.abort();
		observer?.disconnect();
		window.removeEventListener('pagehide', destroy);
		document.removeEventListener('fullscreenchange', updateFullscreenButtons);
		disposeDetail();
		grid?.destroy();
		dialog?.destroy();
	}
	try {
		observer = new MutationObserver(() => {
			if (!root.isConnected) { destroy(); return; }
			if (detail && !detail.root.isConnected) disposeDetail();
		});
		observer.observe(document.body, { childList: true, subtree: true });
		window.addEventListener('pagehide', destroy, { once: true });
		document.addEventListener('fullscreenchange', updateFullscreenButtons);
		gridModule = await import(new URL(<?php echo $json($gridJs); ?>, document.baseURI).href);
		if (destroyed || !root.isConnected) { destroy(); return; }
		const dialogModule = await import(new URL(<?php echo $json($dialogJs); ?>, document.baseURI).href);
		if (destroyed || !root.isConnected) { destroy(); return; }
		dialog = dialogModule.createStandardDialog({
			id: root.id + '_dialog', surfaceClassName: 'eoc-dialog-surface', strings: strings('cs_dialog_'), size: 'large',
			title: mbText('embedding_orchestrator_add'), content: form, closeButtonPlugin: { label: mbText('close') }, statusPlugin: { renderEmpty: false }, buttons: []
		});
		dialog.init();
		form.addEventListener('submit', event => { event.preventDefault(); dialog.execute('clickButton', 'save'); });
		form.elements.collection_key.addEventListener('change', updateCollection);
		node('add-filter').addEventListener('click', () => addFilter(null).focus());
		const actions = {
			name: 'embeddingOrchestratorActions',
			layoutContributions: [{ zone: 'toolbar', order: 5, render() {
				const add = button('embedding_orchestrator_add', () => edit(), 'plus-lg');
				add.classList.add('eoc-button-primary');
				return add;
			} }]
		};
		const adapter = new gridModule.AjaxAdapter({
			url: endpoint, method: 'POST', mapRequest: () => ({ action: 'bootstrap' }),
			mapResponse(response) {
				validateResponse(response);
				if (!Array.isArray(response.rows)) throw new Error(mbText('the_request_failed_please_try_again'));
				const rows = response.rows.map(row => ({
					...row, display_name: row.label || row.id,
					embedding_name: choiceName(response.embedding_presets, row.embedding_preset),
					vector_store_name: choiceName(response.vector_store_presets, row.vector_store_preset),
					source_system: response.collections.find(collection => collection.key === row.collection_key)?.source_system || '',
					state_label: mbText(row.enabled ? 'enabled' : 'disabled'),
					progress_sort: row.progress?.total > 0 ? Number(row.progress.buckets.done) / row.progress.total : -1
				}));
				return { rows: rows, total: rows.length };
			}
		});
		const pluginOptions = sharedOptions(status);
		grid = new gridModule.ModularGrid(root.querySelector('[data-grid]'), {
			strings: gridStrings, layout: layout(), adapter, features: { paging: false }, sort: { key: 'display_name', direction: 'asc' },
			plugins: [actions, ...sharedPlugins(), gridModule.RowDetailPlugin],
			pluginOptions: {
				...pluginOptions,
				reset: { ...pluginOptions.reset, sections: ['query', 'columns', 'detailView'] },
				rowActions: { headerMenu: headerMenu(), items: [
					{ key: 'edit', label: mbText('edit'), onClick: context => edit(context.row) },
					{ key: 'queue', label: queueText('queue'), icon: 'list-ul', onClick: context => grid.execute('toggleDetailRow', { row: context.row, rowId: context.row.id }) }
				] },
				rowDetail: { rowIdKey: 'id', clearOnDataReload: false, detailRenderer: renderQueue }
			},
			columns: [
				{ key: 'display_name', label: mbText('embedding_orchestrator'), width: 220, render: renderIdentity, headerMenu: { defaultSortKey: 'display_name', defaultSortDirection: 'asc', sortOptions: [{ key: 'display_name', label: mbText('name') }, { key: 'id', label: mbText('id') }] } },
				{ key: 'source_system', label: mbText('source'), width: 100 },
				{ key: 'collection_key', label: mbText('collection_key'), width: 160 },
				{ key: 'embedding_name', label: mbText('embedding_resource_preset'), width: 180 },
				{ key: 'vector_store_name', label: mbText('vector_store_resource_preset'), width: 180 },
				{ key: 'state_label', label: mbText('state'), width: 110, render(value, row) { return gridModule.createStatusPill(value, row.enabled ? 'enabled' : 'disabled'); } },
				{ key: 'progress_sort', label: mbText('embedding_progress'), width: 260, render: renderProgress }
			]
		});
		grid.events.on('data:loaded', event => {
			options = event.result.payload;
			if (options.progress_error) setStatus(mbText('embedding_progress_unavailable'), true);
			else if (!event.silent || status.textContent === mbText('embedding_progress_unavailable')) setStatus('');
		});
		grid.events.on('data:error', event => {
			setStatus(mbText('the_request_failed_please_try_again'), true);
			if (event.status === 401 || event.status === 403) { options = null; dialog.close(); disposeDetail(); }
		});
		await grid.init();
	} catch (error) {
		setStatus(mbText('initialization_failed') + ' ' + error.message, true);
		destroy();
	}
})();
</script>

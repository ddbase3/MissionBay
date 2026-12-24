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
$orchestratorOptions = is_array($this->_['orchestrator_options'] ?? null) ? $this->_['orchestrator_options'] : [];
$gridCss = (string)$resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
$gridJs = (string)$resolve('plugin/ClientStack/assets/modulargrid/index.js');
$e = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<link rel="stylesheet" href="<?php echo $e($gridCss); ?>" />

<style>
	.agent-composition-main { --mg-table-max-height: 540px; --mg-table-max-height-narrow: 430px; }

	.agent-composition-shell { max-width: 1750px; }
	.agent-composition-shell h1 { margin: 0 0 8px; font-size: 24px; font-weight: 600; }
	.agent-composition-shell > p { max-width: 1180px; color: #555; line-height: 1.45; }
	.agent-composition-grid .agent-composition-panel:not(.mg-zone) { padding: 8px 10px; border: 1px solid #e2e2e2; border-radius: 8px; }
	.agent-composition-grid .mg-input, .agent-composition-grid .mg-select, .agent-composition-grid .mg-button { min-height: 28px; font-size: 13px; }
	.agent-composition-grid input[type="search"].mg-input { width: 300px; }
	.agent-composition-grid .mg-select { width: auto; min-width: 105px; }
	.agent-composition-grid .mg-table thead th { position: sticky; top: 0; z-index: 12; background: #fff; }
	.agent-composition-grid .mg-table th, .agent-composition-grid .mg-table td { padding: 6px 8px; font-size: 13px; vertical-align: top; }
	.agent-composition-cell { display: grid; gap: 2px; min-width: 0; }
	.agent-composition-cell-main { font-weight: 600; overflow-wrap: anywhere; }
	.agent-composition-cell-sub { color: #666; font-size: 12px; overflow-wrap: anywhere; }
	.agent-composition-pills { display: flex; flex-wrap: wrap; gap: 4px; }




	.agent-composition-detail { display: grid; gap: 12px; padding: 12px; background: #f7f8fa; border-top: 1px solid #e3e3e3; }
	.agent-composition-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
	.agent-composition-card { min-width: 0; border: 1px solid #e2e2e2; border-radius: 8px; background: #fff; padding: 10px; }
	.agent-composition-card h3 { margin: 0 0 8px; font-size: 14px; }
	.agent-composition-card h4 { margin: 12px 0 6px; font-size: 13px; }
	.agent-composition-kpi { font-size: 22px; font-weight: 600; line-height: 1.1; }
	.agent-composition-kpi-label { margin-top: 3px; color: #666; font-size: 12px; }
	.agent-composition-section { display: grid; gap: 8px; }
	.agent-composition-row { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 8px; padding: 4px 0; border-bottom: 1px solid #efefef; font-size: 12px; }
	.agent-composition-row:last-child { border-bottom: 0; }
	.agent-composition-row-key { color: #666; }
	.agent-composition-list { display: grid; gap: 6px; }
	.agent-composition-item { border: 1px solid #e7e7e7; border-radius: 6px; padding: 7px 8px; background: #fff; }
	.agent-composition-item-head { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; font-weight: 600; }
	.agent-composition-item-sub { margin-top: 3px; color: #666; font-size: 12px; overflow-wrap: anywhere; }
	.agent-composition-alert { padding: 8px 10px; border-radius: 6px; font-size: 12px; }
	.agent-composition-alert-warning { border: 1px solid #e6cf92; background: #fff8e6; color: #705200; }
	.agent-composition-alert-error { border: 1px solid #e4b9b9; background: #fff0f0; color: #8a1f1f; }
	.agent-composition-json { max-height: 360px; overflow: auto; white-space: pre-wrap; word-break: break-word; font-size: 11px; }
	.agent-composition-details summary { cursor: pointer; font-weight: 600; }
	@media (max-width: 1050px) {
		.agent-composition-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); }
	}
	@media (max-width: 650px) {
		.agent-composition-summary { grid-template-columns: 1fr; }
		.agent-composition-row { grid-template-columns: 1fr; }
	}
</style>

<div class="agent-composition-shell">
	<h1><?php echo $mbTextEsc('effective_agent_composition', 'Effective Agent Composition'); ?></h1>
	<p>
		Read-only inspection of the configuration that MissionBay will actually use: orchestrator profile, fixed and module-mounted stages, tool profiles, component presets, capability sources, callable tool names and memory roles. Prompt-specific tool preselection still happens during each model decision.
	</p>
	<div id="agent-composition-grid" class="agent-composition-grid"><div class="agent-composition-panel"><?php echo $mbTextEsc('loading_agents', 'Loading agents...'); ?></div></div>
	<div id="agent-composition-status" class="agent-composition-status mg-action-status" role="status"><strong><?php echo $mbTextEsc('last_action', 'Last action:'); ?></strong> <?php echo $mbTextEsc('waiting_for_initialization', 'Waiting for initialization.'); ?></div>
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

	const ENDPOINT = <?php echo json_encode($serviceUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_JS = <?php echo json_encode($gridJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const ORCHESTRATOR_OPTIONS = <?php echo json_encode($orchestratorOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_SELECTOR = '#agent-composition-grid';
	const BATCH_SIZE = 50;
	let grid = null;
	let cellPresentation;
	const root = document.querySelector(GRID_SELECTOR);
	if (!root || root.dataset.initialized === '1') return;
	root.dataset.initialized = '1';
	const statusElement = root.parentElement.querySelector('#agent-composition-status');
	const lifetime = new AbortController();
	const panel = root.closest('[data-base3-tab-panel]');
	if (panel) panel.addEventListener('base3:tab-control:unload', () => {
		lifetime.abort();
		if (grid) grid.destroy();
		grid = null;
	}, { once: true });

	function text(value, fallback = '-') { return value === null || value === undefined || value === '' ? fallback : String(value); }
	function element(className = '', value = '') {
		const node = document.createElement('div');
		node.className = className;
		if (value !== '') node.textContent = String(value);
		return node;
	}
	function setStatus(message) {
		const node = statusElement;
		if (lifetime.signal.aborted || !root.isConnected) return;
		node.innerHTML = '';
		const strong = document.createElement('strong');
		strong.textContent = mbText('last_action', 'Last action:');
		node.appendChild(strong);
		node.appendChild(document.createTextNode(' ' + text(message, '')));
	}
	function pill(value) {
		return cellPresentation.createCellPill(text(value));
	}
	function pills(values) {
		return cellPresentation.createCellPills(Array.isArray(values) ? values : [values], { emptyText: '-' });
	}
	function renderAgent(value, row) {
		const wrapper = element('agent-composition-cell');
		const main = element('agent-composition-cell-main');
		main.appendChild(cellPresentation.createCellLabel(text(row.label || row.agent_id), { icon: 'robot' }));
		wrapper.appendChild(main);
		wrapper.appendChild(element('agent-composition-cell-sub', text(row.agent_id)));
		return wrapper;
	}
	function renderState(value, row) {
		const wrapper = element('agent-composition-cell');
		const badges = pills([row.expert_overrides ? 'expert overrides' : 'profile based']);
		badges.prepend(cellPresentation.createStatusPill(text(row.status), row.status), cellPresentation.createStatusPill(mbText(row.enabled ? 'enabled' : 'disabled', row.enabled ? 'Enabled' : 'Disabled'), row.enabled ? 'enabled' : 'disabled'));
		wrapper.appendChild(badges);
		wrapper.appendChild(element('agent-composition-cell-sub', text(row.status_detail)));
		return wrapper;
	}
	function renderProfiles(value, row) {
		const wrapper = element('agent-composition-cell');
		wrapper.appendChild(element('agent-composition-cell-main', text(row.orchestrator_profile)));
		wrapper.appendChild(element('agent-composition-cell-sub', row.tool_profile_count + ' tool profile(s): ' + text(row.tool_profile_text, 'none')));
		wrapper.appendChild(element('agent-composition-cell-sub', 'memory: ' + text(row.memory_profile, 'none')));
		wrapper.appendChild(element('agent-composition-cell-sub', 'context: ' + text(row.context_profile, 'none')));
		return wrapper;
	}
	function renderChatModel(value, row) {
		const wrapper = element('agent-composition-cell');
		wrapper.appendChild(element('agent-composition-cell-main', text(row.chatmodel, 'not selected')));
		return wrapper;
	}
	async function postJson(payload) {
		const response = await fetch(ENDPOINT, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload), signal: lifetime.signal });
		if (!response.ok) throw new Error('Request failed with status ' + response.status);
		return response.json();
	}
	async function importModule(url) { return import(new URL(url, document.baseURI).href); }
	async function reloadSettings() {
		try {
			const response = await postJson({ mode: 'reload' });
			if (lifetime.signal.aborted || !root.isConnected) return;
			if (!response.ok) throw new Error(response.error || MB_UI_TEXT.reload_failed_prefix);
			await grid.reload({ page: 1 });
			if (lifetime.signal.aborted || !root.isConnected) return;
			if (grid.getState().data.error) throw new Error(grid.getState().data.error);
			setStatus(MB_UI_TEXT.settings_reloaded);
		}
		catch (error) {
			setStatus(MB_UI_TEXT.reload_failed_prefix + ' ' + text(error.message));
		}
	}
	function appendKeyValue(parent, key, value) {
		const row = element('agent-composition-row');
		row.appendChild(element('agent-composition-row-key', key));
		if (value instanceof Node) row.appendChild(value); else row.appendChild(element('', text(value)));
		parent.appendChild(row);
	}
	function buildKpi(value, label) {
		const card = element('agent-composition-card');
		card.appendChild(element('agent-composition-kpi', text(value, '0')));
		card.appendChild(element('agent-composition-kpi-label', label));
		return card;
	}
	function buildAlert(type, message) {
		return element('agent-composition-alert agent-composition-alert-' + type, message);
	}
	function buildItem(title, labels, subtitle) {
		const item = element('agent-composition-item');
		const head = element('agent-composition-item-head');
		head.appendChild(document.createTextNode(text(title)));
		(Array.isArray(labels) ? labels : []).filter(Boolean).forEach((label) => head.appendChild(pill(label)));
		item.appendChild(head);
		if (subtitle) item.appendChild(element('agent-composition-item-sub', subtitle));
		return item;
	}
	function renderDetail(context) {
		const record = context.payload || {};
		const root = element('agent-composition-detail');
		const summary = element('agent-composition-summary');
		summary.appendChild(buildKpi((record.final_stage_ids || []).length, 'effective stages'));
		summary.appendChild(buildKpi((record.tools || []).length, 'catalog tools'));
		const memoryRows = record.memories || [];
		summary.appendChild(buildKpi(memoryRows.filter((memory) => memory.conversation_memory).length, 'conversation memories'));
		summary.appendChild(buildKpi(memoryRows.filter((memory) => memory.context_contributor).length, 'context contributors'));
		summary.appendChild(buildKpi(record.resource_count || 0, 'flow resources'));
		root.appendChild(summary);

		(record.errors || []).forEach((message) => root.appendChild(buildAlert('error', message)));
		(record.warnings || []).forEach((message) => root.appendChild(buildAlert('warning', message)));

		const overview = element('agent-composition-card');
		const title = document.createElement('h3'); title.textContent = mbText('orchestrator_and_stages', 'Orchestrator and stages'); overview.prepend(title);
		appendKeyValue(overview, mbText('agent', 'Agent'), record.label + ' (' + record.agent_id + ')');
		appendKeyValue(overview, 'Chat model', record.chatmodel || 'not selected');
		appendKeyValue(overview, mbText('orchestrator_profile', 'Orchestrator profile'), text(record.orchestrator && record.orchestrator.label) + ' [' + text(record.orchestrator && record.orchestrator.id) + ']');
		const memoryProfile = record.memory_profile || {};
		const contextProfile = record.context_profile || {};
		appendKeyValue(overview, mbText('memory_profile', 'Memory profile'), text(memoryProfile.label, 'none') + (memoryProfile.id ? ' [' + memoryProfile.id + ']' : '') + ' · ' + text(memoryProfile.status, 'none'));
		appendKeyValue(overview, mbText('context_profile', 'Context profile'), text(contextProfile.label, 'none') + (contextProfile.id ? ' [' + contextProfile.id + ']' : '') + ' · ' + text(contextProfile.status, 'none'));
		appendKeyValue(overview, mbText('mode', 'Mode'), record.orchestrator && record.orchestrator.mode);
		appendKeyValue(overview, 'Max tool loops', record.orchestrator && record.orchestrator.max_tool_loops);
		const selection = record.capability_selection || {};
		const coreStages = Array.isArray(record.core_stage_ids) ? record.core_stage_ids : [];
		const selectionStage = coreStages.includes('ai-capability-selection')
			? 'ai-capability-selection'
			: (coreStages.includes('capability-selection') ? 'capability-selection' : 'none');
		const selectionParts = [
			selectionStage,
			'max ' + text(selection.max_tools ?? selection.maxTools, '16'),
			'all threshold ' + text(selection.select_all_threshold ?? selection.selectAllThreshold, '16')
		];
		if (selectionStage === 'ai-capability-selection') {
			selectionParts.push('candidates ' + text(selection.semantic_candidate_tools ?? selection.semanticCandidateTools, '48'));
		}
		selectionParts.push(selection.sticky === false ? 'not sticky' : 'sticky');
		appendKeyValue(overview, mbText('capability_selection', 'Capability selection'), selectionParts.join(' · '));
		appendKeyValue(overview, 'Core stages', pills(record.core_stage_ids || []));
		appendKeyValue(overview, 'Module stage mounts', pills((record.module_stage_mounts || []).map((mount) => text(mount.slot, 'slot') + ': ' + text(mount.stage_id, mount.stage_name))));
		appendKeyValue(overview, 'Final stages', pills(record.final_stage_ids || []));
		root.appendChild(overview);

		const profileCard = element('agent-composition-card');
		const profileTitle = document.createElement('h3'); profileTitle.textContent = mbText('tool_memory_and_context_profiles', 'Tool, memory and context profiles'); profileCard.appendChild(profileTitle);
		const profileList = element('agent-composition-list');
		(record.tool_profiles || []).forEach((profile) => profileList.appendChild(buildItem(profile.label + ' [' + profile.id + ']', [profile.status, profile.mcp_enabled ? 'MCP' : 'internal'], (profile.tools || []).length + ' preset(s): ' + text((profile.tools || []).join(', '), 'none'))));
		if (!profileList.children.length) profileList.appendChild(element('agent-composition-item-sub', 'No tool profiles selected.'));
		const memoryProfileRecord = record.memory_profile || {};
		profileList.appendChild(buildItem(text(memoryProfileRecord.label, memoryProfileRecord.id || 'No memory profile') + (memoryProfileRecord.id ? ' [' + memoryProfileRecord.id + ']' : ''), [memoryProfileRecord.status || 'none'], (memoryProfileRecord.presets || []).length + ' conversation-memory preset(s)'));
		const contextProfileRecord = record.context_profile || {};
		profileList.appendChild(buildItem(text(contextProfileRecord.label, contextProfileRecord.id || 'No context profile') + (contextProfileRecord.id ? ' [' + contextProfileRecord.id + ']' : ''), [contextProfileRecord.status || 'none'], (contextProfileRecord.presets || []).length + ' context-contributor preset(s)'));
		profileCard.appendChild(profileList);
		const componentTitle = document.createElement('h4'); componentTitle.textContent = mbText('resolved_component_presets', 'Resolved component presets'); profileCard.appendChild(componentTitle);
		const componentList = element('agent-composition-list');
		(record.components || []).forEach((component) => {
			const details = [
				'type ' + text(component.type, 'unknown'),
				'sources ' + text((component.sources || []).join(', '), 'unknown'),
				'tools ' + text((component.tool_names || []).join(', '), 'none'),
				'runtime resources ' + text((component.memory_resources || []).join(', '), 'none'),
				component.memory_profile ? 'memory profile ' + component.memory_profile : '',
				component.context_profile ? 'context profile ' + component.context_profile : '',
				component.memory_config && Object.keys(component.memory_config).length ? 'memory config ' + JSON.stringify(component.memory_config) : ''
			].join(' · ');
			componentList.appendChild(buildItem(component.label + ' [' + component.preset_id + ']', component.effective_roles || component.roles || [], details));
		});
		if (!componentList.children.length) componentList.appendChild(element('agent-composition-item-sub', 'No component presets resolved.'));
		profileCard.appendChild(componentList);
		root.appendChild(profileCard);

		const toolsCard = element('agent-composition-card');
		const toolsTitle = document.createElement('h3'); toolsTitle.textContent = mbText('callable_capability_catalog', 'Callable capability catalog'); toolsCard.appendChild(toolsTitle);
		const toolsList = element('agent-composition-list');
		(record.tools || []).forEach((tool) => {
			const labels = [];
			if (tool.category) labels.push(tool.category);
			if (tool.mutation) labels.push('mutation');
			if (tool.requires_approval) labels.push('approval');
			if (tool.always_available) labels.push('always');
			(tool.tags || []).forEach((tag) => labels.push(tag));
			const source = text(tool.source_id || tool.source_name, 'unknown source');
			toolsList.appendChild(buildItem(tool.name, labels, source + ' · ' + text(tool.description, 'No description')));
		});
		if (!toolsList.children.length) toolsList.appendChild(element('agent-composition-item-sub', 'No callable tools resolved.'));
		toolsCard.appendChild(toolsList);
		root.appendChild(toolsCard);

		const memoryCard = element('agent-composition-card');
		const memoryTitle = document.createElement('h3'); memoryTitle.textContent = mbText('conversation_memory_context_and_capability_sources', 'Conversation memory, context and capability sources'); memoryCard.appendChild(memoryTitle);
		const memoryList = element('agent-composition-list');
		(record.memories || []).forEach((memory) => {
			const labels = ['priority ' + memory.priority, memory.preset_id || 'flow', 'configured ' + text(memory.configured_role, 'auto')].concat(memory.roles || []);
			const access = 'read ' + (memory.read_enabled ? 'on' : 'off') + ' · write ' + (memory.write_enabled ? 'on' : 'off');
			memoryList.appendChild(buildItem(memory.name + ' [' + memory.resource_id + ']', labels, memory.class + ' · ' + access));
		});
		if (!memoryList.children.length) memoryList.appendChild(element('agent-composition-item-sub', 'No conversation memory or context contributor attached.'));
		memoryCard.appendChild(memoryList);
		const sourceTitle = document.createElement('h4'); sourceTitle.textContent = mbText('configured_source_allow_list', 'Configured source allow-list'); memoryCard.appendChild(sourceTitle);
		const sources = record.capability_sources || {};
		['tools', 'providers', 'modules', 'resourceProviders', 'promptProviders'].forEach((key) => appendKeyValue(memoryCard, key, pills(sources[key] || [])));
		appendKeyValue(memoryCard, 'strict', sources.strict ? 'yes' : 'no');
		const resolved = record.discovery && record.discovery.resolved ? record.discovery.resolved : {};
		const resolvedTitle = document.createElement('h4'); resolvedTitle.textContent = mbText('resolved_runtime_sources', 'Resolved runtime sources'); memoryCard.appendChild(resolvedTitle);
		['tools', 'providers', 'modules', 'resourceProviders', 'promptProviders'].forEach((key) => appendKeyValue(memoryCard, key, pills(resolved[key] || [])));
		root.appendChild(memoryCard);

		const raw = document.createElement('details'); raw.className = 'agent-composition-card agent-composition-details';
		const rawSummary = document.createElement('summary'); rawSummary.textContent = mbText('redacted_diagnostic_json', 'Redacted diagnostic JSON'); raw.appendChild(rawSummary);
		const pre = document.createElement('pre'); pre.className = 'agent-composition-json'; pre.textContent = record.composition_json || JSON.stringify(record, null, 2); raw.appendChild(pre);
		root.appendChild(raw);
		return root;
	}
	async function init() {
		try {
			const gridModule = await importModule(GRID_JS);
			if (lifetime.signal.aborted || !root.isConnected) return;
			cellPresentation = gridModule;
			const { AjaxAdapter, FiltersPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, InfiniteScrollPlugin, ModularGrid, ResetPlugin, RowDetailPlugin, SearchPlugin } = gridModule;
			if (!AjaxAdapter || !ModularGrid) throw new Error('Required ClientStack exports are missing.');
			const profileFilterOptions = [{ value: '', label: mbText('all_orchestrators', 'All orchestrators') }].concat((ORCHESTRATOR_OPTIONS || []).map((option) => ({ value: option.id, label: option.label || option.id })));
			const adapter = new AjaxAdapter({ url: ENDPOINT, method: 'POST', fetchOptions: { signal: lifetime.signal }, rowsPath: 'data', totalPath: 'total', mapRequest(request) {
				const state = grid ? grid.getState() : {};
				return { mode: 'page', page: request.page || 1, pageSize: request.pageSize || BATCH_SIZE, search: request.search || '', sort: [{ key: request.sortKey || 'agent_id', dir: request.sortDirection || 'asc' }], filters: state.filters || {} };
			} });
			const actions = { name: 'agentCompositionActions', layoutContributions: [{
				zone: 'toolbar', order: 5, render() {
					const wrapper = element('mg-inline-buttons');
					const reload = document.createElement('button');
					reload.type = 'button';
					reload.className = 'mg-button';
					reload.textContent = MB_UI_TEXT.reload;
					reload.addEventListener('click', reloadSettings);
					wrapper.appendChild(gridModule.addControlIcon(reload, 'arrow-clockwise'));
					return wrapper;
				}
			}] };
<?php require __DIR__ . '/ProviderConfigTransfer.php'; ?>
			const { providerTransferOptions, copyProviderAction } = createConfigurationRecordTransfer(state => adapter.buildQueryObject(state.query), key => MB_UI_TEXT[key], setStatus);
			grid = new ModularGrid(root, {
			strings: mbStringSet('cs_grid_'),
				layout: { type: 'stack', children: [
					{ type: 'zone', key: 'toolbar', className: 'agent-composition-panel' },
					{ type: 'zone', key: 'filters', className: 'agent-composition-panel' },
					{ type: 'view', key: 'main', className: 'agent-composition-main mg-admin-table-view' },
					{ type: 'zone', key: 'footerInfo', className: 'agent-composition-panel' }
				] },
				adapter,
				dataMode: 'server',
				server: { searchDebounceMs: 220, watchStateKeys: ['query', 'filters'] },
				features: { paging: false },
				pageSize: BATCH_SIZE,
				sort: { key: 'agent_id', direction: 'asc' },
				plugins: [actions, SearchPlugin, FiltersPlugin, HeaderMenuPlugin, InfoPlugin, ActionStatusPlugin, ResetPlugin, RowDetailPlugin, InfiniteScrollPlugin, gridModule.SelectionPlugin, gridModule.BulkActionsPlugin, gridModule.ExportPlugin, gridModule.ColumnVisibilityPlugin, gridModule.RowActionsPlugin].filter(Boolean),
				pluginOptions: {
					...providerTransferOptions,
					search: { zone: 'toolbar', order: 10, label: mbText('search', 'Search'), placeholder: mbText('search_agents_profiles_and_status', 'Search agents, profiles and status') },
					filters: { zone: 'filters', order: 10, stateKey: 'filters', showClearButton: true, fields: [
						{ key: 'status', label: mbText('status', 'Status'), type: 'select', options: [{ value: '', label: mbText('all_states', 'All states') }, { value: 'valid', label: mbText('valid', 'Valid') }, { value: 'error', label: mbText('invalid', 'Invalid') }] },
						{ key: 'enabled', label: mbText('agent', 'Agent'), type: 'select', options: [{ value: '', label: mbText('all_agents', 'All agents') }, { value: '1', label: mbText('enabled', 'Enabled') }, { value: '0', label: mbText('disabled', 'Disabled') }] },
						{ key: 'orchestrator_profile', label: mbText('orchestrator', 'Orchestrator'), type: 'select', options: profileFilterOptions }
					] },
					reset: { zone: 'toolbar', order: 20, label: mbText('reset', 'Reset'), sections: ['query', 'filters', 'columns', 'detailView', 'selection'] },
					info: { zone: 'footerInfo', order: 10, displayMode: 'loaded' }, actionStatus: { zone: 'footerInfo', element: statusElement },
					columnVisibility: { zone: '' },
					rowActions: { headerMenu: { enabled: true, items: [{ type: 'columnVisibility', label: MB_UI_TEXT.cs_grid_columns, showReset: true, resetLabel: MB_UI_TEXT.cs_grid_resetColumns }] }, items: [copyProviderAction] },
					rowDetail: { rowIdKey: 'agent_id', clearOnDataReload: true, asyncDetail: {
						load(context) { return postJson({ mode: 'record', id: context.row.agent_id }).then((response) => { if (!response.ok) throw new Error(response.error); return response.record; }); },
						renderLoading() { return element('agent-composition-panel', 'Resolving effective composition...'); },
						renderError(context) { return buildAlert('error', text(context.error)); },
						render(context) { return renderDetail(context); }
					} },
					infiniteScroll: { threshold: 180, pageSize: BATCH_SIZE, containerSelector: '.mg-table-scroll' }
				},
				columns: [
					{ key: 'agent_id', label: mbText('agent', 'Agent'), width: 300, render: renderAgent },
					{ key: 'status', label: mbText('configuration_state', 'Configuration state'), width: 430, render: renderState },
					{ key: 'orchestrator_profile', label: mbText('profiles', 'Profiles'), width: 420, render: renderProfiles },
					{ key: 'chatmodel', label: mbText('chat_model', 'Chat model'), width: 260, render: renderChatModel }
				]
			});
			await grid.init();
			setStatus(mbText('initialized_expand_an_agent_row_to_resolve_its_effective_composition', 'Initialized. Expand an agent row to resolve its effective composition.'));
		}
		catch (error) {
			if (grid) {
				grid.destroy();
				grid = null;
			}
			if (lifetime.signal.aborted || !root.isConnected) return;
			root.replaceChildren(buildAlert('error', error.message || String(error)));
			setStatus(mbText('initialization_failed', 'Initialization failed.'));
		}
	}
	init();
})();
</script>

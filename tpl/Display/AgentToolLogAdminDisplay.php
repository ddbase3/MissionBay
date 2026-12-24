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
$rootId = 'agent-tool-log-' . bin2hex(random_bytes(8));

$modularGridCssUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/styles/modulargrid.css');
$modularGridJsUrl = (string) $resolve('plugin/ClientStack/assets/modulargrid/index.js');
$chronoPickerCssUrl = (string) $resolve('plugin/ClientStack/assets/chronopicker/styles/chronopicker.css');
$chronoPickerJsUrl = (string) $resolve('plugin/ClientStack/assets/chronopicker/index.js');
$jsonLensCssUrl = (string) $resolve('plugin/ClientStack/assets/jsonlens/styles/jsonlens.css');
$jsonLensJsUrl = (string) $resolve('plugin/ClientStack/assets/jsonlens/index.js');
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($modularGridCssUrl, ENT_QUOTES); ?>" />
<link rel="stylesheet" href="<?php echo htmlspecialchars($chronoPickerCssUrl, ENT_QUOTES); ?>" />
<link rel="stylesheet" href="<?php echo htmlspecialchars($jsonLensCssUrl, ENT_QUOTES); ?>" />

<style>
	.agent-tool-log-detail {
		min-width: 0;
	}

	.agent-tool-log-detail .mg-row-detail-structured-header {
		display: flex;
		align-items: flex-start;
		justify-content: space-between;
		gap: 12px;
		min-width: 0;
	}

	.agent-tool-log-detail .mg-row-detail-badges {
		margin: 8px 0 12px 0;
		padding: 2px 0;
	}

	.agent-tool-log-detail-header-text {
		display: grid;
		gap: 2px;
		min-width: 0;
	}

	.agent-tool-log-detail-header-actions {
		display: inline-flex;
		align-items: flex-start;
		justify-content: flex-end;
		gap: 6px;
		flex: 0 0 auto;
	}

	.agent-tool-log-button {
		appearance: none;
		border: 1px solid #cfcfcf;
		border-radius: 4px;
		background: #fff;
		color: #222;
		cursor: pointer;
		font: inherit;
		font-size: 12px;
		line-height: 1.3;
		padding: 4px 8px;
		white-space: nowrap;
	}

	.agent-tool-log-button:hover {
		background: #f5f5f5;
	}

	.agent-tool-log-button:focus-visible {
		outline: 2px solid #86a8cf;
		outline-offset: 2px;
	}

	.mg-row-detail:fullscreen,
	.mg-row-detail:-webkit-full-screen {
		display: block;
		align-items: flex-start;
		justify-content: flex-start;
		width: auto;
		height: auto;
		min-height: 100vh;
		padding: 16px;
		background: #fff;
		overflow: auto;
	}

	.mg-row-detail:fullscreen .agent-tool-log-detail,
	.mg-row-detail:-webkit-full-screen .agent-tool-log-detail {
		display: block;
		align-items: flex-start;
		justify-content: flex-start;
		width: auto;
		height: auto;
		min-height: 0;
	}

	.agent-tool-log-detail-layout {
		display: grid;
		grid-template-columns: minmax(260px, 420px) minmax(360px, 1fr);
		align-items: start;
		gap: 16px;
		min-width: 0;
	}

	.agent-tool-log-detail-left,
	.agent-tool-log-detail-right,
	.agent-tool-log-json-column {
		display: grid;
		align-content: start;
		align-items: start;
		gap: 12px;
		min-width: 0;
	}

	.agent-tool-log-detail .mg-row-detail-section,
	.agent-tool-log-detail .mg-row-detail-fields,
	.agent-tool-log-detail .mg-row-detail-fields-item,
	.agent-tool-log-json-block {
		align-self: start;
		min-width: 0;
	}

	.agent-tool-log-detail .mg-row-detail-fields-item {
		align-items: flex-start !important;
	}

	.agent-tool-log-detail .mg-row-detail-fields-label,
	.agent-tool-log-detail .mg-row-detail-fields-value {
		align-self: flex-start !important;
		vertical-align: top !important;
	}

	.agent-tool-log-detail .mg-row-detail-fields-value {
		min-width: 0;
		width: 100%;
	}

	.agent-tool-log-json-block {
		display: grid;
		gap: 6px;
	}

	.agent-tool-log-json-title {
		color: #546274;
		font-size: 12px;
		font-weight: 600;
		letter-spacing: 0.03em;
		line-height: 1.2;
		text-transform: uppercase;
	}

	.agent-tool-log-jsonlens,
	.agent-tool-log-json-fallback {
		align-self: start;
		display: block;
		min-width: 0;
		width: 100%;
	}

	.agent-tool-log-jsonlens .jl-root {
		width: 100%;
	}

	.agent-tool-log-jsonlens .jl-body {
		max-height: 520px;
	}

	.agent-tool-log-json-fallback {
		margin: 0;
		padding: 10px 12px;
		border: 1px solid #e2e2e2;
		border-radius: 4px;
		background: #fafafa;
		font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
		font-size: 12px;
		line-height: 1.45;
		white-space: pre-wrap;
		word-break: break-word;
	}

	.agent-tool-log-cell-stack {
		display: grid;
		gap: 2px;
	}

	.agent-tool-log-cell-main {
		font-weight: 600;
		color: #222;
	}

	.agent-tool-log-cell-sub {
		font-size: 12px;
		color: #666;
	}

	.agent-tool-log-pill-row {
		display: flex;
		flex-wrap: wrap;
		gap: 4px;
		align-items: center;
	}








	.agent-tool-log-detail-status {
		font-size: 13px;
		color: #5a6980;
	}

	.agent-tool-log-detail-status-error {
		color: #8a1f1f;
	}

	.agent-tool-log-grid .mg-row-detail pre,
	.agent-tool-log-grid .mg-row-detail-value,
	.agent-tool-log-grid .mg-row-detail-field-value {
		white-space: pre-wrap;
		word-break: break-word;
		font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
		font-size: 12px;
	}

	.agent-tool-log-group-detail {
		display: grid;
		gap: 10px;
	}

	.agent-tool-log-group-detail-header {
		display: flex;
		align-items: flex-start;
		justify-content: space-between;
		gap: 12px;
	}

	.agent-tool-log-group-detail-title {
		font-size: 15px;
		font-weight: 600;
		color: #1f2c3c;
	}

	.agent-tool-log-group-detail-subtitle {
		font-size: 12px;
		color: #5f6d7e;
	}

	.agent-tool-log-child-table-scroll {
		overflow-x: auto;
		border: 1px solid #dce4ed;
		border-radius: 6px;
		background: rgba(255, 255, 255, 0.82);
	}

	.agent-tool-log-child-table {
		width: 100%;
		min-width: 900px;
		border-collapse: collapse;
	}

	.agent-tool-log-child-table th,
	.agent-tool-log-child-table td {
		padding: 7px 10px;
		border-bottom: 1px solid #e3e8ef;
		text-align: left;
		vertical-align: top;
		font-size: 12px;
	}

	.agent-tool-log-child-table th {
		background: #f7f9fc;
		font-weight: 600;
		color: #425466;
		white-space: nowrap;
	}

	.agent-tool-log-child-table tbody tr:nth-child(even) {
		background: rgba(248, 250, 253, 0.8);
	}

	.agent-tool-log-child-table-empty {
		text-align: center;
		color: #667587;
	}

	.agent-tool-log-grid .mg-compact-filter-picker .mg-select {
		min-width: 170px;
	}

	@media (max-width: 980px) {
		.agent-tool-log-detail-layout {
			grid-template-columns: minmax(0, 1fr);
		}
	}

</style>

<div id="<?php echo htmlspecialchars($rootId, ENT_QUOTES); ?>" class="agent-tool-log-shell">
	<h3><?php echo $mbTextEsc('agent_tool_log', 'Agent tool log'); ?></h3>
	<p>
		<?php echo $mbTextEsc('server_side_modulargrid_view_over', 'Server-side ModularGrid view over'); ?> <code>base3_missionbay_tooluse</code>.
		<?php echo $mbTextEsc('use_search_filters_grouping_and_clipboard_actions_to_inspect_copy_and_share_tool_call_traces', 'Use search, filters, grouping and clipboard actions to inspect, copy and share tool-call traces.'); ?>
	</p>

	<div class="agent-tool-log-grid">
		<div data-tool-log-grid></div>
		<div data-tool-log-output class="agent-tool-log-output mg-action-status" role="status"></div>
	</div>
</div>

<script>
(async function() {
	const root = document.getElementById(<?php echo json_encode($rootId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>);
	if (!root || !root.isConnected || root.dataset.ready === '1') return;
	root.dataset.ready = '1';
	const lifetime = new AbortController();
	const chronoPickerBindings = new Map();
	let grid = null;
	let destroyed = false;
	let disposePickers = () => {};
	const isLive = () => !destroyed && root.isConnected;
	function destroy() {
		if (destroyed) return;
		destroyed = true;
		lifetime.abort();
		observer.disconnect();
		window.removeEventListener('pagehide', destroy);
		disposePickers();
		if (grid) grid.destroy();
		grid = null;
	}
	const observer = new MutationObserver(() => { if (!root.isConnected) destroy(); });
	observer.observe(document.documentElement, { childList: true, subtree: true });
	window.addEventListener('pagehide', destroy);

	const MB_UI_TEXT = <?php echo json_encode($mbUiText, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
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

	try {
	const modularGridModule = await import(new URL(<?php echo json_encode($modularGridJsUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, document.baseURI).href);
	if (!isLive()) return;

	const {
		AjaxAdapter,
		BulkActionsPlugin,
		ExportPlugin,
		ColumnVisibilityPlugin,
		CompactFiltersPlugin,
		GroupingPlugin,
		HeaderMenuPlugin,
		InfoPlugin,
		ActionStatusPlugin,
		InfiniteScrollPlugin,
		ModularGrid,
		ResetPlugin,
		RowActionsPlugin,
		RowDetailPlugin,
		SearchPlugin,
		SelectionPlugin,
		SessionStoragePlugin
	} = modularGridModule;

	const chronoPickerModule = await import(new URL(<?php echo json_encode($chronoPickerJsUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, document.baseURI).href);
	if (!isLive()) return;

	const {
		ChronoPicker,
		DatePickerPlugin,
		DateTimePlugin,
		KeyboardPlugin
	} = chronoPickerModule;

	const jsonLensModule = await import(new URL(<?php echo json_encode($jsonLensJsUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, document.baseURI).href);
	if (!isLive()) return;

	const {
		JsonLens,
		TreeViewPlugin,
		SyntaxHighlightPlugin,
		ClipboardPlugin,
		SearchPlugin: JsonLensSearchPlugin,
		PathPlugin,
		RawViewPlugin
	} = jsonLensModule;

	const ENDPOINT_URL = <?php echo json_encode((string) $this->_['service'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GRID_SELECTOR = '[data-tool-log-grid]';
	const LOG_SELECTOR = '[data-tool-log-output]';
	const EXPORT_OPTIONS = <?php echo json_encode($this->_['exportOptions'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const CAN_COPY_LOG = EXPORT_OPTIONS.exporters.some(item => item.name === 'jsonreportexporter');
	const TOOL_OPTIONS = <?php echo json_encode($this->_['toolOptions'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const STATUS_OPTIONS = <?php echo json_encode($this->_['statusOptions'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const GROUP_FIELD_OPTIONS = <?php echo json_encode($this->_['groupOptions'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
	const BATCH_SIZE = 50;
	const JSON_DETAIL_LABELS = new Set(['Arguments JSON', 'Result JSON', mbText('meta_json', 'Meta JSON')]);
	const GROUP_METRIC_SORT_KEYS = new Set([
		'group_count',
		'group_last_created',
		'group_last_changed',
		'group_finished_count',
		'group_error_count',
		'group_duration_sum',
		'group_tools_preview',
		'group_users_preview',
		'group_anchor_id'
	]);
	const GROUP_NORMAL_SORT_KEYS = new Set([
		'id',
		'created_at',
		'updated_at',
		'finished_at',
		'duration_seconds'
	]);
	const NORMAL_SORT_FALLBACK = {
		key: 'created_at',
		direction: 'desc',
		type: 'datetime'
	};
	const FILTER_FIELDS = [
		{
			key: 'tool_name',
			label: mbText('tool', 'Tool'),
			type: 'select',
			defaultValue: '',
			visibility: 'always',
			options: TOOL_OPTIONS
		},
		{
			key: 'user',
			label: mbText('user', 'User'),
			type: 'text',
			defaultValue: '',
			visibility: 'always',
			placeholder: mbText('user_id_or_login', 'User id or login'),
			width: 160
		},
		{
			key: 'status',
			label: mbText('status', 'Status'),
			type: 'select',
			defaultValue: '',
			visibility: 'optional',
			options: STATUS_OPTIONS
		},
		{
			key: 'turn_id',
			label: mbText('turn', 'Turn'),
			type: 'text',
			defaultValue: '',
			visibility: 'optional',
			placeholder: mbText('turn_id', 'Turn id'),
			width: 190
		},
		{
			key: 'chatbot_key',
			label: mbText('chatbot', 'Chatbot'),
			type: 'text',
			defaultValue: '',
			visibility: 'optional',
			placeholder: mbText('chatbot_key', 'Chatbot key'),
			width: 190
		},
		{
			key: 'config_name',
			label: mbText('config', 'Config'),
			type: 'text',
			defaultValue: '',
			visibility: 'optional',
			placeholder: mbText('config_name', 'Config name'),
			width: 180
		},
		{
			key: 'node_id',
			label: mbText('node', 'Node'),
			type: 'text',
			defaultValue: '',
			visibility: 'optional',
			placeholder: mbText('node_id', 'Node id'),
			width: 140
		},
		{
			key: 'created_from',
			label: mbText('created_from', 'Created from'),
			type: 'custom',
			defaultValue: '',
			visibility: 'optional',
			placeholder: 'YYYY-MM-DD or YYYY-MM-DD HH:MM',
			width: 190,
			renderControl: renderChronoFilterControl
		},
		{
			key: 'created_to',
			label: mbText('created_to', 'Created to'),
			type: 'custom',
			defaultValue: '',
			visibility: 'optional',
			placeholder: 'YYYY-MM-DD or YYYY-MM-DD HH:MM',
			width: 190,
			renderControl: renderChronoFilterControl
		}
	];
	

	const SORT_TYPES = {
		id: 'int',
		turn_id: 'string',
		tool_name: 'string',
		label: 'string',
		node_id: 'string',
		call_id: 'string',
		call_index: 'int',
		iteration: 'int',
		status: 'string',
		chatbot_key: 'string',
		config_group: 'string',
		config_name: 'string',
		user_id: 'int',
		user_login: 'string',
		created_at: 'datetime',
		updated_at: 'datetime',
		finished_at: 'datetime',
		duration_seconds: 'int',
		group_count: 'int',
		group_last_created: 'datetime',
		group_last_changed: 'datetime',
		group_finished_count: 'int',
		group_error_count: 'int',
		group_duration_sum: 'int',
		group_tools_preview: 'string',
		group_users_preview: 'string',
		group_anchor_id: 'int'
	};

	const layout = {
		type: 'stack',
		className: 'mg-layout-root',
		children: [
			{
				type: 'zone',
				key: 'toolbar',
				className: 'agent-tool-log-panel agent-tool-log-panel--main'
			},
			{
				type: 'zone',
				key: 'filters',
				className: 'agent-tool-log-panel agent-tool-log-panel--filters'
			},
			{
				type: 'view',
				key: 'main',
				className: 'mg-admin-table-view'
			},
			{
				type: 'zone',
				key: 'footerInfo',
				className: 'agent-tool-log-panel agent-tool-log-panel--status'
			}
		]
	};

	function setLog(message) {
		if (!isLive()) return;
		const logElement = root.querySelector(LOG_SELECTOR);

		if (!logElement) {
			return;
		}

		logElement.replaceChildren();

		const label = document.createElement('strong');
		label.textContent = mbText('last_action', 'Last action:');

		logElement.appendChild(label);
		logElement.appendChild(document.createTextNode(' ' + getText(message, 'None')));
	}

	function isEmptyValue(value) {
		return value === null || value === undefined || value === '';
	}

	function getText(value, placeholder = '-') {
		if (isEmptyValue(value)) {
			return placeholder;
		}

		return String(value);
	}

	function getGroupFieldLabel(key) {
		const found = GROUP_FIELD_OPTIONS.find((option) => option.key === key);
		return found ? found.label : key;
	}

	function normalizeGroupFields(fields) {
		const allowedKeys = new Set(GROUP_FIELD_OPTIONS.map((option) => option.key));
		const normalized = [];
		const used = new Set();

		(fields || []).forEach((field) => {
			const key = String(field || '').trim();

			if (!key || !allowedKeys.has(key) || used.has(key)) {
				return;
			}

			used.add(key);
			normalized.push(key);
		});

		return normalized;
	}

	function getGroupFields() {
		if (!grid) {
			return [];
		}

		const fields = grid.getState().toolLogGrouping?.fields;

		return normalizeGroupFields(fields);
	}

	function buildGroupPayload(fields) {
		return normalizeGroupFields(fields).map((key) => {
			return {
				key,
				dir: 'asc'
			};
		});
	}

	function resolveSortForRequest(request) {
		const activeGroupFields = getGroupFields();
		const hasGrouping = activeGroupFields.length > 0;
		let sortKey = request.sortKey || NORMAL_SORT_FALLBACK.key;
		let sortDirection = request.sortDirection || NORMAL_SORT_FALLBACK.direction;

		if (hasGrouping) {
			const allowedGroupedSorts = new Set([
				...activeGroupFields,
				...GROUP_METRIC_SORT_KEYS,
				...GROUP_NORMAL_SORT_KEYS
			]);

			if (!allowedGroupedSorts.has(sortKey)) {
				sortKey = activeGroupFields[0];
				sortDirection = 'asc';
			}
		} else if (GROUP_METRIC_SORT_KEYS.has(sortKey)) {
			sortKey = NORMAL_SORT_FALLBACK.key;
			sortDirection = NORMAL_SORT_FALLBACK.direction;
		}

		return {
			key: sortKey,
			direction: sortDirection,
			type: SORT_TYPES[sortKey] || 'string'
		};
	}

	function formatDateTime(value) {
		if (!value) {
			return '-';
		}

		const raw = String(value).trim();
		const normalized = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(raw)
			? raw.replace(' ', 'T')
			: raw.replace(' ', 'T') + 'Z';
		const date = new Date(normalized);

		if (Number.isNaN(date.getTime())) {
			return String(value);
		}

		return new Intl.DateTimeFormat(undefined, {
			year: 'numeric',
			month: '2-digit',
			day: '2-digit',
			hour: '2-digit',
			minute: '2-digit',
			second: '2-digit'
		}).format(date);
	}

	function formatDuration(value) {
		if (value === null || value === undefined || value === '') {
			return '-';
		}

		const seconds = Number(value);

		if (Number.isNaN(seconds)) {
			return String(value);
		}

		return String(seconds) + ' s';
	}

	function formatNumber(value) {
		if (value === null || value === undefined || value === '') {
			return '-';
		}

		const number = Number(value);

		if (Number.isNaN(number)) {
			return String(value);
		}

		return new Intl.NumberFormat(undefined).format(number);
	}

	function normalizeLocalFilterDateTime(value, isUpperBound) {
		const raw = String(value || '').trim();
		if (!raw) {
			return '';
		}

		let match = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
		let date = null;

		if (match) {
			date = new Date(
				Number(match[1]),
				Number(match[2]) - 1,
				Number(match[3]),
				isUpperBound ? 23 : 0,
				isUpperBound ? 59 : 0,
				isUpperBound ? 59 : 0
			);
		} else {
			match = raw.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/);
			if (match) {
				date = new Date(
					Number(match[1]),
					Number(match[2]) - 1,
					Number(match[3]),
					Number(match[4]),
					Number(match[5]),
					Number(match[6] || 0)
				);
			} else {
				date = new Date(raw);
			}
		}

		if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
			return raw;
		}

		return date.toISOString().slice(0, 19).replace('T', ' ');
	}

	function buildFilterPayload(filters) {
		const result = {};

		Object.entries(filters || {}).forEach(([key, value]) => {
			if (value === '' || value === null || value === undefined) {
				return;
			}

			if (key === 'created_from' || key === 'created_to') {
				result[key] = normalizeLocalFilterDateTime(value, key === 'created_to');
				return;
			}

			result[key] = value;
		});

		return result;
	}

	function buildCurrentServerContext() {
		const state = grid ? grid.getState() : {};

		return {
			search: state.query?.search || '',
			filters: buildFilterPayload(state.filters || {}),
			group: buildGroupPayload(getGroupFields())
		};
	}

	function renderCreatedAt(value, row) {
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-cell-stack';

		if (row.is_group_row === true) {
			const main = document.createElement('div');
			main.className = 'agent-tool-log-cell-main';
			main.textContent = formatDateTime(row.group_last_created);

			const sub = document.createElement('div');
			sub.className = 'agent-tool-log-cell-sub';
			sub.textContent = formatNumber(row.group_count) + ' entries · last change ' + formatDateTime(row.group_last_changed);

			wrapper.appendChild(main);
			wrapper.appendChild(sub);

			return wrapper;
		}

		const main = document.createElement('div');
		main.className = 'agent-tool-log-cell-main';
		main.appendChild(modularGridModule.createCellLabel(formatDateTime(row.created_at), { icon: 'clock' }));

		const sub = document.createElement('div');
		sub.className = 'agent-tool-log-cell-sub';
		sub.textContent = mbText('finished_at_duration', 'Finished {finished} | {duration}', {finished:getText(formatDateTime(row.finished_at)),duration:formatDuration(row.duration_seconds)});

		wrapper.appendChild(main);
		wrapper.appendChild(sub);

		return wrapper;
	}

	function renderTurn(value, row) {
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-cell-stack';

		if (row.is_group_row === true) {
			const main = document.createElement('div');
			main.className = 'agent-tool-log-cell-main';
			main.textContent = getText(row.group_title, 'Grouped entries');

			const sub = document.createElement('div');
			sub.className = 'agent-tool-log-cell-sub';
			sub.textContent = Array.isArray(row.group_labels) ? row.group_labels.join(' · ') : '';

			wrapper.appendChild(main);
			wrapper.appendChild(sub);

			return wrapper;
		}

		const main = document.createElement('div');
		main.className = 'agent-tool-log-cell-main';
		main.textContent = getText(row.turn_id);

		const sub = document.createElement('div');
		sub.className = 'agent-tool-log-cell-sub';
		sub.textContent = mbText('call', 'Call #') + getText(row.call_index, '0') + ' · ID ' + getText(row.id, '0');

		wrapper.appendChild(main);
		wrapper.appendChild(sub);

		return wrapper;
	}

	function renderTool(value, row) {
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-cell-stack';

		if (row.is_group_row === true) {
			const main = document.createElement('div');
			main.className = 'agent-tool-log-cell-main';
			main.textContent = getText(row.group_tools_preview, row.tool_name || 'Grouped tools');

			const sub = document.createElement('div');
			sub.className = 'agent-tool-log-cell-sub';
			sub.textContent = formatNumber(row.group_finished_count) + ' finished · ' + mbText('group_errors', 'Group errors') + ': ' + formatNumber(row.group_error_count);

			wrapper.appendChild(main);
			wrapper.appendChild(sub);

			return wrapper;
		}

		const main = document.createElement('div');
		main.className = 'agent-tool-log-cell-main';
		main.textContent = getText(row.tool_name);

		const sub = document.createElement('div');
		sub.className = 'agent-tool-log-cell-sub';
		sub.textContent = getText(row.label);

		wrapper.appendChild(main);
		wrapper.appendChild(sub);

		return wrapper;
	}

	function renderStatus(value, row) {
		const wrapper = document.createElement('div');
		wrapper.className = 'mg-cell-pills';
		const { createCellPill, createStatusPill } = modularGridModule;
	
		if (row.is_group_row === true) {
			wrapper.append(
				createCellPill(mbText('group_count', 'Group count') + ': ' + formatNumber(row.group_count)),
				createCellPill(mbText('group_errors', 'Group errors') + ': ' + formatNumber(row.group_error_count), { tone: Number(row.group_error_count) > 0 ? 'danger' : 'category' }),
				createCellPill(mbText('group_finished', 'Group finished') + ': ' + formatNumber(row.group_finished_count), { tone: 'success' })
			);
			return wrapper;
		}
	
		wrapper.append(
			createStatusPill(getText(row.status), row.status),
			createCellPill(mbText('iteration_value', 'Iteration {iteration}', {iteration:getText(row.iteration, '0')}))
		);
		if (row.error_type) wrapper.appendChild(createCellPill(row.error_type, { tone: 'danger' }));
		return wrapper;
	}

	function renderContext(value, row) {
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-cell-stack';

		const main = document.createElement('div');
		main.className = 'agent-tool-log-cell-main';
		main.textContent = row.is_group_row === true
			? getText(row.chatbot_key || row.config_name || row.group_title)
			: getText(row.chatbot_key);

		const sub = document.createElement('div');
		sub.className = 'agent-tool-log-cell-sub';
		sub.textContent = row.is_group_row === true
			? getText(row.group_users_preview, 'Grouped users')
			: getText(row.user_login, 'unknown_user') + ' · #' + getText(row.user_id, '0');

		wrapper.appendChild(main);
		wrapper.appendChild(sub);

		return wrapper;
	}

	function renderNodeCall(value, row) {
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-cell-stack';

		if (row.is_group_row === true) {
			const main = document.createElement('div');
			main.className = 'agent-tool-log-cell-main';
			main.textContent = mbText('group', 'Group');

			const sub = document.createElement('div');
			sub.className = 'agent-tool-log-cell-sub';
			sub.textContent = mbText('anchor_row', 'Anchor row #') + getText(row.group_anchor_id, '0');

			wrapper.appendChild(main);
			wrapper.appendChild(sub);

			return wrapper;
		}

		const main = document.createElement('div');
		main.className = 'agent-tool-log-cell-main';
		main.textContent = getText(row.node_id);

		const sub = document.createElement('div');
		sub.className = 'agent-tool-log-cell-sub';
		sub.textContent = getText(row.call_id);

		wrapper.appendChild(main);
		wrapper.appendChild(sub);

		return wrapper;
	}

	async function postJson(payload) {
		if (!isLive()) throw new DOMException('Aborted', 'AbortError');
		const response = await fetch(ENDPOINT_URL, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
			credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal,
			body: JSON.stringify(payload)
		});

		if (!response.ok) {
			throw new Error('Request failed with status ' + String(response.status));
		}

		const json = await response.json();
		if (!isLive()) throw new DOMException('Aborted', 'AbortError');
		return json;
	}

	function getLogEntryId(context) {
		if (context && typeof context === 'object') {
			if (context.row && context.row.id !== null && context.row.id !== undefined && context.row.id !== '') {
				return context.row.id;
			}

			if (context.rowId !== null && context.rowId !== undefined && context.rowId !== '') {
				return context.rowId;
			}

			if (context.id !== null && context.id !== undefined && context.id !== '') {
				return context.id;
			}
		}

		if (context !== null && context !== undefined && context !== '') {
			return context;
		}

		return null;
	}

	async function loadRemoteDetail(context) {
		const row = context && context.row ? context.row : null;

		if (row && row.is_group_row === true) {
			const serverContext = buildCurrentServerContext();
			const response = await postJson({
				mode: 'grouped-detail',
				search: serverContext.search,
				filters: serverContext.filters,
				group: serverContext.group,
				groupValues: row.group_values || {}
			});

			if (!response || !response.found || !response.detail) {
				throw new Error('No grouped detail data returned for ' + getText(row.group_title, row.id));
			}

			return response.detail;
		}

		const id = getLogEntryId(context);

		if (id === null) {
			throw new Error('Missing log entry id for detail request.');
		}

		const response = await postJson({
			mode: 'detail',
			id
		});

		if (!response || !response.found || !response.detail) {
			throw new Error('No detail data returned for log entry ' + getText(id));
		}

		return response.detail;
	}

	function createDetailLoadingPlaceholder(context) {
		const row = context && context.row ? context.row : null;
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-detail-status';

		if (row && row.is_group_row === true) {
			wrapper.textContent = mbText('loading_grouped_entries', 'Loading grouped entries for {group}...', {group:getText(row.group_title, row.id)});
			return wrapper;
		}

		wrapper.textContent = mbText('loading_detail_for_log_entry', 'Loading detail for log entry #') + getText(getLogEntryId(context)) + '...';

		return wrapper;
	}

	function createDetailErrorPlaceholder(context, error) {
		const row = context && context.row ? context.row : null;
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-detail-status agent-tool-log-detail-status-error';

		if (row && row.is_group_row === true) {
			wrapper.textContent = mbText('failed_to_load_grouped_entries', 'Failed to load grouped entries for {group}: {error}', {group:getText(row.group_title, row.id),error:getText(error, mbText('unknown_error', 'Unknown error'))});
			return wrapper;
		}

		wrapper.textContent = mbText('failed_to_load_detail_for_log_entry', 'Failed to load detail for log entry #') + getText(getLogEntryId(context)) + ': ' + getText(error, 'Unknown error');

		return wrapper;
	}

	function appendSafeContent(parent, content) {
		if (content === null || content === undefined || content === '') {
			parent.textContent = '-';
			return;
		}

		if (content instanceof Node) {
			parent.appendChild(content);
			return;
		}

		parent.textContent = String(content);
	}

	function createElement(className, text = null) {
		const element = document.createElement('div');
		element.className = className;

		if (text !== null && text !== undefined) {
			element.textContent = String(text);
		}

		return element;
	}

	function renderDetailBadges(badges) {
		if (!Array.isArray(badges) || badges.length === 0) {
			return null;
		}

		const wrapper = createElement('mg-row-detail-badges');

		badges.forEach((badge) => {
			if (badge === null || badge === undefined || badge === '') {
				return;
			}

			const item = document.createElement('span');
			item.className = 'mg-row-detail-badge';
			item.textContent = String(badge);
			wrapper.appendChild(item);
		});

		return wrapper.childNodes.length > 0 ? wrapper : null;
	}

	function createDetailSection(title, content) {
		if (!content) {
			return null;
		}

		const section = createElement('mg-row-detail-section');
		const header = createElement('mg-row-detail-section-header');
		const sectionTitle = createElement('mg-row-detail-section-title', title);

		header.appendChild(sectionTitle);
		section.appendChild(header);
		section.appendChild(content);

		return section;
	}

	function isJsonLensSection(row) {
		return !!row && typeof row === 'object' && JSON_DETAIL_LABELS.has(String(row.label || row.key || ''));
	}

	function createJsonLensValue(row) {
		if (typeof row.value === 'string' && typeof JsonLens.canParse === 'function' && JsonLens.canParse(row.value)) {
			try {
				const element = JsonLens.createElement({
					strings: mbStringSet('cs_json_'),
					value: row.value,
					mode: 'tree',
					indent: 2,
					collapsedDepth: 2,
					showToolbar: true,
					plugins: [
						TreeViewPlugin,
						SyntaxHighlightPlugin,
						ClipboardPlugin,
						JsonLensSearchPlugin,
						PathPlugin,
						RawViewPlugin
					]
				});

				if (element instanceof Node) {
					const wrapper = createElement('agent-tool-log-jsonlens');
					wrapper.appendChild(element);
					return wrapper;
				}
			} catch (error) {
				const fallback = createElement('agent-tool-log-detail-status agent-tool-log-detail-status-error');
				fallback.textContent = mbText('could_not_render_json', 'Could not render JSON: {error}', {error:getText(error && error.message, String(error))});
				return fallback;
			}
		}

		const fallback = document.createElement('pre');
		fallback.className = 'agent-tool-log-json-fallback';
		fallback.textContent = getText(row && row.value);

		return fallback;
	}

	function renderDetailFieldValue(row) {
		return document.createTextNode(getText(row && row.value));
	}

	function renderDetailFieldRows(rows, className) {
		if (!Array.isArray(rows) || rows.length === 0) {
			return null;
		}

		const wrapper = createElement(className);

		rows.forEach((row) => {
			if (!row || typeof row !== 'object') {
				return;
			}

			const item = createElement(className + '-item');
			const label = createElement(className + '-label', row.label || row.key || 'Value');
			const value = createElement(className + '-value');

			appendSafeContent(value, renderDetailFieldValue(row));
			item.appendChild(label);
			item.appendChild(value);
			wrapper.appendChild(item);
		});

		return wrapper.childNodes.length > 0 ? wrapper : null;
	}

	function renderJsonDetailBlocks(rows) {
		if (!Array.isArray(rows) || rows.length === 0) {
			return null;
		}

		const column = createElement('agent-tool-log-json-column');

		rows.forEach((row) => {
			if (!row || typeof row !== 'object') {
				return;
			}

			const block = createElement('agent-tool-log-json-block');
			const title = createElement('agent-tool-log-json-title', row.label || row.key || 'JSON');

			block.appendChild(title);
			block.appendChild(createJsonLensValue(row));
			column.appendChild(block);
		});

		return column.childNodes.length > 0 ? column : null;
	}

	function getFullscreenTarget(source) {
		if (source instanceof HTMLElement) {
			return source.closest('.mg-row-detail') || source.closest('.agent-tool-log-detail') || source;
		}

		return null;
	}

	async function toggleDetailFullscreen(source) {
		const target = getFullscreenTarget(source);

		if (!target) {
			setLog(mbText('fullscreen_target_not_found', 'Fullscreen target not found.'));
			return;
		}

		try {
			if (document.fullscreenElement === target) {
				await document.exitFullscreen();
				return;
			}

			if (document.fullscreenElement && document.fullscreenElement !== target) {
				await document.exitFullscreen();
			}

			if (typeof target.requestFullscreen === 'function') {
				await target.requestFullscreen();
				setLog(mbText('opened_log_detail_in_fullscreen', 'Opened log detail in fullscreen.'));
				return;
			}

			setLog(mbText('fullscreen_api_is_not_supported_by_this_browser', 'Fullscreen API is not supported by this browser.'));
		} catch (error) {
			setLog(mbText('could_not_open_fullscreen_prefix', 'Could not open fullscreen: ') + getText(error && error.message, String(error)));
		}
	}

	function createButton(label, onClick) {
		const button = document.createElement('button');

		button.type = 'button';
		button.className = 'agent-tool-log-button';
		button.textContent = label;
		button.addEventListener('click', (event) => {
			event.preventDefault();
			event.stopPropagation();
			onClick(button);
		});

		return button;
	}

	function renderToolLogDetail(context) {
		const payload = context && context.payload ? context.payload : null;

		if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
			return document.createTextNode(getText(payload));
		}

		if (payload.kind === 'grouped-child-table') {
			return renderGroupChildTable(context);
		}

		const wrapper = createElement('mg-row-detail-structured agent-tool-log-detail');
		const layout = createElement('agent-tool-log-detail-layout');
		const leftColumn = createElement('agent-tool-log-detail-left');
		const rightColumn = createElement('agent-tool-log-detail-right');
		const header = createElement('mg-row-detail-structured-header');
		const headerText = createElement('agent-tool-log-detail-header-text');
		const headerActions = createElement('agent-tool-log-detail-header-actions');

		if (payload.headline) {
			headerText.appendChild(createElement('mg-row-detail-structured-title', payload.headline));
		}

		if (payload.summary) {
			headerText.appendChild(createElement('mg-row-detail-structured-summary', payload.summary));
		}

		if (CAN_COPY_LOG) headerActions.appendChild(createButton(MB_UI_TEXT.copy_record, () => copySingleLogEntry(payload.record || context.row)));
		headerActions.appendChild(createButton(mbText('fullscreen', 'Fullscreen'), (button) => toggleDetailFullscreen(button)));
		header.appendChild(headerText);
		header.appendChild(headerActions);
		leftColumn.appendChild(header);

		const badges = renderDetailBadges(payload.badges || []);
		if (badges) {
			leftColumn.appendChild(badges);
		}

		const sectionRows = Array.isArray(payload.sections) ? payload.sections : [];
		const scalarRows = sectionRows.filter((row) => !isJsonLensSection(row));
		const jsonRows = sectionRows.filter((row) => isJsonLensSection(row));

		const details = createDetailSection('Details', renderDetailFieldRows(scalarRows, 'mg-row-detail-fields'));
		if (details) {
			leftColumn.appendChild(details);
		}

		const activity = createDetailSection('Activity', renderDetailFieldRows(payload.activity || [], 'mg-row-detail-fields'));
		if (activity) {
			leftColumn.appendChild(activity);
		}

		const jsonBlocks = renderJsonDetailBlocks(jsonRows);
		if (jsonBlocks) {
			rightColumn.appendChild(jsonBlocks);
		}

		if (leftColumn.childNodes.length > 0) {
			layout.appendChild(leftColumn);
		}

		if (rightColumn.childNodes.length > 0) {
			layout.appendChild(rightColumn);
		}

		if (layout.childNodes.length > 0) {
			wrapper.appendChild(layout);
		}

		return wrapper;
	}

	function renderGroupChildTable(context) {
		const payload = context.payload || {};
		const row = context.row || {};
		const wrapper = document.createElement('div');
		wrapper.className = 'agent-tool-log-group-detail';

		const header = document.createElement('div');
		header.className = 'agent-tool-log-group-detail-header';

		const headerText = document.createElement('div');

		const title = document.createElement('div');
		title.className = 'agent-tool-log-group-detail-title';
		title.textContent = getText(payload.headline, 'Grouped log entries');
		headerText.appendChild(title);

		const subtitle = document.createElement('div');
		subtitle.className = 'agent-tool-log-group-detail-subtitle';
		subtitle.textContent = getText(payload.summary, 'Matching log entries');
		headerText.appendChild(subtitle);

		const actions = document.createElement('div');
		actions.className = 'agent-tool-log-detail-header-actions';
		if (CAN_COPY_LOG) {
			actions.appendChild(createButton(MB_UI_TEXT.tool_log_copy_group, () => copyGroupLogEntries(row)));
			if (payload.rows?.length) actions.appendChild(createButton(MB_UI_TEXT.tool_log_copy_visible_children, () => copySelectedLogEntries(payload.rows.map(child => child.id))));
		}

		header.appendChild(headerText);
		header.appendChild(actions);
		wrapper.appendChild(header);

		const tableScroll = document.createElement('div');
		tableScroll.className = 'agent-tool-log-child-table-scroll';

		const table = document.createElement('table');
		table.className = 'agent-tool-log-child-table';

		const thead = document.createElement('thead');
		const headRow = document.createElement('tr');

		(payload.columns || []).forEach((column) => {
			const th = document.createElement('th');
			th.textContent = column.label || column.key;
			headRow.appendChild(th);
		});

		thead.appendChild(headRow);
		table.appendChild(thead);

		const tbody = document.createElement('tbody');
		const rows = Array.isArray(payload.rows) ? payload.rows : [];

		if (rows.length === 0) {
			const emptyRow = document.createElement('tr');
			const emptyCell = document.createElement('td');
			emptyCell.colSpan = Math.max((payload.columns || []).length, 1);
			emptyCell.className = 'agent-tool-log-child-table-empty';
			emptyCell.textContent = mbText('no_rows_found_for_this_group', 'No rows found for this group.');
			emptyRow.appendChild(emptyCell);
			tbody.appendChild(emptyRow);
		} else {
			rows.forEach((childRow) => {
				const tr = document.createElement('tr');

				(payload.columns || []).forEach((column) => {
					const td = document.createElement('td');
					td.textContent = getText(childRow[column.key]);
					tr.appendChild(td);
				});

				tbody.appendChild(tr);
			});
		}

		table.appendChild(tbody);
		tableScroll.appendChild(table);
		wrapper.appendChild(tableScroll);

		return wrapper;
	}

	function currentExportRequest() {
		const state = grid.getState();
		const serverContext = buildCurrentServerContext();
		const key = state.query?.sortKey || NORMAL_SORT_FALLBACK.key;
		const sortKey = GROUP_METRIC_SORT_KEYS.has(key) ? NORMAL_SORT_FALLBACK.key : key;
		return {
			...serverContext,
			sort: [{ key: sortKey, dir: state.query?.sortDirection || NORMAL_SORT_FALLBACK.direction }]
		};
	}

	async function requestLogExport({ exporter, scope, fields, selectedRowIds, groupValues }) {
		if (!isLive()) throw new DOMException('Aborted', 'AbortError');
		const request = currentExportRequest();
		if (scope === 'group') request.groupValues = groupValues;
		const response = await fetch(ENDPOINT_URL, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
			credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal,
			body: JSON.stringify({ mode: 'export', exporter, scope, fields, selectedRowIds, request })
		});
		if (!response.ok) {
			throw new Error(response.status === 413 ? MB_UI_TEXT.tool_log_export_limit : MB_UI_TEXT.export_failed);
		}
		if (!isLive()) throw new DOMException('Aborted', 'AbortError');
		return response;
	}

	async function downloadLogExport(request) {
		const response = await requestLogExport(request);
		const blob = await response.blob();
		if (!isLive()) return;
		const url = URL.createObjectURL(blob);
		const link = document.createElement('a');
		link.href = url;
		link.download = 'tool-log.' + (request.exporter === 'csvreportexporter' ? 'csv' : 'json');
		document.body.appendChild(link);
		try { link.click(); } finally { link.remove(); URL.revokeObjectURL(url); }
	}

	async function writeClipboardText(text) {
		if (!isLive()) throw new DOMException('Aborted', 'AbortError');
		if (navigator.clipboard && window.isSecureContext) {
			await navigator.clipboard.writeText(text);
			return;
		}
		const textarea = document.createElement('textarea');
		textarea.value = text;
		textarea.setAttribute('readonly', 'readonly');
		textarea.style.position = 'fixed';
		textarea.style.left = '-9999px';
		document.body.appendChild(textarea);
		textarea.select();
		try {
			if (!document.execCommand('copy')) throw new Error(MB_UI_TEXT.tool_log_clipboard_failed);
		} finally { textarea.remove(); }
	}

	async function copyPayloadToClipboard(payload) {
		try {
			await writeClipboardText(JSON.stringify(payload, null, 2));
			if (!isLive()) return false;
			setLog(MB_UI_TEXT.copied);
			return true;
		} catch (error) {
			if (isLive()) setLog(MB_UI_TEXT.tool_log_clipboard_failed);
			return false;
		}
	}

	async function copyLogRecords(scope, ids, single = false, groupRow = null) {
		try {
			const response = await requestLogExport({
				exporter: 'jsonreportexporter', scope, fields: EXPORT_OPTIONS.defaultFields,
				selectedRowIds: ids, groupValues: groupRow?.group_values
			});
			const payload = await response.json();
			if (!isLive()) return;
			if (!Array.isArray(payload.rows) || (scope === 'selected' && payload.rows.length !== ids.length)) throw new Error(MB_UI_TEXT.export_failed);
			const records = payload.rows;
			return await copyPayloadToClipboard(groupRow ? {
				group: { title: groupRow.group_title, values: groupRow.group_values || {}, count: records.length },
				records
			} : (single ? records[0] : records));
		} catch (error) {
			if (isLive()) setLog(error.message === MB_UI_TEXT.tool_log_export_limit ? error.message : MB_UI_TEXT.export_failed);
			return false;
		}
	}

	async function copySingleLogEntry(row) {
		if (!row) return;
		if (row.is_group_row === true) return copyGroupLogEntries(row);
		return copyLogRecords('selected', [row.id], true);
	}

	async function copyGroupLogEntries(row) {
		if (!row || row.is_group_row !== true) return;
		return copyLogRecords('group', [], false, row);
	}

	async function copySelectedLogEntries(ids) {
		return copyLogRecords('selected', ids);
	}

	function buildGroupingStatePatch({ currentState, nextGroupingState }) {
		const normalizedFields = normalizeGroupFields(nextGroupingState.fields || []);
		const currentQuery = currentState.query || {};
		let nextSortKey = currentQuery.sortKey || NORMAL_SORT_FALLBACK.key;
		let nextSortDirection = currentQuery.sortDirection || NORMAL_SORT_FALLBACK.direction;

		if (normalizedFields.length > 0) {
			const allowedGroupedSorts = new Set([
				...normalizedFields,
				...GROUP_METRIC_SORT_KEYS,
				...GROUP_NORMAL_SORT_KEYS
			]);

			if (!allowedGroupedSorts.has(nextSortKey)) {
				nextSortKey = 'created_at';
				nextSortDirection = 'desc';
			}
		} else if (GROUP_METRIC_SORT_KEYS.has(nextSortKey)) {
			nextSortKey = NORMAL_SORT_FALLBACK.key;
			nextSortDirection = NORMAL_SORT_FALLBACK.direction;
		}

		return {
			query: {
				sortKey: nextSortKey,
				sortDirection: nextSortDirection
			},
			selection: {
				selectedRowIds: []
			}
		};
	}

	function repositionChronoPicker(binding) {
		if (!binding || !binding.input || !binding.picker) {
			return;
		}

		if (!binding.input.isConnected) {
			destroyChronoPickerBinding(binding.fieldKey);
			return;
		}

		const state = typeof binding.picker.getState === 'function'
			? binding.picker.getState()
			: null;

		if (!state || state.open !== true) {
			return;
		}

		if (typeof binding.picker.positionPopover === 'function') {
			binding.picker.positionPopover();
		}
	}

	function destroyChronoPickerBinding(fieldKey) {
		const binding = chronoPickerBindings.get(fieldKey);

		if (!binding) {
			return;
		}

		if (binding.commitTimer) {
			window.clearTimeout(binding.commitTimer);
		}

		window.removeEventListener('resize', binding.repositionHandler);
		document.removeEventListener('scroll', binding.repositionHandler, true);

		if (binding.input) {
			binding.input.removeEventListener('change', binding.inputChangeHandler);
			binding.input.removeEventListener('keydown', binding.inputKeyDownHandler);
			delete binding.input._agentToolLogChronoPicker;
		}

		if (binding.picker && typeof binding.picker.destroy === 'function') {
			binding.picker.destroy();
		}

		chronoPickerBindings.delete(fieldKey);
	}

	disposePickers = () => { for (const key of chronoPickerBindings.keys()) destroyChronoPickerBinding(key); };

	function scheduleChronoPickerFilterCommit(binding) {
		if (!binding || !binding.input || !binding.input.isConnected) {
			return;
		}

		if (binding.commitTimer) {
			window.clearTimeout(binding.commitTimer);
		}

		binding.commitTimer = window.setTimeout(() => {
			binding.commitTimer = null;
			binding.setValue(binding.input.value || '');
		}, 80);
	}

	function renderChronoFilterControl(api) {
		const input = document.createElement('input');
		input.type = 'text';
		input.className = 'mg-input mg-compact-filter-control cp-input-bound';
		input.placeholder = api.field.placeholder || '';
		input.value = api.value || '';
		input.name = api.field.name || api.field.key;
		input.dataset.key = api.field.key;
		input.dataset.filterKey = api.field.key;
		input.dataset.mgFocusKey = 'filter-filters-' + api.field.key;

		if (api.field.width) {
			input.style.width = String(api.field.width) + 'px';
		}

		const binding = {
			fieldKey: api.field.key,
			input,
			picker: null,
			commitTimer: null,
			repositionHandler: null,
			inputChangeHandler: null,
			inputKeyDownHandler: null,
			setValue: api.setValue
		};

		if (chronoPickerBindings.has(api.field.key)) {
			destroyChronoPickerBinding(api.field.key);
		}

		const picker = new ChronoPicker(input, {
			strings: mbStringSet('cs_chrono_'),
			mode: 'datetime',
			displayMode: 'popover',
			value: input.value || '',
			format: 'YYYY-MM-DD HH:mm',
			minuteStep: 1,
			closeOnSelect: false,
			plugins: [
				DatePickerPlugin,
				DateTimePlugin,
				KeyboardPlugin
			],
			onChange(value) {
				input.value = value || '';
				repositionChronoPicker(binding);
			}
		});

		const originalExecute = picker.execute.bind(picker);
		picker.execute = (commandName, payload) => {
			const result = originalExecute(commandName, payload);

			if (commandName === 'close' || commandName === 'clear') {
				scheduleChronoPickerFilterCommit(binding);
			}

			if (commandName === 'open') {
				window.setTimeout(() => repositionChronoPicker(binding), 0);
			}

			return result;
		};

		binding.picker = picker;
		binding.repositionHandler = () => repositionChronoPicker(binding);
		binding.inputChangeHandler = () => api.setValue(input.value || '');
		binding.inputKeyDownHandler = (event) => {
			if (event.key === 'Enter') {
				api.setValue(input.value || '');
			}
		};

		input.addEventListener('change', binding.inputChangeHandler);
		input.addEventListener('keydown', binding.inputKeyDownHandler);
		window.addEventListener('resize', binding.repositionHandler);
		document.addEventListener('scroll', binding.repositionHandler, true);

		picker.init();
		input._agentToolLogChronoPicker = picker;

		chronoPickerBindings.set(api.field.key, binding);

		return {
			element: input,
			destroy() {
				destroyChronoPickerBinding(api.field.key);
			}
		};
	}

		const adapter = new AjaxAdapter({
			url: ENDPOINT_URL,
			method: 'POST',
			rowsPath: 'data',
			totalPath: 'total',
			fetchOptions: { credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal },
			mapRequest(request) {
				const state = grid ? grid.getState() : {};
				const filters = buildFilterPayload(state.filters || {});
				const groupFields = getGroupFields();
				const sort = resolveSortForRequest(request);

				return {
					mode: groupFields.length > 0 ? 'grouped-page' : 'page',
					page: request.page || 1,
					pageSize: request.pageSize || BATCH_SIZE,
					search: request.search || '',
					sort: [
						{
							key: sort.key,
							dir: sort.direction,
							type: sort.type
						}
					],
					filters,
					group: buildGroupPayload(groupFields)
				};
			}
		});

		grid = new ModularGrid(root.querySelector(GRID_SELECTOR), {
			strings: mbStringSet('cs_grid_'),
			layout,
			adapter,
			dataMode: 'server',
			server: {
				searchDebounceMs: 220,
				watchStateKeys: ['query', 'filters', 'toolLogGrouping']
			},
			features: {
				paging: false
			},
			pageSize: BATCH_SIZE,
			sort: {
				key: NORMAL_SORT_FALLBACK.key,
				direction: NORMAL_SORT_FALLBACK.direction
			},
			plugins: [
				{
					name: 'toolLogActions', layoutContributions: [{ zone: 'toolbar', order: 5, render() {
						const wrapper = document.createElement('div');
						wrapper.className = 'mg-inline-buttons';
						const button = document.createElement('button');
						button.type = 'button';
						button.className = 'mg-button';
						button.textContent = MB_UI_TEXT.reload;
						button.addEventListener('click', () => grid.reload({ page: 1 }));
						wrapper.appendChild(modularGridModule.addControlIcon(button, 'arrow-clockwise'));
						return wrapper;
					} }]
				},
				SearchPlugin,
				CompactFiltersPlugin,
				GroupingPlugin,
				HeaderMenuPlugin,
				InfoPlugin,
				ActionStatusPlugin,
				SelectionPlugin,
				RowActionsPlugin,
				BulkActionsPlugin,
				ExportPlugin,
				ColumnVisibilityPlugin,
				ResetPlugin,
				SessionStoragePlugin,
				RowDetailPlugin,
				InfiniteScrollPlugin
			],
			pluginOptions: {
				search: {
					zone: 'toolbar',
					order: 10,
					label: mbText('search', 'Search'),
					placeholder: mbText('search_id_turn_user_chatbot_call_id_tool_label_status_error', 'Search id, turn, user, chatbot, call id, tool, label, status, error')
				},
				compactFilters: {
					zone: 'filters',
					order: 10,
					stateKey: 'filters',
					visibilityStateKey: 'filterVisibility',
					showClearButton: true,
					clearLabel: MB_UI_TEXT.cs_grid_clearFilters,
					addLabel: mbText('add_filter', 'Add filter'),
					addPlaceholder: mbText('select_optional_filter', 'Select optional filter'),
					removeLabel: MB_UI_TEXT.cs_grid_removeFilter,
					fields: FILTER_FIELDS
				},
				grouping: {
					zone: 'toolbar',
					order: 25,
					stateKey: 'toolLogGrouping',
					control: 'dropdown',
					multi: true,
					fields: GROUP_FIELD_OPTIONS,
					onStateChangePatch: buildGroupingStatePatch,
					dropdown: {
						summaryLabel: MB_UI_TEXT.cs_grid_grouping,
						emptyLabel: MB_UI_TEXT.cs_grid_noGrouping,
						headline: MB_UI_TEXT.cs_grid_groupRowsBy,
						copy: MB_UI_TEXT.cs_grid_groupingHelp,
						clearLabel: MB_UI_TEXT.cs_grid_clearGrouping,
						preferredAlign: 'end',
						stateKey: 'toolLogGroupingDropdown',
						wrapperClassName: 'agent-tool-log-grouping-toolbar',
						detailsClassName: 'agent-tool-log-grouping-dropdown',
						summaryClassName: 'agent-tool-log-grouping-dropdown-summary',
						summaryLabelClassName: 'agent-tool-log-grouping-dropdown-label',
						summaryValueClassName: 'agent-tool-log-grouping-dropdown-value',
						menuClassName: 'agent-tool-log-grouping-dropdown-menu',
						headlineClassName: 'agent-tool-log-grouping-dropdown-headline',
						copyClassName: 'agent-tool-log-grouping-dropdown-copy',
						listClassName: 'agent-tool-log-grouping-checkbox-list',
						rowClassName: 'agent-tool-log-grouping-checkbox-row',
						badgeClassName: 'agent-tool-log-grouping-order-badge',
						actionsClassName: 'agent-tool-log-grouping-dropdown-actions',
						clearButtonClassName: 'agent-tool-log-grouping-clear-button'
					}
				},
				headerMenu: {
					showSortActions: true,
					showClearSortAction: true,
					showHideColumnAction: true
				},
				selection: {
					rowIdKey: 'id', showSummary: false,
					isSelectable: row => row.is_group_row !== true && Number.isInteger(row.id) && row.id > 0,
					selectPageLabel: MB_UI_TEXT.preset_select_loaded,
					rowLabel: row => MB_UI_TEXT.cs_grid_selected + ': ' + row.id
				},
				bulkActions: {
					zone: 'toolbar', order: 30, rowIdKey: 'id',
					items: [
						{ key: 'copy-selected-clipboard', label: MB_UI_TEXT.copy_selected_entries, successLabel: MB_UI_TEXT.copied, icon: 'copy', visible: CAN_COPY_LOG, requiresLoadedRows: false, onClick: context => copySelectedLogEntries(context.selectedRowIds) },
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
					onExport: downloadLogExport
				},
				columnVisibility: {
					zone: ''
				},
				reset: {
					zone: 'toolbar',
					order: 20,
					label: MB_UI_TEXT.reset,
					sections: ['query', 'filters', 'filterVisibility', 'columns', 'selection', 'detailView', 'toolLogGrouping']
				},
				sessionStorage: {
					key: 'agent-tool-log-grid',
					sections: ['query', 'filters', 'filterVisibility', 'columns', 'detailView', 'toolLogGrouping']
				},
				info: {
					zone: 'footerInfo',
					order: 10,
					displayMode: 'loaded'
				},
				actionStatus: {
					zone: 'footerInfo',
					element: root.querySelector(LOG_SELECTOR), order: 20
				},
				rowActions: {
					headerMenu: {
						enabled: true,
						items: [
							{
								type: 'columnVisibility',
								label: mbText('columns', 'Columns'),
								showReset: true,
								resetLabel: MB_UI_TEXT.cs_grid_resetColumns
							}
						]
					},
					items: [
						{
							key: 'copy-clipboard', group: 'export', icon: 'copy', visible: CAN_COPY_LOG,
							label: MB_UI_TEXT.copy_to_clipboard,
							onClick(context) {
								copySingleLogEntry(context.row);
							}
						}
					]
				},
				rowDetail: {
					rowIdKey: 'id',
					clearOnDataReload: true,
					asyncDetail: {
						load(context) {
							return loadRemoteDetail(context);
						},
						renderLoading(context) {
							return createDetailLoadingPlaceholder(context);
						},
						renderError(context) {
							return createDetailErrorPlaceholder(context, context.error);
						},
						render(context) {
							return renderToolLogDetail(context);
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
					key: 'created_at',
					label: mbText('created', 'Created'),
					width: 230,
					headerMenu: {
						defaultSortKey: 'created_at',
						defaultSortDirection: 'desc',
						sortOptions: [
							{ key: 'created_at', label: mbText('created', 'Created') },
							{ key: 'finished_at', label: mbText('finished', 'Finished') },
							{ key: 'duration_seconds', label: mbText('duration', 'Duration') },
							{ key: 'group_last_created', label: mbText('group_last_created', 'Group last created') },
							{ key: 'group_last_changed', label: mbText('group_last_changed', 'Group last changed') },
							{ key: 'group_count', label: mbText('group_count', 'Group count') }
						]
					},
					render(value, row) {
						return renderCreatedAt(value, row);
					}
				},
				{
					key: 'turn_id',
					label: mbText('turn', 'Turn'),
					width: 280,
					headerMenu: {
						defaultSortKey: 'turn_id',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'turn_id', label: mbText('turn', 'Turn') },
							{ key: 'call_index', label: mbText('call_index', 'Call index') },
							{ key: 'id', label: mbText('id', 'ID') }
						]
					},
					render(value, row) {
						return renderTurn(value, row);
					}
				},
				{
					key: 'tool_name',
					label: mbText('tool', 'Tool'),
					width: 260,
					headerMenu: {
						defaultSortKey: 'tool_name',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'tool_name', label: mbText('tool', 'Tool') },
							{ key: 'label', label: mbText('label', 'Label') },
							{ key: 'group_tools_preview', label: mbText('group_tools', 'Group tools') }
						]
					},
					render(value, row) {
						return renderTool(value, row);
					}
				},
				{
					key: 'status',
					label: mbText('status', 'Status'),
					width: 220,
					headerMenu: {
						defaultSortKey: 'status',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'status', label: mbText('status', 'Status') },
							{ key: 'iteration', label: mbText('iteration', 'Iteration') },
							{ key: 'group_error_count', label: mbText('group_errors', 'Group errors') },
							{ key: 'group_finished_count', label: mbText('group_finished', 'Group finished') }
						]
					},
					render(value, row) {
						return renderStatus(value, row);
					}
				},
				{
					key: 'chatbot_key',
					label: mbText('chatbot_user', 'Chatbot / User'),
					width: 320,
					headerMenu: {
						defaultSortKey: 'chatbot_key',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'chatbot_key', label: mbText('chatbot', 'Chatbot') },
							{ key: 'user_login', label: mbText('user_login', 'User login') },
							{ key: 'user_id', label: mbText('user_id', 'User ID') },
							{ key: 'group_users_preview', label: mbText('group_users', 'Group users') }
						]
					},
					render(value, row) {
						return renderContext(value, row);
					}
				},
				{
					key: 'node_id',
					label: mbText('node_call', 'Node / Call'),
					width: 380,
					textDisplay: {
						strategy: 'clamp',
						lines: 3,
						expandable: true
					},
					headerMenu: {
						defaultSortKey: 'node_id',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'node_id', label: mbText('node', 'Node') },
							{ key: 'call_id', label: mbText('call_id', 'Call ID') },
							{ key: 'group_anchor_id', label: mbText('group_anchor', 'Group anchor') }
						]
					},
					render(value, row) {
						return renderNodeCall(value, row);
					}
				},
				{
					key: 'id',
					label: mbText('id', 'ID'),
					width: 90,
					visible: false,
					headerMenu: {
						defaultSortKey: 'id',
						defaultSortDirection: 'desc',
						sortOptions: [
							{ key: 'id', label: mbText('id', 'ID') }
						]
					}
				},
				{
					key: 'call_id',
					label: mbText('call_id', 'Call ID'),
					width: 360,
					visible: false,
					textDisplay: {
						strategy: 'clamp',
						lines: 3,
						expandable: true
					},
					headerMenu: {
						defaultSortKey: 'call_id',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'call_id', label: mbText('call_id', 'Call ID') }
						]
					}
				},
				{
					key: 'label',
					label: mbText('label', 'Label'),
					width: 240,
					visible: false,
					headerMenu: {
						defaultSortKey: 'label',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'label', label: mbText('label', 'Label') }
						]
					}
				},
				{
					key: 'config_name',
					label: mbText('config_name', 'Config name'),
					width: 280,
					visible: false,
					textDisplay: {
						strategy: 'clamp',
						lines: 2,
						expandable: true
					},
					headerMenu: {
						defaultSortKey: 'config_name',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'config_name', label: mbText('config_name', 'Config name') }
						]
					}
				},
				{
					key: 'user_login',
					label: mbText('user', 'User'),
					width: 220,
					visible: false,
					headerMenu: {
						defaultSortKey: 'user_login',
						defaultSortDirection: 'asc',
						sortOptions: [
							{ key: 'user_login', label: mbText('user_login', 'User login') }
						]
					}
				},
				{
					key: 'prompt_text',
					label: mbText('prompt', 'Prompt'),
					width: 360,
					visible: false,
					textDisplay: {
						strategy: 'clamp',
						lines: 3,
						expandable: true
					}
				}
			]
		});

		grid.on('grouping:changed', ({ fields }) => {
			const normalizedFields = normalizeGroupFields(fields || []);

			setLog(
				normalizedFields.length > 0
					? 'Grouping active: ' + normalizedFields.map(getGroupFieldLabel).join(' -> ')
					: 'Grouping cleared. Back to the normal infinite table.'
			);
		});

		grid.on('detail:loaded', (event) => {
			const detailRowId = event && typeof event === 'object' ? event.rowId : null;
			const row = event && typeof event === 'object' ? event.row : null;
			const payload = event && typeof event === 'object' ? event.payload : null;

			if (row && row.is_group_row === true && payload && payload.kind === 'grouped-child-table') {
				setLog(mbText('loaded_grouped_child_table_for_prefix', 'Loaded grouped child table for ') + getText(row.group_title, detailRowId) + ' with ' + String(payload.rows ? payload.rows.length : 0) + ' child rows.');
				return;
			}

			setLog(mbText('loaded_detail_for_log_entry', 'Loaded detail for log entry #') + getText(detailRowId));
		});

		grid.on('detail:error', (event) => {
			const detailRowId = event && typeof event === 'object' ? event.rowId : null;
			const detailError = event && typeof event === 'object' ? event.error : null;

			setLog(mbText('failed_to_load_detail_for_log_entry', 'Failed to load detail for log entry #') + getText(detailRowId) + ': ' + getText(detailError));
		});

		await grid.init();
		if (!isLive()) return;
		setLog(MB_UI_TEXT.initial_batch_loaded_use_grouping_by_turn_for_request_level_debugging);
	} catch (error) {
		if (isLive()) { destroy(); const output = root.querySelector('[data-tool-log-output]'); if (output) output.textContent = MB_UI_TEXT.tool_log_initialization_failed; }
	}
})();
</script>

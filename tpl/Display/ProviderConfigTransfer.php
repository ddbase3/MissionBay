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

// Shared bounded-configuration transfer contribution inside the existing display closure.
$transferJson = static fn($value): string => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
?>
	function createConfigurationRecordTransfer(mapRequest, text, setStatus) {
		const exportOptions = <?php echo $transferJson($this->_['exportOptions']); ?>;
		const exportEndpoint = <?php echo $transferJson($this->_['exportEndpoint']); ?>;
		const exportFilename = <?php echo $transferJson($this->_['exportFilename']); ?>;
		const canCopy = exportOptions.exporters.some(item => item.name === 'jsonreportexporter');

		async function requestProviderExport({ exporter, scope, fields, selectedRowIds }) {
			if (lifetime.signal.aborted || !root.isConnected) throw new DOMException('Aborted', 'AbortError');
			const state = grid.getState();
			const response = await fetch(exportEndpoint, {
				method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: lifetime.signal,
				headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
				body: JSON.stringify({ exporter, scope, fields, selectedRowIds, request: mapRequest(state) })
			});
			if (!response.ok) throw new Error(text('export_failed'));
			if (lifetime.signal.aborted || !root.isConnected) throw new DOMException('Aborted', 'AbortError');
			return response;
		}
		async function downloadProviderExport(request) {
			const response = await requestProviderExport(request);
			const blob = await response.blob();
			if (lifetime.signal.aborted || !root.isConnected) return;
			const url = URL.createObjectURL(blob);
			const link = document.createElement('a');
			link.href = url;
			link.download = exportFilename + '.' + (request.exporter === 'csvreportexporter' ? 'csv' : 'json');
			document.body.appendChild(link);
			try { link.click(); } finally { link.remove(); URL.revokeObjectURL(url); }
		}
		async function copyProviderRecords(ids, single = false) {
			let value;
			try {
				const response = await requestProviderExport({ exporter: 'jsonreportexporter', scope: 'selected', fields: exportOptions.defaultFields, selectedRowIds: ids });
				const payload = await response.json();
				if (lifetime.signal.aborted || !root.isConnected) return false;
				if (!Array.isArray(payload.rows) || payload.rows.length !== ids.length) throw new Error(text('export_failed'));
				value = JSON.stringify(single ? payload.rows[0] : payload.rows, null, 2);
			} catch (error) {
				if (!lifetime.signal.aborted && root.isConnected) setStatus(text('export_failed'), true);
				return false;
			}
			try {
				if (navigator.clipboard && window.isSecureContext) {
					await navigator.clipboard.writeText(value);
				} else {
					const textarea = document.createElement('textarea');
					textarea.value = value;
					textarea.readOnly = true;
					textarea.style.position = 'fixed';
					textarea.style.left = '-9999px';
					document.body.appendChild(textarea);
					textarea.select();
					try { if (!document.execCommand('copy')) throw new Error(text('preset_export_clipboard_failed')); }
					finally { textarea.remove(); }
				}
				if (lifetime.signal.aborted || !root.isConnected) return false;
				setStatus(text('copied'));
				return true;
			} catch (error) {
				if (!lifetime.signal.aborted && root.isConnected) setStatus(text('preset_export_clipboard_failed'), true);
				return false;
			}
		}
		const providerTransferOptions = {
			selection: {
				rowIdKey: 'id', showSummary: false, selectPageLabel: text('preset_select_loaded'),
				rowLabel: row => text('cs_grid_selected') + ': ' + row.id
			},
			bulkActions: {
				zone: 'toolbar', order: 30, rowIdKey: 'id', items: [
					{ key: 'copy-selected-clipboard', label: text('copy_selected_entries'), successLabel: text('copied'), icon: 'copy', visible: canCopy, requiresLoadedRows: false, onClick: context => copyProviderRecords(context.selectedRowIds) },
					{ key: 'clear-selection', label: text('clear_selection'), icon: 'x-circle-fill', command: 'clearSelection' }
				]
			},
			export: {
				...exportOptions, zone: 'toolbar', order: 100, buttonLabel: text('cs_grid_export'), defaultScope: 'selected',
				scopes: [
					{ key: 'selected', label: text('export_scope_selected') },
					{ key: 'filtered', label: text('export_scope_filtered') },
					{ key: 'all', label: text('export_scope_all') }
				],
				labels: {
					formatTab: text('export_tab_format'), dataTab: text('export_tab_data'), fieldsTab: text('export_tab_fields'),
					run: text('export_run'), working: text('export_working'), failed: text('export_failed'),
					noFields: text('export_no_fields'), noSelection: text('export_no_selection')
				},
				onExport: downloadProviderExport
			}
		};
		const copyProviderAction = { key: 'copy-clipboard', group: 'export', label: text('copy_to_clipboard'), icon: 'copy', visible: canCopy, onClick: context => copyProviderRecords([context.row.id], true) };
		return { providerTransferOptions, copyProviderAction };
	}

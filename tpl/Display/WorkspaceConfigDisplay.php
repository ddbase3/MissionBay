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

$serviceUi = [
	'prefix' => 'workspace',
	'listKey' => 'workspaces',
	'singleKey' => 'workspace',
	'title' => 'workspace_services',
	'description' => 'workspace_description',
	'idLabel' => 'workspace_id',
	'idPlaceholder' => 'agentsandbox_default',
	'namePlaceholder' => 'BASE3 AgentSandbox',
	'internalModel' => 'agentsandbox-v1',
	'add' => 'new_workspace',
	'edit' => 'edit_workspace',
	'test' => 'test_workspace',
	'save' => 'save_workspace',
	'delete' => 'delete_workspace',
	'deleteConfirm' => 'service_delete_confirm',
	'saved' => 'workspace_saved',
	'deleted' => 'workspace_deleted',
	'loadFailed' => 'workspaces_could_not_be_loaded',
	'noDrivers' => 'no_workspace_drivers_available',
	'newIdHint' => 'workspace_id_hint',
	'fixedIdHint' => 'service_fixed_id_hint',
	'optionsHint' => 'no_endpoint_secret_or_auth_header_here_those_belong_to_the_selected_connection',
	'connectionAuthHeader' => true,
	'replaceDriverDefaults' => true,
	'fields' => [
		['key' => 'timeoutSeconds', 'label' => 'timeout_seconds', 'type' => 'numeric', 'placeholder' => '60', 'driverDefault' => true],
		['key' => 'connectTimeoutSeconds', 'label' => 'connect_timeout_seconds', 'type' => 'numeric', 'placeholder' => '10', 'driverDefault' => true],
		['key' => 'maxTransferBytes', 'label' => 'workspace_max_transfer_bytes', 'type' => 'numeric', 'placeholder' => '2147483648', 'driverDefault' => true]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

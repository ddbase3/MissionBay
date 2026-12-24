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
	'prefix' => 'vectorstore',
	'listKey' => 'vectorstores',
	'singleKey' => 'vectorstore',
	'title' => 'vector_stores',
	'description' => 'vector_store_description',
	'idLabel' => 'vector_store_id',
	'idPlaceholder' => 'qdrant_default',
	'namePlaceholder' => 'Qdrant Default',
	'internalModel' => 'qdrant',
	'add' => 'new_vector_store',
	'edit' => 'edit_vector_store',
	'test' => 'test_vector_store',
	'save' => 'save_vector_store',
	'delete' => 'delete_vector_store',
	'deleteConfirm' => 'service_delete_confirm',
	'saved' => 'vector_store_saved',
	'deleted' => 'vector_store_deleted',
	'loadFailed' => 'vector_stores_could_not_be_loaded',
	'noDrivers' => 'no_vector_store_drivers_available',
	'newIdHint' => 'vector_store_id_hint',
	'fixedIdHint' => 'service_fixed_id_hint',
	'optionsHint' => 'no_endpoint_secret_or_auth_header_here_those_belong_to_the_selected_connection',
	'connectionAuthHeader' => true,
	'replaceDriverDefaults' => true,
	'fields' => [
		['key' => 'createPayloadIndexes', 'label' => 'create_payload_indexes', 'type' => 'checkbox', 'default' => true, 'driverDefault' => true],
		['key' => 'timeoutSeconds', 'label' => 'timeout_seconds', 'type' => 'numeric', 'placeholder' => '90', 'driverDefault' => true],
		['key' => 'connectTimeoutSeconds', 'label' => 'connect_timeout_seconds', 'type' => 'numeric', 'placeholder' => '20', 'driverDefault' => true]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

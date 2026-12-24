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
	'prefix' => 'parser',
	'listKey' => 'parsers',
	'singleKey' => 'parser',
	'title' => 'parsers',
	'description' => 'parser_service_description',
	'idLabel' => 'parser_id',
	'idPlaceholder' => 'docling_default',
	'namePlaceholder' => 'Docling Default Parser',
	'internalModel' => 'default',
	'add' => 'new_parser',
	'edit' => 'edit_parser',
	'test' => 'test_parser',
	'testFormat' => 'parser',
	'save' => 'save_parser',
	'delete' => 'delete_parser',
	'deleteConfirm' => 'service_delete_confirm',
	'saved' => 'parser_saved',
	'deleted' => 'parser_deleted',
	'loadFailed' => 'parsers_could_not_be_loaded',
	'noDrivers' => 'no_parser_drivers_available',
	'newIdHint' => 'parser_id_hint',
	'fixedIdHint' => 'service_fixed_id_hint',
	'optionsHint' => 'no_endpoint_secret_or_auth_header_here_those_belong_to_the_selected_connection',
	'connectionAuthHeader' => true,
	'replaceDriverDefaults' => true,
	'fields' => [
		['key' => 'contentType', 'label' => 'content_type', 'type' => 'text', 'placeholder' => 'application/x-agent-content-json', 'driverDefault' => true],
		['key' => 'supportedTypes', 'sortKey' => 'supportedTypesText', 'label' => 'supported_types', 'type' => 'textarea', 'placeholder' => "file\ntext\nstream", 'spellcheck' => false, 'hint' => 'parser_supported_types_hint', 'driverDefault' => true],
		['key' => 'priority', 'label' => 'priority', 'type' => 'numeric', 'placeholder' => '45', 'driverDefault' => true],
		['key' => 'maxBytes', 'label' => 'max_bytes', 'type' => 'numeric', 'placeholder' => '0', 'driverDefault' => true],
		['key' => 'fileField', 'label' => 'multipart_file_field', 'type' => 'text', 'placeholder' => 'file', 'driverDefault' => true],
		['key' => 'timeoutSeconds', 'label' => 'timeout_seconds', 'type' => 'numeric', 'placeholder' => '90', 'driverDefault' => true],
		['key' => 'connectTimeoutSeconds', 'label' => 'connect_timeout_seconds', 'type' => 'numeric', 'placeholder' => '20', 'driverDefault' => true]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

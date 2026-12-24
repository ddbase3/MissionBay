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
	'prefix' => 'embedding',
	'listKey' => 'embeddings',
	'singleKey' => 'embedding',
	'title' => 'embedding_services',
	'description' => 'embedding_service_description',
	'idLabel' => 'embedding_service_id',
	'idPlaceholder' => 'openai_default_embedding',
	'namePlaceholder' => 'OpenAI Default Embedding',
	'modelPlaceholder' => 'text-embedding-3-small',
	'add' => 'new_embedding_service',
	'edit' => 'edit_embedding_service',
	'test' => 'test_embedding_service',
	'save' => 'save_embedding_service',
	'delete' => 'delete_embedding_service',
	'deleteConfirm' => 'delete_embedding_service_confirm',
	'saved' => 'embedding_service_saved',
	'deleted' => 'embedding_service_deleted',
	'loadFailed' => 'embedding_services_could_not_be_loaded',
	'noDrivers' => 'no_embedding_drivers_available',
	'newIdHint' => 'technical_embedding_service_id_agent_resources_and_vector_collections_use_this_id_to_resolve_the_configured_em',
	'fixedIdHint' => 'technical_embedding_service_id_is_fixed_for_existing_entries_create_a_new_entry_if_you_need_another_key',
	'fields' => [
		['key' => 'dimensions', 'label' => 'dimensions', 'type' => 'numeric', 'placeholder' => '1536', 'driverDefault' => true],
		['key' => 'batchSize', 'label' => 'batch_size', 'type' => 'numeric', 'placeholder' => '100', 'driverDefault' => true],
		['key' => 'timeoutSeconds', 'label' => 'timeout_seconds', 'type' => 'numeric', 'placeholder' => '', 'driverDefault' => false],
		['key' => 'connectTimeoutSeconds', 'label' => 'connect_timeout_seconds', 'type' => 'numeric', 'placeholder' => '', 'driverDefault' => false],
		['key' => 'normalizeVectors', 'label' => 'normalize_vectors', 'type' => 'checkbox', 'placeholder' => '', 'driverDefault' => false]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

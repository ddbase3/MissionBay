<?php
$serviceUi = [
	'prefix' => 'vectorsearch',
	'listKey' => 'vectorsearches',
	'singleKey' => 'vectorsearch',
	'title' => 'vector_search_services',
	'description' => 'vector_search_description',
	'idLabel' => 'vector_search_id',
	'idPlaceholder' => 'qualitus_qdrant',
	'namePlaceholder' => 'Qualitus Qdrant Search',
	'internalModel' => 'qdrant',
	'add' => 'new_vector_search',
	'edit' => 'edit_vector_search',
	'save' => 'save_vector_search',
	'delete' => 'delete_vector_search',
	'deleteConfirm' => 'service_delete_confirm',
	'saved' => 'vector_search_saved',
	'deleted' => 'vector_search_deleted',
	'loadFailed' => 'vector_searches_could_not_be_loaded',
	'noDrivers' => 'no_vector_search_drivers_available',
	'newIdHint' => 'vector_search_id_hint',
	'fixedIdHint' => 'service_fixed_id_hint',
	'optionsHint' => 'no_endpoint_secret_or_auth_header_here_those_belong_to_the_selected_connection',
	'replaceDriverDefaults' => true,
	'fields' => [
		['key' => 'collection', 'label' => 'collection', 'type' => 'text', 'placeholder' => 'courses', 'required' => true, 'driverDefault' => true]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

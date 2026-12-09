<?php
$serviceUi = [
	'prefix' => 'image',
	'listKey' => 'images',
	'singleKey' => 'image',
	'title' => 'image_generation_services',
	'description' => 'image_service_description',
	'idLabel' => 'image_service_id',
	'idPlaceholder' => 'mistral_course_images',
	'namePlaceholder' => 'Mistral Course Images',
	'modelPlaceholder' => '',
	'add' => 'new_image_service',
	'edit' => 'edit_image_service',
	'test' => 'test_image_service',
	'save' => 'save_image_service',
	'delete' => 'delete_image_service',
	'deleteConfirm' => 'service_delete_confirm',
	'saved' => 'image_service_saved',
	'deleted' => 'image_service_deleted',
	'loadFailed' => 'image_services_could_not_be_loaded',
	'noDrivers' => 'no_drivers_available',
	'newIdHint' => 'service_id_new_hint',
	'fixedIdHint' => 'service_id_fixed_hint',
	'optionsHint' => 'image_options_hint',
	'paramsHint' => 'image_timeout_hint',
	'replaceDriverDefaults' => true,
	'filterConnections' => true,
	'schemaFields' => true,
	'schemaLabels' => [
		'size' => 'image_size',
		'quality' => 'image_quality',
		'outputFormat' => 'image_output_format',
		'background' => 'image_background',
		'moderation' => 'image_moderation',
		'numberOfImages' => 'image_number_of_images',
		'outputCompression' => 'image_output_compression'
	],
	'fields' => [
		['key' => 'timeoutSeconds', 'label' => 'timeout_seconds', 'type' => 'numeric', 'placeholderKey' => 'connection_default', 'driverDefault' => false],
		['key' => 'connectTimeoutSeconds', 'label' => 'connect_timeout_seconds', 'type' => 'numeric', 'placeholder' => '15', 'driverDefault' => false]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

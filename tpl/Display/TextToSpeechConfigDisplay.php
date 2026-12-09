<?php
$serviceUi = [
	'prefix' => 'tts',
	'listKey' => 'textToSpeechServices',
	'singleKey' => 'textToSpeechService',
	'title' => 'text_to_speech_services',
	'description' => 'text_to_speech_services_generate_audio_through_the_configured_server_side_connection_permanent_provider_creden',
	'idLabel' => 'service_id',
	'idPlaceholder' => 'openai-default',
	'namePlaceholder' => 'OpenAI Default Voice',
	'modelPlaceholder' => 'gpt-4o-mini-tts',
	'add' => 'new_service',
	'edit' => 'edit_text_to_speech_service',
	'test' => 'test_service',
	'save' => 'save_service',
	'delete' => 'delete_service',
	'deleteConfirm' => 'service_delete_confirm',
	'saved' => 'service_saved',
	'deleted' => 'service_deleted',
	'loadFailed' => 'service_list_failed',
	'noDrivers' => 'service_no_drivers',
	'newIdHint' => 'service_id_new_hint',
	'fixedIdHint' => 'service_id_fixed_hint',
	'replaceDriverDefaults' => true,
	'fields' => [
		['key' => 'voice', 'label' => 'voice', 'type' => 'text', 'placeholder' => 'alloy', 'required' => true, 'driverDefault' => true],
		['key' => 'responseFormat', 'label' => 'audio_format', 'type' => 'select', 'choices' => ['mp3' => null, 'opus' => null, 'aac' => null, 'flac' => null, 'wav' => null], 'default' => 'mp3', 'driverDefault' => true],
		['key' => 'speed', 'label' => 'speed', 'type' => 'decimal', 'placeholder' => '1.0', 'default' => '1', 'hint' => 'allowed_range_0_25_to_4_0', 'driverDefault' => true],
		['key' => 'instructions', 'label' => 'voice_instructions', 'type' => 'textarea', 'placeholderKey' => 'voice_instructions_placeholder', 'summary' => false, 'driverDefault' => true]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

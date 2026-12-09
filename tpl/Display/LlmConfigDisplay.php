<?php
$serviceUi = [
	'prefix' => 'llm',
	'listKey' => 'llms',
	'singleKey' => 'llm',
	'title' => 'llm_services',
	'description' => 'llm_service_description',
	'idLabel' => 'llm_id',
	'idPlaceholder' => 'openai-default',
	'namePlaceholder' => 'OpenAI Default',
	'modelPlaceholder' => 'gpt-4o-mini',
	'add' => 'new_llm',
	'edit' => 'edit_llm',
	'test' => 'test_llm',
	'save' => 'save_llm',
	'delete' => 'delete_llm',
	'deleteConfirm' => 'delete_llm_confirm',
	'saved' => 'llm_saved',
	'deleted' => 'llm_deleted',
	'loadFailed' => 'llm_services_could_not_be_loaded',
	'noDrivers' => 'no_llm_drivers_available',
	'newIdHint' => 'technical_llm_id_agent_resources_use_this_id_to_resolve_the_configured_chat_model',
	'fixedIdHint' => 'technical_llm_id_is_fixed_for_existing_entries_create_a_new_entry_if_you_need_another_key',
	'fields' => [
		['key' => 'temperature', 'label' => 'temperature', 'type' => 'decimal', 'placeholder' => '0.3', 'driverDefault' => true],
		['key' => 'maxTokens', 'label' => 'max_tokens', 'type' => 'numeric', 'placeholder' => '4000', 'driverDefault' => true],
		['key' => 'topP', 'label' => 'top_p', 'type' => 'decimal', 'placeholder' => '1', 'driverDefault' => true],
		['key' => 'timeoutSeconds', 'label' => 'timeout_seconds', 'type' => 'numeric', 'placeholder' => '', 'driverDefault' => false],
		['key' => 'connectTimeoutSeconds', 'label' => 'connect_timeout_seconds', 'type' => 'numeric', 'placeholder' => '', 'driverDefault' => false]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

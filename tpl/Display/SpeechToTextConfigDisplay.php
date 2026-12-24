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
	'prefix' => 'stt',
	'listKey' => 'speechToTextServices',
	'singleKey' => 'speechToTextService',
	'title' => 'speech_to_text_services',
	'description' => 'speech_to_text_realtime_hint',
	'idLabel' => 'service_id',
	'idPlaceholder' => 'mistral-default',
	'namePlaceholder' => 'Mistral Speech-to-Text',
	'modelPlaceholder' => 'gpt-live-transcribe',
	'add' => 'new_service',
	'edit' => 'edit_speech_to_text_service',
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
	'modelLabel' => 'realtime_transcription_model',
	'advancedKey' => 'advancedOptions',
	'optionsHint' => 'advanced_options_stt_help',
	'replaceDriverDefaults' => true,
	'fields' => [
		['key' => 'requiredWords', 'label' => 'required_words', 'type' => 'textarea', 'placeholder' => 'ILIAS', 'spellcheck' => false, 'hint' => 'required_words_help', 'driverDefault' => true, 'defaultKeys' => ['openai-stt' => 'keywords', 'mistral-stt' => 'vocabulary']],
		['key' => 'languages', 'label' => 'languages', 'type' => 'textarea', 'placeholder' => 'de', 'spellcheck' => false, 'hint' => 'languages_help', 'drivers' => ['openai-stt'], 'driverDefault' => true],
		['key' => 'delay', 'label' => 'transcription_delay', 'type' => 'select', 'choices' => ['low' => 'low', 'medium' => 'medium', 'high' => 'high'], 'default' => 'low', 'drivers' => ['openai-stt'], 'driverDefault' => true],
		['key' => 'noiseReduction', 'label' => 'noise_reduction', 'type' => 'select', 'choices' => ['far_field' => null, 'near_field' => null], 'default' => 'far_field', 'drivers' => ['openai-stt'], 'driverDefault' => true],
		['key' => 'clientSecretTtlSeconds', 'label' => 'client_secret_ttl_seconds', 'type' => 'numeric', 'drivers' => ['openai-stt'], 'summary' => false, 'driverDefault' => true],
		['key' => 'prompt', 'label' => 'transcription_prompt', 'type' => 'textarea', 'drivers' => ['openai-stt'], 'summary' => false, 'driverDefault' => true],
		['key' => 'fastStreamingDelayMs', 'label' => 'fast_stream_delay_ms', 'type' => 'numeric', 'drivers' => ['mistral-stt'], 'summary' => false, 'driverDefault' => true],
		['key' => 'slowStreamingDelayMs', 'label' => 'correction_stream_delay_ms', 'type' => 'numeric', 'drivers' => ['mistral-stt'], 'summary' => false, 'driverDefault' => true],
		['key' => 'chunkDurationMs', 'label' => 'audio_chunk_duration_ms', 'type' => 'numeric', 'drivers' => ['mistral-stt'], 'summary' => false, 'driverDefault' => true],
		['key' => 'sessionTimeoutMs', 'label' => 'session_timeout_ms', 'type' => 'numeric', 'drivers' => ['mistral-stt'], 'summary' => false, 'driverDefault' => true],
		['key' => 'finalizationTimeoutMs', 'label' => 'finalization_timeout_ms', 'type' => 'numeric', 'drivers' => ['openai-stt', 'mistral-stt'], 'summary' => false, 'driverDefault' => true]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

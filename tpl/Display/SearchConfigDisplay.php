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
	'prefix' => 'search',
	'listKey' => 'searches',
	'singleKey' => 'search',
	'title' => 'search_services',
	'description' => 'search_service_description',
	'idLabel' => 'search_service_id',
	'idPlaceholder' => 'openai_websearch',
	'namePlaceholder' => 'OpenAI Web Search',
	'modelPlaceholder' => 'gpt-5.5',
	'add' => 'new_search_service',
	'edit' => 'edit_search_service',
	'test' => 'test_search_service',
	'save' => 'save_search_service',
	'delete' => 'delete_search_service',
	'deleteConfirm' => 'service_delete_confirm',
	'saved' => 'search_service_saved',
	'deleted' => 'search_service_deleted',
	'loadFailed' => 'search_services_could_not_be_loaded',
	'noDrivers' => 'no_search_drivers_available',
	'newIdHint' => 'technical_search_service_id_agent_resources_use_this_id_to_resolve_the_configured_search_service',
	'fixedIdHint' => 'technical_search_service_id_is_fixed_for_existing_entries_create_a_new_entry_if_you_need_another_key',
	'driverModelRequirement' => true,
	'replaceDriverDefaults' => true,
	'fields' => [
		['key' => 'searchContextSize', 'label' => 'search_context_size', 'type' => 'select', 'choices' => ['' => 'default', 'low' => 'low', 'medium' => 'medium', 'high' => 'high'], 'driverDefault' => true],
		['key' => 'toolChoice', 'label' => 'tool_choice', 'type' => 'select', 'choices' => ['' => 'default', 'auto' => 'auto', 'required' => 'required'], 'driverDefault' => true],
		['key' => 'returnTokenBudget', 'label' => 'return_token_budget', 'type' => 'select', 'choices' => ['' => 'default', 'default' => 'default', 'unlimited' => 'unlimited'], 'driverDefault' => true],
		['key' => 'maxResults', 'label' => 'max_results', 'type' => 'numeric', 'placeholder' => '10', 'driverDefault' => true],
		['key' => 'externalWebAccess', 'label' => 'external_web_access', 'type' => 'checkbox', 'default' => true, 'driverDefault' => true],
		['key' => 'allowedDomains', 'label' => 'allowed_domains', 'type' => 'textarea', 'placeholder' => "example.org\nopenai.com", 'spellcheck' => false, 'hint' => 'allowed_domains_hint', 'summary' => false, 'driverDefault' => true],
		['key' => 'blockedDomains', 'label' => 'blocked_domains', 'type' => 'textarea', 'placeholder' => 'example.org', 'spellcheck' => false, 'hint' => 'blocked_domains_hint', 'summary' => false, 'driverDefault' => true],
		['key' => 'timeoutSeconds', 'label' => 'timeout_seconds', 'type' => 'numeric', 'placeholder' => '120', 'driverDefault' => true],
		['key' => 'connectTimeoutSeconds', 'label' => 'connect_timeout_seconds', 'type' => 'numeric', 'driverDefault' => true]
	]
];
require __DIR__ . '/ServiceConfigGrid.php';

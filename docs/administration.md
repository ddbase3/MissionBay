# MissionBay Administration Displays

## Purpose

This document maps the current MissionBay administration displays to the settings or diagnostics they manage.

All displays are discoverable BASE3 display classes. Their stable technical names are listed below.

## Agent configuration

| Display name | Responsibility |
| --- | --- |
| `agentadmindisplay` | named agents in the `agent` group |
| `agentcompositionadmindisplay` | inspect effective compiled agent composition |
| `agentcomponentpresetadmindisplay` | reusable component presets |
| `agentcomponentpresettestadmindisplay` | materialize/test component presets |
| `agentorchestratorprofileadmindisplay` | orchestrator profiles |
| `toolprofileadmindisplay` | tool profiles |
| `agentmemoryprofileadmindisplay` | memory profiles |
| `agentcontextprofileadmindisplay` | context profiles |
| `agentinfotopicprovidertestadmindisplay` | info-topic provider tests |
| `agenttoollogadmindisplay` | tool execution/audit logs |
| `knowledgeagentmemoryadmindisplay` | knowledge-memory administration |
| `userprefdefadmindisplay` | agent-related user preference definitions |

### Origin of fixed and custom configurations

Agents, Orchestrators, Component Presets and Connections use the Agents identity-cell convention. The first line is the label. The second line contains the technical ID and, only for code-owned records, a plain translated suffix ` · Fixed, configurable` or ` · Fixed, read-only`. Custom rows show the technical ID alone. Origin is never a pill or an independent column; resource/capability renderers are unchanged. Activation is displayed independently in the common Status column. The shared MissionBay `Administration` catalog contains the same origin vocabulary for all four lists.

Each list offers the compact Origin filter (All origins, Fixed, Custom) and Origin ascending/descending in the identity column's existing header menu. Fixed includes both configurable and read-only definitions. Existing list requests use `filters.fixed` and sort key `fixed` for agents, presets and connections, or `filters.builtin` and sort key `builtin` for orchestrators. Filter values are `''`, `'1'` and `'0'`; sort compares the existing boolean numerically with the technical ID tie-breaker. Ascending shows custom first, descending fixed first. Filtering and sorting apply before page slicing, together with existing search and filters. No persisted origin marker, change to identity, enablement, permissions or repository behavior is introduced.

### Activation status

Agents, Orchestrators and Component Presets have the same default second column, Status (155px, visible), with the shared ClientStack `createStatusPill()` renderer and the existing localized enabled/disabled values. The identity cell contains only its existing label, technical ID and origin suffix. Orchestrator Mode is separate, and resource/capability information remains in its existing columns. The three grids have one compact activation filter immediately after Origin, with values `''`, `'1'` and `'0'`. The existing list operations accept `enabled` for sorting, numerically (disabled before enabled ascending, enabled before disabled descending), retaining their existing technical-ID tie-breakers. Status is independent of origin and editability; all existing activation settings and mutation/authorization rules remain unchanged. The previously supported `enabled_label` sort key remains accepted by the list operations. No new state or persistence is added.

The existing browser suites `test/Display/AgentOrchestratorProfileAdminBrowserTest.py` and `MissionBayXrm/test/Integration/ComponentPresetBrowserTest.py` exercise the origin and activation controls and row presentation in the real PHP-rendered grids and TabControl. They share test-only assertions and invoke the existing authorized JSON list operations. The backend checks include both activation values, both sort directions across page boundaries and combined origin/status filters. Test runtime/provider and host boundaries remain isolated.

### Agent file resources

The existing `agentadmindisplay` editor creates a durable, disabled agent draft with a cryptographically random UUID v4 as its canonical `agent_id` when **Add agent** is selected. This enables file uploads immediately, without assigning a separate temporary upload identity. The technical ID stays immutable. Existing stored IDs and plugin-defined `IAgentDefinition::getId()` identities are never rewritten.

When the BASE3 composition provides `IManagedFileStorageService`, `MissionBayPlugin` supplies `agentAdminDisplayData` containing endpoint URLs resolved through the active `ILinkTargetService`. The shared runtime form mounts the existing ClientStack FileManager in `collection` mode. When the storage contract is not bound, the upload UI remains disabled, while agent administration stays available. The editor binds each opened agent to the managed file owner `('agent', agent_id, 'collection')`. It destroys the prior manager on agent switching and dialog closing, and waits for pending uploads before saving. Drafts remain disabled until explicitly saved/enabled; abandoning an editor leaves an editable, disabled draft which can be deleted normally.

`Base3\MissionBay\Output\AgentFileManagerOutput` is the agent-owner HTTP entry point. It enforces the existing `agentadminsettingstab` feature authorization, verifies a trusted host actor and the canonical existing agent ID, and delegates file operations to the existing `Base3\ClientStack\FileManager\FileManagerHttpService`. ClientStack uses the active `Base3\ResourceFoundation\Api\IManagedFileStorageService`; MissionBay never implements a parallel upload service or file store. In ILIAS this binding is supplied by Base3Ilias; other hosts can provide their own implementation without MissionBay changes. The existing ILIAS chatbot upload endpoint remains untouched. `AgentConfigurationService` remains the sole configuration owner, and first discards unfinished FileManager sessions and then deletes managed storage before removing a non-fixed agent record. The configured storage backend must dispatch the existing `ManagedFileStorageDeletingEvent` before deleting a collection so MissionBay can remove external provider file references; the supplied ILIAS backend does this. This event behavior is not declared by `IManagedFileStorageService` itself and must be checked for other host implementations. Fixed agents may manage their resource collection but cannot be deleted.

During execution, the manually started agent, `ScheduledAgentRunnerJob`, and configured/available sub-agent tools pass the actual target `agent_id` and `agent_config_group`. `ConfiguredChatModelAgentResource` resolves these keys before any inherited chatbot owner context. The chatbot continues using its original chatbot owner keys. Only PDF files are supported by the current provider-file-reference integration, and the chosen chat model must implement `IAiFileCapableChatModel` when files exist. This is not a new RAG or indexing pipeline.

### Agent editor save in embedded hosts

The agent editor uses one BASE3 save endpoint and the existing agent form validation.
It sends settings as `application/x-www-form-urlencoded`, not `multipart/form-data`:
file resources use the separate existing FileManager endpoint. The URL-encoded
request preserves PHP bracket field names for profiles, policy settings, and
capability overrides. The modal explicitly handles its own submit events and
validates required controls without allowing native page navigation. It closes
only after a successful JSON response with `mode=save`, `action=saved`, and the
matching `record.agent_id`. An error or unexpected response leaves the editor
open and shows a failure, rather than silently treating a grid response as a
save. These rules apply uniformly to standalone BASE3 and embedded hosts.

### Agent list with unavailable runtimes

The Agent Admin grid uses persisted settings and the existing runtime registry only for optional summaries from installed runtimes. A stored agent referencing a runtime that is not installed on the current platform remains listed with its original runtime ID, even if the editor cannot load that runtime configuration. This is deliberately different from editing and execution: the strict selector still rejects an unavailable runtime, without changing the agent or selecting a substitute.

## Provider configuration

| Display name | Settings group |
| --- | --- |
| `connectionconfigdisplay` | `connection` |
| `llmconfigdisplay` | `service-llm` |
| `embeddingconfigdisplay` | `service-embedding` |
| `imageconfigdisplay` | `service-image` |
| `searchconfigdisplay` | `service-search` |
| `vectorsearchconfigdisplay` | `service-vectorsearch` |
| `vectorstoreconfigdisplay` | `service-vectorstore` |
| `workspaceconfigdisplay` | `service-workspace` |
| `parserserviceconfigdisplay` | `service-parser` |
| `speechtotextconfigdisplay` | `service-stt` |
| `texttospeechconfigdisplay` | `service-tts` |

### Connections

The Provider / Connections display uses the existing ClientStack ModularGrid and ModularDialog components. The blue New connection button, reload, search and reset share the standard toolbar; driver, authentication type, enabled-state and origin filters occupy the second zone. The table uses the standard administrative viewport and loads 50 records at a time with `InfiniteScrollPlugin`. There are no paging controls. The rightmost header menu controls column visibility, and the row menu provides Edit for editable rows and Delete connection only for custom rows. Scope and timeout are available as optional columns. Composite cells use the shared `createCellPills()` renderer, as in the profile grids, to keep category pills at content width.

New and existing connections use the same record editor. Existing IDs and fixed names are immutable. Available fixed connections are identified by their translated origin suffix. A read-only definition cannot be edited or deleted. Excluded definitions are absent from the grid and server-side mutation is refused. The editor uses the installed connection-driver defaults and the actual `IConfigValueResolver` schemas, including fixed, environment, configuration, file and additional resolver modes. A mode without fields uses its JSON payload editor. Fixed secrets are masked, may be retained without returning their value, and may be explicitly replaced. No-auth removes the authentication secret. Failed saves leave the editor and entered fields open. There is no change to service references, connection IDs or the `connection` settings representation.

`connectionconfigdisplay` retains the existing authorized `list`, `save` and `remove` operations. The `list` response retains the existing fields and adds `data.total`; optional `page`, `pageSize`, `search`, `sort`, `direction` and `filters` request fields apply to the complete effective connection catalog before slicing. Without page parameters the complete result is returned. Mutations require POST and the `X-Requested-With: XMLHttpRequest` header; cross-site and same-site cross-origin fetch metadata is rejected. The host must not enable cross-origin access to this administration endpoint. The existing feature authorization is checked on every action, not just tab rendering. Direct callers of the former form API must use the same protected POST contract.

Regression commands from the application root (with the installed BASE3 modules): `php plugin/MissionBay/test/Display/ConnectionConfigSmoke.php` and `python plugin/MissionBay/test/Display/ConnectionConfigGridTest.py`. The PHP smoke exercises the real endpoint, resolvers and shared auth-header builder. The connection display rejects unsupported actions; provider checks remain in the existing service tests. The browser regression uses the actual PHP template and ClientStack assets with a simulated endpoint; it does not prove embedded-host integration or live provider connectivity.

The service displays share `AbstractServiceConfigDisplay` behavior so configuration, driver schemas and service tests are presented consistently.

### Language models (LLM)

Provider / Language models uses the standard ClientStack ModularGrid administration layout with a blue New LLM button, reload, search, reset, connection, driver and state filters, shared pill renderers, column menus and 50-record infinite scrolling without paging controls. The shared ModularDialog editor retains the connection, driver, model, enabled state, explicit numeric options and advanced options JSON. Existing IDs remain fixed. Driver defaults are applied to empty fields as before. Failed operations leave the dialog open.

The row menu offers Edit, Test LLM and Delete. Test LLM opens the same editor and immediately runs the existing service test. The editor can also test the current unsaved draft, including new entries, without saving it. Test results retain the provider test message, details and preview. The existing `IAiServiceTester` and runtime resolver remain responsible for model execution.

`llmconfigdisplay` retains the existing `list`, `save`, `test` and `remove` operations. The shared list handler supports optional `page`, `pageSize`, `search`, `sort`, `direction` and `filters` parameters; filtering and sorting precede slicing. Paged responses include `data.total`. Calls without `page` retain the original full response contract, including for other service displays. The LLM save, test and remove operations require POST with `X-Requested-With: XMLHttpRequest` and reject cross-site and same-site cross-origin fetch metadata. Direct callers must use that contract, and the host must not grant cross-origin access to the endpoint. Existing feature authorization remains required on every action.

Regression commands from the application root: `php plugin/MissionBay/test/Display/LlmConfigSmoke.php` and `python plugin/MissionBay/test/Display/LlmConfigGridTest.py`. The PHP test exercises the existing service tester and runtime resolver with a simulated chat model. The browser test uses the real template and ClientStack assets with a simulated endpoint. Neither test establishes live provider connectivity or host integration.

### Embedding services

Provider / Embedding services uses the same `ServiceConfigGrid.php` template and `AbstractServiceConfigGridDisplay` presentation/request boundary as Language models. Its concrete template declares only the embedding-specific fields, labels and defaults. The settings group remains `service-embedding`, and the `embeddingconfigdisplay` endpoint keeps the `embeddings` list and `embedding` save response keys.

The grid provides the blue New embedding service button, reload, search, reset, connection/driver/state filters, column menus and 50-record infinite scroll. Parameters summarize dimensions, batch size, normalization, both timeouts and extra options. The row menu offers Edit, Test embedding service and Delete. The shared dialog preserves fixed existing IDs, connection and driver selection, model, enabled state, dimensions, batch size, vector normalization, both timeouts and advanced JSON options. Driver selection fills only empty model, dimensions and batch size fields, as in the original editor. Boolean settings are submitted explicitly, including an unchecked normalization field. Failed saves and tests retain the draft in the open editor.

Test embedding service opens the editor and runs the existing service test; the same button tests the current unsaved draft. The existing tester resolves the configured service, embeds `ping`, and reports the vector count, returned dimensions and metadata without saving the preset. A nonempty test vector does not by itself establish compatibility with an existing vector collection. Save, test and remove require the same non-simple same-origin POST contract as Language models; existing feature authorization is unchanged. Original unpaged list calls remain supported.

Regression commands from the application root: `php plugin/MissionBay/test/Display/EmbeddingConfigSmoke.php` and `python plugin/MissionBay/test/Display/EmbeddingConfigGridTest.py`. The backend smoke uses the actual service tester and runtime resolver with simulated embedding I/O. The browser regression exercises the real shared template and ClientStack assets with a simulated endpoint. Existing LLM regressions also cover the shared presentation. These are local tests, not live provider or host integration checks.

### Speech-to-text and text-to-speech services

Provider / Speech-to-text and Text-to-speech use the same `AbstractServiceConfigGridDisplay` and `ServiceConfigGrid.php` implementation as Language models and Embedding services. The concrete templates configure the domain fields and labels; the common toolbar, standard viewport, cell pills, search, filters, column menus, infinite scrolling and ModularDialog lifecycle are unchanged. Edit, Test service and Delete service are available in the row menu. Test service also remains available inside the editor for unsaved configurations.

Speech-to-text (`service-stt`) retains required words, the realtime transcription model and additional provider options. OpenAI exposes languages, transcription delay, noise reduction, client-secret TTL, prompt and finalization timeout. Mistral exposes the fast and correction stream delays, audio chunk duration, session initialization timeout and finalization timeout. Changing the driver applies its model and option defaults as in the original speech editor; only applicable fields are submitted. The existing server-side mapping to `keywords` or `vocabulary` and the `advancedOptions` projection remain authoritative. Existing advanced options are not reconstructed from pills. Text-to-speech (`service-tts`) retains the model, required voice, audio format, speed, voice instructions and advanced JSON options. The original server-side validation and settings representation are unchanged.

Both displays retain their existing list and save response keys (`speechToTextServices` / `speechToTextService`, `textToSpeechServices` / `textToSpeechService`). Calls without `page` keep their original full-list response. The shared grid searches and sorts speech-specific fields via the same list operation. Save, test and remove use the same non-simple same-origin POST contract as Language models. The existing feature authorization still protects every action. Direct callers must use the protected request contract; the host must not allow cross-origin access to the endpoints.

STT testing creates a realtime session through the existing service tester, returning session metadata but not the client token. It does not record microphone input or establish that a browser microphone stream works. TTS testing synthesizes the existing fixed text `ping` and reports audio size and MIME type; it does not provide audio playback. Neither test saves the current preset. Provider diagnostics and failures remain available inside the open editor.

Regression commands from the application root: `php plugin/MissionBay/test/Display/SpeechConfigSmoke.php` and `python plugin/MissionBay/test/Display/SpeechConfigGridTest.py`. The backend smoke exercises the real configured service tester and resolver using simulated OpenAI and Mistral provider responses. The browser regression reads the real driver defaults and uses the shared template and ClientStack assets with a simulated endpoint. These tests do not establish live provider, microphone, audio playback or host integration behavior.

### Image generation and search services

Provider / Image generation and Search use the same `AbstractServiceConfigGridDisplay` and `ServiceConfigGrid.php` implementation as the other converted provider editors. The existing standard toolbar, administrative viewport, shared cell pills, column menus, filters, 50-record infinite scrolling and ModularDialog lifecycle are retained. Edit, Test and Delete are available in the row menu; a test can also be run from the editor before saving. Existing IDs remain fixed.

Image generation (`service-image`) retains the connection, driver, model, enabled state, request and connection timeouts, schema-defined generation fields and advanced JSON options. The shared editor renders the selected driver's property metadata (including required fields, enums, numeric bounds, defaults and boolean fields) using the existing form styles. The installed OpenAI and OpenAI-compatible definitions provide size, quality, output format, background, moderation, image count and output compression. Mistral has no additional schema fields. The connection selector restricts new selections to supported connection types, as in the previous editor. Changing the driver applies its model and generation defaults and retains the explicit timeout settings. Existing advanced options are not reconstructed from summary pills. Driver-owned fields are excluded from the advanced JSON presentation, and additional keys are retained. Connection endpoint and authentication fields remain owned by Connections, not the image service.

Search (`service-search`) retains search context size, external web access, return token budget, tool choice, maximum result count, allowed and blocked domains, both timeouts and advanced JSON options. The server's existing `isModelRequiredForDriver()` policy is exposed as `modelRequired` in the search driver metadata, so the dialog does not maintain a separate provider-name-based decision. Both built-in search drivers require a model. Additional definitions may make the model optional for configuration; the existing runtime resolver still requires a model for execution. Driver changes apply the existing defaults. Domain normalization and option validation remain in the existing server display.

The existing list and save response keys (`images` / `image`, `searches` / `search`) and settings groups are retained. Calls without `page` retain the full-list response, with the additive search driver metadata described above. The shared grid searches, filters and sorts the existing list before slicing. Image parameters summarize stored schema options; sortable numeric fields include both timeouts. Search parameters also expose the context, result count and other existing display fields; domain text is searchable. Save, test and remove use the same non-simple same-origin POST contract as the other converted service editors, in addition to existing feature authorization. Direct callers must use this contract.

The configured image tester requests a single minimal test icon at `1024x1024` with low quality and reports the returned image count and metadata, not image bytes or a preview image. The configured search tester sends the fixed query `OpenAI`, limits the test to one result, uses low search context and a 20-second runtime timeout override, and reports answer text, result/citation counts and metadata. These are the existing tester overrides; tests do not exercise every generation or search setting. Neither test persists the draft. Provider diagnostics remain available in the open dialog.

Regression commands from the application root: `php plugin/MissionBay/test/Display/ImageSearchConfigSmoke.php` and `python plugin/MissionBay/test/Display/ImageSearchConfigGridTest.py`. The backend smoke uses the existing configured service tester and runtime resolver with simulated image and search responses for all five built-in driver definitions. The browser test renders the actual shared template and ClientStack assets with a simulated endpoint and also exercises extension-supplied schema fields. These tests do not establish live provider behavior or embedded-host integration.

### Parser, vector store and vector search services

Parser services, Vector Stores and Vector Search use the same `AbstractServiceConfigGridDisplay` and `ServiceConfigGrid.php` as the other service editors. The toolbar, viewport, infinite scrolling (50 records per block), shared cell pills, filters, column menus and ModularDialog lifecycle remain the same. Existing IDs remain fixed. Edit and Delete are available in the row menu. Parser and vector-store services also expose their existing Test action in the menu and editor, including for unsaved drafts. The internal engine is not an editable model field.

Parser services (`service-parser`) retain their connection, driver, name, enabled state, content type, supported input types, priority, maximum bytes, multipart file field, request and connection timeouts and advanced JSON options. Changing the driver applies its existing defaults. Supported input types are represented as a newline-separated list in the editor and normalized by the existing display. The parser-specific test continues through `IConfiguredParserServiceResolver` and `IParserServiceTestService`; its result includes driver, connection, input, duration, parsed text length and preview. The tester uses a synthetic sample appropriate to the supported input types, checks the marker in the output and cleans up temporary test files on success or failure. The test does not save the draft.

Vector stores (`service-vectorstore`) retain their connection, driver, name, enabled state, payload-index option, both timeouts and advanced JSON options. The existing configured Qdrant tester reads `/collections` and reports the result, including the collection count. This test does not create collections or verify indexing or search behavior and does not save the draft.

Vector search (`service-vectorsearch`) retains its connection, driver, name, enabled state, required collection and advanced JSON options. Its existing feature authorization is unchanged. No service-test action is presented because there is no existing vector-search tester. The supplied MissionBay package contains no registered `IServiceDriverDefinition` for this service type. Driver discovery remains unchanged; extensions can supply definitions through the existing class map. With no registered drivers, the editor presents the localized unavailable-driver state and cannot save a new configuration. No new production driver or runtime implementation is introduced.

The existing list and save response keys (`parsers` / `parser`, `vectorstores` / `vectorstore`, `vectorsearches` / `vectorsearch`) and settings groups are retained. Calls without `page` retain the full-list response. Grid list requests filter and sort before slicing. Connection endpoint and authentication remain owned by Connections. Save, remove and supported tests use the same protected AJAX POST contract as the other service grids, in addition to the existing feature authorization. Direct callers must use POST with `X-Requested-With: XMLHttpRequest`; cross-site and same-site (different origin) fetches are rejected by the existing request boundary.

Across all ten service grids, the fixed GET `list` action is encoded by the injected `ILinkTargetService`. `ServiceConfigGrid.php` appends only the dynamic list query parameters. This keeps the WordPress dispatch action intact without changing the existing list contract, POST mutation precedence, same-origin gate, feature decision or connection grid. The same list URL works with the standalone and ILIAS link adapters.

Regression commands from the application root: `php plugin/MissionBay/test/Display/ParserVectorConfigSmoke.php` and `python plugin/MissionBay/test/Display/ParserVectorConfigGridTest.py`. The smoke exercises the actual configured parser and vector-store test paths with simulated provider responses. The browser test uses the actual templates and ClientStack assets with simulated endpoint responses. Vector-search coverage includes both no registered drivers and a test-only driver definition exercising the existing configuration extension point. These tests do not establish live provider or embedded-host behavior.

## Retrieval and embedding

| Display name | Responsibility |
| --- | --- |
| `embeddingorchestratorconfigadmindisplay` | select embedding preset, vector-store preset and logical collection key |
| `retrievalcollectionadmindisplay` | ModularGrid collection administration with explicit provider and schema selection |
| `retrievalsearchadmindisplay` | test retrieval searches through configured presets |
| `retrievalvectorpointsadmindisplay` | inspect vector index points on the selected collection provider |

Collections is the first Embedding tab. It uses the shared ModularGrid and ModularDialog components. Configure connections, embedding services (including dimensions) and vector-store services first; then configure collections; then configure component presets and the existing orchestrator. The list and editor display the configured provider names and the translated collection definition labels; saves retain the technical identifiers. Definitions supply their own label in `lang/RetrievalCollectionDefinitions/<language>.ini`, with the section named by `getName()` and the key `label`. The administration layer uses the same repositories and interfaces as runtime code. It should not maintain a second mapping for collections or providers. Vector point inspection requires its existing administration authorization and applies the selected schema's collection-owned native read policy, where implemented. It can return fewer points than requested after current authorization checks; the existing backend paging cursor remains usable. Do not rebind protected indexed data to an unprotected definition.

## AJAX and embedding hosts

Many MissionBay displays are used inside embedded administration shells and tab controls. Display actions should return their own response content and avoid assumptions that a full page reload is available unless the surrounding host integration explicitly provides one.

## Adding an administration display

Use the normal BASE3 display discovery model:

1. implement the appropriate display/output contract
2. use a stable lowercase `getName()`
3. receive services through constructor DI
4. keep the display responsible for UI orchestration, not provider business logic
5. reuse settings repositories and service test services already used by runtime code
6. resolve static assets through `IAssetResolver`

## Collection backend status and details

The Collections grid shows physical backend status and the reported point count alongside local configuration status. Opening the list or selecting Reload reads the configured backend once per complete mapping through `IRetrievalIndex::getInfo()`. Confirmed absence, confirmed existence (including zero points), an unavailable or invalid response, and an incomplete mapping are distinct. Expand a row or use Show details to inspect the expected vector and payload schemas and, when available, actual backend vector configuration, payload indexes, health, counts and raw backend information. These reads never create a collection, modify indexes or retrieve point contents. The local expected schema remains available when a configured backend is unreachable. No alternative provider is selected. The configured connection timeout applies to these requests. Creating or deleting a collection remains an explicit operation with confirmation; the list reloads its status afterward. Create is disabled for confirmed existing collections and Delete for confirmed absent collections. Extra physical indexes are shown, not automatically removed.

### Agent configuration selection and export

All seven Agents tabs support the same shared selection frame, confirmed clipboard
copy and JSON/CSV export. Component Presets retains its existing implementation.
Agents, Effective Composition, Orchestrators, Tool Profiles, Memory Profiles and
Context Profiles reuse the existing `ProviderConfigTransfer.php` contribution
and `ConfigurationRecordExport` serialization boundary. The five owning displays
retain their own authorization, record projection, list predicates and sorting.
The memory and context administration tabs use their shared display once.

| View | Export projection |
| --- | --- |
| Agents | `id`, `label`, `enabled`, nested effective `settings` using the existing diagnostic projection, without `tool_approval_grants`. |
| Effective Composition | Existing list summary: `agent_id`, `label`, `enabled`, `chatmodel`, `orchestrator_profile`, `tool_profile_count`, `tool_profile_text`, `memory_profile`, `context_profile`, `expert_overrides`, `status`, `status_detail`. |
| Orchestrators | Full profile DTO: `id`, `label`, `description`, `enabled`, `mode`, `max_tool_loops`, `optional_stages`, `stage_ids`, `capability_selection`, `model_decision`, `deliberate_planning`, `builtin`. |
| Tool Profiles | `id`, `label`, `description`, `type`, `enabled`, `internal_enabled`, `mcp_enabled`, `mcp_fixed_bearer_enabled`, `mcp_credential_enabled`, `token_configured`, `tools`. Never the bearer token. |
| Memory Profiles | `id`, `label`, `description`, `enabled`, `memories` (preset IDs). |
| Context Profiles | `id`, `label`, `description`, `enabled`, `contexts` (preset IDs). |

Use the existing feature authorization and same-origin AJAX POST boundary for
file and clipboard exports. Selected scope resolves all explicit IDs, regardless
of the active filter or loaded page. Filtered scope reuses the list predicates
and ordering without its page slice. All scope includes disabled configurations
and fixed definitions where applicable. Memory and context administration includes
disabled profiles through the existing resolvers' optional `includeDisabled`
argument; runtime selectors retain the default enabled-only behavior.

The agent projection masks known sensitive setting keys and secret fields in
available policy schemas; arbitrary custom settings and free text are not
certified secret-free. Actor-specific tool approval grants are not transferable
agent defaults. Review all configuration exports before committing or sharing
them. Effective Composition exports the existing summary, not a bulk execution
of the detailed composition inspector. It does not execute agents or perform
additional tool discovery. The nested orchestrator configuration comes from the
existing full profile representation, not the derived boolean used for display.
JSON retains nested structures; CSV is the report representation. Export is
read-only, not an import, migration, permission grant or automatic activation.

Regression: `python plugin/MissionBay/test/Display/AgentConfigurationExportBrowserTest.py`
uses the actual six display endpoints, profile resolvers, ClassMap, SettingsStore,
report exporters and TabControl/ClientStack components. Host authorization and
clipboard/network transport are fixture boundaries. The existing provider and
agent administration regression tests remain applicable to the shared contribution.


### Provider / Workspaces

Workspace services reuse the standard provider grid, editor, selection/export,
connection/driver/status filters, pagination, feature authorization and
same-origin POST mutations. Select a configured HTTPS Bearer HTTP connection
and the BASE3 AgentSandbox driver, and enter a technical service identifier,
name and optional transfer/time limits. The selected driver's internal model
default is not a conversation identifier. Delete removes only the configuration
record, not user data on the remote server. The Test action is read-only and
checks the draft's authenticated compatibility. The existing provider and
connection activation checks are authoritative on use.

The owning feature is `workspaceconfigsettingstab`; its display is
`workspaceconfigdisplay`. All 12 MissionBay languages have the matching
settings, administration and resource labels. There is no new navigation,
grid or authorization implementation. See [configured services](configured-services.md)
and [AgentSandbox](agentsandbox/Integration-und-Vertragsregeln.md).

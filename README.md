# MissionBay

## Purpose

MissionBay is the BASE3 implementation plugin for configurable AI services, agent execution, AgentFlow processing, tools, retrieval, MCP integration, parsing, speech, remote workspaces, and the MissionBay administration surfaces.

It builds on the stable contracts from `AssistantFoundation` and is designed to remain replaceable at the foundation boundary. `AssistantRuntime` can route generic assistant requests to MissionBay without making consumers depend directly on MissionBay implementation classes.

This package contains several related but distinct runtime areas:

* configurable AI connections and service presets
* component presets for reusable agent resources
* compiled MissionBay agent flows
* the staged assistant tool loop
* memory, context, capability and orchestrator profiles
* tool approval, durable suspension and deterministic resume support
* retrieval collections and vector-search resources
* parser, embedding, image, search, STT and TTS services
* inbound and outbound MCP support
* administration displays and service tests
* event-based AI usage and tool auditing
* scheduled agent execution

The most important architectural rule is that MissionBay uses existing BASE3 composition mechanisms. It does not create a parallel container or a second plugin registry.

```text
BASE3 container
  known shared services

BASE3 IClassMap
  discoverable implementations

BASE3 configured components
  configured instances of classmap-discovered implementations

ISettingsStore
  editable MissionBay definitions and profiles

IStateStore
  operational runtime state
```

## Package relationships

```mermaid
flowchart TD
    AF[AssistantFoundation] --> AR[AssistantRuntime]
    AF --> MB[MissionBay]
    AR --> MB
    MB --> MBI[MissionBayIlias]
    MB --> MBR[MissionBayReporting]
```

`AssistantFoundation` owns stable contracts and DTOs. `AssistantRuntime` owns generic runtime routing and shared runtime services. MissionBay implements the concrete MissionBay runtime. Extension packages such as MissionBayIlias and MissionBayReporting add host or domain-specific behavior.

## Bootstrap and lazy composition

`MissionBayPlugin::init()` is composition code only.

A dedicated test, `MissionBayPluginLazyInitTest`, protects this rule. Plugin initialization must not resolve runtime services from the container. Runtime objects are registered as lazy factories. Configured stage and action-policy definitions are registered as declarative `ComponentDefinition` parameters.

This is significant because MissionBay is used in embedded BASE3 installations where initialization happens during host bootstrap. Service construction, database access, settings loading, network calls, model creation, and request-specific work must happen only when the corresponding service is actually used.

See [docs/bootstrap-and-lazy-composition.md](docs/bootstrap-and-lazy-composition.md).

## Managed file resources for configured agents

The Agent Admin editor uses the shared ClientStack FileManager through MissionBay's host-independent `AgentFileManagerOutput`. The output delegates all file operations to the existing `Base3\ClientStack\FileManager\FileManagerHttpService` and the application's `IManagedFileStorageService` binding. MissionBay advertises the upload endpoints through the normal `ILinkTargetService` only when a managed storage implementation is registered; no ILIAS project wiring is required. Without a storage implementation the editor remains usable but file uploading is unavailable. The provided snapshot includes the ILIAS-managed backend; standalone or other embedded platforms must select their own backend implementation of the existing ResourceFoundation contract. New stored agents receive an immutable UUID v4 and are initially persisted as disabled drafts; fixed agent definitions and pre-existing IDs retain their original identities. Uploads use the canonical owner `agent/<agent_id>/collection`. The agent runtime resolves that same owner for manual, scheduled and delegated execution. Chatbot file resources remain on their existing chatbot owner. Deleting a stored agent discards staged upload sessions and removes its managed collection through the configured `IManagedFileStorageService` before deleting the agent record. Only PDF-based file resources are currently forwarded to compatible LLM services; deployment/provider retention must be considered separately. The Agent Admin save action uses a URL-encoded settings request (separate from FileManager uploads), intercepts native form submission in embedded hosts, and closes the editor only after the expected save confirmation and matching agent ID. See [docs/administration.md](docs/administration.md).

**Consumer requirement for attached agent files:** a custom `AgentExecutionRequest` must pass `context['agent_id']` with the configured agent ID and `context['agent_config_group'] = 'agent'` together. MissionBay uses this trusted owner pair to resolve the `agent/<agent_id>/collection` file resources. An `agent_id` without the matching group does not attach the files, even when the call itself succeeds; chatbot context keys do not substitute for this pair. See [docs/agent-execution-context.md](docs/agent-execution-context.md) for the complete DI/DTO example, security rules and verification checklist.

The Agent Admin grid reads stored agent settings without selecting an execution runtime or building an editor form. Agents configured for a runtime not installed on the current host stay visible with their original runtime ID; their unavailable runtime is not silently replaced. Editing or running such an agent still requires its configured runtime.

## Runtime entry points

MissionBay exposes three primary runtime services used by higher-level assistant integrations:

```text
AgentExecutionService
AgentConversationService
AgentTextTaskService
```

`AssistantRuntime` discovers a MissionBay runtime adapter and routes generic foundation requests to the active runtime. MissionBay-specific flow compilation remains inside MissionBay.

Agent compilation starts from settings in the `agent` group. The compiler requires exactly one chat model preset and can apply:

* an orchestrator profile
* one memory profile
* one context profile
* multiple tool profiles
* directly attached component presets
* optional expert capability overrides

The resulting definition contains one `aiassistantnode`, configured resources, docks and the selected stage pipeline.

See [docs/architecture.md](docs/architecture.md), [docs/component-presets.md](docs/component-presets.md), and [docs/agent-stage-pipeline.md](docs/agent-stage-pipeline.md).

## Default staged agent pipeline

When no explicit stage list is supplied, MissionBay activates this ordered pipeline:

```text
capability-discovery
capability-selection
model-decision
action-policy
tool-execution
context-compaction
tool-observation
semantic-verification
```

Additional discoverable stage definitions include `ai-capability-selection` and `final-answer-regenerate`. Availability does not mean automatic activation. The active order comes from the default list or an orchestrator profile.

The detailed agent runtime is documented in:

* [docs/agent-stage-pipeline.md](docs/agent-stage-pipeline.md)
* [docs/agent-orchestration-services.md](docs/agent-orchestration-services.md)
* [docs/agent-capability-catalog-and-selection.md](docs/agent-capability-catalog-and-selection.md)
* [docs/agent-capability-providers-and-modules.md](docs/agent-capability-providers-and-modules.md)
* [docs/agent-effective-composition.md](docs/agent-effective-composition.md)
* [docs/agent-state-and-result.md](docs/agent-state-and-result.md)
* [docs/agent-memory-and-context.md](docs/agent-memory-and-context.md)
* [docs/agent-memory-context-profiles.md](docs/agent-memory-context-profiles.md)

## Approval and mutation safety

MissionBay distinguishes tool capability from authorization to commit a mutation.

The staged path can classify actions, require approval, suspend execution, persist a server-owned suspension handle, resume deterministically, validate action fingerprints and apply a final mutation commit guard. The existing final-response guard checks buffered mutation claims using the mutation ledger and current-turn model-visible observations, including returned program evidence. A successful command and an independently verified post-condition remain distinct.

Nested agent calls through `RunConfiguredAgentTool` and `RunAvailableAgentTool` use the same suspension and resume mechanism. An A to B to C chain exposes only the outermost opaque handle, preserves completed tool-batch results and reuses the existing parent orchestration state. Explicit approval or denial reaches the original child action; already completed sibling tools are not invoked again. The scope of reusable chat-wide or agent-wide approvals is not expanded by this change.

The relevant documents are:

* [docs/agent-hitl-phase-1.md](docs/agent-hitl-phase-1.md) (phase 1 diagnosis, phase 2 integration and phase 3 delegated execution)
* [docs/agent-action-approval-and-resume.md](docs/agent-action-approval-and-resume.md)
* [docs/agent-durable-suspensions.md](docs/agent-durable-suspensions.md)
* [docs/agent-mutation-commit-guard.md](docs/agent-mutation-commit-guard.md)
* [docs/agent-tool-development.md](docs/agent-tool-development.md)
* [docs/agent-tool-contract-validation.md](docs/agent-tool-contract-validation.md)

## AgentFlow runtime

MissionBay also provides a general declarative flow runtime. Flow implementations are discoverable through `IClassMap` and created through `IAgentFlowFactory`.

Current flow implementations are:

* `strictflow`
* `dynamicaiflow`

A flow consists of nodes, connections, initial values, resources and dock assignments. Nodes and resources are selected by their stable `getName()` value.

Concrete resources are organized under `src/Resource/` by primary capability and
implementation (for example `AgentTool/Weather/`, `AgentMemory/Database/` and
`ChatModel/Configured/`). Resources that implement multiple agent roles remain one
class. The two shared abstract bases retain their existing root namespace.
See [docs/flows-nodes-and-resources.md](docs/flows-nodes-and-resources.md)
and [docs/source-map.md](docs/source-map.md) for the structure and full inventory.

Current factory usage is:

```php
$context = $contextFactory->createContext('agentcontext', null, [
    'source' => 'example'
]);

$flow = $flowFactory->createFromArray(
    'strictflow',
    $definition,
    $context
);

$result = $flow->run([
    'prompt' => 'Explain BASE3.'
]);
```

Do not construct flows through obsolete static `AgentFlow::fromArray()` examples. The factory and `IClassMap` are the current construction boundary.

See [docs/flows-nodes-and-resources.md](docs/flows-nodes-and-resources.md).

## Configured component presets

Reusable component presets have one configuration owner, `IAgentComponentPresetRepository`. It combines permanent ClassMap-discovered `IAgentComponentPresetDefinition` classes with operator-managed records and editable overrides in the existing SettingsStore group:

```text
agent-component-preset
```

A preset identifies a discoverable resource implementation and may contain configuration, capability declarations and dock references. Fixed definitions are available without stored records or installation steps. Their ID, label, resource type and declared capabilities are code-owned; `isEditable()` controls whether settings may be saved. Read-only definitions cannot be saved or deleted, and editable definitions cannot be renamed or deleted. Existing custom records retain their CRUD operations. The preset administration, agent and tool-profile choices, catalog and runtime use the same effective records. The canonical materializer creates fresh runtime resources for each top-level materialization and recursively materializes docked presets.

The main services are:

```text
IAgentComponentPresetRepository
IAgentComponentPresetCatalog
IAgentComponentPresetMaterializer
IAgentComponentPresetFlowExpander
IAgentComponentFlowBuilder
```

See [docs/component-presets.md](docs/component-presets.md).

MissionBay includes the fixed, enabled and default-available `time_context` preset for date and time context, using the existing `timememoryagentresource`. It needs no stored record, configuration or automatic attachment. Existing context-profile references to that ID remain valid.

## Connections and configured services

Provider connections live in the `connection` Settings Store group. Service presets reference a connection and a service driver. Provider / Connections uses the shared ModularGrid with infinite scrolling, a ModularDialog editor with the existing dynamic authentication schemas, and per-row edit and delete actions. Connection credentials are exercised through the existing service tests. See [administration](docs/administration.md) and [configured services](docs/configured-services.md).

Provider / Language models uses the same ModularGrid layout and infinite scrolling. The shared dialog retains all model configuration options and supports testing the current draft without saving. The row menu provides edit, test and delete actions using the existing model-test service.

Provider / Embedding services shares the same service-grid implementation with Language models, including the standard toolbar, pills, infinite scrolling and editor. Embedding-specific fields and the existing embedding test (vector count and returned dimensions) remain available without changing the runtime or indexing pipeline.

Provider / Speech-to-text and Text-to-speech use the same service-grid and dialog implementation. The existing OpenAI and Mistral speech fields, driver-specific defaults, advanced options and draft tests are retained. STT tests create a realtime session without exposing its client token; TTS tests report audio size and MIME type without returning the audio. See [administration](docs/administration.md) for the shared request contract and regression commands.

Provider / Image generation and Search services use the same shared service grid and editor. Image generation fields are rendered from the selected driver's schema, and the existing server-side model requirement determines whether a search driver requires a model. Both retain the existing service tester, including its bounded test parameters and support for unsaved configurations. See [administration](docs/administration.md) for details and regression commands.

Parser, Vector Store and Vector Search configuration now complete the provider administration conversion to the shared service grid and editor. Parser and vector-store tests retain their existing execution and result contracts. Vector Search retains its existing driver discovery, collection setting and authorization feature without adding a test operation to the UI. See [administration](docs/administration.md) for details and regression commands.

Current service groups are:

| Group | Runtime purpose |
| --- | --- |
| `service-llm` | chat model services |
| `service-embedding` | embedding services |
| `service-image` | image generation |
| `service-search` | provider-backed web search |
| `service-vectorsearch` | vector-search services |
| `service-vectorstore` | vector index and inspection services |
| `service-workspace` | personal remote sandbox and workspace provider services |
| `service-parser` | document parser services |
| `service-stt` | speech-to-text |
| `service-tts` | text-to-speech |

`ConfiguredServiceRuntimeResolver` resolves exactly the configured driver through `IClassMap`, resolves the referenced connection and secret, constructs the implementation and applies runtime options. It does not invent a fallback driver chain.

See [docs/configured-services.md](docs/configured-services.md) and [docs/service-drivers.md](docs/service-drivers.md).

For GPT-6 and other OpenAI reasoning models using native function tools, configure the `openai-responses` driver with the existing OpenAI HTTP connection. It sends requests to `/v1/responses` and supports stateless streaming, multi-step function calls, PDF file references and `reasoningEffort` (default `medium`). Its request does not send `temperature` or `top_p`, even if those fields remain populated on a copied LLM preset. Existing `openai-chat` and `openai-compatible` services continue to use Chat Completions unchanged.


## Retrieval and indexing

MissionBay separates a logical collection key from a physical vector-store collection name.

The mapping is stored in:

```text
retrieval-collection
```

The active embedding composition is stored in:

```text
embedding-orchestrator/default
```

with the fields:

```text
embedding_preset
vector_store_preset
collection_key
```

The collection definition owns schema, representations, agent-visible filter fields and payload projection. A host-specific package may replace `IRetrievalCollectionDefinition`, as MissionBayIlias does.

See [docs/retrieval-and-vector-search.md](docs/retrieval-and-vector-search.md), [docs/parsing-and-indexing.md](docs/parsing-and-indexing.md), and [rag-payload-spec.md](rag-payload-spec.md).

## MCP

MissionBay supports both MCP server and MCP client operation.

Inbound MCP exposes exactly `missionbay_search_tools` and `missionbay_execute` for dynamic discovery, single calls and bounded read-only programs. Authorized profile functions and contracts are resolved per request, so profile edits do not change the public MCP specs. Resources and prompts remain available; client-side approval of concrete mutations is still required. Outbound Streamable HTTP MCP servers can be represented by `mcpclientagentresource` and integrated into normal tool profiles.

See [docs/mcp.md](docs/mcp.md) and [docs/mcp-client-agent-resource.md](docs/mcp-client-agent-resource.md).

## Speech

MissionBay provides configured speech services for:

* speech-to-text
* realtime speech-to-text sessions
* text-to-speech

Current provider drivers cover OpenAI and Mistral. Consumers depend on AssistantFoundation speech contracts, while MissionBay resolves the configured service preset.

See [docs/speech.md](docs/speech.md).

## Administration

MissionBay contains administration displays for agents, connections, component presets, composition inspection, LLMs, embeddings, images, parser services, search, vector services, retrieval collections, vector points, retrieval tests, speech, tool profiles, context profiles, memory profiles, orchestrator profiles, logs and user preference definitions.

See [docs/administration.md](docs/administration.md).

For the chatbot resource FileManager, `AgentConfigFormSection` uses the document base directory for relative action URLs from BASE3 link targets. Absolute action URLs supplied by host integrations, including ILIAS, remain unchanged. The FileManager HTTP adapter and the host-owned authorization rules are reused without modification.

## Settings groups

MissionBay currently owns or consumes these editable settings groups:

```text
agent
agent-component-preset
agent-orchestrator-profile
agent-memory-profile
agent-context-profile
tool-profile
connection
service-llm
service-embedding
service-image
service-search
service-vectorsearch
service-vectorstore
service-workspace
service-parser
service-stt
service-tts
retrieval-collection
embedding-orchestrator
```

See [docs/settings-and-configuration.md](docs/settings-and-configuration.md).

## Conversation storage, identity and optional encryption

MissionBay supplies `routedconversationmemoryagentresource`, which exposes one agent-memory slot and routes through required database and session resource docks according to the trusted BASE3 user identity. The database branch stores readable `owner_type=user` and native `owner_id`; anonymous conversations stay in the active session backend. Persistent conversations and messages support versioned, optional at-rest encryption (`none` when unassigned). KeyHarbor owns the encryption profiles, source definitions and historical keys through `CredentialFoundation` contracts; BASE3 `ICrypt` owns the encryption algorithms. The schema-driven component preset editor lists available profile IDs in the database-memory resource's optional `encryptionprofile` field. Conversation migration 002 transfers existing assignments to the owning presets before removing the obsolete KeyHarbor assignment records. Historical ciphertext and profile definitions are unchanged. The schema is owned by a versioned MissionBay migration, not by constructors. Two read-only, system-wide privacy checks identify unresolved user owners and deleted chatbot configuration references without exporting personal data.

**Deployment and legacy-data requirements:** Enable the host's real `IMigrationRunner` before using the revised persistent memory; adapt memory presets to select the router and its two docks; retain and separately resolve historical owner hashes. See [conversation storage and migration](docs/conversation-storage-migration.md) for exact configuration, lifecycle deletion, encryption-key handling, host-adapter limitations and unresolved privacy responsibilities.

## State keys

Operational state is kept outside editable settings. Important prefixes include:

```text
missionbay.agent_tool_result_cache.
missionbay.agent.tool_loop.
```

Session-based conversation memory uses keys beginning with:

```text
base3_missionbay_conversation_memory_chunk_
```

Durable generic assistant suspensions are owned by AssistantRuntime, not MissionBay, and use its own state namespace.

## Events and auditing

MissionBay emits and listens to runtime events for tool starts, tool finishes, failures, action audit records and AI provider usage. Hook listeners attach event listeners during the BASE3 lifecycle.

See [docs/events-hooks-and-auditing.md](docs/events-hooks-and-auditing.md).

## Scheduled execution

`ScheduledAgentRunnerJob` is the MissionBay background job for configured agents. It is discoverable through the BASE3 worker system and reads agent definitions from the `agent` Settings Store group while using the framework job configuration for activation and scheduling behavior. Only completed agent results mark the scheduled timing policy. Suspended runs are reviewed through AgentAdmin, and the existing state store prevents automatic replay after suspension expiry. The Admin runner can explicitly grant and revoke tool-specific approvals for the same configured agent, including later scheduled runs; the current tool definition, other action policies and host authorization remain authoritative. See [docs/agent-action-approval-and-resume.md](docs/agent-action-approval-and-resume.md).

`MissionBayToolUseCleanupJob` removes tool-use audit rows after they have remained unchanged for 24 hours. It uses the BASE3 daily-window policy and runs at most once per day between 02:00 and 04:00.

See [docs/jobs.md](docs/jobs.md).

## Documentation map

* [Frequently Asked Questions](docs/faq.md)
* [Privacy and data processing](PRIVACY.md)

### Core MissionBay

* [docs/overview.md](docs/overview.md)
* [docs/architecture.md](docs/architecture.md)
* [docs/bootstrap-and-lazy-composition.md](docs/bootstrap-and-lazy-composition.md)
* [docs/settings-and-configuration.md](docs/settings-and-configuration.md)
* [docs/flows-nodes-and-resources.md](docs/flows-nodes-and-resources.md)
* [docs/component-presets.md](docs/component-presets.md)
* [docs/configured-services.md](docs/configured-services.md)
* [docs/retrieval-and-vector-search.md](docs/retrieval-and-vector-search.md)
* [docs/parsing-and-indexing.md](docs/parsing-and-indexing.md)
* [docs/speech.md](docs/speech.md)
* [docs/administration.md](docs/administration.md)
* [docs/events-hooks-and-auditing.md](docs/events-hooks-and-auditing.md)
* [docs/jobs.md](docs/jobs.md)
* [docs/testing-and-diagnostics.md](docs/testing-and-diagnostics.md)
* [docs/api-reference.md](docs/api-reference.md)
* [docs/component-catalog.md](docs/component-catalog.md)
* [docs/source-map.md](docs/source-map.md)

### Agent runtime

* [docs/agent-stage-pipeline.md](docs/agent-stage-pipeline.md)
* [docs/agent-orchestration-services.md](docs/agent-orchestration-services.md)
* [docs/agent-orchestrator-and-tool-profiles.md](docs/agent-orchestrator-and-tool-profiles.md)
* [docs/agent-capability-catalog-and-selection.md](docs/agent-capability-catalog-and-selection.md)
* [docs/agent-capability-providers-and-modules.md](docs/agent-capability-providers-and-modules.md)
* [docs/agent-effective-composition.md](docs/agent-effective-composition.md)
* [docs/agent-memory-and-context.md](docs/agent-memory-and-context.md)
* [docs/agent-memory-context-profiles.md](docs/agent-memory-context-profiles.md)
* [docs/agent-state-and-result.md](docs/agent-state-and-result.md)
* [docs/agent-action-approval-and-resume.md](docs/agent-action-approval-and-resume.md)
* [docs/agent-durable-suspensions.md](docs/agent-durable-suspensions.md)
* [docs/agent-mutation-commit-guard.md](docs/agent-mutation-commit-guard.md)
* [docs/agent-tool-development.md](docs/agent-tool-development.md)
* [docs/agent-tool-contract-validation.md](docs/agent-tool-contract-validation.md)
* [docs/agent-harness-roadmap.md](docs/agent-harness-roadmap.md)
* [docs/agent-legacy-cleanup.md](docs/agent-legacy-cleanup.md)

### Integrations and providers

* [docs/service-drivers.md](docs/service-drivers.md)
* [docs/image-generation.md](docs/image-generation.md)
* [docs/mcp.md](docs/mcp.md)
* [docs/mcp-client-agent-resource.md](docs/mcp-client-agent-resource.md)
* [rag-payload-spec.md](rag-payload-spec.md)
* [aiprompt.md](aiprompt.md)

## Development rules

When extending MissionBay:

1. Put known shared services in the BASE3 container.
2. Put discoverable implementations behind stable interfaces and `IClassMap` discovery.
3. Use configured component presets when one resource implementation needs multiple configured runtime instances.
4. Keep `MissionBayPlugin::init()` lazy and composition-only.
5. Depend on AssistantFoundation contracts from reusable consumers.
6. Keep host-specific behavior in host extension packages.
7. Keep operational state in `IStateStore`, not in editable settings.
8. Keep service and connection definitions in `ISettingsStore`.
9. Resolve secrets through configuration-value or credential boundaries rather than copying secret material into runtime profiles.
10. Preserve mandatory server-side authorization filters independently from agent-requested filters.

Host schemas that implement `IRetrievalCollectionReadAccess` are resolved through the existing collection definition. Qdrant enforces their filter as a separate conjunction and checks current native read authorization on bounded candidates before returning search, context or inspected points, independently of any optional resource docks. The native authority remains the decision owner. Existing schemas without that capability retain their previous behavior. See [retrieval and vector search](docs/retrieval-and-vector-search.md#filters).

## License

GPL-3.0.


### Tool-use privacy diagnostic

The `ToolUseLogRetentionDiagnosticCheck` is an independent, classmap-discoverable `IDiagnosticCheck` under the privacy scope. It reports only a count of rows older than 48 hours and supplies translated advice to inspect `MissionBayToolUseCleanupJob`. Cleanup continues to run on the existing 24-hour policy; the check does not delete any records. See `docs/testing-and-diagnostics.md`.

### HTTPS diagnostic for configured remote connections

The privacy diagnostics scope now includes `ExternalConnectionTransportDiagnosticCheck` in addition to tool-use log retention. It inspects the enabled HTTP connections in the existing `ISettingsStore` group `connection`, reports aggregate results and never opens a network connection or includes secrets/URLs in the output. Remote connections must have an HTTPS URL to pass; loopback development endpoints are not treated as remote.

### Vector-search configuration authorization

`Base3\MissionBay\Display\VectorSearchConfigDisplay` is a direct `IDisplay` endpoint and is not a tab in the existing Settings navigation. It checks `feature/vectorsearchconfigfeature` before serving HTML or JSON. `Base3\MissionBay\Feature\VectorSearchConfigFeature` owns that permission with the logical BASE3 `administration` group as its default audience; the effective audience remains configurable through the existing BASE3 feature administration. The feature's translated label and description are owned by `MissionBay/lang/Features/`. This does not add a navigation item, a permission backend, or a new data store.

### Feature-based AI usage visibility

`Base3\MissionBay\Feature\AiUsageReportsFeature` declares `feature/aiusagereportsfeature`. It uses the logical BASE3 `development` group as its default audience and supplies labels through MissionBay-owned translations. Host navigation can hide the AI usage tab on a denied authorization decision. The underlying reporting executor must still authorize direct report and data requests independently of the tab.

## Discoverable Settings entries

MissionBay contributes its Provider, AI Usage, Agents, Agent Tools, and
Embedding settings groups with their child tabs from `src/SettingsTab/`.
Each child has a plugin-owned `IFeature`, translated label and description in
`MissionBay/lang/Settings/`; the shared Settings renderer discovers them through
`IClassMap`. Unique feature permissions control visibility and the concrete
admin display owner enforces access to its own HTML/JSON operations.

AI Usage tabs reuse generic Vizion reports and ClientStack composites with
static report configuration. Those generic renderers must not become
MissionBay-specific authorization services; directly reachable report queries
and data sources retain their independent owner-side access requirements.

## Vector-search settings navigation

`VectorsearchconfigSettingsTab` contributes the existing `VectorSearchConfigDisplay` under Provider through `IClassMap`. It reuses `VectorSearchConfigFeature` for navigation and the existing direct endpoint checks, rather than defining a second feature. Its translated label and description live in `MissionBay/lang/Settings/` for every supported language.


### Plugin-defined, configurable fixed agents

Any BASE3 plugin can provide multiple `IAgentDefinition` classes using the
existing classmap. The shared `IAgentConfigurationService` merges these
non-deletable identities into the ordinary `agent` SettingsStore group while
keeping model, tool, memory, context and all other runtime settings editable.
Agents, Orchestrators and Component Presets present code-owned configuration origin as plain secondary text next to the technical ID and support the same Origin filter and sort. Activation is displayed in a dedicated second Status column with the shared status pill, common activation filter and sorting. See the [common administration convention](docs/administration.md#origin-of-fixed-and-custom-configurations) and [activation status](docs/administration.md#activation-status).

See [fixed agent definitions](docs/fixed-agent-definitions.md) for a complete
implementation example, compatibility rules and smoke tests.

## Historical migration readiness

The existing migration classes in this plugin now implement the independent `ILegacyDatabaseMigration` marker and declare `down(): void` that throws `MigrationException('Not implemented')`. This is not a working reverse migration. Existing `up()` behavior, migration identities, versions, and providers are unchanged. The BASE3 runner skips only the stored checksum comparison for already-applied marked migrations; unapplied migrations still run forward and are recorded in `base3_migrations`. No database data or historical records are modified by this source update. The marker may be removed after the stored checksum has been deliberately reconciled with the final unmarked source file.

## Phase 5: Reusable per-chat tool consent

The existing `MutationApprovalAgentActionPolicy` now checks an explicitly approved same-chat grant in `IStateStore` only after checking its current full tool-definition fingerprint. The grant key derives from the existing `AgentSuspensionScope` for the verified channel, conversation and actor, and is also inherited by nested agent executions. It expires 90 days after approval. `AgentActionResumeService` persists it only after an explicit `approve` with `metadata.approval_scope=conversation` and successful consumption of the one-time handle. Plain approvals and natural language do not create reusable consent. `AgentConversationService::deleteConversation()` revokes grants in that conversation scope. Existing native rights, other action policies and the current-action mutation commit guard are still enforced. The permanent agent-scoped approval from Phase 4 is unchanged.


### HITL approval regression and read-only diagnostics

The Agent Execution diagnostic scope includes `AgentApprovalContractDiagnosticCheck` for deterministic approval-envelope, fingerprint and scope invariants. It does not execute AI or tools. Additional executable `test/Display/AgentAdminApprovalAuthorizationSmoke.php` and `test/Display/AgentAdminPersistentApprovalMatrixSmoke.php` cover feature-gated administrative approvals, the real MissionBay resume boundary and negative decision cases without an LLM. A user who may administer agents under the existing `agentadminsettingstab` feature may also grant or revoke agent-scoped tool consent; no separate approval permission is introduced. See `docs/testing-and-diagnostics.md`.

## Orchestrator definitions and optional extensions

The native profiles, `DirectCallOrchestratorProfile` and `ProgramToolLoopOrchestratorProfile` implement `Base3\AssistantFoundation\Api\IAgentOrchestratorProfile`. Select `direct-call` for a regular agent without tool orchestration; memory, context, native file input and response delivery remain available. The existing repository discovers their stable IDs and validates them with the same materialization logic as stored custom profiles. New agent configurations default to `auto`. The existing compiler and profile repository select `direct-call` without tool orchestration requirements and `program-tool-loop` with them. Only opt-in definitions participate. Missing or blank legacy profile IDs still resolve to `native-tool-loop`; explicit profile IDs retain their behavior. A suspended turn retains its original resolved profile. Optional MissionBayLab contributes the five controlled profiles and ten direct provider chat resources. Configured service drivers, generic and routing resources, and the common engine remain in MissionBay. Select `program-tool-loop` for adaptive native orchestration with bounded imperative programs, existing per-action approval and a single program observation. The restricted language includes JSON truthiness, classic and for-of loops, pure array callbacks, bounded array operations, scalar template interpolation and JSON serialization without arbitrary host code. The orchestrator handles approval and resume; the model must not ask for conversational action approval. Finish or cancel pending version-1 programs before deploying the version-2 language. Small function sets are exposed immediately; supported typed functions appear once in the program contract map, while unsupported functions remain native. Larger sets are explored through the same program function using `catalog.search()` and `catalog.select()`. Both return the ordinary `status`/`output` result envelope; catalog selection remains provisional until a successful program return. The complete eligible catalog stays server-side. No additional selection stage or runtime is needed. See [Programmable tool execution](docs/agent-tool-programs.md) and [Orchestrator and tool profiles](docs/agent-orchestrator-and-tool-profiles.md).

## Phonetic encoders (5.0.1)

The existing Cologne and Soundex v1 encoders delegate to PhpStack >= 5.1.0. Names, version identifiers, normalization and token formats are unchanged. No Qdrant reindex is needed for this extraction.


### Administration UI layout

The orchestrator, tool, memory and context profile lists use the common ModularGrid administrative table viewport. ClassMap-discovered orchestrator profiles are listed without stored records, can be opened or duplicated, and cannot be overwritten or deleted; the row action for deletion is shown only for custom profiles. Domain actions precede search and reset in the first zone. Memory and context profile editors use ModularDialog with their existing record/save/delete service operations. Column sort choices are limited to the fields presented by each column.

## Collection configuration

The collection record explicitly references a configured embedding service, a configured vector-store service and a discoverable schema. The positive dense dimension comes from `service-embedding/<id>/options/dimensions`; it is neither inferred by calling the model nor editable in collection administration. Physical collection names are unique within a configured connection. Collection administration and vector point inspection use the selected collection's provider independently of the indexing orchestrator. Saving or removing a mapping does not modify physical data. Creating or deleting a physical collection is a separate explicit action. See [retrieval and vector search](docs/retrieval-and-vector-search.md) and [settings](docs/settings-and-configuration.md).

The component-preset editor stores the description without editable category, status, risk or version metadata. Embedding compositions are now addressed by explicit record IDs; the current indexing deployment still uses `default` until orchestrator-scoped queue and inventory processing is implemented. See `docs/component-presets.md` and `docs/settings-and-configuration.md`.

Indexing filters are stored on the existing embedding orchestrator record. The AssistantFoundation criterion contract and MissionBay evaluator provide host-independent AND composition; concrete criteria and translations belong to source plugins. See [configuration](docs/settings-and-configuration.md).

### Embedding source composition

`IEmbeddingSourceDefinition` is the MissionBay extension slot for source-specific parser and chunker declarations, claim limits and native payloads. The ClassMap resolves a source system without global overrides. `IEmbeddingFlowDefinitionFactory` composes the existing indexing node and component presets; `IEmbeddingIndexingRunner` executes one explicit inventory scope through the existing flow factory. The queue extractor owns the eligibility of individual claims. MissionBay owns scheduling, inventory and queue extraction. Source plugins supply native content providers and metadata.

### Embedding inventory

`EmbeddingInventoryRunner` implements `IEmbeddingInventoryRunner` and owns the existing orchestrator-scoped inventory/queue reconciliation. It discovers `IEmbeddingContentProvider` implementations through ClassMap, selects the source system, compiles filters, retains bounded cursors and performs the existing transactional upsert/delete sweep. Its result includes the number of successfully enumerated source units (`scanned`), separately from the number of changed and deleted units. `IEmbeddingSourceDefinition` supplies native indexability and ordered fingerprint metadata as well as flow declarations. No separate job or inventory store is added. Existing host jobs continue to schedule their explicit scope in this stage.


### Generic embedding job scheduling

`EmbeddingEnqueueJob` (`embeddingenqueuejob`) and `EmbeddingWorkerJob` (`embeddingworkerjob`) are discovered by the existing `DelegateWorker` and use its unchanged priority-weighted MasterWorker schedule. Each invocation runs one bounded inventory step or indexing batch. `EmbeddingOrchestratorScheduler` advances the persistent lexical ID cursor for that job before running the selected scope; the next invocation continues with the following enabled record, wrapping at the end. Failed or temporarily unavailable sources do not repeatedly occupy the same turn. Priority defaults remain 2 and 5; operators may adjust the existing job configuration to increase frequency.

The source is the unique `IEmbeddingSourceDefinition` whose collection-definition name matches the selected collection's existing mapping. Unknown or ambiguous definitions fail closed. Orchestrators reserve distinct logical collections even when disabled; the existing collection repository prevents duplicate physical mappings on a configured connection. A saved target cannot be rebound to another collection, since existing inventory and delete jobs refer to that target. A controlled move/rebuild requires an explicit future migration of that inventory. Legacy records without `enabled` remain enabled, while explicit false records are not executed. The Configuration tab is the generic orchestrator administration. Create a record with a stable ID and an optional display name, select the existing embedding and vector-store presets and an unassigned collection, set activation and configure the source-specific filters. The source and target backend are derived from the collection, not stored again. Existing records keep their IDs and target collections. A record can be disabled; deletion and rebinding require a separate, controlled inventory retirement and are not offered. Existing records without a label display their ID. The grid displays five aggregate progress buckets per orchestrator and marks unfinished inventory scans; an empty or unavailable inventory is not reported as complete. Expand one row for the existing four queue statistics and the last ten jobs, including fullscreen and live updates. The previous ILIAS progress and queue tabs are removed. The shared protected settings feature `embeddingorchestratorconfigadminsettingstab` and native system-admin authorization protect every read and write; mutations also require the existing session CSRF token. Its default audience is `development`, as for the former monitoring tabs. Deployments with customized audiences for the retired features or Configuration must review the merged feature before enabling access. No audience or permission is granted by the patch.

Native source events request scans for all configured orchestrators of that source, including disabled ones (for reconciliation on reactivation), by updating the existing per-orchestrator request marker. They never queue content directly or persist event payloads. The two rotation cursors contain only the last selected record ID, under `missionbay.embedding.schedule.<job-name>.last_id`; they do not modify existing queue, inventory, filter, embedding-cache or collection data. The legacy ILIAS scheduling classes must be removed before regenerating ClassMap. The ILIAS migration `20261208001` moves the existing activation and priority keys; explicit generic values take precedence. No runtime legacy-key lookup is used.

### Shared embedding inventory and queue schema

`EmbeddingQueueMigrationProvider` owns `base3_embedding_seen` and `base3_embedding_job` through migration `20261208002`. It creates the final orchestrator-scoped InnoDB schema, validates existing scoped tables, or upgrades the known pre-scope ILIAS schema without changing content/job identities. Incompatible legacy standalone XRM tables are rejected; no automatic reset occurs. See `docs/embedding-queue-schema.md`.

## Shared embedding queue lifecycle

The shared `embeddingqueueextractoragentresource` is composed by MissionBay, with a source-specific parser, chunker and batch size. `IEmbeddingSourceDefinition::getIndexingPayload()` provides the native parser input and permission metadata. Both `embeddingqueuecleanupjob` and `embeddingcachecleanupjob` now belong to MissionBay; their names, job configuration and daily window are unchanged. Migration `20261208003` transfers their existing StateStore keys to `missionbay.job.embeddingqueuecleanup.*` and `missionbay.job.embeddingcachecleanup.*`. Historical schema migrations and stored inventory rows are not modified. Any separately authored flow that explicitly references `iliasembeddingqueueextractoragentresource` must use the shared extractor with an explicit stored `orchestrator_id` and `collection_key`; orchestrator-generated flows require no edit.

### Targeted embedding refresh requests

The shared scheduler also accepts `requestRefreshForSource(sourceSystem, sourceKind, sourceIntIds)` for sources that implement `IEmbeddingContentLookup`. It inserts identity-only `refresh` rows in the existing `base3_embedding_job` for matching enabled scopes. Disabled scopes retain the existing scan marker for reactivation. Migration `20261208004` extends the existing job type enum and adds `ix_refresh`; no new table or worker is needed. The inventory job reuses the normal eligibility, fingerprint, upsert and delete logic, acknowledges only the selected refresh job IDs after reconciliation, and retries failed requests. The vector extractor claims only upserts and deletes and skips a native ID while a refresh is pending, checking that condition again in the claim update. During a first scan or changed filter selection, it immediately admits upserts already reconciled under the current inventory scan token, matching the current seen version and fingerprint. Unreconciled upserts and deletes wait for authoritative selection reconciliation. The same existing state markers and queue rows are used; a pending inventory does not globally block indexing. Monitoring ages and time windows use database `NOW()`, as do queue timestamps and claims. The regular full scan and existing worker scheduling remain in place. See `docs/embedding-queue-schema.md` and `docs/retrieval-and-vector-search.md`.

## Collection backend status and details

The Collections grid shows physical backend status and the reported point count alongside local configuration status. Opening the list or selecting Reload reads the configured backend once per complete mapping through `IRetrievalIndex::getInfo()`. Confirmed absence, confirmed existence (including zero points), an unavailable or invalid response, and an incomplete mapping are distinct. Expand a row or use Show details to inspect the expected vector and payload schemas and, when available, actual backend vector configuration, payload indexes, health, counts and raw backend information. These reads never create a collection, modify indexes or retrieve point contents. The local expected schema remains available when a configured backend is unreachable. No alternative provider is selected. The configured connection timeout applies to these requests. Creating or deleting a collection remains an explicit operation with confirmation; the list reloads its status afterward. Create is disabled for confirmed existing collections and Delete for confirmed absent collections. Extra physical indexes are shown, not automatically removed.

Native inventory providers may implement `IEmbeddingSelectionAwareContentProvider` to restrict candidates before the existing page limit. The existing inventory runner compiles the configured selection once and applies the same eligibility, fingerprint and deletion logic to the resulting units. There is no additional queue or schedule.

The existing Program Tool Loop additionally supports bounded `while` loops using the same interpreter, instruction and state limits, cancellation and approval/resume path as `for`. Prefer native filtering, count and compact field projections where supported. The existing retrieval tool is eligible for the Program Tool Loop via explicit collection-dependent input and output contracts for its four functions. See [agent-tool-programs.md](docs/agent-tool-programs.md) for program access, identity chaining and the `ok` result field. Physical vector schemas and indexing remain unchanged.

## Administration grid conventions

Agents, Orchestrators, Component Presets and Effective Composition use the common leading record icons and standard manual Reload caption. The Effective Composition reload is a toolbar contribution within the actual grid, using the existing agent configuration reload operation and the same grid instance; the Component Preset reload retains its confirmation.

### Component preset selection and export

The Component Presets grid supports stable-ID selection, clear selection, single-record JSON copy and selected-record JSON copy. Its green Export control supports JSON and CSV, selected/filtered/all scopes and explicit field selection through the existing display authorization and installed report exporters. Exports read effective configuration from the existing repository, not a separate registry or visible table text. The schema-marked secret placeholder is not a usable code default. Do not automatically import or activate exported definitions.


The ten service grids use a host-resolved GET list URL generated by `ILinkTargetService` with the fixed `list` action. Dynamic GET parameters only carry paging, sorting, search and filters; they must not replace the host's routing action. Existing save, test and remove requests retain the same-origin POST contract and POST precedence. The Connections grid remains unchanged.

### Provider configuration selection and export

All eleven Provider tabs use the shared selection frame, transient confirmed-copy
feedback and JSON/CSV export. The existing provider list owners authorize and
project configuration records; ConfigurationRecordExport reuses the installed
report exporters and the same selection contract as Component Presets. See
[configured services](docs/configured-services.md) for export fields, secret
handling and request semantics. No changes to provider runtime selection or
configuration persistence are required.

### Agents configuration selection and export

All seven Agents tabs offer the common selection frame, confirmed JSON clipboard
copy and JSON/CSV export with selected, filtered and all scopes and field selection.
Component Presets is unchanged. The other six tabs use the existing shared
configuration transfer and report exporters with their authoritative display
projections. Personal tool approval grants and the tool-profile bearer token are
not exported. Disabled memory and context profiles are now visible in their
administration lists, but remain excluded from the runtime selectors. See
[administration](docs/administration.md) for field contracts, privacy boundaries
and regression tests.

## Fixed settings composition

Agents, component presets, orchestrators, provider connections and provider service records use the shared CoreFoundation definition-availability contract. MissionBay supplies default-available `openai_connection` and `mistral_connection` records; they contain no credentials and initially have `enabled=false`. Existing IDs and service references are unchanged. See [configured services](docs/configured-services.md) and [fixed agents](docs/fixed-agent-definitions.md).

`IServiceConfigurationService` owns effective service records in the existing `service-<type>` groups. A connection can block an enabled service without changing its saved activation flag. Runtime selectors consider effective activation; administration retains both settings. See [configured services](docs/configured-services.md).

### Mistral image responses

The image model accepts structured image_url chunks and successful generate_image tool results in chat.multi_completion. Each JSON tool response must reference a preceding image call in the same choice and provide an HTTPS URL. Identical URLs are returned once. Assistant Markdown is ignored. The request, service configuration and usage event remain unchanged.

Calendar recurrence policies supplied by Core are discovered through the existing resolver. The timing editor displays their translated schema labels and accepts typed weekday/month lists using the shared SchemaForm checkbox list. Closed typed schemas are validated through the existing Foundation schema validator before saving; existing non-closed policy configuration handling remains unchanged.


## Personal workspaces and skills

Configure the existing HTTP connection with the AgentSandbox HTTPS endpoint
and Bearer secret. Select driver `agentsandbox-http` and model `agentsandbox-v1`
in Provider / Workspaces. Use the existing tool preset and profile editors.
The ordinary agent configuration shows enabled workspace services by their configured names in the Workspace field. Select No workspace to turn it off. Its stored value is `workspace_service`; `memory_profile` remains independent. No server update is required for this client integration.

Example settings (merge into the existing agent or chatbot configuration):

```json
{
  "agent_runtime": "missionbay",
  "workspace_service": "base3_agentsandbox",
  "memory_profile": ""
}
```

Keep the existing model, orchestrator and tool profiles. Add `workspace_execution`,
`workspace_files` and `workspace_skills` to the chosen tool profile; all three
presets must select `base3_agentsandbox`. Leaving `workspace_service` empty
keeps the previous memory-only or ordinary agent behavior. Setting
`memory_profile` to `default_memory` combines both capabilities; any supported
conversation-memory implementation can be used without workspace-specific
changes to that implementation. A scheduled agent may leave memory empty.
The existing scheduled runner supplies its identity and uses a separate
job-owned sandbox, with the same workspace across consecutive runs while ready.
It must run with a verified host actor and the workspace feature allowed.
No chatbot or chat history is required.

The existing host lifecycle binds authorized conversation/job identity to the
remote workspace in `IStateStore`; the latter must be persistent and support
atomic `setIfNotExists`. There is no new migration or memory dependency.
Explicit host file upload and installation, immutable artifact download, and
ordinary model tool operations share the existing provider. See
[API contract](docs/agentsandbox/Integration-und-Vertragsregeln.md) and
[OpenAPI 3.1](docs/agentsandbox/agentsandbox-openapi.json).

### Acceptance on XRM

From the deployed XRM root use an empty smoke directory:

```sh
php plugin/MissionBay/test/Workspace/WorkspaceProviderSmoke.php "$(mktemp -d)"
php plugin/MissionBay/test/Workspace/WorkspaceProviderLive.php base3_agentsandbox
```

The live test script is the previously deployed `WorkspaceProviderLive.php`.
The server deep acceptance and PHP provider live round trip passed on
2026-12-23. For the present integration run these additional host checks:

1. Configure the chatbot with the three workspace presets and select the
   configured provider. Keep the existing memory profile. Open a chat, open
   the workspace panel, and upload `sample.txt` containing a unique marker.
   Ask the agent to read `input/sample.txt`, run Python to create
   `output/result.txt`, and publish that exact output revision as an artifact.
   Ask for the returned download_url as a clickable Markdown link. Download
   the result directly from the answer and compare the marker. List the
   existing artifacts and obtain the same link without publishing again.
   The workspace panel also downloads via that same existing action. In a second
   conversation the first conversation's input/output must not be visible.
2. Repeat with no memory profile. Upload, execution and artifact download
   must work; no persisted chat turns or history list should appear. Use the
   new-chat control and confirm that the old workspace is released. The session
   draft has its existing one-hour lifetime; the remote workspace requests at
   most the remaining lifetime, subject to provider limits. The personal skill
   catalog is independent of the workspace and outlives it.
3. Clear the workspace selection but retain the memory profile. Existing chat
   creation, recall and deletion must still work without contacting AgentSandbox.
4. Configure a scheduled agent with the same workspace service/tool profile,
   no memory, and the existing enabled schedule policy. Use the deployed job
   runner. Give it a prompt to write a marker to `work/marker.txt` if absent,
   and on subsequent runs read/update it. Verify consecutive executions prove
   the same job-owned workspace, distinct from personal chat files. Verify
   failures and explicit authorization revocation before further calls. No
   scheduled-run chat history is required. Check the current host worker's
   feature grant rather than assigning a synthetic identity.
5. Publish a valid skill ZIP and explicitly install it in the workspace panel.
   Confirm the next execution sees the current catalog. Agent tools must not
   expose autonomous skill installation. Test disabled provider, revoked
   feature, unauthorized conversation ID and stale artifact ETag; all must fail
   without disclosing other users' data. Test ordinary memory-only chats again.

Automated local smoke uses actual provider classes and synthetic HTTP replies,
not Docker or an authenticated XRM worker. The new browser and scheduled job
acceptance remains to be repeated on the target host. Regenerate the classmap and constructor cache after deploying changed
classes. On the existing legacy XRM installation, remove only the generated
`tmp/classmap.php` and `tmp/ctorcache.php` files, then let the next request
rebuild them. Use the managed module lifecycle update only for installations
already using that lifecycle. Never change server credentials for this patch.

### Asynchronous workspace execution

Start remains asynchronous: `workspace_execute` returns the provider execution
identity and state, not the program result. Use `workspace_execution_status`
with `execution_id` and optional integer `wait_seconds` (0..15, default 15).
Zero makes one status request, positive values poll the same execution every
0.5 seconds until it reaches a terminal state or the wait window expires.
An expired wait returns the last actual state, not a program timeout. No
program restart or implicit process cancellation is performed. A required
execution that is still active must be waited for again. The existing remote
timeout and explicit cancellation remain independent; cancellation of the
agent stops polling, not an already-started remote process.

The status requests reuse the existing HTTPS provider, authorization and
workspace binding. Every poll re-resolves the current authorized provider;
the remaining elapsed-time budget and wait deadline cap the HTTP request in
milliseconds (at most five seconds per bounded poll). This is client-side
polling; it does not change the AgentSandbox wire protocol. A remote or
transport error is propagated, not replaced with a cached status. A waiting
call occupies its existing PHP worker; configure host request deadlines and
agent elapsed limits for the expected workload.

For `workspace_execute`, omit `cwd` to use `/workspace/work`. Explicit
working directories must be `/workspace/input`, `/workspace/work`,
`/workspace/output` or existing descendants of one of these. Use absolute
paths to skill scripts under `/skills`; neither `/skills` nor the workspace
parent `/workspace` is an execution working directory. The supplied
AgentSandbox OpenAPI description also lists `/workspace/tmp`, but the
implementation's storage path validator only allows the three persistent
roots. Accordingly the MissionBay tool excludes the transient directory
from its cwd contract, without changing its runtime mount. Both tool schema
validation and the existing shared path validator reject malformed paths;
the provider remains authoritative for NFC, existence and safe resolution.
Do not normalize or replace a rejected explicit cwd: the caller must
choose a valid directory. No change to AgentSandbox is required.

Live file and execution reads declare `volatileResult=true`: identical
observations do not establish a stalled loop, and result caching is bypassed.
Ordinary duplicate reads remain subject to the existing guard. Execution
tools, file tools and personal skill tools declare their actual output schemas
and can be called within the existing program loop or individually. Before claiming success, check the
terminal status and exit code, output availability and completeness, and
validate the requested artifact through the existing file/publication tools.
Use the returned identifiers, releases, cursors and ETags directly within
dependent calls in a program. Keep diagnostic stdout small and bulk data
in the workspace. Return compact program evidence, not redundant envelopes.

Workspace functions declare `preserveExactResult=true`: their successful
results (including full skill instructions, file ranges and continuation
offsets) bypass AI-summary compaction. Structural assessment still runs.
Program observations and failed results also remain exact. The existing
limits and authorization still apply; large exact results can increase the
ordinary model context, so request bounded ranges and project only needed
fields in programs. No extra summary model call is made for exact results.

The `agenttoolorchestrator` logger's existing `[TIMING]` summary now includes
the turn ID, profile, termination reason, effective iteration and budget
limits, and the last progress/budget assessment summary, without tool
arguments, result contents, or prompts. A recovered model-decision error
is logged as `model_decision_error` with its iteration; other partial
responses use `partial_response` unless a more specific termination reason
applies. This distinguishes partial answers from successful completion
without logging the provider error message. No profile, configuration, migration,
server deploy or new permission is required.

When upgrading the workspace orchestration patch, remove the generated
`DIR_TMP/classmap.php` and `DIR_TMP/ctorcache.php` once after updating the PHP
files. In a standalone installation `DIR_TMP` is normally `tmp/` in the project
root. The next request regenerates both caches. The progress and context compaction stages use null
constructor defaults and initialize their stateless semantics helpers in the
constructors, so the existing classmap's PHP cache contains no object default
requiring `__set_state()`. The workspace provider smoke also reloads the generated
constructor cache and instantiates both stages.

See [workspace provider acceptance](test/Workspace/WorkspaceProviderLive.md)
for the delayed multi-stage Chatbot acceptance test.

Custom orchestrator profiles support up to 1000 tool-loop iterations per turn.
The existing defaults are unchanged; this does not increase per-program,
execution, budget, context or host request limits. Diagnose early stops
using the effective limit and termination reason in the existing timing log.

### Workspace file contracts and download links

The host workspace list distinguishes actual input files (`area=input`, using
the owning workspace storage's paginated input listing) from published output
artifacts (default). The Input tab downloads only canonical `input/` files
with the listed exact ETag and verified transfer size; the Output tab uses
artifact identity and immutable revision as before. Both reauthorize via
the existing conversation workspace binding and provider. The host's explicit
`delete` action is limited to `area=input` and a non-root canonical input file
at its exact listed ETag. It uses the existing write decision and
`IWorkspaceStorage::deleteWithRevision()` (non-recursive); it never allocates a
workspace. The existing provider sends DELETE to /files/content with If-Match,
and a confirmed 204 removes the input file. No change to AgentSandbox, Caddy,
credentials or tool profiles is needed for this documented operation. Agents
still cannot write or delete input files. Unpublished `output/` files and
`work/` contents do not become host downloads or delete targets automatically.

Every workspace file tool function declares its actual output schema through
`IOutputSchemaProvider`. The Program-Tool-Loop uses the existing contract
validator, including for `workspace_stat` (file metadata, directory metadata,
or `file: null` for explicit absence). Denials and provider failures are
errors, not missing files. `workspace_publish` and `workspace_artifacts`
return an additional `download_url` when the trusted chatbot host supplies
its link callback. This is the existing XRM download action, never a public
AgentSandbox URL. Headless agents retain artifact references without links.
The URL is tied to the immutable artifact ETag, not the current source file.

The extended local smoke tests the real Program-Tool-Loop with a stat and
publish sequence, the host URL generator and the existing download output
with simulated provider responses. It checks bytes, memory and session scopes,
revocation, another actor, stale revision, deleted conversation and missing
session scope. The server and PHP provider live acceptance already passed;
clicking a newly generated link in the deployed chatbot is the remaining
live acceptance for this patch.

### Operations and retention

A mapped workspace is pinned to its provider instance and service. Expired or
missing references fail explicitly; do not silently create replacement workspaces.
Scheduled workspaces renew their original provider lifetime on active runs near
expiry using the current ETag, bounded by the current provider maximum. No
renewal takes place while the agent is inactive. There is no scheduled-agent
retirement tool in this version. The operator must
reconcile expired, inaccessible or uncertain records before a new allocation.
Session expiry removes the host's session scope; the provider performs expiry
cleanup, but local technical state can remain until reconciled. A crashed
allocation can leave a non-expiring `missionbay.workspace.*.lock` entry. Verify
no operation is running, inspect the existing record and remote IDs/key outcome,
and remove a stale lock only after reconciliation. No blanket prefix deletion.
Whole-sandbox erasure/subject export remain unsupported on the deployed server.
See PRIVACY.md and the server operations and acceptance documentation.


### Efficient long-running tool decisions

Program-enabled decisions batch dependent calls without additional model round trips, including workspace start, bounded polling and output reads. The existing activity channel carries model-provided phase descriptions and verified counts. Native streaming decisions pause and retry explicit temporary HTTP 429 rate-limit rejections before any stream output, within fixed retry and elapsed-time bounds. No quota, execution limit or authorization is relaxed. The shared program tokenizer recognizes long single- and double-quoted literals, including embedded scripts, within the existing 64 KiB source limit and distinguishes PCRE engine errors from unsupported syntax. See [Programmable tool execution](docs/agent-tool-programs.md).

## Session access in long-running turns

Session-backed conversation memory uses short, nested session scopes, including each read/modify/write operation. Once bound, a running history operation fails if its conversation was removed by another request; it does not recreate that conversation. Initial creation and explicit conversation creation retain their existing paths. Knowledge, focus and user-preference identity lookups use the established session ID without acquiring a new lock. ConditionalPassNode and BlockChatbotAgentTool receive ISession through their constructors and use scoped access. External constructors and tests must supply it. Independent requests may interleave; this is not a new conversation scheduler or a guarantee of ordering simultaneous model turns in one conversation.

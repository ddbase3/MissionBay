# MissionBay Settings and Configuration

## Purpose

This document lists the persistent settings domains used by MissionBay and explains what belongs in each one.

## Storage model

MissionBay primarily uses BASE3 `ISettingsStore` for editable named configuration records.

Operational markers and caches use `IStateStore`. Static deployment configuration remains in BASE3 `IConfiguration`.

## Settings groups

### `agent`

Named runnable agent definitions.

The current compiler consumes fields including:

```text
chatmodel
orchestrator_profile
memory_profile
context_profile
tool_profiles
agent_components
expert_overrides_enabled
capability_sources
capability_selection
```

`chatmodel` is required by `AgentFlowCompiler`.

### `agent-component-preset`

Reusable configured `IAgentResource` definitions.

Each record is addressed by preset ID and normally contains a resource `type`, optional `config`, optional `docks`, optional capability declarations, label metadata and an `enabled` value.

### `agent-orchestrator-profile`

Named orchestrator pipeline profiles. A profile can control stage IDs, maximum tool loops, capability selection, model-decision configuration and planning behavior. The built-in `direct-call` profile sets `max_tool_loops` to zero, disabling tools and the stage pipeline while preserving the normal conversation, context and file lifecycle. Existing selections are not rewritten.

### `agent-memory-profile`

Named sets of component presets attached as memory capabilities.

### `agent-context-profile`

Named sets of context-contributor component presets.

### `tool-profile`

Named tool profiles. MissionBay and the MCP integration both use this group to define bounded tool sets.

### `connection`

Named provider connection definitions. Service presets reference these records.

### Provider service groups

```text
service-llm
service-embedding
service-image
service-search
service-vectorsearch
service-vectorstore
service-parser
service-stt
service-tts
```

A service record identifies the service type, connection, driver, provider/model information, enablement and driver-specific options. `IServiceConfigurationService` owns the union of ordinary stored records and available fixed definitions in these existing groups. Its `isEnabled()` derives effective activation from the two existing flags without modifying either record. See [configured services](configured-services.md).

### `retrieval-collection`

Maps a logical collection key to an explicit provider target and schema.

Conceptual record:

```json
{
  "backend_collection": "physical_qdrant_collection",
  "embedding_service": "embedding-main",
  "vector_store_service": "qdrant-main",
  "definition": "defaultretrievalcollectiondefinition"
}
```

The collection record explicitly references a configured embedding service, a configured vector-store service and a discoverable schema. The positive dense dimension comes from `service-embedding/<id>/options/dimensions`; it is neither inferred by calling the model nor editable in collection administration. Physical collection names are unique within a configured connection. Collection administration and vector point inspection use the selected collection's provider independently of the indexing orchestrator. Saving or removing a mapping does not modify physical data. Creating or deleting a physical collection is a separate explicit action. Existing legacy records with only `backend_collection` remain visible for editing but are not available to retrieval/indexing until the explicit references are supplied. Do not deploy this intermediate code on an unmigrated live installation. The installation-specific SQL settings migration is intentionally deferred until the complete embedding configuration redesign; no SQL or automatic fallback is included in this step. Logical keys are immutable in the administrator to preserve indexed identities.

### `embedding-orchestrator`

The existing composition is stored under the name `default`. The repository now reads and writes a composition by an explicit record ID and can list all stored records. The current administrator and ILIAS worker still explicitly use `default`. Do not activate additional orchestrators until queues, inventories and jobs are isolated by orchestrator ID. The existing ILIAS record is migrated to an explicit filter list by its host plugin. The current UI and worker still use `default`.

Required values:

```json
{
  "embedding_preset": "embedding-default",
  "vector_store_preset": "qdrant-default",
  "collection_key": "content",
  "filters": []
}
```

The three references and an explicit filter list are required when saving. `IEmbeddingFilterCriterion` implementations are discovered through ClassMap. All criteria must match; an empty list is unrestricted within the indexable source. Criteria validate their own configuration. This stage supports list-of-string criterion settings in the UI. Missing legacy filters are distinct from an empty list.

## Settings ownership

Avoid duplicating the same selection across groups.

For example:

```text
connection
  provider endpoint and credential reference

service-embedding
  selected connection, driver, model and embedding options

agent-component-preset
  configured resource referring to the service preset

embedding-orchestrator
  selected embedding resource preset, vector-store resource preset and collection key
```

Each layer answers a different question.

## Runtime value resolution

`IAgentConfigValueResolver` wraps the generic BASE3 `IConfigValueResolver`.

Generic modes such as fixed, configuration, environment and file remain owned by BASE3. MissionBay adds only agent-specific runtime modes handled by `AgentConfigValueResolver`, currently including:

* `inherit`
* `random`
* `uuid`

Unknown generic behavior should not be reimplemented in MissionBay.

## State keys

MissionBay runtime state includes:

| Prefix or key | Purpose |
| --- | --- |
| `missionbay.agent_tool_result_cache.` | cached tool results |
| `missionbay.agent.tool_loop.` | tool-loop context values |
| `missionbay.agent.tool_audit.current` | current in-process tool audit context key |
| `base3_missionbay_conversation_memory_format` | session memory format marker |
| `base3_missionbay_conversation_memory_chunk_count` | session memory chunk count |
| `base3_missionbay_conversation_memory_chunk_` | session memory chunks |

The exact persistence backend comes from the active BASE3 state or session services.

## Secrets

Service settings should reference connection and secret configuration instead of copying resolved secret values into multiple presets. The configured runtime resolver resolves the connection at use time.

MCP profile credentials can use `ICredentialAccess` with the service prefix:

```text
missionbay:mcp:
```

## Administration

The displays in `src/Display/` provide editing and diagnostics for these settings groups. See [administration.md](administration.md).

### Orchestrator profile definitions

An agent's `orchestrator_profile` stores the stable profile ID, not a PHP class name or ClassMap name. The default for missing or blank IDs is `native-tool-loop`. The repository discovers definitions from MissionBay and optional MissionBayLab and merges the existing `agent-orchestrator-profile` settings group without rewriting records. Explicit selections are preserved when their definitions remain installed. Before removing MissionBayLab, inspect explicit profile IDs, component presets and direct flows using its resource types. See [Orchestrator and tool profiles](agent-orchestrator-and-tool-profiles.md) for legacy selection and editing considerations.

## Shared embedding queue lifecycle

The shared `embeddingqueueextractoragentresource` is composed by MissionBay, with a source-specific parser, chunker and batch size. `IEmbeddingSourceDefinition::getIndexingPayload()` provides the native parser input and permission metadata. Both `embeddingqueuecleanupjob` and `embeddingcachecleanupjob` now belong to MissionBay; their names, job configuration and daily window are unchanged. Migration `20261208003` transfers their existing StateStore keys to `missionbay.job.embeddingqueuecleanup.*` and `missionbay.job.embeddingcachecleanup.*`. Historical schema migrations and stored inventory rows are not modified. Any separately authored flow that explicitly references `iliasembeddingqueueextractoragentresource` must use the shared extractor with an explicit stored `orchestrator_id` and `collection_key`; orchestrator-generated flows require no edit.

## Collection backend status and details

The Collections grid shows physical backend status and the reported point count alongside local configuration status. Opening the list or selecting Reload reads the configured backend once per complete mapping through `IRetrievalIndex::getInfo()`. Confirmed absence, confirmed existence (including zero points), an unavailable or invalid response, and an incomplete mapping are distinct. Expand a row or use Show details to inspect the expected vector and payload schemas and, when available, actual backend vector configuration, payload indexes, health, counts and raw backend information. These reads never create a collection, modify indexes or retrieve point contents. The local expected schema remains available when a configured backend is unreachable. No alternative provider is selected. The configured connection timeout applies to these requests. Creating or deleting a collection remains an explicit operation with confirmation; the list reloads its status afterward. Create is disabled for confirmed existing collections and Delete for confirmed absent collections. Extra physical indexes are shown, not automatically removed.

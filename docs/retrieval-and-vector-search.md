# MissionBay Retrieval and Vector Search

## Purpose

This document explains MissionBay's generic retrieval architecture. Host-specific schemas such as the ILIAS retrieval schema are owned by their extension packages.

## Main contracts

MissionBay consumes AssistantFoundation retrieval contracts including:

```text
IRetrievalCollectionDefinition
IRetrievalIndex
IRetrievalIndexInspector
IVectorSearch
IConfigurableVectorSearch
IRetrievalFilterProvider
```

MissionBay adds configuration and high-level retrieval services around them.

## Logical collection keys

Consumers address collections by a logical key.

The mapping is stored by `IRetrievalCollectionConfigRepository` in the `retrieval-collection` settings group. The collection record explicitly references a configured embedding service, a configured vector-store service and a discoverable schema. The positive dense dimension comes from `service-embedding/<id>/options/dimensions`; it is neither inferred by calling the model nor editable in collection administration. Physical collection names are unique within a configured connection. Collection administration and vector point inspection use the selected collection's provider independently of the indexing orchestrator. Saving or removing a mapping does not modify physical data. Creating or deleting a physical collection is a separate explicit action.

```mermaid
flowchart LR
    K[logical collection key] --> D[IRetrievalCollectionDefinition]
    D --> R[IRetrievalCollectionConfigRepository]
    R --> B[physical backend collection]
```

Generic agent settings should not embed physical Qdrant collection names.

The Collections editor imports the resolved ClientStack modules explicitly and initializes the grid and dialog only while its tab is mounted. Removing the tab during a pending import or request cancels its lifecycle; a subsequent visit creates a fresh grid and dialog.

## Collection definition responsibility

`IRetrievalCollectionDefinition` is more than a name mapper. A concrete definition can own:

* collection keys
* backend names
* dense and sparse representation schema
* payload schema
* payload validation
* agent-visible filter schema
* agent-context projection
* context grouping and ordering
* phonetic encoding choice
* optional collection-owned native read policy (mandatory at retrieval time when implemented)

This makes the definition the boundary between stored retrieval metadata and the data a model is allowed to filter or receive.

## Default versus host-specific definition

MissionBay registers one `RetrievalCollectionDefinition` service implementing `IRetrievalCollectionDefinition`. The selected `IRetrievalCollectionSchema` is discovered by ClassMap and resolved separately for each collection. MissionBay contributes `defaultretrievalcollectiondefinition`; MissionBayIlias contributes `iliasretrievalcollectiondefinition` with its ACL fields, object-tree metadata and stricter agent projection. Neither specialization replaces the global service. The dispatcher supplies the effective dense dimension from the configured embedding service.

## Retrieval tools

Current generic resources include:

```text
retrievalagenttool
ragsearchagenttool
configuredvectorsearchagentresource
configuredvectorstoreagentresource
qdrantvectorsearch
```

`RetrievalSearchService` can list component presets that expose retrieval search and execute search/context operations through the materialized configured component.

`RetrievalAgentTool` exposes `retrieval_filter_help` in addition to search and context. The help function returns only the active collection definition's agent-approved filter fields, operators, descriptions, and examples. It never exposes the complete stored payload schema.

The tool descriptions present retrieval as a source for factual content questions, explanations, and grounded summaries. For requests that may span several chunks, the agent first searches for relevant anchor chunks and then calls `retrieval_context` with their exact `retrieval_ref` values. Context retrieval loads preceding and following chunks from the same content sequence so definitions, qualifications, examples, and continuations are not lost at chunk boundaries.

## Filters

Agent-requested filters are data, not authority.

A retrieval resource may receive filter providers that inject server-side constraints. Such docked filters apply to their configured resource; a protected collection must not depend on a particular dock being present.

For native read protection, a host schema can implement MissionBay's `IRetrievalCollectionReadAccess` alongside `IRetrievalCollectionSchema`. The existing collection definition delegates both read operations to the selected schema. The built-in Qdrant service appends the backend-neutral read filter as an independent AND condition in search (including every hybrid prefetch), context anchor/neighbor lookup and point inspection. Before projection or raw point output, it asks the same schema to authorize the bounded candidate batch using current native decisions. Context checks the anchor before loading neighboring chunks and checks it again with those chunks before returning. A native denial or indeterminate result never permits a protected candidate. The returned page can be smaller than the requested limit; point inspection retains its backend cursor so callers can continue paging.

No additional dock, user-supplied identity or new profile is required. This capability does not change existing schemas that do not implement it, including ILIAS and the default schema. Upsert, lifecycle existence checks, deletion and collection administration operations keep their existing contracts. Technical point inspection still requires its existing administration authorization and also applies the selected collection's read policy. Do not map a populated protected collection to an unprotected schema.

Do not expose a technical filter field to the agent merely because the vector backend can filter it. The collection definition decides the agent filter surface.

Domain filter definitions should document identifier kinds and value shapes when a field name alone is ambiguous. MissionBay transports those descriptions without knowing domain-specific field names. The generic Vector Points administrator uses `{"must":[{"field":"collection_key","operator":"eq","value":"example"}]}` as a syntax example, not as an applied filter or a host-specific field restriction.

## Stored payload versus agent context

The retrieval backend may need technical fields for indexing, deletion, ACL or bookkeeping. The model should receive only the collection definition's projected context fields.

This is formalized further in [../rag-payload-spec.md](../rag-payload-spec.md).

## Vector store configuration

Vector stores are normal configured services. `service-vectorstore` selects a driver and connection. A component preset can wrap that configured service as a reusable agent resource.

The embedding orchestrator continues to select its embedding and vector-store component presets and logical collection key in this phase. `RetrievalAgentTool` exposes the available logical keys in its `collectionkey` configuration enum. A configured vector-store resource refuses operations if its service ID differs from the collection mapping. Preset composition and embedding model compatibility across presets are addressed by the subsequent orchestration redesign.

The collection editor uses named event parameters in its inline callbacks and encodes brace-delimited message placeholders inside JSON strings. This preserves the callback and translation syntax when the rendered display is processed by a host HTML template engine, including the initial page render as well as AJAX tab mounting. The lifecycle regression test renders the actual PHP template and checks both data events and row actions.

## Embedding orchestrator

MissionBay stores indexing compositions under explicit record IDs. The existing ILIAS worker and editor still use the record:

```text
embedding-orchestrator/default
```

with:

```text
embedding_preset
vector_store_preset
collection_key
```

Host integrations use the explicitly addressed configuration to supply source-specific resources. Multiple stored compositions share the existing sequential worker, with independent queue and inventory scopes.

## Qdrant

The built-in vector-store path includes Qdrant support. Qdrant-specific connection and service options belong to the corresponding connection/service driver and vector-store implementation, while the logical payload schema remains owned by `IRetrievalCollectionDefinition`.

## Source-specific indexing resources

The common `EmbeddingFlowDefinitionFactory` resolves exactly one `IEmbeddingSourceDefinition` for the supplied source system and validates its collection-definition requirement. It uses the existing `IAgentComponentPresetFlowExpander` to compose the embedding and vector-store presets. `EmbeddingIndexingRunner` reads the orchestrator configuration and invokes the existing `strictflow`. The shared queue extractor checks the current selection at the actual claim boundary. Unknown sources, duplicate definitions and incompatible collections fail before indexing. The two generic MissionBay jobs select one enabled stored orchestrator per invocation, using independent persistent rotation cursors. The unique matching source is resolved from its collection definition. No extra worker or queue is introduced.


### Generic embedding job scheduling

`EmbeddingEnqueueJob` (`embeddingenqueuejob`) and `EmbeddingWorkerJob` (`embeddingworkerjob`) are discovered by the existing `DelegateWorker` and use its unchanged priority-weighted MasterWorker schedule. Each invocation runs one bounded inventory step or indexing batch. `EmbeddingOrchestratorScheduler` advances the persistent lexical ID cursor for that job before running the selected scope; the next invocation continues with the following enabled record, wrapping at the end. Failed or temporarily unavailable sources do not repeatedly occupy the same turn. Priority defaults remain 2 and 5; operators may adjust the existing job configuration to increase frequency.

The source is the unique `IEmbeddingSourceDefinition` whose collection-definition name matches the selected collection's existing mapping. Unknown or ambiguous definitions fail closed. Orchestrators reserve distinct logical collections even when disabled; the existing collection repository prevents duplicate physical mappings on a configured connection. A saved target cannot be rebound to another collection, since existing inventory and delete jobs refer to that target. A controlled move/rebuild requires an explicit future migration of that inventory. Legacy records without `enabled` remain enabled, while explicit false records are not executed. The Configuration tab is the generic orchestrator administration. Create a record with a stable ID and an optional display name, select the existing embedding and vector-store presets and an unassigned collection, set activation and configure the source-specific filters. The source and target backend are derived from the collection, not stored again. Existing records keep their IDs and target collections. A record can be disabled; deletion and rebinding require a separate, controlled inventory retirement and are not offered. Existing records without a label display their ID. The grid displays five aggregate progress buckets per orchestrator and marks unfinished inventory scans; an empty or unavailable inventory is not reported as complete. Expand one row for the existing four queue statistics and the last ten jobs, including fullscreen and live updates. The previous ILIAS progress and queue tabs are removed. The shared protected settings feature `embeddingorchestratorconfigadminsettingstab` and native system-admin authorization protect every read and write; mutations also require the existing session CSRF token. Its default audience is `development`, as for the former monitoring tabs. Deployments with customized audiences for the retired features or Configuration must review the merged feature before enabling access. No audience or permission is granted by the patch.

Native source events may request scans using the existing per-orchestrator request marker (including the existing ILIAS integration). Lookup-capable sources can instead request targeted refreshes through `IEmbeddingOrchestratorScheduler::requestRefreshForSource()`. Enabled matching scopes receive identity-only `refresh` rows in the existing queue; disabled scopes retain a scan request for reactivation. No embeddings or content reads occur in the event callback. The existing inventory runner reads the current source, applies the configured criteria and uses its existing upsert/delete and fingerprint logic. Only selected request IDs are removed after success; a newer event is not consumed by an older request. Failed lookups keep their requests pending and increase attempts. During a scan, up to half of the provider's batch is used for targeted requests, with the remainder available to enumeration and bounded lookup-based sweep; outside a scan the full batch is available. The ordinary extractor excludes refresh jobs and defers ordinary jobs for native IDs with pending refresh requests in both candidate selection and claim update. If a changed selection is not yet fully reconciled, the extractor claims current upserts whose seen row matches the existing active scan token, version and fingerprint. It does not claim stale/unreconciled jobs or deletes before completion. No additional state or job type is introduced. The periodic scan remains authoritative for missed notifications; an unseen lookup-capable unit is re-read before deletion to protect changes behind the scan cursor. This is asynchronous index maintenance, not an immediate authorization or tag-revocation guarantee. The two rotation cursors contain only the last selected record ID, under `missionbay.embedding.schedule.<job-name>.last_id`; they do not modify existing queue, inventory, filter, embedding-cache or collection data. The legacy ILIAS scheduling classes must be removed before regenerating ClassMap. The ILIAS migration `20261208001` moves the existing activation and priority keys; explicit generic values take precedence. No runtime legacy-key lookup is used.

The grid display receives `EmbeddingOrchestratorStatusService` through its explicit shared lazy registration in `MissionBayPlugin::init()`. It uses the same configured `IDatabase`, `IStateStore` and `IEmbeddingOrchestratorConfigRepository` as the indexing jobs. The composition regression checks that a known inventory and queue are actually read through this binding; ClassMap discovery mocks must never supply monitoring data.

The orchestrator grid browser regression can be run from MissionBay with `python test/Display/EmbeddingOrchestratorGridTest.py` using PHP, Python Playwright and Chromium. It loads the original ClientStack assets from the adjacent plugin (or `CLIENTSTACK_ASSETS`) and uses a simulated backend. Set `CHROMIUM` to the local executable if needed.

If an inventory remains pending, inspect the `embeddingenqueuejob` result in the existing MasterWorker log. `scanned` is the number of successfully enumerated units in this invocation; `changed` counts new upsert work, so zero changes do not mean a stalled cursor. Already reconciled current upserts can be processed while the full inventory is still pending. A nonzero `errors` count is followed by the failing provider, reconciliation phase, exception class and up to 500 characters of the exception message. The provider is retried by the next scheduled invocation; an unsuccessful scan does not set `last_run_at` or publish a new completed selection. Correct the provider or database failure rather than resetting scan markers, forcing completion, or bypassing the queue claim eligibility.

## Collection backend status and details

The Collections grid shows physical backend status and the reported point count alongside local configuration status. Opening the list or selecting Reload reads the configured backend once per complete mapping through `IRetrievalIndex::getInfo()`. Confirmed absence, confirmed existence (including zero points), an unavailable or invalid response, and an incomplete mapping are distinct. Expand a row or use Show details to inspect the expected vector and payload schemas and, when available, actual backend vector configuration, payload indexes, health, counts and raw backend information. These reads never create a collection, modify indexes or retrieve point contents. The local expected schema remains available when a configured backend is unreachable. No alternative provider is selected. The configured connection timeout applies to these requests. Creating or deleting a collection remains an explicit operation with confirmation; the list reloads its status afterward. Create is disabled for confirmed existing collections and Delete for confirmed absent collections. Extra physical indexes are shown, not automatically removed.

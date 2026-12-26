# MissionBay Privacy and Data Processing

> This document describes the technical data-processing behavior visible in the current MissionBay source package. It is not a legal privacy notice and does not determine the legal basis, controller, processor, retention obligation, or contractual terms of a concrete deployment. Provider behavior, hosting locations, logging infrastructure, storage backends, and host access controls must be documented for the actual installation.

## 1. Scope

MissionBay is a configurable AI and agent runtime. It can process prompts, model messages, tool arguments and results, retrieved content, documents, embeddings, images, search queries, audio, speech text, MCP payloads, user preferences, focus state, knowledge entries, conversation history, provider usage metadata, and administrative configuration.

Not every installation uses every capability. Data processing depends on the configured agent, component presets, provider services, tools, memory backend, retrieval collection, MCP profiles, and host composition.

MissionBay also contains administration and diagnostic surfaces. These surfaces can expose sensitive configuration, runtime content, logs, retrieval results, vector payloads, and provider diagnostics and must be protected as privileged interfaces.

For functional questions, see [docs/faq.md](docs/faq.md).

## 2. Main technical data-flow model

A typical interactive agent turn can cross several distinct boundaries:

```text
user or calling service
  -> Assistant runtime / MissionBay execution request
  -> conversation memory
  -> context contributors
  -> selected model provider
  -> optional tool calls
       -> local application services
       -> retrieval/vector store
       -> parser service
       -> web or external API
       -> remote MCP server
  -> tool observations
  -> model provider
  -> assistant result
  -> conversation memory
  -> tool audit / provider usage audit
  -> calling service
```

A concrete request may use only a subset of these steps.

MissionBay does not imply that all configured data must be sent to every provider. Each agent composition should expose only the model, context, tools, and retrieval projection required for its purpose.

## 3. Categories of data MissionBay can process

Depending on configuration and user input, MissionBay can process the following categories.

### 3.1 User and model messages

This can include:

- user prompts;
- assistant responses;
- system instructions;
- conversation titles and opening messages;
- model-facing context blocks;
- prior visible conversation messages;
- structured model output; and
- natural-language approval or clarification responses.

Free text can contain personal data, confidential business information, credentials pasted by users, health or other sensitive information, or content that was not intended for external provider processing.

### 3.2 Identity and session information

MissionBay can receive or derive:

- authenticated user IDs;
- login names;
- session IDs or session-derived identities;
- request context;
- authenticated host-native conversation user IDs and temporary legacy owner hashes;
- user- or session-scoped preference identities; and
- user- or session-scoped focus or knowledge identities.

Different features intentionally use different identity representations. After the conversation schema migration, new database conversations contain `owner_type=user` and the unmodified native `owner_id`. Historical hash-only rows remain until attributed or removed. The treatment of identity in AI usage and tool audits is separately defined by those subsystems.

### 3.3 Tool arguments, results, and errors

Tool calls can contain arbitrary domain data. This can include:

- identifiers;
- names;
- search terms;
- record data;
- report data;
- user-provided values;
- mutation inputs;
- external API results;
- error messages; and
- structured metadata.

The database-backed tool audit listener can persist the full arguments and results.

### 3.4 Retrieval and knowledge content

MissionBay can process:

- document chunks;
- retrieval references;
- vector payloads;
- projected agent context;
- metadata and filters;
- embeddings;
- knowledge entries;
- tags and entity references; and
- technical indexing metadata.

Host-specific ACL or tenancy data can also exist in vector payloads. Such fields should remain server-side unless the collection definition explicitly projects them into model context.

### 3.5 Documents and parser input

Configured parser services can receive:

- raw text;
- file bytes;
- stream data;
- filename or file path metadata;
- content types;
- parser options; and
- provider-returned structured document data.

### 3.6 Image-generation input and output

Image generation can process:

- textual prompts;
- provider and model options;
- requested size/format/quality;
- provider-returned image bytes or base64 data;
- provider-hosted URLs;
- revised prompts; and
- provider usage metadata.

### 3.7 Speech data

Speech-to-text can transmit audio to a configured provider. Text-to-speech can transmit text and voice configuration to a configured provider.

Audio may contain biometric, identifying, confidential, or other sensitive information depending on what the speaker says and how the deployment uses the feature.

### 3.8 MCP data

Inbound and outbound MCP can process:

- JSON-RPC request and response bodies;
- tool definitions;
- tool arguments and results;
- resources and resource content;
- prompts and prompt arguments;
- server instructions;
- session identifiers;
- endpoint URLs;
- authentication material; and
- HMAC metadata.

### 3.9 Operational and diagnostic metadata

MissionBay can record:

- provider and model names;
- request IDs;
- token counts;
- request durations;
- finish reasons;
- tool names and statuses;
- trace IDs and call IDs;
- request contexts;
- timestamps; and
- provider-specific metadata.

## 4. Persistent settings and configuration

MissionBay primarily stores editable configuration through BASE3 `ISettingsStore`.

Important settings groups include:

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

Reporting definitions are also seeded into MissionBay-specific settings groups when the AI usage reporting seeder is active.

The concrete persistence location of `ISettingsStore` depends on the BASE3 runtime composition. It can be database-backed or use another implementation.

Installed built-in orchestrator profiles are discovered from code and do not require a persisted settings record. Reading them does not create one. Their deletion and overwrite are rejected by the profile administration endpoint and repository; only custom profile records offer deletion in the grid and editor. Deleting a custom profile removes its SettingsStore record, not agent conversations, logs or other independently retained data. This UI restriction does not change settings persistence, access control or recipients.

Code-defined component presets are discovered without persisting records or settings on read. Configurable fixed presets retain operator settings in the existing `agent-component-preset` group; fixed read-only definitions do not accept changes there. The repository derives ownership at read time and rejects deletion of fixed IDs, identity changes and overwrites of read-only definitions. Deleting a custom preset removes its settings record only, not previously retained conversations, tool results, approvals, logs, backups or provider records. Introducing a fixed definition does not attach it to any agent or widen authorization. Legacy same-ID records are not deleted or rewritten by discovery. Review retained configuration and existing settings backups under the deployment's retention policy. The patch adds no store, recipient, transfer, credential or retention interval. The real database-backed settings and deployed authorization/approval behavior remain deployment verification responsibilities.

### 4.1 Configuration can itself contain sensitive data

Settings can contain:

- provider endpoints;
- model names;
- internal service identifiers;
- tool and agent instructions;
- fixed credentials;
- references to environment variables or secret files;
- remote MCP endpoints;
- remote MCP headers;
- tool allowlists/denylists;
- system prompts; and
- scheduled-agent prompts.

Settings storage must therefore be protected as configuration data, not treated as harmless UI metadata.

## 5. Provider connections and secret handling

MissionBay separates connection definitions from service presets.

A connection contains endpoint and authentication information. Service presets refer to the connection and select the concrete service driver and model.

### 5.1 Supported secret-definition patterns

Connection authentication secrets can use BASE3 config-value definitions such as:

```text
fixed
env
configuration
file
```

A fixed secret is stored directly in the settings record. Environment, configuration, and file modes store a reference that is resolved later.

The appropriate secret mode depends on the deployment. A deployment that requires secret separation should avoid storing a long-lived production secret as a fixed value in a general settings backend.

### 5.2 Runtime secret materialization

`ConfiguredServiceRuntimeResolver` resolves the configured secret at runtime and provides it to the selected service implementation as runtime options such as `apikey` and `auth_secret`.

Resolved secrets should remain in process memory only for the time required by the active request or service object and should not be copied into unrelated settings or diagnostic output.

### 5.3 Connection administration masking

`ConnectionConfig::toDisplayArray()` masks the value of a fixed authentication secret. The administration response indicates that a secret is configured but does not return the fixed secret value through that display path.

References such as environment variable names, configuration group/key references, or secret-file paths can still be visible to an administrator because they are not the secret value itself.

The Connections grid and editor use the existing protected administration endpoint and SettingsStore. List requests return the same masked connection representation in bounded blocks. The browser holds only loaded records and the active editor draft; the display does not create a second persistent store or write secrets to browser storage. The draft and any newly typed fixed value are cleared when the dialog closes or the display is destroyed. Custom resolver definition fields and driver options remain administrator-visible as in the existing `ConnectionConfig` contract; this is not a guarantee that arbitrary plugin-defined fields contain no sensitive data.

Deleting a connection removes its SettingsStore record through the existing owner; it does not remove referenced environment values, secret files, provider accounts, or remote logs.

### 5.4 Language model administration

The Language models grid uses the existing protected service configuration endpoint and the same masked connection metadata. Model configurations, connection metadata, loaded list pages, search and filter state, editor drafts and test results are held in browser memory for the active display. No browser persistence or additional settings store is introduced. The dialog clears its draft and test result when closed. Search terms transmitted as GET parameters may appear in host request logs; administrators should not search for secret values.

An explicit model test, including a test of an unsaved draft, uses the existing service tester and runtime resolver. The configured provider receives the existing bounded test prompt (`Reply only: pong`) and its resolved connection credentials through the existing transport. The service configuration is not saved by the test. Existing provider processing, diagnostic messages, response preview, logging and applicable provider retention remain unchanged; provider diagnostic text is not guaranteed to be free of sensitive content. The change introduces no new external recipient or persistent data collection. Deleting a model preset removes its existing settings record, not the remote provider account or remote logs. The language-model save, test and remove requests use a non-simple same-origin POST contract in addition to the existing authorization check; deployments must not grant cross-origin access to that administration endpoint.

### 5.5 Embedding service administration

The Embedding services display uses the same shared service-grid presentation and protected request contract as Language models. It lists existing service presets and masked connection metadata in bounded blocks, and retains the editor draft, list/search/filter state and test results only in active browser memory. Closing the editor clears its draft and test result. There is no additional browser persistence or settings store. Search parameters can be logged by the host; administrators should not search for secrets. The existing feature decision remains mandatory for all actions; save, test and remove use the non-simple same-origin POST contract described above.

A deliberately initiated embedding test uses the existing service tester and runtime resolver with the selected connection credentials and the fixed input `ping`. The provider can process and retain that request under its existing terms; the UI shows vector count, returned dimensions and existing test metadata/diagnostics rather than the vector itself. Diagnostic text may contain sensitive information. No source content, vector collection payload or queue job is accessed by this UI test. It does not save the draft, modify the indexing pipeline or introduce another recipient or persistent log. Deleting the preset removes its existing SettingsStore record, not provider-side logs, credentials or vectors. Host and provider retention and access policies remain deployment-specific.

### 5.6 Speech service administration

Speech-to-text and Text-to-speech use the same shared service-grid presentation, masked connection metadata and protected request contract as Language models and Embedding services. Loaded list blocks, search/filter state, editor drafts and test results remain in active browser memory; closing the editor clears its draft and result. No browser persistence, additional settings store, recipient or background test is introduced. Search terms transmitted as GET parameters may appear in host logs; administrators should not enter secrets into searches. Save, test and remove use the non-simple same-origin POST contract in addition to existing feature authorization.

All ten provider service lists resolve their fixed GET action at link generation through the existing host link service. This preserves the host transport and the existing access checks. Search and filter values still travel as GET parameters, and the same host access logs and retention policies apply. No new recipients, persistence, tracking, data category or credential disclosure is introduced.

An explicit STT test uses the existing configured service tester and resolved connection credentials to create a short-lived provider session. Provider-side session initialization may process configured speech options such as language lists, required words or prompts. The administration test does not capture or send microphone audio. It returns session metadata but not the client token. An explicit TTS test sends the fixed text `ping` and the existing configured voice/options to the selected provider through the existing transport and reports the MIME type and byte count, not the generated audio. Neither test persists the draft. Provider diagnostic messages may contain sensitive information; existing provider processing, logging and retention remain deployment-specific. Deleting a service preset removes the existing SettingsStore record, not provider-side sessions, credentials or logs. No change to the runtime speech streaming or recording paths is made.

### 5.7 Image and search service administration

Image generation and Search use the same service-grid presentation, masked connection metadata, feature authorization and protected request contract as the other converted service editors. List blocks, search/filter values, editor drafts and test results are held in the active browser memory. Closing the editor clears its draft and result. No new storage, browser persistence, recipient or background test is introduced. Search terms submitted as GET parameters may appear in host logs; administrators should not enter secrets into searches. Connection credentials remain server-side. Image generation options and search domain lists are existing service settings, not separate stores.

An explicit image test sends the existing fixed minimal-icon prompt to the selected provider using the existing configured service tester, connection credentials and bounded test overrides. It reports the image count and normalized metadata, not image bytes. An explicit search test sends the fixed query `OpenAI` using the existing tester and bounded overrides, and returns the answer preview, counts and metadata, not raw provider results. Neither test saves the draft. Configured provider options, including search domain lists, may be processed by the selected provider. Provider diagnostic messages may contain sensitive information. Existing provider processing, recipients, retention, logging and any associated costs remain deployment-specific. Removing a preset deletes the existing SettingsStore entry, not provider-side data or logs. The provider implementations and runtime transport paths are unchanged.

### 5.8 Parser and vector service administration

Parser, Vector Store and Vector Search use the existing service-grid presentation and feature authorization. List blocks, search/filter values, drafts and test results are held in active browser memory, not new persistent browser storage. Search terms sent as GET parameters may appear in host logs; administrators should not enter secrets in searches. Connection credentials stay server-side. Connection metadata, parser options, vector-store options and vector-search collections remain existing service settings rather than new stores.

An explicit parser test sends the existing synthetic sample to the selected parser using the existing connection and tester. It returns parsed text preview and input/driver/connection/timing/length metadata; temporary sample files are cleaned up on success or failure. An explicit Qdrant vector-store test uses the existing connection to list collections and reports the result and collection count. It does not create collections. Neither test persists the configuration draft. Vector Search has no test action. Provider diagnostics may contain sensitive information; provider recipients, logging and retention remain deployment-specific. Removing a service preset deletes its existing settings entry, not provider-side content or logs. No additional recipient, background operation, credential store or provider implementation is introduced.

## 6. Component-preset secrets

The fixed `time_context` preset contains no secret or user-specific settings. It makes the existing time context contributor available without a stored preset record. Only explicit attachment through the existing agent composition causes the contributor to generate the current server date, time, timezone offset and weekday for the agent context; this may be included in the existing model request. The definition adds no automatic execution, new recipient, persistent data collection or retention policy.

Some component presets contain their own secret-bearing configuration, particularly remote MCP client presets and direct provider resources.

The component-preset administration uses configured-secret markers for recognized secret fields so an existing literal secret can be preserved without returning it to the browser in normal preset JSON.

This masking applies to that component-preset administration boundary. It must not be assumed for every MissionBay settings group.

The component-preset editor uses labelled checkboxes for multi-connection docks and translated resource type names. These are presentation changes to the existing authorized administration endpoint. The stored target IDs, secret handling, data transfers, recipients, access rules and retention remain unchanged. The administrator no longer exposes or writes the obsolete preset category, status, risk and version metadata; existing non-targeted metadata and descriptions are preserved. The explicit orchestrator record ID does not change processing, storage locations or recipients. The current indexing job still executes only the existing `default` composition.

## 7. Inbound MCP fixed bearer tokens

Inbound MCP profiles are stored in the `tool-profile` settings group and can contain a fixed Bearer token in the `token` field.

This token is a shared technical credential.

The list response from `ToolProfileAdminDisplay` exposes only whether a token is configured. The current detailed record response, however, includes the stored `token` value and a profile JSON representation used by the administration form.

Consequences:

- the tool-profile administration endpoint is secret-bearing;
- responses must not be cached or exposed to unauthorized users;
- browser access to that page must be tightly controlled;
- reverse proxies and diagnostic tooling should not record the response body; and
- installations that do not need fixed Bearer tokens should prefer personal credential authorization through the credential boundary.

This behavior is different from the connection display, which masks fixed connection secret values.

## 8. Conversation memory

MissionBay provides session-backed and database-backed conversation memory.

### 8.1 Session conversation memory

`SessionMemoryAgentResource` stores the complete canonical conversation structure through the active BASE3 `ISession` implementation.

The data is serialized, base64-encoded, split into chunks, and stored under keys including:

```text
base3_missionbay_conversation_memory_format
base3_missionbay_conversation_memory_chunk_count
base3_missionbay_conversation_memory_chunk_...
```

The session data can include:

- conversation IDs;
- titles and title source;
- opening messages;
- timestamps;
- node histories;
- message IDs;
- roles;
- message content;
- feedback; and
- arbitrary extra message metadata.

Retention follows the active session implementation and session lifetime. MissionBay does not independently know how long the host keeps session data.

### 8.2 Database conversation memory and migration

`DatabaseMemoryAgentResource` stores persistent data in `base3_missionbay_conversation` and `base3_missionbay_conversation_message`. It refuses anonymous actors even when configured directly. `RoutedConversationMemoryAgentResource` connects exactly one agent-memory slot to an authenticated database child and an anonymous session child, choosing the branch by `IUsermanager::getUser()`; it does not access either child's storage until selected.

The migration DDL currently targets MySQL/MariaDB-compatible `IDatabase` implementations; it does not assume an ILIAS host or imply database availability in standalone installations. The application selects whether database migrations are active through `IMigrationRunner`.

`MissionBayConversationMigrationProvider` owns an immutable versioned schema migration. This migration adds readable `owner_type` and native `owner_id`, `chatbot_config_group` and `chatbot_config_name`, and `encryption_method`/`encryption_key_id` to conversations and messages. Conversation titles and opening messages are stored with each conversation's encryption metadata. Message content and serialized payload are stored with the corresponding message's metadata. New unencrypted rows use `none` and a null key ID. Existing rows remain unencrypted and accessible; no records are deleted or automatically encrypted by migration.

The historic `owner_key` column is retained **temporarily** for old hash-only rows (`SHA256('user:' + native ID)` or `SHA256('session:' + native session ID)`). On access by a known authenticated user, matching old rows are attributed to that user's real ID. Unrecognized rows cannot reliably be reversed to users, especially after native user deletion. They are counted as unresolved by system-wide diagnostics; an explicit resolution and deletion policy is still required. Native user IDs may identify people and therefore require confidentiality, restricted access and transparent retention/deletion practices. No raw session tokens are newly persisted in the database.

The chat object reference is recorded where the trusted execution context carries the chatbot settings group/name. Older rows may be backfilled only on encounter of their original channel. Agent conversations without a chatbot source do not necessarily refer to a chat object.

### 8.3 Encryption methods and key sources

Persistent database chat encryption is **opt-in**, not enabled by default. Configured methods are `ICrypt` implementations registered by BASE3, with algorithms supplied by Base3Framework. The recommended authenticated scheme is `xchacha20poly1305-v1`. The legacy AES-CBC scheme is available for compatibility but does not provide authenticated integrity protection.

`ConversationContentCipher` selects the stored per-row method and key ID to decrypt; it encrypts all four content-bearing fields (`title`, `opening_message`, `content`, `payload`). `Base3\CredentialFoundation\Api\IEncryptionProfileService` resolves write keys from the selected `encryptionprofile` in the database-memory component preset and historical read keys from the recorded method and globally unique key ID. KeyHarbor owns profiles and secret-source definitions (`fixed`, `env`, `file`, `configuration`); MissionBay stores only the selected ID in the existing preset record. The profile ID catalog is visible under the existing component preset permissions. KeyHarbor protects fixed sources using its master key; other sources use BASE3 ConfigValue. Only method names and key IDs are persisted in conversation tables, never key bytes. Invalid nonempty references and unavailable keys fail closed. An empty selection deliberately writes plaintext for new data. Migration 002 transfers old assignment records, verifies persisted destination records, and removes the obsolete assignment records without touching ciphertext or keys. Older ciphertext needs its original key until deliberately re-encrypted or deleted. Operators must protect sources, master key, backups and application-server memory.

This is **application-side encryption at rest**, not end-to-end encryption. The server decrypts for authorized processing; future sharing requires an independent `IAuthorizationService` access decision, not user possession of the storage key. The session backend, external provider requests, logs, vector stores, tool payloads and backup copies are not automatically protected by this database encryption setting.

### 8.4 Deletion and retention

Deletion of a conversation removes its row and, through `ON DELETE CASCADE`, its messages. `IAgentConversationMemory::deleteConversationsByOwner('user', nativeId)` also deletes historical hash-only rows for that **known** ID, including after the user is removed from the host. The ILIAS `deleteUser` integration updates its existing event handler to call this interface with the original trusted ID. Other host systems must supply their own authorized lifecycle integration. Normal access to database conversations still requires the current authenticated owner.

The database resource does not implement a global time-based conversation retention job. Per-node trimming when enabled is not an overall privacy retention policy. Anonymous session expiration and physical cleanup depend on `ISession` storage. Deleting a live row does not necessarily remove its copies from backups, logs, external AI providers or downstream tools. Each deployment must specify retention, deletion verification, access rights and backup expiry.

### 8.5 Read-only installation-wide privacy diagnostics

`ConversationMissingUserDiagnosticCheck` enumerates stored user-owner IDs and queries the active BASE3 `IUsermanager`; it exports only counts. `getUserById()` returning null means either absent **or unsupported**, so an unresolvable account produces a **warning**, not an unproven assertion of deletion. Historic rows with unknown owners also produce warnings.

`ConversationMissingChatObjectDiagnosticCheck` checks stored chatbot group/name references through `ISettingsStore::has()`. A missing reference is a **failed** check with aggregate orphan conversation/message counts; legacy rows without a source reference are **warnings**. Both checks inspect the full persistent store rather than the current session. They cannot prove native deletion across all backends or session-backend garbage collection.

For technical setup and the unresolved legacy migration process, see [docs/conversation-storage-migration.md](docs/conversation-storage-migration.md).

## 9. Conversation write timing and failure behavior

For a normal new turn, the current user message is written to the active conversation memory before later capability discovery, action policy, tool execution, or model processing can fail.

A provider or tool failure can therefore leave the user's submitted message in conversation history even when no normal assistant answer was completed.

Suggestion turns are different. Suggestion mode reads the active conversation as context but disables user and assistant message writes.

## 10. Context contributors

Context contributors produce run-local system instruction blocks. Examples can include time, user preferences, current page or application context, or other configured data.

Context is resolved at the start of a new turn. When a mutation is suspended, resume restores the frozen reviewed message set rather than re-reading current context contributors.

Context contributors can therefore cause data that was not typed directly into the current prompt to become model-visible. Each contributor should disclose and minimize the information it contributes.

## 11. User preferences

MissionBay can persist preference definitions and values in:

```text
base3_missionbay_userpref_def
base3_missionbay_userpref_value
```

Preference definitions contain configuration such as key, description, templates, value type, allowed values, default scope, sorting, and enablement.

Preference values contain:

- scope;
- stable identity;
- optional user ID;
- optional session identifier;
- preference key;
- preference value; and
- timestamps.

A preference value can itself be personal or sensitive depending on what the deployment allows administrators to define as a preference.

User preference writes are a deliberate low-risk mutation path and are not approval-bound in the current tool definition. Host-specific high-impact preferences should not be modeled as ordinary low-risk preferences if they require stronger authorization semantics.

## 12. Focus state

`FocusAgentResource` can store current focus in:

```text
base3_missionbay_focus_state
```

The table contains scope, identity, optional user/session references, resource ID, focus text, and timestamps.

Focus text can reveal what a user is currently working on. No general time-based cleanup for focus rows was identified in this source snapshot.

## 13. Knowledge memory

`KnowledgeAgentResource` and `AgentKnowledgeService` can persist agent-managed knowledge in:

```text
base3_agent_knowledge
```

The schema includes:

- memory type and subtype;
- key and status;
- title and full content;
- summary;
- tags;
- entity references;
- metadata;
- source;
- scope and scope reference;
- identity, user, and session fields;
- lock and LLM mutability/deletability flags;
- soft-deletion flag;
- priority and confidence;
- validity and expiration timestamps;
- last-accessed time;
- created/updated identity; and
- creation/update timestamps.

The model supports logical expiration and soft deletion. A general automatic physical purge of expired or soft-deleted knowledge rows was not identified in the current package.

Administrators should define whether expired knowledge is eventually deleted physically and how that deletion interacts with backups and external vector indexes.

## 14. Embedding cache

`EmbeddingCacheAgentResource` uses a database table whose default name is:

```text
base3_embedding_cache
```

The table stores:

- SHA-256 hash of normalized input plus model/salt/dimension scope;
- model;
- vector dimension;
- vector JSON;
- creation timestamp;
- last-access timestamp; and
- hit count.

The original text is not stored in this table. The embedding is still derived from that text and can encode information about it, so it should not automatically be treated as non-sensitive.

No automatic TTL or deletion job for this database-backed embedding cache was identified in the current source package.

## 15. Tool-result cache

The runtime tool-result cache is separate from the embedding cache.

`StateStoreAgentToolResultCache` stores serialized successful tool results under the state-store prefix:

```text
missionbay.agent_tool_result_cache.
```

Properties of the current cache boundary:

- caching is opt-in;
- a positive TTL is required;
- the state key includes a SHA-256 hash of the calculated cache key;
- structurally invalid cached entries are deleted when read;
- mutation calls are never served from or written to the cache; and
- the cached result can contain the full successful tool output.

A cache rule must therefore consider whether the result is safe to retain and reuse for the selected scope. Short TTL alone does not make an incorrectly scoped cache safe.

## 16. Durable approval suspensions

Human-in-the-loop review uses the `IAgentSuspensionRepository` contract. In the normal shared runtime composition, the state-store-backed implementation is provided by AssistantRuntime.

The server-owned suspension can contain:

- frozen model messages;
- pending actions;
- exact tool name and arguments;
- action fingerprints;
- public interaction requests;
- mutation commit snapshots; and
- orchestration state required for deterministic resume.

A commit snapshot should contain only stable information needed to revalidate authorization and resource state. It should not be used as a general-purpose copy of the domain object.

Documented default lifecycle values for the normal repository are:

```text
suspension TTL: 900 seconds
claim lease: 30 seconds
replay marker: 86400 seconds
```

The client receives only an opaque resume handle, not the serialized suspension.

Workspace tool functions declare that their successful output must remain exact
in the existing model context. The context compaction stage does not make an
additional AI summary request for these outputs, so it cannot substitute a
lossy summary for file content, personal skill instructions or protocol fields.
The ordinary model request still processes the exact result under the active
provider's existing data and retention rules. Exact results may increase the
amount of data in that request; bounded file ranges, compact diagnostics and
program result projections remain important. This is not a data-minimization
guarantee and does not change permissions, recipients, persistence or deletion
rules. The timing summary identifies a recovered model error by its iteration
and termination category without adding the provider error message or tool
content to that summary.

With the optional `program-tool-loop` profile, the existing suspension can additionally hold the generated program source, declared contract fingerprints, pending tool call identity, bounded local JSON variables, operand stack and execution counters. These can contain user content and personal or business data returned by authorized tools. The existing actor-scoped approval state and expiry/deletion mechanisms apply; the program feature creates no new state store. Previously committed tool actions are not automatically rolled back. The interpreter has no direct filesystem, network or host-code access. Conditional expressions evaluate only the selected branch. Bounded array operations, pure expression callbacks, scalar template interpolation and JSON serialization process local JSON values without additional external calls or storage. Their intermediate values and explicitly returned results remain subject to the existing program logging, suspension and size limits. These operations do not themselves guarantee anonymization or enforce data minimization; generated returns can still contain personal or business data. Each actual tool remains subject to its existing authorization, policy and data recipient rules.

## 17. Human-in-the-loop response data

Natural-language approval replies are themselves user content. When MissionBay must interpret such a reply, it sends the current interaction request and response text to the active chat model for structured classification.

An installation that needs to avoid model processing for approval decisions can use explicit normalized programmatic responses instead of free-form natural language.

An unclear or invalid interpretation never executes the pending mutation.

## 18. Mutation commit snapshots

For tools implementing `IAgentMutationGuardedTool`, the suspension can contain a server-owned `AgentMutationCommitSnapshot`.

A snapshot can include:

- authorization subject or tenant identity;
- required permission or scope;
- target resource identifiers;
- expected versions, revisions, hashes, or ETags; and
- domain data required to render the review.

The snapshot is not returned as client-editable suspension data. It can still contain personal or business data and is retained for the lifetime of the suspension state.

The existing final-response guard also processes current-turn tool observations when assessing independent verification of mutations. In its existing request to the active chat-model provider it includes observation content and call arguments already materialized in the model message context, matched to current-turn results, with execution order, status, cache and compaction indicators. This can repeat personal or confidential information already supplied to that provider. It does not add raw program-internal read results, historical tool messages, hidden arguments, approval snapshots or an additional conversation store. The existing mutation-ledger payload remains in use, including its mutation result data. This is not a general data-minimization guarantee. No additional model request, recipient or retention store is introduced by the evidence projection. Provider-side retention remains subject to the configured deployment.

## 19. Tool lifecycle audit table

The optional programmable profile records model-generated source in the existing tool log's arguments and structured program results or partial failures in its result data. Concrete tool and action audit records can carry a parent program call ID and step. Source may include personal data or sensitive argument values; do not put secrets into model-visible contracts or generated programs. Logs remain privileged, use the existing access and retention controls, and must be included in deletion/retention planning. Selected tool schemas and the program result are sent to the existing active chat-model provider. Small eligible catalogs are presented directly when their active function definitions and program contract instruction fit the configured bounds. For larger catalogs, the same program interpreter can search the filtered, run-local catalog and select exact functions. Only compact search results deliberately returned by a program and the selected function contracts are exposed to the model; the full catalog is not added to its messages. Search queries can contain user content, and returned metadata can contain plugin or deployment information. Internal catalog results use the same serialized tool-result envelope as domain results, including the operation arguments if a program returns the full envelope. Property diagnostics can include a bounded number of short identifier-like field names or integer indices, but not field values; names may themselves be sensitive. These diagnostics remain subject to the existing log and model-observation processing. This is not a general data-minimization or de-identification guarantee. Both are processed in the host; generated search source, returned results and selected names are included in the existing program log, model observation or selection trace as applicable. Discovery is not authorization. Each actual operation continues through the current policy and native authorization checks. No search index, external search recipient or separate retention store is introduced. Internal intermediate results are processed within the host and are not automatically appended as individual model messages. Individual tools may still transfer data to their own configured recipients. No additional provider, database table or default retention period is introduced.


The database-backed tool listener creates and writes:

```text
base3_missionbay_tooluse
```

The table contains:

| Data | Notes |
| --- | --- |
| Turn/node/call IDs | Correlation and trace identifiers. |
| Chatbot/config identifiers | Identifies the active configured assistant context. |
| User ID and login | Direct user identifiers. |
| `prompt_text` | Can contain complete user prompt text. |
| `meta_json` | Arbitrary execution metadata. |
| Tool name/label/iteration/status | Operational metadata. |
| `arguments_json` | Full structured tool arguments. |
| `result_json` | Full structured tool result. |
| Error message/type/code | Can expose domain or provider details. |
| Timestamps | Start/update/finish timing. |

This is a high-sensitivity audit table. It is not limited to token counts or redacted analytics.

`MissionBayToolUseCleanupJob` deletes rows whose `created_at` and `updated_at` are both older than 24 hours. The job uses the BASE3 daily-window policy and runs at most once per day between 02:00 and 04:00 when the worker reaches the job. It is active by default and can be disabled through the normal `job` configuration.

## 20. AI usage table

The provider-usage listener creates and writes:

```text
base3_missionbay_ai_usage
```

The table contains:

- operation;
- source name;
- provider;
- model;
- provider request ID;
- user ID;
- user login;
- request context;
- input/output/total/cached/reasoning token counts;
- duration;
- finish reason;
- provider timestamp;
- `metrics_json`;
- `details_json`;
- `extra_json`; and
- occurrence time.

The table has no dedicated prompt or response-body column. Provider-specific JSON metadata can nevertheless contain values that are sensitive, so the shipped reporting schema marks `details_json` and `extra_json` as sensitive.

No automatic retention cleanup for the usage table was identified in this source package.

## 21. AI usage reporting

MissionBay publishes a reporting scope:

```text
missionbay_ai
```

The source definition exposes `base3_missionbay_ai_usage` through ResourceFoundation reporting contracts. Shipped report definitions include metrics, models, operations, requests, token timelines, and user-based usage views.

The source definition marks these fields as sensitive:

```text
user_id
user_login
details_json
extra_json
```

A compatible reporting frontend must not assume that a `sensitive` metadata flag by itself enforces authorization. The host reporting boundary remains responsible for who can access these reports.

## 22. Provider-bound model processing

MissionBay can send model requests to the configured provider endpoint.

Depending on the active agent stage, a request can contain:

- system instructions;
- context-contributor blocks;
- conversation history;
- current user message;
- selected tool schemas;
- tool results or observations;
- structured-response schema; and
- orchestration instructions.

The exact data sent depends on the concrete model adapter and request type.

The `openai-responses` chat driver uses `/v1/responses` with `store: false` and does not request provider-side response storage. This setting does not establish the provider's actual retention, logging, or processing region. While a tool call is in progress, the existing MissionBay message stack can carry opaque encrypted reasoning items and function-call records returned by OpenAI; these items are replayed with the matching tool results. They do not contain publicly readable reasoning text. If an in-progress tool turn is frozen by durable approval, these items may also be included in its existing server-side suspension state and follow that state's lifecycle. The driver does not create another reasoning store or persist a new remote conversation ID.


For every external provider, the installation should document:

- provider and product;
- endpoint;
- model;
- processing region;
- contractual processor role;
- subprocessors;
- provider-side request logging;
- provider retention;
- training/product-improvement use;
- deletion controls; and
- international transfer mechanisms where applicable.

MissionBay cannot determine these provider-specific facts from the generic provider contract.

## 23. Built-in configured AI provider families

The current configured service-driver layer includes OpenAI, Mistral, and OpenAI-compatible drivers across different service types.

The source also contains discoverable direct resource adapters for additional provider APIs such as Anthropic, DeepSeek, Fireworks, Gemini, Grok/xAI, Groq, OpenRouter, and Perplexity.

Those source classes create a possible external network boundary only when they are actually configured and materialized.

An installation inventory should list only the providers that are enabled and reachable in the final runtime composition.

## 24. Image generation

Configured image-generation models send prompts and generation options to the selected provider.

Possible returned data includes:

- base64 image content;
- provider-hosted image URLs;
- revised prompt text;
- provider metadata; and
- usage metrics.

MissionBay does not automatically persist every returned image into a durable media repository. If the consumer needs durable storage, access control, deletion, or provenance, those responsibilities belong to the consuming media/storage boundary.

Provider-hosted URLs may expire or may remain under provider control. They should not be treated as durable application-owned storage.

## 25. Provider-backed web search

Configured web-search services send the search query and search options to the selected provider.

Options can include domain allow/deny lists and external web access behavior. Search terms can reveal user interests, internal project names, personal data, or confidential research topics.

Search-provider retention and downstream web crawling are provider-specific and must be documented for the chosen service.

## 26. Speech-to-text

STT sends audio to the configured OpenAI or Mistral service and receives transcription results.

Realtime STT can establish a provider session and receive a client/session credential. The configured service test intentionally reports that such a token was received without displaying the value.

MissionBay does not define a dedicated persistent audio table, but audio can still exist:

- in request memory;
- in temporary client/server transport buffers;
- at the external provider;
- in host upload storage before MissionBay receives it; or
- in logs if an integration incorrectly logs raw request bodies.

The host must define audio retention independently from MissionBay's lack of a database audio table.

## 27. Text-to-speech

TTS sends text and speech options to the configured provider and returns audio data.

Text submitted for speech generation can contain personal or confidential content even if the resulting audio is not stored by MissionBay.

The consuming application decides whether generated audio is streamed, cached, downloaded, or stored persistently.

## 28. Parser services

MissionBay includes configured parser drivers for Docling and Unstructured-compatible services.

For file parsing, the parser request can upload the full file bytes to the configured parser endpoint. API keys or proxy tokens are added through the configured connection/runtime options.

For stream parsing, MissionBay writes the stream to a temporary file under `sys_get_temp_dir()` and removes the temporary file in a `finally` path after the parser operation. The parser service connectivity test likewise creates a synthetic temporary document for file input and removes it when that test call completes, including rejected input and parser failures, rather than retaining it until PHP shutdown.

Parser metadata can include the local source path in the `location` field. Local filesystem paths should be treated as technical metadata and should not be exposed to untrusted clients or external providers unless required.

Provider-side parser retention, extracted text retention, and model use are external to MissionBay and must be documented per service.

## 29. Parser errors and previews

Parser provider failures can generate exceptions containing bounded excerpts or extracted provider error details. If those exceptions are written to a logger or shown in an administration interface, provider-returned content can become part of operational logs.

Parser test services return bounded previews to the administrator. Tests should use synthetic or non-sensitive content when the goal is only connectivity verification.

## 30. Retrieval and vector-store processing

MissionBay separates:

```text
logical retrieval collection
  -> collection definition
  -> physical vector-store collection
```

The collection definition owns the payload schema, validation, filter surface, and projection into agent context.

A vector store such as Qdrant can persist:

- vectors;
- chunk/document identifiers;
- text or context payloads;
- metadata;
- authorization fields; and
- indexing bookkeeping.

The exact payload depends on the active collection definition.

## 31. Mandatory retrieval authorization

Agent-provided retrieval filters are not authorization.

Host-specific mandatory ACL, tenant, ownership, source-kind, or other restrictions must be injected server-side. For a schema implementing `IRetrievalCollectionReadAccess`, Qdrant applies the collection-owned mandatory prefilter in conjunction with other filters, then checks the bounded raw candidate batch against the current native authority before content is projected or returned. The same policy applies to context anchors, neighboring chunks and technical point inspection. The latter continues to require its existing administration authorization. Existing schemas without this capability retain their existing filters; this is not a claim of live revocation checks for every host or backend.

A protected collection can transmit native reader identifiers as query-filter values to the configured vector backend. The native authorization lookup remains within the existing host service; no new recipient, retention store or permission database is introduced. A rejected or indeterminate decision cannot expose that candidate through this path. Queue-based index updates remain asynchronous, so newly granted rights and changed content/tag metadata can lag. A read check does not remove stale vectors or recall content already delivered to agents, histories, caches, external providers or backups. Those copies remain subject to their existing retention and deletion controls. Keep protected mappings bound to their native schema.

The model should only be allowed to choose among filter fields explicitly approved by the collection definition.

This is particularly important because vector payloads may contain content from multiple users, groups, tenants, or access scopes.

## 32. Stored vector payload versus model context

A retrieval backend may need technical fields for indexing, deletion, authorization, or bookkeeping. Those fields do not automatically belong in the model context.

The collection definition must project only the fields needed for the answer.

Data minimization should therefore happen before model context is built, not after a complete technical payload has already been sent to the model provider.

## 33. Vector deletion and source lifecycle

When a source document is deleted, access rights change, or retention expires, the owning indexing integration should update or delete the corresponding vector-store content.

MissionBay's generic retrieval layer cannot infer the lifecycle of every host data source.

A deployment should define how source deletion propagates to:

- physical vector points;
- stored payload;
- embedding caches;
- retrieval indexes;
- backups; and
- any generated summaries or knowledge entries.

## 34. Inbound MCP data processing

The inbound MCP server accepts JSON-RPC over POST and exposes two stable public tools, `missionbay_search_tools` and `missionbay_execute`, plus authorized resources, resource templates and prompts. Discovery and execution materialize the current authorized profile per request. Search queries, exact function names, concrete schemas, safety metadata, contract fingerprints, program source, tool arguments, intermediate values and final results can contain or reveal personal or business data. The code-mode catalog and interpreter state are request-local; this change adds no persistent catalog, program continuation, approval store or data table. Existing configured tool audit events still record concrete arguments, results and failure information; program child calls include correlation metadata. Existing event consumers and tool implementations determine what is persisted or sent to external services. The client receives the discovery/return payload and may retain it. Intermediate values are not automatically returned to the client but can be included in the program result or existing audit records. Contract fingerprints identify declared contracts and source metadata and are not anonymization or authorization.

Request data can include:

- profile ID in the query string;
- authorization header;
- MCP protocol headers;
- HMAC timestamp, nonce, and signature;
- tool arguments;
- prompt arguments;
- resource URIs; and
- JSON-RPC IDs.

The host web server or reverse proxy can log the endpoint URL and query string. The profile ID is therefore potentially present in access logs.

Authorization headers and HMAC signatures should never be logged by generic HTTP infrastructure.

## 35. Inbound MCP security controls

The current MCP server implements:

- POST-only transport;
- supported protocol-version validation;
- same-host `Origin` checking;
- `Accept` validation;
- request-body size checking with a 1 MiB maximum based on `Content-Length`;
- fixed Bearer comparison with `hash_equals`;
- optional personal Bearer or HMAC credentials through the credential boundary;
- per-profile credential grants;
- profile-limited discovery and execution, with duplicate-name rejection and current contract fingerprint checks;
- shared declared-schema validation and bounded read-only program interpretation;
- a cooperative 20-second search/execution budget, not preemptive termination of downstream PHP calls; and
- audit logging for MCP activity.

The current server version does not implement rate limiting or OAuth client registration. Those controls, if required, must be provided by the host, reverse proxy, credential service, or a future deliberate protocol implementation.

## 36. Inbound MCP approval ownership

For inbound MCP, the MCP client or host is responsible for reviewing the concrete function contract and obtaining explicit approval of each write-capable or unknown single action before `tools/call`. The generic execute tool must not receive blanket approval. Programs permit only functions declaring read-only semantics with supported schemas. The server cannot independently guarantee the correctness of a remote declaration or that an external client honors the review requirement. MissionBay's outbound adapter honors the generic dispatcher's no-reusable-approval metadata through its existing policy. Other MCP clients may not; restrict their profiles to read-only capabilities unless their approval behavior has been verified.

MissionBay does not run a second local pending-confirmation flow for these calls.

This means the security model of an MCP deployment includes the external client's approval behavior. A client that ignores safety annotations can submit a write-capable single call as long as it has valid endpoint/profile authorization. Removing access blocks newly authorized requests, not a synchronous call already in progress.

Server-side domain authorization inside the tool remains mandatory.

## 37. Outbound MCP data processing

`McpClientAgentResource` can send data to a remote MCP server. Depending on configuration, this can include:

- initialize metadata;
- tool calls and arguments;
- resource URIs;
- prompt names and arguments;
- session IDs;
- protocol version;
- custom headers;
- Bearer/API-key/basic credentials; and
- KeyHarbor-compatible HMAC headers.

Remote resource content, prompts, server instructions, and tool results can then become model context or tool observations.

The remote MCP server is an external processing boundary and must be included in the installation's provider/integration inventory.

## 38. Outbound MCP secret handling

The MCP client resource supports config-value definitions for endpoint, token, HMAC secret, username, headers, and related fields.

For literal secrets managed through component presets, the administration UI uses a configured-secret marker and does not return the actual secret in normal preset JSON or client diagnostics.

The runtime still resolves the actual secret in server memory before sending the request.

## 39. Outbound MCP transport protections

The current Streamable HTTP client:

- requires an absolute HTTP/HTTPS endpoint;
- rejects embedded URL credentials;
- rejects URL fragments;
- validates headers for control characters;
- prevents custom headers from overriding protocol and authentication headers;
- verifies TLS by default;
- does not follow redirects;
- enforces response-byte, page, and item limits;
- applies connection and request timeouts; and
- redacts configured endpoint/credential/header values from propagated errors.

`verify_tls` is configurable. Disabling it weakens transport authenticity and should be treated as an explicit deployment exception.

## 40. Remote MCP annotations and trust

Remote tool annotations are provided by the remote server. MissionBay maps them into local tool metadata, but cannot independently prove that the remote server classified the operation correctly.

A remote tool that changes remote data also cannot automatically participate in a local domain-version commit guard unless the integration provides a corresponding trustworthy mechanism.

Remote MCP should therefore be configured with least-privilege credentials and appropriately narrow tool allowlists.

## 41. Direct web fetch tool

`webfetchtextagenttool` performs public HTTP/HTTPS fetches.

The implementation includes SSRF-oriented checks and limits:

- only HTTP/HTTPS;
- no URL user/password;
- localhost blocked;
- private/reserved IPv4 blocked;
- IPv6 loopback, ULA, and link-local ranges blocked;
- resolved IPv4 addresses checked;
- effective URL rechecked after redirect;
- TLS verification enabled;
- maximum 5 redirects;
- connection timeout 5 seconds;
- overall timeout 12 seconds;
- response-body cap 256 KiB; and
- returned text cap 12,000 characters.

The tool returns extracted text and metadata, not raw HTML.

Even with these controls, outbound web access should be enabled only when appropriate for the agent's purpose. Public URLs can still contain personal or copyrighted material, tracking endpoints, or content designed to manipulate an AI agent.

## 42. Generic HTTP nodes

`httpgetnode` and `httprequestnode` can create arbitrary configured HTTP requests inside AgentFlow.

Their use can transmit flow data to external endpoints. A flow author must treat endpoint configuration, request headers, body content, and response handling as an explicit integration boundary.

Generic HTTP nodes should not receive secrets or personal data merely because the data is available in flow context.

## 43. DeepL translation node

`deepltranslatenode` can send text to the DeepL API endpoint used by the node implementation.

Text sent for translation can contain personal or confidential information. The node is opt-in and is separate from the generic configured-service provider architecture.

Deployments using it should document the DeepL account, endpoint, region, and provider retention terms applicable to that use.

## 44. Telegram tools

`telegramsendmessage` and `telegramagenttool` can send message text and chat identifiers to the Telegram Bot API.

Message content can contain personal data. Bot tokens are credentials and must be protected. Telegram processing is an external communication boundary that exists only when these components are used.

## 45. Weather and currency tools

The built-in weather tool uses Open-Meteo geocoding and weather endpoints. The location string supplied by the user or model is sent to the geocoding service.

The currency conversion tool uses the Frankfurter API with amount and currency codes.

These tools are read-only, but their queries still leave the local infrastructure and can expose user interests or transaction context if used with sensitive values.

## 46. Direct provider resources

The current source also contains direct provider resources for several AI APIs. Default endpoints visible in the source include providers such as Anthropic, DeepSeek, Fireworks, Gemini, Grok/xAI, Groq, OpenRouter, Perplexity, OpenAI, and Mistral.

These resources should be included in the deployment inventory only when they are configured and materialized. The mere presence of source code does not mean data is sent to those providers.

## 47. Scheduled agents

`ScheduledAgentRunnerJob` can execute configured agents in a worker process without an interactive user request.

Scheduled execution can send configured system/user prompts and context to providers and can invoke configured tools.

The worker context includes a channel such as:

```text
scheduled-agent:<agent-id>
```

and can include the scheduled agent settings in run context.

Operational implications:

- the worker identity and permissions must be defined;
- scheduled prompts should not contain unnecessary secrets or personal data;
- tools should not assume that an interactive human is present;
- approval-requiring actions need a deliberate asynchronous review design rather than bypassing approval; and
- worker logs can capture returned exception text.

## 48. Administration and diagnostic surfaces

MissionBay includes administration displays for:

- agents;
- component presets;
- component tests;
- effective composition;
- orchestrator profiles;
- tool profiles;
- memory profiles;
- context profiles;
- provider connections;
- LLM, embedding, image, search, vector, parser, STT, and TTS service presets;
- retrieval collection mappings;
- retrieval search;
- vector points;
- tool logs;
- knowledge memory;
- user preference definitions; and
- other diagnostics.

These displays can expose configuration and production data. They must be treated as privileged administration interfaces.

## 49. Administration authorization boundary

MissionBay display classes do not themselves form a general user-authentication or role-authorization system.

The host administration shell, routing layer, and access-control composition must ensure that only authorized users can:

- read settings;
- view logs;
- inspect retrieval data;
- run service tests;
- change connections or secrets;
- modify agents and profiles;
- delete vector collections; or
- edit persistent knowledge and preference definitions.

An `IAdminDisplay`-style component should not be interpreted as automatic permission enforcement.

## 50. CSRF and browser request integrity

No MissionBay-local CSRF token mechanism was found in the current source package.

Several administration displays accept state-changing requests. A browser-hosted deployment should therefore verify whether the surrounding host administration framework supplies CSRF protection or an equivalent same-origin/request-integrity mechanism.

If no host-level protection exists, the responsible administration boundary should be fixed there rather than by adding unrelated per-feature routing workarounds.

## 51. Browser response sensitivity

Administration JSON responses can contain:

- configuration records;
- provider endpoint information;
- diagnostics;
- bounded provider-test previews;
- retrieval results;
- vector payloads;
- tool audit records;
- knowledge content;
- user preference definitions; and
- in the current inbound MCP tool-profile record response, the fixed Bearer token.

Production reverse proxies and debugging middleware should avoid recording privileged response bodies.

## 52. Logging

MissionBay uses the BASE3 logger in multiple places for operational diagnostics. Depending on the code path, log messages can contain:

- provider/model/source identifiers;
- service or preset IDs;
- parser errors;
- MCP profile IDs and rejection codes;
- request hosts or `Origin` values for rejected MCP requests;
- tool cache errors;
- generic tool-provided log content; and
- exception messages.

Some included nodes or tools are explicitly designed to log supplied values. Those components can intentionally place flow or agent data in logs.

The active logger backend, log location, access controls, rotation, and retention are BASE3 deployment choices and must be documented by the installation.

## 53. MCP security logging

`McpHttpGuard` logs certain rejected requests such as unsupported methods/headers, foreign origins, oversized content lengths, and unsupported protocol versions.

`McpProfileAuthorizer` logs profile authorization failure categories and the profile ID. Its failure logging does not intentionally include the credential token.

Generic web-server logs remain a separate concern and may capture URLs, status codes, client addresses, and other request metadata.

## 54. Provider usage failure logging

If AI usage persistence fails, the usage listener can log provider/model/source and exception details through the active logger.

Database or provider exceptions can expose operational details. Production logging should be access-controlled and should avoid unnecessary inclusion of request bodies or credentials at surrounding infrastructure layers.

## 55. Persistent database inventory

The following table summarizes the main MissionBay-owned persistent tables visible in the current source.

| Table | Main content | Typical sensitivity | Automatic time cleanup found? |
| --- | --- | --- | --- |
| `base3_missionbay_conversation` | Conversation metadata and optional opening message. | Personal/conversational. | No. |
| `base3_missionbay_conversation_message` | Full user/assistant messages and extra payload metadata. | High. | No. |
| `base3_missionbay_tooluse` | Prompt, tool args/results/errors, user identity, trace data. | Very high. | Yes, 24-hour cleanup through `MissionBayToolUseCleanupJob`. |
| `base3_missionbay_ai_usage` | User identity, provider/model, token usage, provider metadata. | Medium to high. | No. |
| `base3_missionbay_userpref_def` | Preference definitions and templates. | Usually configuration, potentially sensitive. | No. |
| `base3_missionbay_userpref_value` | User/session preference values. | Personal. | No general time cleanup found. |
| `base3_missionbay_focus_state` | User/session focus text. | Personal/contextual. | No. |
| `base3_agent_knowledge` | Persistent knowledge content and identity metadata. | High. | Logical expiration/soft deletion, no general physical purge found. |
| `base3_embedding_cache` | Embedding vectors and hashes derived from input text. | Derived potentially sensitive data. | No. |

Vector-store data such as Qdrant collections is stored outside these SQL tables and has its own lifecycle.

## 56. Table creation model

Several MissionBay features use local `CREATE TABLE IF NOT EXISTS` calls when the feature is first used. This is private technical bootstrapping for the owning feature.

A table's existence therefore depends on runtime use. The absence of a table does not mean the corresponding source class is missing, only that the feature may not have been activated.

## 57. Retention summary

Current source behavior does not provide one global MissionBay retention policy.

Relevant lifecycles are split across features:

- session memory follows session lifetime;
- database conversations remain until explicit deletion or host cleanup;
- tool-result cache entries have explicit TTLs;
- normal durable suspensions have a short TTL in the shared runtime repository;
- replay markers outlive the suspension for the configured replay period;
- tool audit rows are removed by `MissionBayToolUseCleanupJob` after they have remained unchanged for 24 hours;
- AI usage rows have no automatic cleanup identified here;
- user preference values remain until changed/unset or host cleanup;
- focus rows have no automatic cleanup identified here;
- knowledge supports expiration/soft deletion but no general physical purge identified here;
- embedding-cache rows have no automatic TTL cleanup identified here;
- vector-store points remain until the indexing/source lifecycle removes them; and
- external provider copies follow the provider's own retention policy.

A production deployment should define explicit retention per category rather than applying one arbitrary duration to all data.

## 58. Deletion propagation

Deleting one MissionBay object does not automatically prove that all derived copies are deleted.

Examples:

- deleting a database conversation cascades its message rows but does not delete tool audit records that may contain the same prompt;
- deleting source content does not automatically prove that every vector point, embedding cache entry, model-provider log, or knowledge summary is gone;
- deleting a connection removes configuration but not provider-side request history;
- deleting a tool profile does not remove external client logs or credential records managed elsewhere; and
- deleting a user from the host does not automatically purge MissionBay usage/tool rows unless the host provides that lifecycle.

A complete deletion process must map all relevant data copies.

## 59. Backups

Database, settings, state, and session backends can be included in infrastructure backups.

Backups may retain MissionBay data after it has been deleted from the live system. The backup lifecycle, encryption, restore permissions, and expiry periods are deployment responsibilities.

The same applies to external Qdrant backups, reverse-proxy logs, provider account logs, and object-storage snapshots used by host extensions.

## 60. Data minimization for model calls

A production agent should be composed so that the model receives only what it needs.

Recommended technical boundaries already present in MissionBay include:

- tool profiles that bound the tool catalog;
- capability selection that narrows model-visible tools;
- context contributors that explicitly decide what system context is added;
- memory profiles that select one conversation history backend;
- retrieval collection definitions that project only approved payload fields;
- server-side mandatory retrieval filters;
- context compaction stages; and
- component presets that keep provider and tool configuration explicit.

These mechanisms do not automatically know which business fields are sensitive. Domain-specific minimization still belongs in the host/tool/retrieval implementation that owns the data.

## 61. Do not send technical authorization data to a model unnecessarily

Internal user IDs, session identifiers, permission IDs, ACL rows, tenant keys, backend collection names, secret paths, and similar technical values should not be included in model context unless the model actually requires them for the task.

Authorization decisions should be executed in server-side code. The model should request a semantic action, while the responsible tool resolves and validates the concrete authorized domain operation.

## 62. Retrieval minimization

Retrieval should return only the smallest set of chunks and projected fields needed for the answer.

Technical payload can stay in the backend for:

- filtering;
- indexing;
- deletion;
- ordering;
- ACL checks; and
- provenance.

Only the collection definition's agent projection should become model context.

## 63. Tool minimization

A tool should return the minimum structured result required for the agent's next decision.

Returning complete database rows, full user objects, unrestricted reports, or internal error traces increases the chance that data is copied into:

- model context;
- conversation replies;
- tool audit logs;
- cached tool results; and
- external provider requests.

The responsible tool boundary should reduce the result before it reaches the agent harness.

## 64. Approval data minimization

A mutation review should show the user enough resolved business information to make an informed decision, but the durable commit snapshot should contain only stable data needed for later revalidation.

Avoid storing unrelated domain objects or full repository state in the suspension merely because it is available at review time.

## 65. Scheduled execution minimization

Scheduled agents can run without an active interactive user. Their prompts and tool configuration should be reviewed as automation configuration, not treated as ordinary ephemeral chat input.

Avoid storing credentials directly in scheduled prompts or agent configuration. Use connection/config-value/credential boundaries for secrets.

## 66. Security boundary between model and tools

A model output is not authorization evidence.

MissionBay separates:

```text
model decision
  -> action policy
  -> optional human review
  -> exact action fingerprint
  -> commit-time validation
  -> tool execution
```

Tools that own protected domain data remain responsible for enforcing their own permissions. A model deciding to call a tool cannot elevate the current user.

## 67. Security boundary for retrieval

A model-provided retrieval filter is not an ACL. Mandatory filters must be injected outside the model's control.

A host retrieval integration that cannot enforce access restrictions at the retrieval boundary should be fixed there rather than adding a second post-retrieval filtering path that still allows unauthorized content to reach the model.

## 68. Security boundary for outbound providers

Provider authentication proves that MissionBay can access the configured provider. It does not prove that the provider is allowed to receive a particular business dataset.

The deployment must separately decide which data categories may be sent to each configured endpoint.

## 69. Security boundary for administration

MissionBay administration displays can modify high-impact configuration and inspect sensitive data. The host must provide:

- authentication;
- appropriate administrator authorization;
- request-integrity controls;
- secure transport;
- safe response caching behavior; and
- access logging appropriate for privileged operations.

MissionBay's display discovery mechanism is not a substitute for those controls.

## 70. Production deployment checklist

Before enabling MissionBay in production, document at least the following:

### Providers and external endpoints

- Which LLM providers are enabled?
- Which embedding providers are enabled?
- Which image-generation providers are enabled?
- Which web-search providers are enabled?
- Which STT/TTS providers are enabled?
- Which parser services are enabled?
- Which Qdrant or other vector endpoints are enabled?
- Which remote MCP servers are enabled?
- Which direct HTTP/Telegram/DeepL/weather/currency tools are enabled?
- Which regions and subprocessors apply to each service?
- Does each provider store prompts, files, audio, or results?
- Are data used for provider training or product improvement?

### Credentials

- Where are connection secrets stored?
- Are production secrets fixed settings values, environment variables, configuration references, or files?
- Who can read the settings backend?
- Are inbound MCP fixed tokens enabled?
- Are personal MCP credentials available instead?
- Are secret-bearing administration responses protected from logs and caches?
- How are secrets rotated and revoked?

### Conversation and user data

- Is session or database conversation memory used?
- What is the conversation retention period?
- How are user deletions propagated?
- How are anonymous session conversations handled?
- Are preference, focus, or knowledge features enabled?
- What retention applies to each one?

### Auditing and logs

- Is `base3_missionbay_tooluse` enabled in production?
- What is its retention period?
- Who may inspect prompts, tool arguments, and results?
- Is `base3_missionbay_ai_usage` retained, and for how long?
- Are usage reports restricted to appropriate administrators?
- What BASE3 logger backend is active?
- Do reverse proxies or APM tools capture request/response bodies?

### Retrieval and indexing

- Which source data is indexed?
- Which mandatory access filters are enforced server-side?
- Which payload fields are projected to the model?
- How are permission changes propagated to the vector store?
- How are deleted documents removed from vectors and derived caches?
- Are embedding vectors treated as potentially sensitive derived data?

### MCP

- Which inbound profiles exist?
- Which tools does each profile expose?
- Is fixed Bearer or personal credential access enabled?
- Is host-level rate limiting required?
- Which outbound MCP endpoints receive local data?
- Are outbound tool allowlists narrow enough?
- Is TLS verification enabled?

### Administration

- Which host route protects MissionBay admin displays?
- Which roles can change providers, agents, tools, memory, retrieval, and MCP settings?
- Does the host provide CSRF or an equivalent request-integrity mechanism?
- Are privileged JSON responses excluded from proxy/browser caching?

### Retention and deletion

- Who owns cleanup for conversation rows?
- Who owns cleanup for tool audit rows?
- Who owns cleanup for AI usage rows?
- Who owns cleanup for focus, preferences, knowledge, and embedding cache?
- How are external provider copies deleted?
- How are vector points deleted when source data is removed?
- How long do backups retain deleted MissionBay data?

### Scheduled agents

- Which agents can run automatically?
- Under which worker identity and permissions?
- Can scheduled agents invoke write-capable tools?
- How are approval-requiring actions handled?
- Which logs contain scheduled-agent errors or results?

## 71. Installation-specific facts that cannot be inferred from MissionBay source

The following must be documented by the concrete deployment because MissionBay source alone cannot determine them:

- legal roles and legal bases;
- controller/processor identities;
- actual provider contracts;
- actual hosting regions;
- actual provider retention;
- actual model training settings;
- actual network egress rules;
- actual settings/state/session/database backends;
- actual log aggregation services;
- actual reverse-proxy logging;
- actual administrator roles;
- actual conversation retention;
- actual backup retention;
- actual user export and deletion workflows; and
- actual host-specific retrieval ACL implementation.

## 72. Summary

MissionBay is not only a text-generation wrapper. It is an orchestration platform that can combine conversation history, models, retrieval, tools, persistent knowledge, speech, parsing, MCP, background execution, and administration.

The main privacy implications are therefore distributed across several explicit architecture boundaries:

```text
settings and secrets
conversation memory
context contributors
provider requests
retrieval and vector storage
tool execution
human approval suspensions
MCP
persistent knowledge/preferences/focus
tool and usage auditing
administration
external network integrations
```

A secure deployment should configure, authorize, minimize, retain, and delete data at the boundary that owns it. MissionBay already separates these concerns technically. The deployment should preserve those boundaries rather than copying the same data or responsibility into parallel fallback paths.


### Tool-use retention diagnostic

`ToolUseLogRetentionDiagnosticCheck` is an additional read-only audit of the existing tool-use retention. On demand, it counts rows in `base3_missionbay_tooluse` where **both** `created_at` and `updated_at` are older than 48 hours. This count and the fixed 48-hour threshold can be shown to an authorized administrator, with a failure recommendation to verify `MissionBayToolUseCleanupJob` and the worker. The diagnostic does not select prompts, tool arguments, user information or other row contents, and it does not save results or trigger deletion. No new table, migration or outbound recipient is introduced. The existing 24-hour cleanup remains unchanged; availability and schedule of the host worker still determine the actual deletion time.

### Read-only transport diagnostics

`ExternalConnectionTransportDiagnosticCheck` reads existing MissionBay connection configuration records through `ISettingsStore` and inspects URL schemes for enabled remote HTTP connections. It performs no network request, resolves no credentials and does not modify configuration. Its report contains only aggregate counts of inspected, insecure and unparseable connections, without identifiers, URLs, credentials or query-string content. The diagnostic cannot establish actual TLS certificate validity, provider location, provider retention, or contractual compliance. Results are displayed through the protected BASE3 diagnostics UI and may be copied manually via the browser clipboard.

### AI usage reporting feature audience (2026-10-22)

`AiUsageReportsFeature` declares `feature/aiusagereportsfeature` with the BASE3 `development` group as the default audience. The host's authorization service and feature configuration determine the effective permitted audience. The Lab navigation consults that decision before exposing the AI Usage tab. The feature definition creates no separate usage-log storage, user mapping or access-control database and changes no AI usage retention. Raw reporting outputs must remain protected by their own active reporting backend; removing a navigation tab does not prevent a direct report request.

### Conversation memory encryption management (2026-10-26)

The database-memory resource stores only an optional profile ID in its existing component preset configuration. KeyHarbor remains the sole profile and key owner. Missing or empty selection explicitly means plaintext for new writes; an invalid selected profile fails instead of silently writing plaintext. Existing encrypted rows still require their original secrets. The migration changes neither conversation rows nor retention periods. The resource does not inspect chat history to decide whether a KeyHarbor key may be removed.

## Settings authorization boundary

The directly routable `VectorSearchConfigDisplay` uses the MissionBay-owned `feature/vectorsearchconfigfeature` permission on both HTML and JSON requests. Its default audience is the logical `administration` group and is subject to the host's existing feature-configuration and authorization authority. This protection does not alter settings storage, retention, external recipients or any vector-search data processing. It does not add the display to Settings navigation.

MissionBay settings features govern the visibility of its own administrative
entries, while its concrete service configuration and agent admin display
entry points check the matching feature on direct requests. Configuration,
logs, memory and retrieval content continue to be governed by their owning
services and the deployment's actual data retention. Generic AI Usage report
widgets and their direct backend/report routes need separate report-owner
authorization scrutiny; visibility in Settings is not proof of data access
control or privacy compliance.

## Vector-search settings entry

The vector-search Settings tab exposes the already existing vector-search configuration display. It introduces no new storage or processing; feature decisions are delegated to the current BASE3 authorization authority using the existing `VectorSearchConfigFeature`. The display continues to read and save its existing service configuration through the established settings storage backend.


### Fixed agent definitions and existing configuration

`AgentConfigurationService` discovers class-defined agents and reads/writes
existing `ISettingsStore` records in group `agent`. Merely registering a class
does not create a database record, conversation, provider request or new
recipient; default definitions are not persisted until a user saves settings.
A newly code-defined agent is expected to be disabled until explicitly
configured and enabled. Existing agent settings and their configured model,
tool, memory and context choices remain in their existing store and are not
copied into a parallel store. A code-owned identity cannot be deleted in the
agent administration, but all editable stored settings continue to follow
whatever deletion/retention policies the actual deployment implements. The
host must still enforce authorization independently of navigation visibility
and token service grants. No new runtime history, retention period or external
recipient is introduced by this configuration-discovery feature.

The Agents, Orchestrators and Component Presets lists show the existing authoritative fixed/custom flags as localized secondary text and use the existing authorized list requests for origin filtering and sorting. The filter values describe configuration provenance, not additional access grants. The same lists display their already-projected activation boolean in a dedicated Status column and use the existing authorized list operation to filter and sort activation; no activation mutation is added. No new fields are persisted, no storage/retention or deletion rule changes, no recipient or browser storage is introduced, and editability and authorization remain enforced by the existing owners. Full host accessibility remains subject to deployment-specific verification.

## Agent-owned PDF file resources (November 2026)

When a host integrates the shared FileManager, an administrator can attach PDF documents to a configured agent before its first normal save. The editor first persists a disabled draft through `IAgentConfigurationService` using a randomly generated UUID v4 as the **same** canonical agent ID subsequently used by all execution paths. Stored agents retain their existing IDs, and plugin-defined fixed agents keep their definition IDs. The file bytes are not written into the agent settings record; an external managed storage implementation owns the collection under group `agent`, name equal to the actual agent ID, and mode `collection`.

When an agent runs manually, on a worker schedule, or as a delegated sub-agent, `ConfiguredChatModelAgentResource` reads only that actual agent's collection. The existing provider-file-reference resolver may upload a PDF's content and file metadata to the configured file-capable LLM provider and persist remote provider reference IDs and content hashes for reuse. Provider transmission and retention are governed by the configured provider deployment. Deleting a non-fixed agent invokes managed-storage deletion and the existing provider-reference cleanup event before deleting the agent configuration. Failed provider cleanup can prevent agent deletion, to avoid silently losing the ownership record. Removing an individual PDF from a collection is reconciled with stale model-provider references when the resolver next executes for that owner. Older chatbot resources continue using their separate chatbot owner.

Agent file endpoints are produced through the BASE3 link target system and require the existing `agentadminsettingstab` feature authorization on every request. The current authenticated host user and an existing canonical agent ID are both verified before the shared ClientStack HTTP service is called. The agent ID is not an access token. MissionBay does not impose a new authentication or authorization system. The actual file backend and its storage location are chosen by the host through `IManagedFileStorageService`; the included ILIAS implementation is not a requirement for MissionBay. ClientStack stages incomplete uploads in a private directory under `DIR_TMP/filemanager-uploads`; abandoned chunks are removed when the corresponding agent is deleted but are not otherwise automatically expired by this patch, and a host must ensure protection and secure disposal. This design should not be described as having proven production retention or access isolation without deployment-specific testing.

A newly created draft remains disabled even if the editor is closed without saving; it and any already uploaded documents persist until an authorized administrator explicitly deletes the agent. The design adds no standalone expiry job. Operational retention, provider-side deletion and backups remain deployment-specific. PDF contents may contain personal, confidential or special-category data and should not be uploaded unless the deployment has determined the purpose, lawful basis, access rights and external recipients. The UUID is an identifier, not a bearer capability or a permission grant.

Agent storage implementations on other platforms must be checked for the existing pre-deletion event (`ManagedFileStorageDeletingEvent`); the `IManagedFileStorageService` interface alone does not guarantee provider-reference cleanup. Deployment verification must include deletion and revocation tests for that event and for any already-sent provider files.

## Read-only HITL status diagnostic (phase 1)

The MissionBay `AgentExecutionStatusDiagnosticCheck` constructs in-memory AssistantFoundation DTOs with sample status values. It does not load conversations, inspect personal identities, read stored suspensions, execute tools, persist approvals, access networks, or modify stored runtime data. The diagnostic result contains only the count of checked status values. The new `AgentExecutionDiagnosticScope` reuses the existing BASE3 diagnostic UI and its existing access-control boundary. This check cannot establish the safety of current clients, suspension persistence, or the future retention and revocation semantics of reusable approval grants. The scope adds no new persistent information in this phase.

## Phase 2 HITL review presentation and actor binding (2026-11-19)

The existing AgentAdmin run endpoint now exposes only the public fields of each pending interaction, including the tool identifier, action arguments, risk, request ID and opaque resume handle. The complete server-owned orchestrator state, mutation-commit snapshots and internal interaction-request metadata are not included in the review response. The existing operator authorization and native identity are checked before the admin endpoint responds. The temporary suspension scope includes the verified host authority, operator ID and agent so an unrelated authenticated operator cannot reuse another operator's pending review through the UI.

This phase adds no new persistence table, approval-grant database or replicated conversation. Pending review information remains in the configured `IAgentSuspensionRepository` using its existing TTL and replay controls. Administrators may still encounter tool arguments containing personal or confidential data needed for informed review; deployments must restrict admin access and enforce the relevant deletion, logging and retention policies. The exact deployment-level expiry and backup handling are not established by this source inspection. Chat-wide and durable approval records are **not** stored or activated in this phase.

## Phase 3: delegated agent approval continuation

`RunConfiguredAgentTool` and `RunAvailableAgentTool` now report pending child interactions through the existing MissionBay orchestration and `IAgentSuspensionRepository`. Each paused parent has its normal server-owned suspension snapshot containing its unfinished tool batch, previously produced tool results and a private child resume handle. That internal handle identifies the child's existing pending suspension. The original caller receives the outer handle and public action review data only; internal child handles and stored snapshots are not sent in user-facing review responses.

The repository's existing TTL, claim, replay and deletion behavior applies to every suspension. An outer lifetime is bounded by a known inner expiry. Sensitive inputs and previous tool results may be duplicated within existing parent and child suspension snapshots during a nested pause, solely to preserve correct execution position and prevent replay. Such snapshots may contain personal or confidential data already processed by the respective agents, so operators must enforce access restrictions and deployment-specific retention, backup and deletion requirements. This phase creates no new database table, conversation or grant store, no additional remote recipient and no automatic permission for worker jobs. The existing mutation authorization, logging and commit rules are retained. Deployment retention and actual deletion from backups are not established by local tests.

## Phase 4: scheduled HITL and durable configured-agent approvals

The existing AgentAdmin `agentadminsettingstab` authorization protects the new `job_review`, `job_reset` and `revoke_approval` actions on the same administered endpoint. They use the authenticated host actor, the existing `IAgentExecutionService` and `IAgentSuspensionRepository`. Public interaction responses omit internal suspension snapshots; the existing suspension TTL, server-side handle checks and normal tool authorization still apply. A scheduled job's current execution identity does not inherit the reviewing administrator's host rights.

A permanent, explicitly opted-in tool approval is stored in the configured agent's existing `ISettingsStore` group `agent`, under `tool_approval_grants`. Each record stores the effective tool name, a SHA-256 fingerprint of its declared tool definition, an authority-qualified native ID of the approving administrator and an approval timestamp. For remote MCP tools the definition also carries a SHA-256 hash of the effective endpoint, so changes to that destination invalidate previous grants. No raw credentials, tool arguments or suspension content are copied into a grant. Approval fingerprints are technical identifiers rather than guarantees of anonymous data. They must be treated as sensitive administrative settings; the host's settings backend determines storage location, access controls, backups and encryption.

The grant has no automatic expiry in this phase. It remains stored until explicitly revoked through AgentAdmin, removed by authorized configuration management or removed together with the owning non-fixed agent. Fixed agents may retain stored editable settings; an admin must revoke the grant before assuming it is removed. External job restarts or a normal editor save must not inadvertently generate or erase these grants. Audit and retention rules for stored settings remain deployment-specific.

`IStateStore` is used for a per-agent lock key with a 3600-second TTL and a persistent scheduled-run *hold* marker containing a timestamp. The hold is created before a due job executes and removed only after a verified completed result and scheduling policy update, or an explicit administrative reset when no live suspension exists. It prevents an expired suspension or indeterminate process failure from causing an automatic replay. Holds have no automatic retention limit and can reveal that a named agent ran; the deployment must define administrative review, cleanup and backup behavior. The marker is not a copy of tool inputs or suspended context. Real concurrent-worker durability, deletion from backups and exact host-native permissions require deployment-specific verification.

## Phase 5: Authenticated conversation-bound consent

The existing `IStateStore` now also contains short approval records for an explicitly selected `conversation` scope: a hashed channel/conversation/native-actor scope, a hashed tool-name key, the complete declared-tool fingerprint, the tool identifier and the approval timestamp. It stores no tool arguments, response text, token, credential or redundant execution snapshot. Each record has a 90-day TTL from the explicit grant. On supported conversation deletion, `AgentConversationService` revokes all keys under that conversation scope before removing its memory entry. Jarvis client-side `/new` or "New chat" only forgets the old conversation ID and does not delete its server state; abandoned grants remain until expiry or backend cleanup.

The user-controlled choice is part of an `AgentInteractionResponse` handled by the existing `AgentActionResumeService`. Rejected, stale, unclaimed, wrongly scoped, natural-language or input-only responses cannot create the reusable grant. The current action and later calls still pass their full action policies, real host authorization and the pre-execution mutation commit guard, which captures and checks a fresh operation-specific snapshot for guarded tools. Sub-agent tools pass only the trusted conversation scope, not a client-provided identity or another permission store. Persistent-StateStore backend availability, data-at-rest security, deletion from backups, administrative access to hashed records and actual retention require deployment validation. No extra remote provider, HTTP route, database table or alternate agent runtime is introduced.


## Read-only HITL approval-contract diagnostic

`AgentApprovalContractDiagnosticCheck` performs eight in-memory consistency checks using synthetic action names, local fingerprints and synthetic conversation identities. It does not load live user identities, stored approvals, suspension snapshots, agent configurations or network data. It changes no state and reports only a count and the aggregate status to the existing diagnostic runner. The corresponding executable authorization and resume regression tests use synthetic actors and an in-memory StateStore, and must not be invoked as requests against a production agent. Administrative grant and revocation remain protected by the existing `agentadminsettingstab` feature authorization; the diagnostics introduce no additional permission records or stored personal data.

## Orchestrator definitions and optional direct provider resources

Code-owned profiles are discovered and materialized by the existing ClassMap and repository without writing agent or profile records. The profile governs which tools and context may be sent to model providers. New agent configuration forms default to automatic selection of an existing profile. The compiler uses the effective configured tool docks and active capability sources without a model request or additional data sources. Tool-free agents normally select direct call; agents requiring tool orchestration normally select the program tool loop. Missing or blank legacy IDs still select the native tool loop; explicit choices retain their processing semantics. The resolved profile ID is included in the existing runtime trace and suspension snapshot, subject to their existing retention and access controls. Resumption retains the original profile and current authorization checks. No new storage, recipients or permissions are introduced. Direct selection settings in legacy records without a profile key retain their existing deterministic selection stage. Deployment operators must review agents using implicit defaults or editing legacy settings, including the data made available to the model, before activation.

Ten direct provider chat resources now belong to optional MissionBayLab. Request processing and provider-usage dispatch remain unchanged; configured service drivers remain in MissionBay. Installing or removing the optional module does not delete settings, credentials, conversation data, logs or third-party records. Review actual endpoints, contracts, retention and deletion arrangements. See MissionBayLab's `PRIVACY.md`.

## Direct-call orchestration

The `direct-call` profile (zero tool loops) does not discover, mount or invoke callable agent tools, capability providers or orchestration stages for the turn. This excludes the corresponding tool-related transfers and actions from that execution path. Available memory and context facets remain active, including facets of mixed-role presets. Their reads, writes, possible external processing and the configured model's native file input are unchanged and remain subject to the existing deployment-specific data processing, access, retention and deletion settings described above. The direct profile introduces no storage, recipients, file copies or permission grants. Existing tool configuration remains stored and may be reactivated by an authorized configuration change. Provider availability, file support, recipients and external processing depend on the actual selected implementations and deployment; this profile does not guarantee local-only processing.

## Phonetic tools

The existing in-memory encoding delegates to PhpStack. No new recipient, storage or retention behavior is introduced.

The frameless ModularGrid zone styling changes only presentation in the
consuming templates. It does not change their data processing, storage,
retention, recipients or network requests.


The ModularGrid zone and footer changes are presentation-only. Existing action output elements are placed in the grid footer without copying
or persisting message content. The three developer log panels for agents,
component presets and tool profiles are hidden, not deleted. Their existing
in-memory processing and lifetime are unchanged. Real test results remain visible.
No new network calls, storage, recipients or data retention are introduced.

### ModularGrid presentation update

The memory and context profile displays now use the same ModularGrid client with the existing authorized page/record/save/delete/reload endpoint and in-memory filter/paging state. The shared profile editor and settings groups remain unchanged. The grid does not enable browser persistence; no additional storage keys, destinations or permission decisions are introduced. The knowledge-memory list delegates optional filter visibility to CompactFiltersPlugin instead of a display-owned controller; no additional persisted storage sections are enabled.


### Administrative grid layout refinement

Memory and context profile administration now uses the existing ClientStack ModularDialog for the same profile form and authorized record, save and delete operations. The change adds no storage or recipient. The selected profile fields and presets continue to be sent only through the existing endpoint. Browser focus and modal semantics are supplied by ModularDialog; full deployment accessibility remains subject to integration testing.

### Grid data presentation

Administrative grid cells now use the shared local icon, category and status presentation functions. Displayed status text and existing domain values remain separate from their visual presentation. No additional data source, recipient or persistence is introduced.

## Collection provider assignment

Collection settings store logical identifiers, the physical collection name, references to configured embedding and vector-store services and a schema identifier. No additional secrets, content copies or embedding probes are stored or performed. Administrators use the existing feature authorization; backend lifecycle operations and point inspection address the explicitly configured provider, which receives the existing retrieval/index data according to its deployment. Removing a mapping does not erase backend points. Explicit physical deletion removes the collection at that provider; retention and backup handling remain provider-specific. Changes to provider references require review of recipients and transfers. Existing content projection and mandatory filter responsibilities remain unchanged.

The existing authorized collection bootstrap also includes the configured names of selectable provider services, limited to IDs and names. The editor and table use these names and translated schema labels instead of technical IDs for presentation; writes still use the existing identifiers. No credential or provider option data, new recipient, browser persistence or additional storage is introduced.

The collection editor registers its existing cleanup before loading ClientStack modules and stops initialization when its tab has been removed. Grid and dialog instances and pending client requests are disposed through their existing lifecycle. No additional request destination, persistence or access decision is introduced.

The collection editor preserves event bindings and translated message placeholders across host-side HTML template processing. The request destinations, authorization, data payloads, storage and retention remain unchanged.

### Embedding indexing filter selection

Orchestrator configuration includes an explicit filter list in the existing SettingsStore record. Criterion labels and schemas originate in their owning source plugin. Values may include administrator-entered keywords; they are configuration data and can be confidential. No separate filter store or external recipient is introduced. The source plugin owns native metadata reads; MissionBay owns inventory reconciliation. The configuration endpoint checks existing native administration and feature authorization and validates a session-bound CSRF token for writes. Filter withdrawal is applied by the existing asynchronous index queue, not an immediate authorization guarantee.

### Embedding source composition boundary

The existing indexing flow is assembled and executed by MissionBay. The source definition contributes declarations of the source extractor, parser and chunker, with explicit orchestrator and collection IDs, and native inventory eligibility and fingerprint values; it does not store content or credentials. The current queue, index, cache, log and provider recipients, retention settings, read-role checks and inventory filter semantics are unchanged. Switching filter types in the editor preserves unsaved field values only in the current page; it does not create additional persisted filter records.

### Source-neutral inventory reconciliation

MissionBay now owns the existing inventory and queue processing formerly in the ILIAS enqueue job. It reads source content and native access/location metadata through the source definition, hashes the existing fingerprint fields, and writes the existing scoped `base3_embedding_seen` and `base3_embedding_job` records. No new columns, retention policy, recipient, credential or authorization decision is introduced. The existing queue extractor and indexing flow remain responsible for vector writes and deletion acknowledgements. Native ACL freshness remains subject to the existing asynchronous reconciliation limitations.


### Orchestrator scheduling

The existing SettingsStore records may store an enabled flag. The StateStore additionally records one last-selected orchestrator ID for each of the two generic embedding jobs. These operational identifiers contain no source payload, user identifier or credential by design; the markers are overwritten on each selection and persist until replaced or the associated state store is removed. Source events for scan-only providers update the existing inventory request markers for each relevant orchestrator. Lookup-capable sources may persist identity-only refresh requests in the shared queue; disabled scopes retain the existing scan marker. Existing queues, inventory, retention, provider transfers and authorization rules are unchanged. Target collections cannot be shared across orchestrators or silently rebound. No new recipients or external calls are introduced by scheduling itself.

### Integrated orchestrator administration

The existing configuration record can now include an optional display label. It is persisted with the same SettingsStore record and has the same retention and backup behavior; it should not include personal information or secrets unnecessarily. The generic MissionBay Configuration grid queries aggregate progress from the existing scoped queue and inventory tables. Expanded detail shows the same operational statistics and at most ten recent queue rows for the selected orchestrator, including source kind, locator, job state, attempts, priority, timestamps and up to 200 characters of stored error text. These details can disclose identifiers, filenames or sensitive diagnostics. The merged display and all direct JSON operations require the existing configuration feature and native system-administrator permission, with session-bound CSRF for writes. The protected tab defaults to the development audience, as the former monitoring tabs did. Customized feature assignments require deployment review. The former ILIAS monitoring endpoints are removed. Refresh and editor state are transient in the authenticated page; no new store, retention process, external recipient or provider call is introduced. A database failure is presented as unavailable monitoring, not an empty successful inventory. The monitoring service is explicitly composed with the same configured database, state store and orchestrator repository as the jobs; it does not use discovery mocks or a separate data source. Browser and host access controls remain deployment responsibilities.

### Inventory failure diagnostics

Provider exceptions previously emitted to the PHP error log are included in the existing enqueue job result and therefore the configured MasterWorker log instead. Each failure includes the provider identifier, reconciliation phase, exception class and up to 500 characters of the exception message. The job result additionally records the aggregate number of successfully enumerated units, without individual source content. Exception messages may contain native source identifiers or database diagnostics; restrict access to operational logs and apply the existing deployment-specific log retention and deletion policy. No content payload or credential is explicitly added, no new log store or recipient is introduced, and indexing and reconciliation behavior remains unchanged.

### Shared embedding queue schema

MissionBay owns the existing `base3_embedding_seen` and `base3_embedding_job` schema across source plugins. The schema migration preserves existing inventory, queue rows, IDs, source metadata and existing retention behavior; it performs no native entry scan or external provider request. Incompatible legacy tables require a documented operator decision and backup. Dropping derived legacy tables does not remove original source entries, vector collections or backup copies. No new recipients, credentials, transfers or access grants are introduced.

## Shared embedding queue lifecycle

The shared MissionBay queue extractor claims and acknowledges existing scoped jobs. The source definition supplies the native content and access metadata; the same data and destinations are used as before. The queue and cache cleanup jobs in MissionBay retain their previous retention rules. Migration 20261208003 transfers only the existing cleanup checkpoint and retention state keys; it does not copy content or change access permissions.

The source definition supplies a bounded inventory page size and the ordered parser declarations. During the first or a changed selection, the existing queue extractor can send already-reconciled current upserts to the configured embedding/vector services before the full inventory has completed. Eligibility uses the existing scan token, seen version and fingerprint, and a pending native refresh continues to block the affected ID. Unreconciled jobs and deletes wait for the authoritative selection reconciliation. No new data fields, recipients, authorization decisions or retention rules are introduced. Queue monitoring age and lock calculations use the same database clock as queue writes. Existing generic queue, cache and vector processing and provider configuration remain the single owners of indexed data. No new storage or recipient is introduced by these declarations.

### Targeted embedding refresh requests

Migration `20261208004` adds a job-type value and index to the existing queue, not a table. A refresh request persists the orchestrator ID, source kind, native numeric entry ID, technical request identity/token, timestamps, attempts and an error code/class on failure. These operational identifiers may be personal data. The request contains no entry body, assigned tags, grants, user list or credentials. Successfully reconciled request rows are removed immediately; failed requests remain pending for retry and may survive backups. Disabled orchestrators receive a scan marker rather than new refresh rows. The existing protected queue administration displays their counts and at most ten recent jobs, including native ID and technical diagnostics. No new access grant, recipient or credential is introduced. Only the normal indexing flow sends content and payload to configured embedding/vector providers. Notifications and asynchronous queue reconciliation cannot enforce immediate withdrawal; native retrieval authorization remains mandatory, and the XRM collection must not be exposed before that check is implemented and verified.

## Collection status and schema details

The existing authorized collection administration now reads backend collection information on initial list loading and reload, using the configured vector-store service and its existing credentials. This read sends the physical collection name to its configured recipient and returns backend health, aggregate point/vector counts, vector configuration and payload index names/types. Counts are collection-wide, not per-user authorization results. No point payload content, vectors, native ACL values or embedding input is fetched by the status request. The expected and actual definitions are displayed in the existing transient grid row detail; no additional browser or server persistence is introduced. A failed status read is shown as unavailable, not absence. Existing native feature authorization, provider credentials and explicit physical deletion confirmation remain in place. No background polling, additional recipient, collection deletion or index mutation occurs through status inspection.

Selection-aware inventory enumeration passes existing normalized inclusion criteria to the native provider so nonmatching types need not be fetched as candidates. Queue storage, retrieval authorization, retention and recipients remain unchanged.

## Program execution of retrieval tools

Explicit retrieval output contracts describe existing projected chunks and collection-native identifiers. Program execution can use these values to invoke other already configured tools. The existing tool selection, validation, execution, event and history mechanisms remain responsible for actor authorization, processing and retention. Adding output contracts introduces no new storage, recipient, credentials or independent tool runner. Agent programs may pass readable IDs back to retrieval or to a configured native data tool; output validation does not replace that tool's authorization. Existing configured model providers may receive results in the course of the agent turn; deployment-specific processing terms and retention still apply.

The existing interpreter supports `while` using the same bounded execution, suspension, cancellation and approval mechanisms as other loops. No new store, execution authority, retention interval or external recipient is introduced. Native field projections, where supported by a selected tool, can reduce the data accepted by the interpreter and returned to the model. The same tool logging, model and history rules apply; compact output is not anonymization.

## Administration grid presentation

The administration toolbar changes preserve the existing configuration, list and authorization contracts. Effective Composition cancels its instance-owned request and destroys its grid on tab unload; it does not execute agents or tools. No additional storage, recipients or credential disclosure are introduced.

### Component preset export and inventory status

Authorized administrators can explicitly export effective preset configuration to local files (JSON/CSV) or the browser clipboard. Export uses the existing feature authorization and public editor projection; schema-designated configured secrets remain redacted using the existing placeholder. Nonempty configuration without a usable schema is rejected. Free text can contain sensitive data, so operators must review exports before sharing or committing them. No credential resolution, additional recipient, new persistent store or automatic transfer is introduced. Downloaded files and clipboard content are controlled by the local client; MissionBay cannot enforce their retention or deletion after export. Inventory progress uses existing scan state and last-completed timestamp; no new state is stored.

### Tool log export

The protected Tool Log display now allows explicit JSON/CSV downloads and clipboard copies of the existing authorized log record projection, including the operator-selected payload fields. Arguments, results, errors and free text may contain personal or sensitive data. Field selection can reduce disclosure, but there is no general redaction or de-identification promise. The existing feature authorization is checked on each export request. No new external recipient, log table, persisted export artifact or retention period is introduced. Bounded query retrieval and serialization reject oversize or incomplete results instead of silently truncating them. Downloaded files and clipboard content are controlled by the local client and are outside the server's cleanup job and deletion control. Review any data before sharing it.


### Provider configuration export

The existing authorized Provider displays allow explicit local JSON/CSV downloads
and clipboard copies of selected, filtered or all authorized configuration records.
Authorization and the existing same-origin POST request contract are checked at each
export. No provider request, resolved credential, new recipient, persisted export
artifact or new retention policy is introduced. Service option values and connection
metadata can contain confidential or personal information. Known sensitive option
keys and schema-marked secrets are masked; nonempty options without a usable driver
schema are rejected. Fixed connection secrets are not returned; supported reference
fields are retained without resolution and may disclose environment names, settings
keys or local file paths. URLs containing userinfo, query or fragment are masked.
Arbitrary free text, custom option values and URL path segments are not guaranteed
secret-free. Administrators must review exports before sharing or committing them.
Local files and clipboard content remain outside MissionBay's retention/deletion
control. Clipboard confirmation is transient in the existing grid instance.

### Agent configuration and effective composition export

The existing protected Agents displays allow administrators to download JSON or
CSV and copy explicitly selected authorized records. Each new export checks the
existing feature authorization and same-origin AJAX POST contract. The source
remains the effective configuration or the existing composition summary. No
agent execution, additional runtime discovery, external recipient, credential
resolution, persistent export artifact or new server retention policy is
introduced. Agent settings may include prompts, technical identities, custom
configuration values and other confidential or personal information. The
existing diagnostic projection and known sensitive-key masking are retained,
with available policy-schema secret masking; arbitrary custom fields and free
text cannot be certified secret-free. Actor-specific tool approval grants are
excluded. Tool-profile bearer token values are excluded; configuration metadata
and preset references remain. Export does not grant tool access or import,
activate or mutate records. Disabled memory and context profile configurations
are available to the existing authorized administration display; the runtime
selection contract is unchanged. Review output before sharing or committing it.
Local files and clipboard content remain outside server retention/deletion
control. No new browser storage is introduced.

## Fixed settings composition and provider connections

The application composition controls whether plugin-owned agents, component presets, orchestrator profiles and connections belong to the effective catalogs. Exclusion prevents effective lookup and normal administration but does not erase stored settings, credentials, files, conversation history or audit records. Re-inclusion restores saved editable settings. No new persistent data store, synchronization, external recipient or secret-resolution path is introduced. OpenAI and Mistral connection definitions contain public service endpoints only, no credentials; both start disabled and defining or listing them sends no provider request. Subsequent authorized configuration and use follow the existing connection credential and provider processing paths. Existing ordinary connection records and references are not migrated or deleted. Deployments must deliberately review configured external recipients and retention before enabling a provider.

## Fixed provider service settings and connection activation

The existing provider groups now include available class-defined service settings without materializing copies. Exclusion protects fixed identities and preserves any stored overrides. The same settings backend, access controls, safe export projections and credential resolution remain in use. Effective activation reads both existing flags; it performs no network request and does not change or persist activation state. The XRM-specific Qdrant endpoint is supplied by its project module, with no included key. No new storage, provider recipient, background process, health check, automatic connection activation or external data deletion is introduced.

### Mistral generated images

The image model passes signed image URLs from successful Mistral tool responses to the existing image consumer. Treat these links as temporary access credentials. Avoid sharing raw responses or logging query strings. The parser adds no storage or external requests. Provider expiry and downstream retention still apply.

## Mailing integration

Timing policy discovery and schema input primitives are shared with other consumers. Existing agent configuration and secret handling remain in their current owners.

Calendar policy configuration uses the existing authorized agent configuration operation and settings storage; weekday/month selections and completion timestamps are ordinary operational scheduling data. The shared checkbox list changes only the presentation and submits the same typed configuration values. There is no change to agent identity, execution authority, retention, recipients or external transfers.


## Personal remote workspaces

Provider configuration and secrets belong to the existing `connection` and
`service-workspace` settings. Workspace processing transfers opaque host owner
references, workspace identities, uploaded files, commands, stdin, logs,
artifacts and skills to the selected HTTPS provider. Data can include personal
or sensitive content. The deployment operator must identify its actual recipient,
location, purpose, legal basis, applicable processor terms and retention; none
is inferred from the interface. TLS verification is mandatory. Remote tokens
are not exposed to browser/model or execution containers.

The existing persistent StateStore retains hashed host/user/channel/conversation
or scheduled-agent keys, provider/sandbox/workspace IDs, pending allocation keys,
retry deadlines and locks. No message content, login token or file content is
stored in those records. The same personal sandbox is used across a native
user's conversations; autonomous scheduled jobs have a separate sandbox. The
current actor and allowed feature are checked before binding and on operations.
Memory-only configurations do not allocate files. Session-only chats do not
persist user or assistant turns in conversation memory; browser rendering,
existing temporary session drafts and ordinary agent audit processing still apply.

Explicit conversation or session-workspace deletion confirms the remote cleanup
before removing the local reference. Sessions have their existing one-hour
lifetime and request a workspace TTL bounded by their remaining lifetime. Logout
or session expiry withdraws access, not an immediate remote erasure guarantee.
Active scheduled runs renew their original workspace lifetime near expiry, within provider limits. Inactive agents do not renew. An expired scheduled or ordinary workspace may leave a local technical reference.
Remote expiry, log/artifact retention, quota enforcement and backups are owned by
AgentSandbox; inspect its PRIVACY and operational documentation. Personal skill
releases have a separate lifetime and are not deleted by workspace deletion.
Provisioning failures can require operator reconciliation before removing an
abandoned lock or record. No bulk deletion hook for memory, account erasure or
complete personal data export is implemented here; remote capabilities are
reserved but not supported by the deployed server. Operators must consider all
host and remote data owners, including backup retention and privacy requests.
No general compliance claim is made. See the [API contract](docs/agentsandbox/Integration-und-Vertragsregeln.md).

The published-artifact and artifact-list tool results include a host-scoped
download URL when the current trusted chatbot execution supplies a link
callback. The reference may be processed by the configured model and stored
in existing tool audit records and configured conversation memory. It contains
the host conversation/configuration identity, artifact ID and ETag, not API
secrets, remote provider addresses or file bytes. A new authorization decision
is mandatory on each download. Existing retention and deletion controls apply;
headless executions do not receive a host URL. No new storage or recipients
are introduced by this change.

The host's input-file view reads the existing authorized workspace storage
directory, transferring only file path/name, size and ETag in bounded pages.
A user-initiated download rechecks the conversation, read permission, input
path and exact revision before streaming, with verified transfer size.
Only published artifacts continue to be exposed as Output downloads; raw
work/output files are excluded. There is no new external recipient, persistent
storage, retention period or automatic artifact publication.

A confirmed host input-file deletion reuses the same conversation binding,
current actor and write authorization. It transmits the canonical input path
and listed strong ETag to the configured provider using the existing authenticated
DELETE /files/content operation. Only the matching regular file is removed;
stale revisions, busy workspaces, denials, missing files and provider failures
are not reported as deletion success. Previously issued input download links
are reauthorized and fail for a removed revision. No new storage or recipient
is introduced; logs, backup retention, model processing, copies in work/output,
published artifacts and installed skills are not automatically erased.

### Live workspace execution observations

A custom orchestration profile can allow up to 1000 model/tool-loop
iterations per turn instead of 100. Existing defaults, authorization, other
budgets and retention rules remain unchanged. A higher configured limit may
allow more model requests, tool operations, provider usage costs and
processing of conversation and workspace data within an individual turn;
it does not itself add recipients, permissions or a data store.

The execution tool declares its existing persistent workspace working
directory restrictions in the input schema. Malformed explicit cwd values
and non-workspace roots are rejected without launching a remote process;
no path substitution or additional storage or recipient is introduced.
The provider still verifies the actual directory and enforces its existing
sandbox access restrictions. The default working directory is /workspace/work.

Bounded status waiting repeats authenticated reads of the existing execution
identity and metadata at the selected HTTPS provider. The same actor,
workspace binding and configured provider are checked again before each
poll. No new recipient, credentials, data store, retention period or
permanent additional job is introduced. Polling stops on agent cancellation,
wait expiry or budget exhaustion; an independently running remote process
is not automatically cancelled or erased. Existing explicit cancellation,
workspace deletion, server-side timeouts and retention continue to apply.
Live file and execution observations bypass the tool-result cache, including
existing matching rules; already retained cache entries remain subject to
their existing expiry/retention. The existing orchestrator timing log adds
technical turn/profile identity, termination reason, limit counters and
assessment summaries, not prompts, tool arguments, file contents or result
payloads. Log access and retention remain deployment-controlled.


## Program activity and bounded native model rate-limit retries

Program-enabled decisions expose supported input/output contracts once in the existing model instruction and preserve native definitions for unsupported functions. The existing tool arguments/audit record may contain a short model-generated activity description, which may contain user or task information; the same description is sent through the existing authenticated turn activity channel. Do not include secrets or raw data. It is not independently verified evidence. No new log table, context store, recipient, retention period or permission is introduced. Native streaming decisions may repeat the same model request to the same configured provider up to three times following an explicit temporary HTTP 429 rejection before any stream output. Repeated requests may again transfer the existing user content and tool contracts and count toward provider limits; provider-specific retention and processing terms remain applicable. The existing cancellation and elapsed-time budget constrain waiting. There is no replay of completed domain actions.

Program tokenization of long quoted strings remains local and bounded by the existing 64 KiB source limit. PCRE engine-failure diagnostics contain the technical reason and source position, not an excerpt of the program. Existing tool logs may still contain the original program arguments and are subject to the same access and retention rules. No processing purpose, recipient, storage or retention behavior changes.

## Session access during long turns

Session memory remains in the same configured session value. It is reloaded under a short lock before individual operations, preserving concurrent updates and refusing to write into a removed bound conversation. No new session data, context copies, storage, recipients or retention rules are added. Session identity lookups are not an authorization decision. Existing runtime and host authorization requirements continue to apply.

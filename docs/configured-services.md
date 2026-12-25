# MissionBay Configured Services

## Purpose

This document explains the provider connection and service-driver architecture used for LLMs, embeddings, images, search, vector services, parsers and speech.

## Model

```text
connection settings
  endpoint / provider connection / secret definition

service settings
  service type / connection / driver / model / options

service driver definition
  discoverable declaration of the concrete runtime implementation

ConfiguredServiceRuntimeResolver
  validates and materializes the selected implementation
```

## Exact selection

`ConfiguredServiceRuntimeResolver` does not try a list of alternative drivers.

It resolves the configured service record, then resolves the referenced connection record, then finds the exact `IServiceDriverDefinition` matching the configured service type and driver. It asks the class map for the implementation defined by that driver, creates it with its required dependencies and applies configured options.

An invalid driver or missing connection is a configuration error. It should not silently route to a different provider.

## Service groups

| Settings group | Typical foundation/runtime contract |
| --- | --- |
| `service-llm` | `IAiChatModel` |
| `service-embedding` | `IAiEmbeddingModel` |
| `service-image` | `IImageGenerationModel` |
| `service-search` | MissionBay `ISearchService` |
| `service-vectorsearch` | `IVectorSearch` / configurable search resource |
| `service-vectorstore` | `IRetrievalIndex`, `IRetrievalIndexInspector` |
| `service-workspace` | `Base3\MissionBay\Api\IWorkspaceService` |
| `service-parser` | `IFileParserService` / MissionBay parser service |
| `service-stt` | `ISpeechToTextService` |
| `service-tts` | `ITextToSpeechService` |

## Connections

Connections are owned by `IConnectionConfigurationService` (MissionBay `ConnectionConfigurationService`). Operator-created records and editable overrides are stored under `connection`; available fixed definitions require no stored record. They separate provider connectivity and secret material from per-service model choices.

A single connection can therefore support multiple service presets when the provider exposes several capabilities.

## Fixed connection definitions and application composition

| Provider | Fixed ID | Definition `getName()` | Default availability | Operational default |
| --- | --- | --- | --- | --- |
| OpenAI | `openai_connection` | `openaiconnectiondefinition` | true | disabled |
| Mistral | `mistral_connection` | `mistralconnectiondefinition` | true | disabled |

Both use the HTTP driver, bearer authentication, a 60-second timeout and global scope, with no supplied secret. Configure credentials in the existing editor before enabling. Existing custom records (including `openai` and `base3-qdrant`) remain untouched and can coexist. Repoint each dependent service deliberately before deleting an old custom connection; no reference migration is performed.

A plugin supplies an `IConnectionDefinition` by extending `AbstractFixedSettingsDefinition`. Optional providers may return false from `isAvailableByDefault()`. Project composition can contribute only the desired differences by name:

```php
use Base3\CoreFoundation\Api\IContainer;

$this->container->set('fixedSettingsDefinitionOverrides', [
	'mistralconnectiondefinition' => false
], IContainer::PARAMETER | IContainer::NOOVERWRITE);
```

The final project can replace this map by setting the same parameter with `IContainer::PARAMETER`, without `NOOVERWRITE`. The container replaces the entire parameter; it does not merge entries. A missing name uses the definition default, and unknown names are permitted. Do not pre-register an empty map in Core or a reusable provider plugin. The shared helper must be resolved only after plugin initialization. Fixed identities remain reserved when excluded. Existing provider service records are retained, but resolution of an excluded connection fails rather than falling back to another provider. Ordinary service configuration and existing authorization are unchanged; service definitions use the same composition parameter. No settings are written during discovery. Removing a definition's class entirely is not equivalent to excluding it; remaining overrides then follow ordinary stored-record handling.

Verification: `php plugin/Base3XrmWebsite/test/Agent/FixedSettingsCompositionSmoke.php` and `python plugin/MissionBay/test/Display/ProviderConfigExportBrowserTest.py` from the application root.

## Fixed provider service definitions

Plugins can supply `IServiceDefinition` classes extending `AbstractFixedSettingsDefinition`. The declared service type selects the existing `service-<type>` settings group. `IServiceConfigurationService` (MissionBay `ServiceConfigurationService`) owns reads, saves and deletion for all these groups. The same availability helper and ordinary container parameter control inclusion by definition name. Fixed identities (ID, name and type) are immutable, and excluded IDs remain reserved. Editable settings use shallow top-level replacement; reads never seed records. Existing custom IDs and references are not rewritten. Administration, exports, runtime resolution, AI model options, resource schemas, speech selectors and file cleanup consume the authoritative effective catalog.

The XRM project supplies `base3qdrantconnectiondefinition` (`base3_qdrant_connection`, HTTP API-key, `X-API-Key`, 60 seconds, global, no secret, disabled) and `base3qdrantvectorstoredefinition` (`base3_qdrant_vectorstore`, driver `qdrant-vectorstore`, model `qdrant`, connection `base3_qdrant_connection`, enabled). Both are available by default. Their exact defaults belong to Base3XrmWebsite, not the reusable MissionBay module. No overrides are necessary. The existing ordinary `base3-qdrant` and `qdrant_default` records remain unchanged.

A configured service is effectively active when its own `enabled` flag is true and the referenced connection exists in the effective catalog and is enabled. The existing runtime resolver rejects disabled/missing connections before driver invocation. `IServiceConfigurationService::isEnabled()` supplies the same activation predicate for selectors; it neither checks remote health nor resolves credentials. A fixed service can be enabled while its connection is disabled, with the existing connection-off status shown in administration. Turning a connection off does not alter dependent flags; turning it on restores eligibility of services whose own flags remain enabled. Services intentionally disabled remain disabled. No status is written during reads, no cascade save occurs, and no alternate provider is selected. An explicit authorized draft test still uses the existing test path with an active connection, not normal runtime selection.

Run `php plugin/Base3XrmWebsite/test/Agent/QdrantFixedSettingsSmoke.php` for default, dependency disable/enable, direct runtime rejection, composition exclusion, identity reservation and preservation checks. The provider browser/backend test verifies the fixed rows and their existing editor and export paths.

## Administration selection, clipboard and file export

All ten direct Provider tabs use the same ModularGrid selection control, grouped
row clipboard action and adjacent green Export control. The nine configured
service displays share AbstractServiceConfigGridDisplay and ServiceConfigGrid;
Connections uses its existing ConnectionConfigDisplay. Both templates include
ProviderConfigTransfer inside their existing instance lifecycle. JSON and CSV
are offered through installed IReportExporter implementations. A read-only
same-origin POST to the existing authorized display (`out=export`) accepts
selected, filtered or all scope and explicit fields. Selected records are resolved
by stable ID regardless of the current grid filter; missing IDs fail. Filtered
and all scopes use the existing list predicates/order without page slicing.
ConfigurationRecordExport shares format/scope validation and serialization with
Component Presets. No automatic import, activation, separate persistence,
provider connection test or additional authorization is introduced by export.

Service exports contain the normalized ServiceConfig settings projection. Connection
exports contain the safe configuration projection, with auth type and supported
secret reference fields only (env name, configuration group/section/key, file
path/trim); fixed secret values are replaced by mode/configured status. No
credential is resolved. URLs containing userinfo, query or fragment are masked.
Known sensitive option keys and explicit schema-designated secrets are recursively
masked; nonempty options with an unavailable driver schema fail closed. The
vector-search extension slot does not gain a new driver as part of this change.
Arbitrary free text and custom option values are not guaranteed secret-free.
Review JSON before committing or sharing it. Use JSON for structured configuration;
CSV is a report representation, not an import format.

## Current built-in driver definitions

MissionBay currently contains driver definitions for:

### Chat

```text
mistralchatservicedriverdefinition
openaichatservicedriverdefinition
openairesponseschatservicedriverdefinition
openaicompatiblechatservicedriverdefinition
```

### Embedding

```text
openaiembeddingservicedriverdefinition
openaicompatibleembeddingservicedriverdefinition
```

### Image

```text
mistralimageservicedriverdefinition
openaiimageservicedriverdefinition
openaicompatibleimageservicedriverdefinition
```

### Web search

```text
mistralwebsearchservicedriverdefinition
openaiwebsearchservicedriverdefinition
```

### Vector store

```text
qdrantvectorstoreservicedriverdefinition
```

### Parser

```text
doclingparserservicedriverdefinition
unstructuredparserservicedriverdefinition
```

### Speech

```text
mistralspeechtotextdriverdefinition
mistraltexttospeechdriverdefinition
openaispeechtotextdriverdefinition
openaitexttospeechdriverdefinition
```

The complete current catalog is in [component-catalog.md](component-catalog.md).

## OpenAI Responses chat services

For GPT-6 models using reasoning with function tools, select `openai-responses` in the LLM service definition. Reuse the OpenAI HTTP connection, with the base URL `https://api.openai.com`, and set the model to the model ID granted to your account. The driver uses the `/v1/responses` endpoint, `store: false`, function tools, optional PDF file references, streaming, and `max_output_tokens`.

The driver-specific service options are `maxTokens` (counts reasoning and visible output tokens) and `reasoningEffort` (`none`, `minimal`, `low`, `medium`, `high`, `xhigh`, or `max`, subject to model support). Defaults are `8192` and `medium`. `reasoningEffort` is mapped to `reasoning.effort`, not sent as `reasoning_effort`. `temperature` and `topP` are not sent by this driver, including when a copied service preset still contains those legacy fields.

An incomplete Responses event with reason `max_output_tokens` indicates that the
configured per-request output allowance was exhausted, including reasoning tokens.
Increase `Max output tokens (includes reasoning)` on the existing LLM service
within the model's supported limits, or configure a lower reasoning effort.
For lengthy tool-driven tasks, 32768 is a reasonable starting configuration
when supported. The orchestrator loop limit is independent of this value.
Do not treat incomplete output as a successful response or execute truncated
function calls; the model adapter rejects them. No automatic token-budget
increase or retry is performed.

The agent message adapter preserves provider-returned reasoning and function items only within an active function-tool continuation, including the opaque encrypted reasoning content emitted by stateless Responses. The existing configured LLM service and tool-stage ownership are unchanged. There is no automatic driver switching, additional context database, or request fallback to Chat Completions.

## OpenAI-compatible services

OpenAI-compatible does not mean that every provider supports every OpenAI request shape. MissionBay keeps a separate driver definition so provider-specific options and compatibility constraints stay at the service boundary.

## Service tests

Administration displays can test configured provider services. Parser testing is additionally exposed through `IParserServiceTestService`.

A successful service test proves that the current connection, driver, model and secret can perform the test operation. It does not prove that an agent or profile points to that service preset.

In the Language models ModularGrid, Test LLM in the row menu opens the shared editor and runs the existing model test. The same editor can test a new or modified configuration before saving. A test uses the current draft through the existing authorized `test` operation and `IAiServiceTester`; it does not persist the service preset. See [administration](administration.md) for the UI and request contract.

Embedding services uses the same grid and editor implementation. Test embedding service runs the existing embedding tester on the saved or edited draft with `ping` and displays the returned vector count, dimensions and metadata. The test does not modify the embedding preset, vector collection or embedding queue. A successful test is not a vector-collection schema validation. Dimensions, batch size, normalization, timeouts and advanced options retain their existing configuration semantics.

Speech-to-text and text-to-speech use the same grid, editor and existing draft-test operation. The STT test creates a realtime session and reports provider, transport, model, encoding, sample rate and expiry, but does not expose its client token or send microphone audio. The TTS test synthesizes `ping` and reports MIME type and audio size without returning audio to the administration UI. Tests do not persist the preset. OpenAI/Mistral driver definitions, defaults, provider-specific option mapping and validation continue to own speech behavior; the grid only configures the presentation and submits the existing fields. See [administration](administration.md) for the UI and request contract.

Image generation and Search use the same grid, editor and draft-test operation. The image editor renders the installed driver's existing schema and filters compatible connections; the search editor uses the existing server-side model requirement and retains all domain and search options. The configured image tester uses its existing bounded icon-generation request and reports image count and metadata. The configured search tester uses its existing fixed query and result/context/timeout overrides and reports answer text, counts and metadata. Tests do not save the preset or return generated image bytes. See [administration](administration.md) for the UI and request contract.

Parser, Vector Store and Vector Search administration use the shared service grid and editor. Parser tests retain the existing resolver, synthetic input, parsed-text preview and temporary-file cleanup; Qdrant vector-store tests retain the existing collection-list check. Neither test saves the draft. Vector Search retains the required collection and existing feature authorization, without a new tester or driver. The supplied package has no vector-search driver definition; installed extensions may provide one through the existing class map. The internal engine values remain hidden in the editor. See [administration](administration.md) for the UI and request contract.

## Extension

A provider extension normally adds:

1. a service implementation behind the appropriate AssistantFoundation or MissionBay contract
2. an `IServiceDriverDefinition` with a stable technical name
3. connection-driver metadata if the provider needs a new connection type
4. schemas/options needed by the generic service configuration UI

Do not modify `ConfiguredServiceRuntimeResolver` with provider-specific switch branches when a service-driver definition can express the selection.


### Workspaces

The `workspace` service type uses `service-workspace`, the existing
`IServiceDriverDefinition` discovery and `ConfiguredServiceRuntimeResolver`.
The first driver is `agentsandbox-http`; its service implementation's
`getName()` is `base3workspaceservice`. Endpoint and Bearer secret belong
to the existing HTTP connection, never to the workspace service or preset.
Service options are `timeoutSeconds`, `connectTimeoutSeconds` and
`maxTransferBytes`. The internal model value is `agentsandbox-v1`.
Service and connection activation are checked at every tool invocation.
The provider instance identity pins each personal sandbox and each workspace;
a connection endpoint change cannot reinterpret an existing reference.

Example service record (the connection ID must already exist):

```json
{
	"id": "agentsandbox_default",
	"name": "BASE3 AgentSandbox",
	"serviceType": "workspace",
	"connection": "sandbox_connection",
	"driver": "agentsandbox-http",
	"model": "agentsandbox-v1",
	"enabled": true,
	"options": {
		"timeoutSeconds": 60,
		"connectTimeoutSeconds": 10,
		"maxTransferBytes": 2147483648
	}
}
```

Configure one or more workspace tools through component presets with
`{"service":"agentsandbox_default"}`. The actual sandbox/workspace binding
is supplied by the already authorized host, never in the preset. The
read-only test action does not provision or delete a user sandbox.
See [AgentSandbox API and integration rules](agentsandbox/Integration-und-Vertragsregeln.md).

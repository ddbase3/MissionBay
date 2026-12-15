# MissionBay Component Presets

## Purpose

Component presets create reusable configured instances of discoverable MissionBay resources without creating another service container.

## Storage

Operator-managed presets and editable overrides of fixed definitions are stored under:

```text
agent-component-preset/<preset-id>
```

through `ISettingsStore`. Fixed definitions are discovered through `IClassMap` and do not require a stored record. Reading never creates one.

## Main services

```text
IAgentComponentPresetRepository
IAgentComponentPresetCatalog
IAgentComponentPresetMaterializer
IAgentComponentPresetFlowExpander
IAgentComponentFlowBuilder
```

### Repository

The existing `AgentComponentPresetRepository` is the sole configuration owner for both sources. `getPresets()` and `getPreset()` resolve effective records; `hasPreset()` reports reserved identities (including excluded definitions); `savePreset()` and `removePreset()` enforce ownership before writing. The administration, agent configuration form, tool-profile editor, catalog, materializer, flow expander and existing installer use this repository. Do not query or write the settings group from another consumer.

### Code-owned definitions

A plugin can implement `Base3\MissionBay\Api\IAgentComponentPresetDefinition` in its normal discoverable `src/` tree. The contract extends `IFixedSettingsDefinition`; concrete implementations extend `AbstractFixedSettingsDefinition` and inherit default availability. Use the same definition contract for both fixed kinds. A permanent identity is independent of the resource's classmap name; duplicate definition IDs are errors. Definitions must not perform storage writes or instantiate an agent. The existing repository discovers the classes and resolves their defaults on demand. No bootstrap seed or new configuration registry is needed.

| Record kind | Effective settings | Administration |
| --- | --- | --- |
| Fixed, read-only | Code defaults; code-owned ID, label, type and capabilities | Open details, duplicate to a new custom ID; no Save or Delete |
| Fixed, configurable | Code defaults with stored top-level settings overriding them; identity and capabilities remain code-owned | Edit settings, duplicate; no rename or Delete |
| Custom | Existing persisted settings | Existing create, edit, duplicate and delete operations |

For configurable definitions, `config`, `docks` and other top-level values are replaced as complete values if present in storage, not recursively merged. An explicitly empty value clears that setting. The existing resource schema and dock validation remain authoritative in the editor. `fixed` and `editable` describe effective ownership, are computed from discovery rather than accepted from stored records, and are not persisted. Labels of fixed definitions may be translated; technical IDs are not. Fixed availability is not authorization, agent attachment or approval to execute tools.

Example from MissionBayXrm: `XrmReadComponentPresetDefinition` implements the contract, returns `xrm_read` as its ID, uses `XrmReadAgentTool::getName()` as its resource type, translates its label in the existing resource catalog, returns `false` from `isEditable()`, and supplies `enabled=true`, `capabilities=['tool']`, empty `config` and `docks`. `XrmWriteComponentPresetDefinition` and `XrmStructureComponentPresetDefinition` follow the same pattern. For a configurable definition, return `true` from `isEditable()` and supply resource-valid defaults; the included `MissionBayXrm/test/Integration/EditablePresetFixture.php` demonstrates an editable logging preset. It is a test fixture and is not installed as a production definition.

The repository rejects a stored record at a fixed ID with an incompatible resource type, or a read-only record whose enabled state conflicts with the code definition. A same-type, same-activation legacy record is left untouched in storage; the fixed definition determines its effective values. Other stored IDs, including manually configured presets of the same resource type, are not renamed, removed or attached to agents. Check actual deployment records before introducing fixed IDs; do not silently reactivate a previously disabled preset. No schema migration is required.

MissionBay provides `TimeContextComponentPresetDefinition` (`timecontextcomponentpresetdefinition`, ID `time_context`) as an enabled, default-available, read-only preset of the existing `timememoryagentresource` type. Its only capability is `context`; it has empty config and docks. It uses the translated `preset_label` and `description` of the existing resource type. A legacy custom `time_context` can be removed in the existing administration before installing the definition; keep context profiles and direct component references unchanged. No seed, automatic attachment, new resource, or migration is required. Project composition may exclude the definition using its `getName()`; the stored ID remains reserved while the definition exists. Other time presets, including the separate legacy starter `timememory_default`, are unaffected.

Composition uses exact definition `getName()` values, not preset IDs or resource types. Excluded presets do not appear in the catalog or resolve to effective settings; the existing materializer and flow expander report unavailable references without materializing them. Their IDs remain reserved against writes, deletion and interpretation as direct resource IDs. Stored settings survive re-inclusion.

### Catalog

The catalog filters enabled presets by the interface implemented by the preset's resource `type`. It uses `IClassMap::getClassByInterfaceName()` and does not instantiate the resource merely to build selection options.

### Materializer

The materializer creates the actual runtime resource graph.

For every top-level materialization it resets its local resource cache and then:

1. loads the preset
2. verifies enabled state
3. resolves the discoverable resource `type`
4. creates a fresh resource instance
5. applies `config`
6. recursively materializes docked presets
7. initializes the resource with docks and context
8. derives declared/effective capabilities
9. creates capability wrappers when needed
10. returns warnings and resolved dock information

Circular dock references are detected and reported as warnings.

## Conceptual preset

```json
{
	"id": "retrieval-ilias",
	"label": "ILIAS Retrieval",
	"type": "retrievalagenttool",
	"enabled": true,
	"capabilities": ["tool"],
	"config": {
		"collection_key": {
			"mode": "fixed",
			"value": "ilias"
		}
	},
	"docks": {
		"vectordb": ["qdrant-main"]
	}
}
```

The exact config and docks depend on the selected resource implementation.

## Implementation identity versus preset identity

Do not confuse the two names:

```text
IAgentResource::getName()
  discoverable implementation identity

preset id
  configured instance identity
```

Several presets may use the same resource implementation with different settings.

## Capabilities

A materialized resource may expose capabilities such as:

```text
tool
memory
context
```

Declared capabilities are validated against the actual resource interfaces. The materializer can provide wrappers such as `ConfiguredAgentToolResource` and `ConfiguredAgentMemoryResource` when that is the canonical runtime representation.

## Docked presets

Preset docks allow one configured resource to depend on another configured resource.

This relationship is resolved at materialization time. Do not copy the child preset configuration into the parent as a workaround. The preset reference is the intended architecture boundary.

## Flow expansion

`IAgentComponentPresetFlowExpander` expands selected presets into a declarative flow definition and returns the resource IDs that correspond to each preset.

This is used by the agent compiler and by host-specific indexing flows such as MissionBayIlias.

## Profiles versus presets

A component preset configures one reusable resource.

A tool profile, memory profile or context profile selects and composes multiple presets for a particular runtime role.

An orchestrator profile configures the staged orchestration behavior.

These are different concerns. Do not merge them into one giant preset structure.

## Administration

`AgentComponentPresetAdminDisplay` lists both sources in the same grid. Its row projection includes explicit `fixed` and `editable` booleans. Fixed markers appear as plain text next to the ID on the second line of the identity cell; the Origin filter and identity-column sort follow the common [administration convention](administration.md#origin-of-fixed-and-custom-configurations). The separate second [Status column](administration.md#activation-status) uses the common activation renderer, filter and sort. The existing `RowActionsPlugin.isVisible(context)` selects Open versus Edit and omits Delete for fixed rows. The single editor locks ID, label and type for fixed entries, disables the controls and removes Save for read-only definitions, and allows duplication to a custom ID. Backend rejection remains independent of the visible menu. `AgentComponentPresetTestAdminDisplay` materializes and tests configured components without requiring them to be attached to a production agent first.

Docks allowing one connection use a single select. Docks allowing multiple connections use a labelled checkbox group, including existing selected targets that need correction. Saving keeps the existing target ID arrays and the order of retained connections. The same server-side required, cardinality, interface, enabled-target and self-reference checks apply.

The editor, type filter and table use translated resource type labels. A resource's owning plugin supplies `lang/AgentResourceTypes/<language>.ini`, with the technical `getName()` as the section and `label` as the key. Unknown resource types are displayed using their technical ID. Labels are presentation data only: stored preset types, dock IDs and schema contracts remain unchanged. Search matches labels and IDs; type filtering continues to use IDs.

Only the editable description remains of the standard preset metadata (`meta.description`). Category, status, risk and version are no longer preset fields, filters or save parameters. The resource information already includes capabilities; the editor no longer offers a separate capability information field or an editable Meta JSON field. Existing obsolete metadata is ignored in the administrator and stripped on save; other existing extension metadata is preserved. The installation-specific settings cleanup can remove the four old JSON paths without changing the description or resource configuration. The capability and action-policy contracts still own tool categories, risk and approval semantics.

## Encryption-capable database-memory presets

The `databasememoryagentresource` exposes `encryptionprofile` as an optional string enum in its normal schema, analogous to the retrieval resource's collection selection. Its choices are empty (no encryption for new writes) and the available IDs from `IEncryptionProfileService::getProfileIds()`. Select the profile directly in the component preset editor. KeyHarbor owns all profile/key material; the preset stores the ID only. The existing preset authorization controls the selection. Conversation migration 002 moves previous KeyHarbor assignments to the correct presets. Historical ciphertext still requires the original recorded key ID and secret.

## Regression checks

From the XRM root, run `python plugin/MissionBayXrm/test/Integration/ComponentPresetBrowserTest.py` with PHP, Playwright and Chromium. The CLI fixture uses the real ClassMap, repository, JSON SettingsStore, resource materializer, administration display and ClientStack TabControl/Grid/Dialog. Native data and authorization boundaries use test fixtures, not production services. The test checks discovery with empty storage, fixed editable settings, protected mutations, custom duplication/deletion and AJAX re-entry. No production settings or native entries are modified.

# MissionBay Testing and Diagnostics

## Purpose

MissionBay contains tests for architecture invariants, services, orchestration, resources and provider behavior. This document highlights the tests and runtime diagnostics that are especially important when extending the package.

## Lazy-init test

`MissionBayPluginLazyInitTest` protects the rule that plugin initialization performs registration only and does not resolve services.

Any change to `MissionBayPlugin::init()` should preserve this test.

## Service tests

Provider configuration displays expose test operations for configured services. Parser services also use `IParserServiceTestService`.

These tests are useful for isolating layers:

```text
connection failure
  investigate connection/secret/endpoint

driver resolution failure
  investigate service type and driver definition

service test success but agent failure
  investigate component preset / profile / agent composition
```

## Component preset tests

`AgentComponentPresetTestAdminDisplay` tests resource materialization. This is the correct diagnostic boundary for questions such as:

* does the preset type exist?
* is the preset enabled?
* can docked presets be materialized?
* does the resource expose the declared capability?
* are there circular dock references?

## Effective composition

`AgentCompositionInspector` and `AgentCompositionAdminDisplay` expose what an agent actually compiles to after profiles and presets are resolved.

Use effective composition diagnostics instead of guessing from isolated settings records.

See [agent-effective-composition.md](agent-effective-composition.md).

## Retrieval diagnostics

MissionBay provides displays for:

* collection mapping
* retrieval search
* vector points
* embedding orchestrator selection

All use the same repositories and collection definition as runtime code.

## Tool logs

`AgentToolLogAdminDisplay` and the tool lifecycle listeners provide runtime visibility into tool execution. The Tool Log uses the shared SelectionPlugin, framed BulkActionsPlugin and green ExportPlugin with JSON and CSV, selected/filtered/all scope and field selection. The existing authorized JSON display handles `mode: export`; it queries full records from the existing log table with the list predicates and record projection. Selected scope resolves explicit numeric IDs, even if filtered out. Group summaries are not selectable records; the existing group-copy operation queries the full matching group and retains its JSON group envelope. The grouped detail preview remains separate. File exports contain individual records, including selected raw/decoded payload fields. Missing rows, denied access, invalid scope/field/format, changed records and oversize results are errors, never partial successes.

The current string response is limited to 20,000 records, 8 MiB selected source bytes, 16 MiB serialized bytes and 100,000 structural characters for decoded JSON. The owner resolves ordered IDs and source sizes, then reads fields in batches of at most 50. For oversize results narrow the time range or field selection. This is not a transactional snapshot or unlimited streaming interface. Run `python plugin/MissionBay/test/Display/AgentToolLogExportBrowserTest.py` for the PHP display, actual exporter discovery, synthetic SQLite query execution, actual TabControl/Grid, file download and clipboard regression tests. The SQLite bridge adapts MySQL-specific expressions for the fixture; it is not a production MySQL or live host test.

## Dependency check

`MissionBayPlugin` implements `ICheck`. The current check reports whether `assistantfoundationplugin` is available.

## Common debugging order

1. Verify BASE3 dependencies and settings/state services.
2. Verify connection configuration.
3. Test the configured provider service.
4. Test the component preset.
5. Inspect tool/context/memory/orchestrator profiles.
6. Inspect effective agent composition.
7. Inspect tool/audit logs and provider usage logs.
8. Only then debug the agent stage or tool implementation.

This order follows the actual composition path and avoids creating diagnostic fallback behavior inside runtime services.


### Tool-use retention diagnostic

`ToolUseLogRetentionDiagnosticCheck` implements the new framework `IDiagnosticCheck` contract for the `privacydiagnosticscope` scope. It is discovered through `IClassMap` and executed on demand by `IDiagnosticRunner`. It queries only an aggregate count of records older than 48 hours (both `created_at` and `updated_at`), never returns the contents of an audit log or a user identifier, and never changes records. The threshold leaves time for the existing `MissionBayToolUseCleanupJob` to remove rows older than 24 hours in its nightly window. Both use `ToolUseRetention` for the common timestamp predicate.

States: `passed` when the count is zero; `failed` when greater than zero; `not_applicable` if the table is absent; `error` if the query cannot be evaluated. For failure the translated recommendation tells operators to verify the cleanup job and worker. Translations are in `lang/DiagnosticChecks/de.ini` and `en.ini`. This diagnostic does not replace or activate the cleanup job.

### External HTTP transport diagnostic

`ExternalConnectionTransportDiagnosticCheck` inspects enabled HTTP connection settings without initiating network requests or resolving secrets. It counts remote endpoints that are configured without `https`, ignores disabled/non-HTTP connections and local loopback connections, and warns on active HTTP connections with unparseable or missing URLs. Results contain only aggregate counts, never endpoint URLs, query parameters or secrets. It checks the configured transport scheme only, not certificate validity or the external provider's processing location. All visible texts belong to MissionBay's `lang/DiagnosticChecks` catalogs.

### AI usage reporting feature

`AiUsageReportsFeature` is classmap-discoverable and owns the `feature/aiusagereportsfeature` permission. Its default audience is the logical BASE3 `development` group, with effective audience decisions delegated to the active `IAuthorizationService`. The MissionBay-owned feature translations are in `lang/Features/`. The ILIAS Lab administration uses the decision to include or omit the AI Usage main tab. This navigation filter does not, on its own, protect other direct reporting entry points; the active reporting backend is responsible for server-side data access authorization.

### Agent execution status diagnostic

`AgentExecutionDiagnosticScope` groups future agent execution and HITL checks under the existing BASE3 diagnostic runner. Phase 1 adds `AgentExecutionStatusDiagnosticCheck`, a pure in-memory contract check that verifies `awaiting_approval` and `awaiting_input` remain suspended, nonfailed results even without a final assistant message. It invokes no agent, tool, repository, network or configured provider. A passing status contract is not proof that callers handle it, that durable storage is available, or that resume executes exactly once. See [agent-hitl-phase-1.md](agent-hitl-phase-1.md) for inspected callers, known gaps and future acceptance gates.

### Deterministic HITL approval verification (November 2026)

`AgentApprovalContractDiagnosticCheck` belongs to the existing `AgentExecutionDiagnosticScope`. It is classmap-discoverable through the existing diagnostic runner and runs only on fixed, in-memory DTO values. It verifies `AgentResume` metadata round-tripping for the two supported consent options, public interaction metadata redaction, definition fingerprint stability and endpoint change detection, and native-actor/conversation suspension scope separation. It does not query any configured agent, invoke an LLM, execute a tool, access a remote MCP server, issue an approval or modify a store. It only reports an aggregate count of checked invariants.

The executable `test/Diagnostics/AgentApprovalContractSmoke.php` runs these checks repeatedly without PHPUnit. `test/Display/AgentAdminApprovalAuthorizationSmoke.php` separately exercises the real action-policy stage, existing suspension repository, AgentAdmin JSON feature permission gate and real `AgentActionResumeService`, using a local mutation tool implementation without calling it. It asserts that `approval_scope=agent` remains an administrative persistence decision and is stripped before the runtime resume, verifies `DENY` and `INDETERMINATE`, rejects duplicate responses and unknown IDs, confirms one-time handle consumption, later agent-grant reuse and revocation. `test/Display/AgentAdminPersistentApprovalMatrixSmoke.php` adds independent fail-closed checks for invalid scopes, decisions, policy identity/fingerprints, missing handles, impersonation, denied follow-up actions, and failure/partial results.

The same existing `feature/agentadminsettingstab` permission is used for agent create/configure, manual approval and revocation. There is no separate approval role or grant; only an explicit `ALLOW` from the configured `IAuthorizationService` permits entry through AgentAdmin. These local tests do not prove a particular deployment's native identity mapping or external tool permissions. They must be complemented by a real host-authorized test of grant, revocation and scheduled execution.

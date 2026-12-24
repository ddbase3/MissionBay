# BASE3 AgentSandbox HTTP v1

## Scope and implementation status

The normative machine-readable HTTP contract is [agentsandbox-openapi.json](agentsandbox-openapi.json). The service implementation, installation instructions and operational acceptance are maintained in [AgentSandbox](https://github.com/ddbase3/AgentSandbox). MissionBay supplies one provider and three configurable agent resource types. Chatbot uses the existing conversation service and AssistantRuntime routes the optional workspace capability to the chosen agent runtime. Neither workspace use nor scheduled execution requires conversation memory. No local workspace mirror or second agent runtime is introduced.

On 2026-12-23 the BASE3 deployment at `https://sandbox.base3.de` passed its deep live acceptance: HTTPS, authorization, separate workspaces, binary transfers, immutable artifacts, execution, cancellation, skill installation/removal, network isolation, hard file-size, disk, memory and process limits. The XRM provider configuration test and PHP `WorkspaceProviderLive.php` also passed creation, binary upload/read, Python execution, artifact download and cleanup. The agent/Chatbot integration in this patch is a separate acceptance scope; those earlier live results do not prove this new UI or the scheduled runner.

## Ownership and configuration

- The existing Connection owns HTTPS endpoint and Bearer secret (`base3_sandbox_connection`). Never pass the secret to the browser or a model. The existing provider settings group `service-workspace` owns service selection, driver `agentsandbox-http`, model `agentsandbox-v1`, transfer and timeout settings. The existing configured service resolver validates enabled status and resolves credentials. Provider discovery verifies authenticated `/v1/info`, environments and usage, without creating user data.
- `SandboxReference` includes service ID, provider instance UUID and sandbox UUID. `WorkspaceReference` adds workspace UUID. The provider instance pin is sent in `X-Provider-Instance-ID` for subsequent v1 requests and validated in replies. A changed endpoint or replacement instance cannot silently reinterpret an existing workspace. IDs are not credentials or authorization.
- The host owns the association of the authenticated subject and conversation/job with a remote reference. The remote service owns files, skills, runtime and quotas. `ConversationWorkspaceLifecycle` uses the existing persistent `IStateStore` for technical allocation references, idempotency keys and an atomic mutation lock. It does not own messages, settings, memory data or a workspace index. Pending allocation is persisted before mutation; retries reuse the stored keys within the provider's advertised retention window. Provider failure, stale reference, missing scope or concurrent allocation fails explicitly. Do not remove a pending record or abandoned lock before reconciling remote state. No provider or memory fallback.
- Personal sandboxes use an opaque SHA-256 reference derived from canonical configured base URL, native authority and native user ID. Conversations are separate workspaces under that personal sandbox. The existing configured conversation memory validates the conversation when a memory profile is selected. With no memory the existing host session draft proves the conversation identity and supplies its expiration; the workspace allocation requests at most that remaining duration. A scheduled agent uses its existing scheduler identity and a job-owned sandbox/workspace, separate from personal files and skills. Its repetitive runs use the same mapping until the workspace expires or is explicitly retired. No chat history is created for the scheduled scope.
- `ConversationWorkspaceFeature` uses the existing authorization service and defaults to the authenticated audience; the current actor and operation must be allowed. The scheduler needs a verified worker identity and an allowed feature. The trusted PHP execution context carries `WorkspaceBinding`; model and browser IDs do not construct it. Every tool operation rechecks authorization, service and reference. No direct provider URLs, credentials or arbitrary resource IDs are offered to the model. Host-provided typed bindings remain available to trusted integrations.
- Conversation deletion with a mapped workspace waits for successful remote cleanup before deleting memory. Without a mapping, ordinary memory deletion is independent of the provider. A session-only chat's explicit new-chat action releases the old workspace. Session expiry or logout removes access, but does not synchronously delete remote files. Provider expiry handles remaining workspace files, not personal skills and not the technical host reference. Scheduled agents renew the original provider lifetime on active runs near expiry, using a revision-bound update and the current provider maximum. Inactive agents do not renew. An expired or missing workspace requires explicit operator reconciliation, not silent replacement. There is no automated whole-sandbox erasure or scheduled-agent retirement workflow yet.

## HTTP and transfer conventions

HTTPS with certificate and host validation is mandatory; redirects are disabled. `/health` is minimal and public, `/v1/info` authenticated. Bearer credentials are resolved only within the configured connection. Responses containing user data are private/no-store. UUIDs identify entities; releases, cursors and ETags are opaque. ETags include quotes. Times are UTC, sizes bytes, duration milliseconds, timeout seconds and CPU thousandths of a core. Request bodies follow OpenAPI schemas; additive response fields are permitted.

Create sandbox, create workspace, start execution, reserve/commit upload, publish artifact, skill installation and sandbox erasure/export operations use UUID idempotency keys bound to the client, operation, scope and request fingerprint. A conflicting retry returns 409. Never blindly retry an unknown mutation using a fresh key. Pages return `items`, `next_cursor` and `limit`. Invalidated cursor snapshots return conflict. Errors follow sanitized Problem Details semantics with a stable `code`. Do not hide denial, quota, provider mismatch or storage errors as empty results.

| Status | Meaning |
|---|---|
| 400, 422 | Invalid request/path or validation |
| 401, 403 | Authentication/authorization failure; no automatic retry |
| 404 | Unknown or inaccessible scoped entity; foreign IDs are indistinguishable |
| 409 | Busy workspace, provider mismatch, stale cursor, conflicting idempotency or sequencing |
| 410 | Known expired resource |
| 412, 428 | Revision conflict or missing precondition |
| 413, 415, 416 | Size, media type or range error |
| 429 | Rate or concurrency limit |
| 501 | Unsupported optional capability |
| 503, 507 | Runtime/storage unavailable or quota exceeded |

## Workspace and files

The server allocates distinct workspace storage, with `input/`, `work/` and `output/` logical roots. Code runs inside `/workspace/input` (read-only), `/workspace/work` and `/workspace/output` (read/write), with transient `/workspace/tmp` and `/tmp`, and read-only `/skills` for the whole pinned personal skill release. There is no writable parent mount or access to other workspaces. Runtime version is pinned to each workspace; the current skill release is pinned at execution start. New executions must not silently use a stale or revoked release. Workspaces are ready, deleting, deleted, failed or expired; unfinished cleanup is not reusable storage. DELETE starts a durable cleanup operation and requires idle state; repeated deletion returns the same operation. Terminal cleanup must be confirmed before removing the host mapping.

One workspace lease serializes ordinary file operations with execution. Queued/running/cancelling executions block ordinary files and publication operations; execution status, logs, stdin and cancellation remain available. Distinct workspaces can run in parallel subject to provider limits.

Paths are bounded canonical relative UTF-8 paths, using slash and URL query encoding; no absolute paths, traversal, backslash, controls, symlink or special-file access. Roots cannot be replaced. The storage owner enforces quotas, including staging and inodes. Host uploads are create-only (`If-None-Match: *`) or explicitly revision-bound (`If-Match`); the agent's file tools cannot write to input. Zero-length files are valid. Atomic file staging/commit retains old content on failure. Resumable uploads use exact byte offsets, declared length and SHA-256; commit revalidates the target revision. Streams are owned and closed by the caller. Range requests and full downloads must match the requested revision; partial failed streams are invalid.

`IWorkspaceStorage` extends the existing ResourceFoundation `IFileStorage` with paginated metadata and streamed binary transfer; unchanged Foundation storage contracts remain usable. String operations are bounded. `stat`/`exists` only report absent files on an explicit file-not-found response in the authorized workspace, never on a denied or unavailable workspace. No additional storage provider or local workspace database is introduced.
For explicit host removal of a listed input file, the existing conversation
endpoint uses the existing binding and write permission, then
`deleteWithRevision(path, etag)`. The documented DELETE /files/content
operation accepts canonical non-root input paths and requires If-Match with
the listed strong ETag (204 on success, failure on conflict). No allocation,
recursive deletion, agent input-write permission or new server API is added.
Existing file-operation leases continue to reject incompatible active execution.

## Execution, artifacts and skills

One asynchronous executor supports short scripts, long jobs and interactive stdin. `command` is argv; working directory is a valid container path. No host shell, credential injection or arbitrary runtime images. Runtime enforces network restrictions, CPU, memory, process, timeout, log size and storage limits. The deployed runsc runtime requires at least 64 processes including overhead.

States are queued, running, completed, failed, timed_out, lost, cancelling or cancelled. A successful terminal result requires exit code zero; status HTTP 200 does not imply execution success. Cancellation and timeout stop the process/container. Reconciliation must establish terminal state before releasing the workspace lease. Cancellation does not roll back previously written files. Output streams are separate bounded binary stdout/stderr with offset, next-offset, completion and truncation metadata. Stdin uses sequence numbers and one effective EOF. Do not interpret truncated logs as full output.

A normal output file is mutable; `publishArtifact` requires its exact strong ETag and yields an immutable version, artifact UUID, filename, length, SHA-256 and ETag. Overwriting output cannot modify the published artifact. Downloads validate user scope, artifact metadata, revision and complete transfer before returning attachment bytes. Never expose provider links. The host can supply an in-process link callback through the existing execution context, allowing `workspace_publish` and `workspace_artifacts` to return a `download_url` for the existing authenticated host output. Without the host callback only the artifact reference is returned. The callback is not a permission grant, and artifact expiry/deletion prevents access. File tools declare concrete output contracts for ordinary calls and Program-Tool-Loop calls; `workspace_stat` returns the existing storage metadata shape (directory type `dir`) or `file: null` for explicit file-not-found.

Skills are personal unpacked directories with `SKILL.md`, references, scripts and assets. The skills tool lists and reads a selected catalog release; it cannot install/remove. A generated ZIP remains a file/artifact until an explicit host user action installs it with the current catalog ETag and exact archive/content identity. Installation is checked by the server, including archive size/entries, traversal and prohibited file types, and activates a new release atomically. Running executions retain their pinned release. The host must not equate instructions read from a skill with authorization.

Resource types:

| Component | Purpose |
|---|---|
| `workspacefilesagenttool` | List/stat, bounded text reading/search, work/output file operations and publication |
| `workspaceexecutionagenttool` | Start, status, output, stdin, EOF and cancel in the bound workspace |
| `workspaceskillsagenttool` | List skills and read selected instructions/files in the personal catalog |

Each preset configures the same provider service, never a fixed workspace ID or credential. Attach the presets to the ordinary tool profile used by the agent. Select the corresponding `workspace_service` in the existing agent configuration. This selection is independent of `memory_profile` and `context_profile`. AssistantRuntime uses its existing runtime selection, not a separate sandbox executor.

## Deployment and repeatable acceptance

The server is deployed behind Caddy with system Docker, a restricted systemd broker, unprivileged API container and gVisor runtime. XFS project quotas enforce limits on 12 slots in the BASE3 installation. For new server installation, secure configuration, backup/restore and live acceptance refer to the AgentSandbox repository's `INSTALL.md`, `SECURITY.md`, `CONFIGURATION.md`, `docs/OPERATIONS.md` and `docs/TESTING.md`. Caddy owns HTTPS; never expose the Docker socket to the HTTP API or runtime. The host receives files through its authenticated provider connection only. These client sources do not change the server.

From XRM root, using a fresh empty directory:

```sh
php plugin/MissionBay/test/Workspace/WorkspaceProviderSmoke.php "$(mktemp -d)"
php plugin/MissionBay/test/Workspace/WorkspaceProviderLive.php base3_agentsandbox
```

The first command exercises the existing driver and configuration code using simulated HTTP responses, session memory, session-only scope, scheduled scope, reuse and revocation. The second requires the previously installed live-test script and a configured real provider. For the real client integration use the checklist in [MissionBay README](../../README.md#acceptance-on-xrm). Test separate conversations/users, provider disable, revision conflicts, cleanup and concurrent workspaces; test restarts/reconciliation and quota enforcement with the server suite. The browser and scheduled-job scenario must still be accepted in the deployed host.

## Privacy and remaining lifecycle obligations

Provider whole-sandbox erasure and complete personal export are reserved optional contracts (`sandbox.erase`, `sandbox.export`). They must return unsupported-capability until implemented. The client includes corresponding typed methods, not model tools or account-erasure/export UI. An eventual export must include scoped data, consistent manifest, file content, immutable artifacts, skills, execution/log metadata, relevant retained states, retention and backup information; exclude other users and credentials. Host account erasure must also cover data owners outside AgentSandbox. Normal workspace operation does not depend on these optional capabilities. See [PRIVACY.md](../../PRIVACY.md). No legal compliance guarantee is implied by technical controls.

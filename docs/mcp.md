# MissionBay MCP Server v2: Code Mode

MissionBay provides a profile-based inbound MCP server with two stable public tools for discovering and executing the currently configured functions. Resources and prompts remain available through the existing catalogs.

This document covers the inbound server endpoint. The outbound remote MCP client resource is documented in [mcp-client-agent-resource.md](mcp-client-agent-resource.md).

This is a replacement of the previous directly exposed function list, not an additional server or profile type. The endpoint, profile IDs, credential service IDs and authentication configuration are unchanged. Existing clients that imported v1 function definitions must refresh their integration once; later profile changes do not change the public tool definitions.

## Endpoint

The host system provides the public endpoint. In the ILIAS integration this is usually:

```text
https://example.org/path/mcp.php?profile=<profile-id>
```

The endpoint is selected by the `profile` query parameter. The profile controls which tool presets are available.

## Profile settings

MCP profiles are stored in the `tool-profile` settings group.

```json
{
	"id": "my-mcp-profile",
	"label": "My MCP Profile",
	"description": "MCP access for selected MissionBay tools.",
	"type": "mcp",
	"enabled": true,
	"mcp_fixed_bearer_enabled": true,
	"mcp_credential_enabled": true,
	"token": "mb-mcp-...",
	"tools": [
		"generalinfo",
		"igor2"
	]
}
```

Each profile can enable either or both authentication paths:

```text
fixed bearer token
personal credentials through CredentialFoundation
```

The fixed token is a shared technical secret stored in the profile. CredentialFoundation access publishes the stable service id `missionbay:mcp:<profile-id>`. KeyHarbor or another implementation can grant that service to personal Bearer or HMAC credentials. Profile ids are immutable after creation because they are part of this service id; a profile can be duplicated or deleted instead.

## HTTP transport

Supported transport mode:

```text
POST application/json
```

Not supported:

```text
GET text/event-stream
```

`GET`, `DELETE` and other non-POST methods are rejected with `405 Method Not Allowed`. This server does not provide SSE streaming.

Clients send the normal MCP headers plus one enabled authentication form. Fixed and personal Bearer access both use `Authorization: Bearer ...`. KeyHarbor HMAC access additionally sends:

```text
X-BASE3-Timestamp: <Unix timestamp>
X-BASE3-Nonce: <unique nonce>
X-BASE3-Signature: <lowercase HMAC-SHA256 hex>
```

The HMAC canonical request is method, request path, raw query string, timestamp, nonce, and SHA-256 of the exact request body, separated by newlines. The endpoint never falls back to the fixed profile token when any HMAC header is present.

Missing `MCP-Protocol-Version` is tolerated for compatibility. Supported protocol versions are `2025-11-25`, `2025-06-18` and `2025-03-26`. Unsupported protocol versions are rejected.

## Supported MCP methods

```text
initialize
ping
notifications/initialized
notifications/cancelled
tools/list
tools/call
resources/list
resources/read
resources/templates/list
prompts/list
prompts/get
```

Notifications are accepted with HTTP `202` and an empty body. `notifications/cancelled` is explicitly accepted and logged so clients can cancel outstanding work without causing protocol errors. The synchronous server does not interrupt already-running PHP tool code.

## Stable public tools

`tools/list` returns exactly two definitions for every authorized enabled MCP profile. It does not instantiate the profile tools. `tools.listChanged=false` is intentional: changing a profile, preset or concrete function contract does not change these public definitions. `tools/call` accepts only these two names. Concrete functions are not directly registered as public MCP tools.

| Public name | Purpose |
| --- | --- |
| `missionbay_search_tools` | Discover the effective functions and obtain their actual contracts. |
| `missionbay_execute` | Invoke one function or execute a bounded read-only program. |

Every search and execution request loads the enabled profile and materializes its current presets through the existing component-preset materializer. The catalog exists only for that request. No separate selection, session, profile mode, tool registry or persisted function list is required. Discovery does not grant authorization. Duplicate effective function names are rejected rather than resolved by order.

### Discovery

Call `missionbay_search_tools` with the following arguments. All are optional.

| Argument | Meaning |
| --- | --- |
| `query` | Lexical search using the existing capability ranker; up to 512 UTF-8 bytes. |
| `names` | Up to 25 exact names instead of `query`. Unknown names are omitted. |
| `detail` | `summary` (default) or `full`. |
| `limit` | 1 to 25, default 8. |
| `offset` | Nonnegative offset, default 0. |

Omit both `query` and `names` to enumerate the catalog in name order. Use the same query, detail and limit with the returned `nextOffset` to continue. Pages reflect the current profile; a concurrent profile change can change the ordering or contents. Summary records include names, descriptions and mapped safety annotations. Full records include the declared input and output schemas where present, `fingerprint`, `programCallable` and the response's shared `programming` guide. A missing schema is not invented. Use exact names and `detail=full` before executing. Discovery results are capped at 64 KiB of compact JSON; use smaller pages if needed.

Example JSON-RPC request (search only, no domain action):

```json
{
	"jsonrpc": "2.0",
	"id": 1,
	"method": "tools/call",
	"params": {
		"name": "missionbay_search_tools",
		"arguments": {
			"query": "current time",
			"detail": "full",
			"limit": 5
		}
	}
}
```

The `fingerprint` is a SHA-256 identifier of the concrete definition, resolved declared schemas, configured source identity and implementation, including explicit target fingerprints supplied by a tool. It is not a permission, an approval, a signature or a guarantee that domain state or every opaque configuration value is unchanged. Every execution compares it against the current catalog. A removed function or changed contract is rejected; search again and rebuild the call.

### Execute one function

Send `missionbay_execute` with exactly `tool`, `arguments` and `fingerprint`. The arguments are the actual object accepted by the discovered function. The following illustrates the envelope; substitute an exact discovered name and its actual fingerprint and arguments.

```json
{
	"tool": "exact_name",
	"arguments": {},
	"fingerprint": "<64 lowercase hex characters from full discovery>"
}
```

Both execution forms use the same catalog invocation method and configured tool wrappers, including the existing audit boundary. Declared input and output schemas are checked with the existing contract validator. A function without a declared schema remains individually callable; it is not automatically eligible for programs. A successful response contains `structuredContent.result` and equivalent JSON in text content. The single-function result is bounded to 1 MiB of compact JSON. This is a result-size limit, not a limit on the bytes the function can allocate before returning or on the encoded MCP envelope. If output validation or the deadline fails after execution, the operation may already have taken effect. Do not retry blindly.

### Execute a read-only program

Send exactly `program` and `fingerprints`. The latter maps every statically referenced concrete function name to its current full-search fingerprint; it must contain no extra or missing names. A pure calculation uses an empty object. Only functions with explicit read-only semantics and supported declared input/output contracts are eligible (`programCallable=true`). Functions marked as mutating, requiring approval, or lacking sufficient contracts are rejected before execution even when referenced in an unreachable branch. The existing restricted JavaScript parser, interpreter, state and contract validator are used directly. No unrestricted JavaScript, PHP evaluation, dynamic function names or separate code runtime is provided.

```json
{
	"program": "let r = tools[\"exact_name\"]({}); if (r.status !== \"success\") { return {error: r.error_code}; } return r.output;",
	"fingerprints": {
		"exact_name": "<64 lowercase hex characters from full discovery>"
	}
}
```

The language guide is available in full discovery and `missionbay://docs/programming`. Unlike the internal Program Tool Loop, MCP programs cannot use `catalog.search` or `catalog.select`, cannot suspend for approval, and cannot perform writes. Use the separate public discovery tool and individually approved mutation calls instead. Check the concrete result's technical `status` and then its declared domain output. A completed program can report failed child calls; `structuredContent.execution` contains `calls`, `successful` and `failed` counts. A program failure is not a transaction rollback.

The common interpreter limits are documented in [agent-tool-programs.md](agent-tool-programs.md): source 64 KiB, syntax nesting 16, 10,000 instructions, 100 concrete calls, 2 MiB VM state, 8 MiB cumulative tool results, 256 MiB state processing work, 64 KiB returned value. Search and execution also have a 20-second monotonic request budget including profile materialization. It is checked at defined boundaries, not a preemptive hard timeout of PHP domain code. A host must enforce its own request/worker limits, downstream timeouts and concurrency controls. Profile and credential changes are effective for newly authorized requests; this is not cancellation of an already running call.

### Authorization and approval

The existing client-authorized execution model remains: the endpoint authenticates each request, authorizes the profile credential service and restricts execution to its effective configured functions. Domain authorization inside each concrete tool remains mandatory. The MCP client owns user review and approval; no additional pending confirmation, server-side approval store or alternate authorization system is introduced.

The public search tool is marked read-only and idempotent, with `openWorldHint=true` because materialization may query external providers. The public execute tool is conservatively marked write-capable, destructive, non-idempotent and open-world. Concrete mapped hints are visible in discovery, but cannot change the generic tool's registration. The client must not reuse a blanket approval of `missionbay_execute` for arbitrary later operations. It must obtain explicit approval for each write-capable or unknown action, showing the concrete target and arguments. Clients that cannot enforce this must use profiles limited to trusted read-only operations. This is an external-client requirement, not a new server-side grant mechanism.

MissionBay's own outbound MCP adapter preserves the server's `_meta["missionbay/approvalReusable"] = false` declaration. The existing mutation-approval policy then omits a reusable definition fingerprint and requires an exact-action approval even if an old reusable grant for the generic tool exists. Other MCP tools retain their existing policy behavior. Third-party clients may ignore this extension: do not claim that generic approvals are universally prevented by MCP. Explicitly read-only declarations must be accurate; annotations do not independently prove a tool has no side effects.

`IConfirmableAgentTool` remains available to direct in-process callers. It is not part of inbound MCP. Internal agent execution retains its existing action-policy and commit-guard stages, including its own program approval and resume lifecycle.

## Resources

Resources are provided by tools or globally discoverable services implementing:

```text
Base3\MissionBay\Api\IAgentResourceProvider
```

Supported methods:

```text
resources/list
resources/read
resources/templates/list
```

`resources/list` and `resources/templates/list` support `cursor` and may return `nextCursor`.

Current built-in resources include:

```text
missionbay://profile/<profile-id>
missionbay://docs/usage
missionbay://docs/programming
missionbay://docs/examples
generalinfo://topics
generalinfo://topic/<topic>
```

`initialize.instructions` and the public tool descriptions contain the essential usage instructions. Resources are supplementary: a client that supports only tools can obtain the programming guide through full discovery. The language reference is shared with the internal interpreter.

Current built-in resource templates include:

```text
generalinfo://topic/{topic}
```

`IAgentResourceProvider::getResourceDefinitions()` may return concrete resources with `uri` and resource templates with `uriTemplate`. Concrete resources are exposed through `resources/list`; template entries are exposed through `resources/templates/list`.

Host integrations can add additional resources through the same interface. MissionBay itself does not depend on ILIAS. Host-specific resources live in the host integration plugin.

The ILIAS lab endpoint registers this optional host resource:

```text
ilias://context/current
```

## Prompts

Prompts are provided by tools or globally discoverable services implementing:

```text
Base3\MissionBay\Api\IAgentPromptProvider
```

Supported methods:

```text
prompts/list
prompts/get
```

`prompts/list` supports `cursor` and may return `nextCursor`.

Prompts are intended to guide MCP clients through useful tool workflows. Global prompt providers are loaded through the BASE3 class map; profile tools can also provide prompts directly.

## Host-provided providers

Host systems may expose request-local MCP resources or prompts without coupling MissionBay to the host implementation.

The host endpoint can register providers through:

```text
Base3\MissionBay\Mcp\McpHostProviderRegistry
```

The ILIAS endpoint registers `Base3IliasLab\Resource\IliasContextResourceProvider` before dispatching the MissionBay MCP output.

## Security notes

Implemented:

```text
optional fixed profile Bearer token
optional CredentialFoundation Bearer or HMAC access
per-profile credential service grants
immutable profile ids
same-host Origin check
Accept validation
protocol-version validation
max request body size
audit logging for MCP calls
ping support
cancellation notification acceptance
stable public tool annotations and discovered concrete contracts
request-local discovery and execution with contract fingerprints
read-only bounded programs using the existing interpreter
client-owned approval before tools/call
no server-side pending confirmation tool
no SSE endpoint
concrete single calls remain available in mixed read/write profiles
```

Not implemented:

```text
OAuth client registration
rate limiting
SSE streaming
native MCP elicitation
fine-grained tool scopes
additional domain-specific resources and tools
```

## Pagination

MCP list methods use simple numeric cursors. `tools/list` has only two entries and does not need multiple pages. Resources, resource templates and prompts retain their existing pagination. The separate function discovery tool uses `offset` and `nextOffset`, not MCP cursors.

```json
{
	"jsonrpc": "2.0",
	"id": 1,
	"method": "resources/list",
	"params": {
		"cursor": "50"
	}
}
```

## Runtime test

Use the existing profile and Agent Component Preset administration test actions for component verification. For end-to-end MCP acceptance, connect a real client to the authorized endpoint, import the two public tools, add and remove a preset without reconnecting, and verify discovery and execution against the same connection. Test updated schemas, credential revocation, client approval, timeouts, concurrent requests and host rollback. `test/Mcp/McpClientAuthorizedExecutionTest.php` exercises the code-mode scenario through the actual endpoint/handler with test fixtures; `test/Orchestrator/ProgramToolLoopTest.php` covers the internal program loop. These local tests do not establish live provider or concurrent production behavior.

The legacy `scripts/mcp-smoke.sh` path is intentionally disabled and contains no request logic.

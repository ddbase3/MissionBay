# Configured workspace provider live acceptance

Run from the standalone BASE3 application root as a trusted deployment operator:

    php plugin/MissionBay/test/Workspace/WorkspaceProviderLive.php base3_agentsandbox

The test uses the installed application bootstrap, DI and configured service resolver. It does not accept credentials or create provider settings. It creates a synthetic operator sandbox (reused on later runs), allocates a temporary workspace, verifies binary upload/read, Python execution, immutable artifact download,
rejection of a stale input deletion, deletion with the correct revision, absence
of the deleted input and preservation of output/artifact data, and polls workspace deletion. The synthetic sandbox remains because personal sandbox erasure is an optional API capability. Do not use a real user's sandbox. The workspace has a one-hour TTL; failed cleanup must be investigated. This is not a Chatbot authorization or browser acceptance test.

Expected final line: `MISSIONBAY LIVE ACCEPTANCE PASSED`.

The bootstrap uses the existing Core `check` output in `help` mode. The test rejects unexpected bootstrap output and returns a nonzero exit status if acceptance does not complete.

## Regression addressed by the workspace orchestration patch

The reported agent stopped after two identical status responses while a
remote program was running. The original loop guard classified identical
read-only results as a stalled loop. Replaying the two complete observed
responses through the guard reproduces an immediate exact-call termination
without the live-result annotation; with the annotation, the same responses
no longer terminate the run. The original final termination log was not
provided, so this is a source and replay diagnosis rather than a live trace
of the final decision.

## Execution working directory contract

The tool contract states that omitting cwd uses /workspace/work and an
explicit cwd must name one of /workspace/input, /workspace/work,
/workspace/output or an existing descendant. Invalid explicit values
(e.g. /workspace, /skills, /workspace/tmp, relative paths and traversal)
are rejected, not silently rewritten. The provider remains responsible for
actual directory existence and safe resolution. The supplied OpenAPI
description mentions /workspace/tmp, which is not accepted by the supplied
provider implementation's persistent-root path validator.

The existing provider smoke verifies the advertised input schema, direct
tool rejections, exact forwarded requests and configured Program-Tool-Loop
calls. For the live SCORM retest, leave the original task unchanged and
inspect the tool trace to check that the model uses no cwd or a permitted
one, and that actual execution and artifact delivery succeed.

## Delayed, multi-stage Chatbot acceptance

The CLI acceptance above verifies the real provider contract. It does not
exercise natural-language model decisions or the bounded status tool.
After applying the workspace orchestration patch, also start a fresh chat
using the existing workspace profile, configured provider and the
program-tool-loop profile. Use the actual model and an elapsed/request budget
adequate for a thirty-second job. Use a disposable workspace. No reset of
conversation memory, provider or installed skills is required.

Copy this prompt into the chat:

> Run a Python program in the workspace that sleeps for 30 seconds without
> printing anything, then writes the UTF-8 string workspace-wait-ok to
> /workspace/work/wait-stage1.txt and prints stage1-ok. Wait for the process
> to finish and inspect its actual exit code and stdout. Only then run
> a separate Python program that reads that exact file, checks its content
> and writes it plus a newline to /workspace/output/wait-result.txt.
> Check the second process exit code and its output file, publish the
> actual artifact and return its download link. Do not invent a result.

Expected: the first execution remains active beyond one 15-second wait
window. It is not relaunched or treated as stalled, and the second
execution consumes the first file. The downloaded file must contain
`workspace-wait-ok` followed by a newline. The user-visible answer must not claim success if
the actual file is absent. In the existing `agenttoolorchestrator` timing
log check the matching turn's `termination_reason`, `last_progress`,
`last_budget` and `max_tool_loops`.

Additional live cases: run two such chats concurrently in independent
workspaces; cancel one through the existing user cancellation mechanism
while the other continues. Verify the cancelled agent stops polling and
that its remote execution obeys the existing cancellation/timeout policy;
do not infer remote cancellation solely from chat termination. Verify a
separate nonzero exit code and an actual execution timeout are reported as
failures, not as successful tool calls. Finally repeat the original SCORM
extraction with the unchanged skill, inspect the PDF and open the
published download. The patch's automated smoke uses simulated provider
responses; these deployment checks require the installed provider/model.

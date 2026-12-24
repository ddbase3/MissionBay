# Configured workspace provider live acceptance

Run from the standalone BASE3 application root as a trusted deployment operator:

    php plugin/MissionBay/test/Workspace/WorkspaceProviderLive.php base3_agentsandbox

The test uses the installed application bootstrap, DI and configured service resolver. It does not accept credentials or create provider settings. It creates a synthetic operator sandbox (reused on later runs), allocates a temporary workspace, verifies binary upload/read, Python execution, immutable artifact download,
rejection of a stale input deletion, deletion with the correct revision, absence
of the deleted input and preservation of output/artifact data, and polls workspace deletion. The synthetic sandbox remains because personal sandbox erasure is an optional API capability. Do not use a real user's sandbox. The workspace has a one-hour TTL; failed cleanup must be investigated. This is not a Chatbot authorization or browser acceptance test.

Expected final line: `MISSIONBAY LIVE ACCEPTANCE PASSED`.

The bootstrap uses the existing Core `check` output in `help` mode. The test rejects unexpected bootstrap output and returns a nonzero exit status if acceptance does not complete.

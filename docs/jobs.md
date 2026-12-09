# MissionBay Jobs

## Purpose

This document describes MissionBay background execution.

## ScheduledAgentRunnerJob

The configured-agent background job is:

```text
scheduledagentrunnerjob
```

It is discoverable through the BASE3 worker/class-map mechanism.

The job reads named agents from the `agent` Settings Store group and executes configured agents according to the active job configuration and scheduling rules. It checks the typed agent status and marks the scheduling policy only after `completed`. A suspension is shown as pending and can be reviewed through the existing AgentAdmin runner.

The existing `IStateStore` provides a bounded per-agent execution lock and a durable run hold marker. A hold is recorded before a scheduled invocation, preventing automatic replay after a process error or the expiry of an approval. A live suspension must be resumed through the normal `IAgentSuspensionRepository` and `AgentResume`; an expired or failed run requires explicit operator review and reset in AgentAdmin. Resetting does not reverse mutations that may already have occurred. There is no worker-specific approval bypass or second job system.

The manual Admin runner can also explicitly store an agent-scoped reusable tool approval through the existing `IAgentConfigurationService` and `MutationApprovalAgentActionPolicy`. That grant can satisfy later approval prompts for the same effective tool definition in a scheduled run, but it does not confer the administrator's own permissions on the worker. See [agent-action-approval-and-resume.md](agent-action-approval-and-resume.md).

## MissionBayToolUseCleanupJob

The tool-use retention job is:

```text
missionbaytoolusecleanupjob
```

It is discoverable through the same BASE3 worker/class-map mechanism and owns cleanup only for MissionBay's `base3_missionbay_tooluse` table.

Retention behavior:

* rows are eligible only when both `created_at` and `updated_at` are older than 24 hours;
* the existing `created_at` index bounds cleanup candidates;
* deletion is limited to 100000 rows per successful run;
* the job uses `dailywindowjobpolicy` with a window from `02:00` to `04:00`;
* the job marks the policy run only after the cleanup query has executed.

The job is active by default. The normal `job` configuration can override:

```text
missionbaytoolusecleanupjob.active
missionbaytoolusecleanupjob.priority
```

## Responsibility split

```text
BASE3 worker
  discovers and schedules jobs

ScheduledAgentRunnerJob
  selects configured agents and initiates execution

MissionBayToolUseCleanupJob
  deletes expired MissionBay tool-use audit rows

MissionBay runtime services
  compile and run agents
```

Jobs should not duplicate the agent compiler, provider resolution logic, or host-specific lifecycle handling.

## Configuration

Agent definitions remain in `ISettingsStore`. Job activation, priority, and scheduling values follow the framework job configuration used by the current installation.

`MissionBayToolUseCleanupJob` defaults to active because the tool-use audit table has a fixed 24-hour retention requirement. Setting `missionbaytoolusecleanupjob.active` to `0` disables it explicitly.

## Failure handling

A provider failure, invalid agent preset, unavailable component or invalid compilation should be reported by the scheduled-agent job result/logging path. The job must not silently switch to another model or agent definition to compensate for invalid configuration.

The tool-use cleanup job skips when its table does not exist and reports a missing database connection. It does not create or migrate schema.

## Host-specific indexing jobs

The shared embedding inventory, indexing and cleanup jobs belong to MissionBay. Source plugins supply native content providers, source definitions and events. The common queue and cache cleanup jobs keep their existing job IDs and retention policies.

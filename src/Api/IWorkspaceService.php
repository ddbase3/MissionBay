<?php declare(strict_types=1);

/***********************************************************************
 * This file is part of MissionBay for BASE3 Framework.
 *
 * MissionBay extends the BASE3 framework with a modular runtime
 * foundation for agent flows, reusable nodes, and dockable resources.
 * It provides declarative execution for AI-driven workflows.
 *
 * Developed by Daniel Dahme
 * Licensed under GPL-3.0-or-later
 * https://www.gnu.org/licenses/gpl-3.0.en.html
 *
 * https://base3.de/v/missionbay
 * https://github.com/ddbase3/MissionBay
 **********************************************************************/


namespace Base3\MissionBay\Api;

use Base3\CoreFoundation\Api\IBase;
use Base3\MissionBay\Dto\SandboxReference;
use Base3\MissionBay\Dto\WorkspaceReference;

/**
 * Configurable provider contract for personal sandboxes, workspaces, execution, skills and data subject operations.
 *
 * The application authorizes the actor and owns the mapping to immutable references. A provider ID alone
 * never authorizes a caller. No method is an LLM tool by itself. All metadata arrays use the documented
 * AgentSandbox v1 schemas; binary data uses caller-owned streams. Any transport, auth, revision or
 * quota failure raises WorkspaceApiException, except documented storage absence. Never switch providers.
 */
interface IWorkspaceService extends IBase {

	/**
	 * @param array<string,mixed> $options Runtime options from the existing provider/connection resolver.
	 * @return void
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function setOptions(array $options): void;

	/**
	 * @return array ProviderInfo including immutable instance ID and capabilities.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getInfo(): array;

	/**
	 * @param string $instanceId Expected authenticated immutable provider instance UUID.
	 * @param SandboxReference|null $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @return array UsageInfo for authenticated technical client or explicitly bound personal sandbox.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getUsage(string $instanceId, ?SandboxReference $sandbox = null): array;

	/**
	 * @param string $instanceId Expected authenticated immutable provider instance UUID.
	 * @param string|null $cursor Opaque page continuation token from the same authorized query, null for first page.
	 * @param int $limit Maximum records in one page, 1..200.
	 * @return array Paginated authorized immutable runtime definitions.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function listEnvironments(string $instanceId, ?string $cursor = null, int $limit = 50): array;

	/**
	 * @param string $instanceId Expected authenticated immutable provider instance UUID.
	 * @param string $id Exact allowed environment identifier.
	 * @param string $version Exact immutable runtime version.
	 * @return array Exact immutable environment version.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getEnvironment(string $instanceId, string $id, string $version): array;

	/**
	 * @param string $instanceId Expected authenticated immutable provider instance UUID.
	 * @param string|null $cursor Opaque page continuation token from the same authorized query, null for first page.
	 * @param int $limit Maximum records in one page, 1..200.
	 * @return array SandboxPage for technical administrative reconciliation, never model-facing.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function listSandboxes(string $instanceId, ?string $cursor = null, int $limit = 50): array;

	/**
	 * @param string $instanceId Expected immutable provider identity.
	 * @param string $ownerReference Opaque stable host subject mapping, not a login or model input.
	 * @param string $idempotencyKey UUID; same request may be safely reconciled.
	 * @return array SandboxInfo of existing owned ready sandbox or newly allocated sandbox.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function createSandbox(string $instanceId, string $ownerReference, string $idempotencyKey): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @return array SandboxInfo including its current personal skill catalog revision.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getSandbox(SandboxReference $sandbox): array;

	/**
	 * Erases all personal data, including every workspace, skills, artifacts, transfers, logs and exports.
	 * In-flight jobs are stopped; deletion blocks access immediately. Completion is polled via getOperation.
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Durable Operation metadata, not proof erasure is complete.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function deleteSandbox(SandboxReference $sandbox, string $idempotencyKey): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $operationId UUID of the cleanup operation in this sandbox.
	 * @return array Cleanup operation status in the owning sandbox, even during deletion.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getOperation(SandboxReference $sandbox, string $operationId): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string|null $cursor Opaque page continuation token from the same authorized query, null for first page.
	 * @param int $limit Maximum records in one page, 1..200.
	 * @return array WorkspacePage of one sandbox.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function listWorkspaces(SandboxReference $sandbox, ?string $cursor = null, int $limit = 50): array;

	/**
	 * @param array $request WorkspaceCreate schema.
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Ready WorkspaceInfo.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function createWorkspace(SandboxReference $sandbox, array $request, string $idempotencyKey): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @return array WorkspaceInfo, no automatic provisioning.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getWorkspace(WorkspaceReference $workspace): array;

	/**
	 * @param array $patch WorkspacePatch schema.
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $etag Strong expected revision including quotes; null if no precondition required.
	 * @return array Updated WorkspaceInfo; exact ETag required.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function updateWorkspace(WorkspaceReference $workspace, array $patch, string $etag): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @return array Durable deletion Operation; active execution conflicts.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function deleteWorkspace(WorkspaceReference $workspace): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @return IWorkspaceStorage Existing scoped storage, no creation.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function openStorage(WorkspaceReference $workspace): IWorkspaceStorage;

	/**
	 * @param array $request UploadCreate schema.
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Reserved UploadInfo, target not yet visible.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function createUpload(WorkspaceReference $workspace, array $request, string $idempotencyKey): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return array Confirmed upload offset, length and expiry headers.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function headUpload(WorkspaceReference $workspace, string $id): array;

	/**
	 * @param resource $source Readable stream.
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @param int $offset Exact non-negative byte offset.
	 * @param int $length Exact number of bytes, bounded by configured transfer limit.
	 * @return array New offset/length headers; exact offset required.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function appendUpload(WorkspaceReference $workspace, string $id, int $offset, mixed $source, int $length): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Committed FileInfo after hash, size and revision validation.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function commitUpload(WorkspaceReference $workspace, string $id, string $idempotencyKey): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return void Discards transfer staging.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function abortUpload(WorkspaceReference $workspace, string $id): void;

	/**
	 * @param array $request ExecutionCreate including current catalog release.
	 * Optional cwd defaults to /workspace/work; the supplied provider implementation
	 * accepts /workspace/input, /workspace/work, /workspace/output and their existing
	 * descendants, with authoritative path and directory validation on the provider.
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Queued ExecutionInfo.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function startExecution(WorkspaceReference $workspace, array $request, string $idempotencyKey): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string|null $cursor Opaque page continuation token from the same authorized query, null for first page.
	 * @param int $limit Maximum records in one page, 1..200.
	 * @param string|null $status Optional execution-state filter.
	 * @return array ExecutionPage for this workspace only.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function listExecutions(WorkspaceReference $workspace, ?string $cursor = null, int $limit = 50, ?string $status = null): array;

	/**
	 * Read current execution metadata without changing or restarting the process.
	 *
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @param int|null $timeoutMilliseconds Optional positive HTTP request timeout cap in milliseconds, not the execution timeout; never increases the configured limits.
	 * @return array ExecutionInfo, including terminal failure state as metadata.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getExecution(WorkspaceReference $workspace, string $id, ?int $timeoutMilliseconds = null): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @param string $stream Either stdout or stderr.
	 * @param int $offset Exact non-negative byte offset.
	 * @param int $limit Maximum log bytes, 1..65536.
	 * @return array{data:string,next_offset:int,complete:bool,truncated:bool} Bounded binary log chunk.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function readOutput(WorkspaceReference $workspace, string $id, string $stream, int $offset, int $limit): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @param int $sequence Non-negative stdin sequence, starting at zero.
	 * @param string $bytes Raw stdin bytes; bounded by protocol limit.
	 * @return array InputReceipt, exact sequential bytes; duplicate sequence checked by server.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function sendInput(WorkspaceReference $workspace, string $id, int $sequence, string $bytes): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return void Idempotent EOF.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function closeInput(WorkspaceReference $workspace, string $id): void;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return array Cancel intent or existing terminal ExecutionInfo (not rollback).
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function cancelExecution(WorkspaceReference $workspace, string $id): array;

	/**
	 * @param array $request ArtifactCreate schema.
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Immutable ArtifactInfo.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function publishArtifact(WorkspaceReference $workspace, array $request, string $idempotencyKey): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string|null $cursor Opaque page continuation token from the same authorized query, null for first page.
	 * @param int $limit Maximum records in one page, 1..200.
	 * @return array ArtifactPage, only published output versions.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function listArtifacts(WorkspaceReference $workspace, ?string $cursor = null, int $limit = 50): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return array Exact artifact metadata.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getArtifact(WorkspaceReference $workspace, string $id): array;

	/**
	 * @param resource $target Writable stream.
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @param string|null $range Optional single HTTP byte range, null for complete download.
	 * @param string|null $etag Strong expected revision including quotes; null if no precondition required.
	 * @return array Transfer metadata; throws on partial transfer.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function downloadArtifact(WorkspaceReference $workspace, string $id, mixed $target, ?string $range = null, ?string $etag = null): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return void Removes publication, not original file.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function deleteArtifact(WorkspaceReference $workspace, string $id): void;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string|null $release Exact personal catalog revision; null selects current when permitted.
	 * @param string|null $cursor Opaque page continuation token from the same authorized query, null for first page.
	 * @param int $limit Maximum records in one page, 1..200.
	 * @return array Personal skill catalog page, current or explicit retained release.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function listSkills(SandboxReference $sandbox, ?string $release = null, ?string $cursor = null, int $limit = 50): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $name Canonical personal skill name matching folder name.
	 * @param string $release Exact personal catalog revision; null selects current when permitted.
	 * @return array SkillInfo including bounded SKILL.md, exact release.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getSkill(SandboxReference $sandbox, string $name, string $release): array;

	/**
	 * @param resource $target Writable stream.
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $name Canonical personal skill name matching folder name.
	 * @param string $release Exact personal catalog revision; null selects current when permitted.
	 * @param string $path Canonical relative file path, not a host or container absolute path.
	 * @param string|null $range Optional single HTTP byte range, null for complete download.
	 * @return array Transfer metadata.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function readSkillFile(SandboxReference $sandbox, string $name, string $release, string $path, mixed $target, ?string $range = null): array;

	/**
	 * @param resource $target Writable stream.
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $name Canonical personal skill name matching folder name.
	 * @param string $release Exact personal catalog revision; null selects current when permitted.
	 * @return array Authorized immutable ZIP transfer metadata.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function exportSkill(SandboxReference $sandbox, string $name, string $release, mixed $target): array;

	/**
	 * @param resource $source Readable ZIP stream.
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param int $length Exact number of bytes, bounded by configured transfer limit.
	 * @param string $catalogEtag Strong current personal skill-catalog revision including quotes.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Installed personal catalog release, explicit user action only.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function installSkill(SandboxReference $sandbox, mixed $source, int $length, string $catalogEtag, string $idempotencyKey): array;

	/**
	 * @param WorkspaceReference $workspace A trusted host-owned reference to exactly one sandbox and workspace.
	 * @param string $artifactId Immutable artifact UUID from the same personal sandbox and selected workspace.
	 * @param string $sha256 Expected lowercase SHA-256 digest of the immutable ZIP.
	 * @param string $catalogEtag Strong current personal skill-catalog revision including quotes.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Installed release from immutable ZIP artifact in same personal sandbox; explicit user action only.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function installSkillArtifact(WorkspaceReference $workspace, string $artifactId, string $sha256, string $catalogEtag, string $idempotencyKey): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $name Canonical personal skill name matching folder name.
	 * @param string $catalogEtag Strong current personal skill-catalog revision including quotes.
	 * @return array New catalog metadata after explicit removal.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function removeSkill(SandboxReference $sandbox, string $name, string $catalogEtag): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $idempotencyKey UUID for this logical operation, reused only with identical input.
	 * @return array Async immutable complete data export job. No model access.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function createDataExport(SandboxReference $sandbox, string $idempotencyKey): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string|null $cursor Opaque page continuation token from the same authorized query, null for first page.
	 * @param int $limit Maximum records in one page, 1..200.
	 * @return array Existing personal export jobs.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function listDataExports(SandboxReference $sandbox, ?string $cursor = null, int $limit = 50): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return array DataExport status and integrity metadata.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function getDataExport(SandboxReference $sandbox, string $id): array;

	/**
	 * @param resource $target Writable stream.
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @param string|null $range Optional single HTTP byte range, null for complete download.
	 * @param string|null $etag Strong expected revision including quotes; null if no precondition required.
	 * @return array Complete ZIP transfer metadata.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function downloadDataExport(SandboxReference $sandbox, string $id, mixed $target, ?string $range = null, ?string $etag = null): array;

	/**
	 * @param SandboxReference $sandbox A trusted host-owned personal sandbox reference; no implicit sandbox discovery.
	 * @param string $id Exact provider resource identifier for the named operation, never an authorization.
	 * @return void Removes export job/content, not source data.
	 * @throws \Base3\MissionBay\Exception\WorkspaceApiException Provider, authorization, protocol or transport rejection; no implicit retry.
	 * @throws \InvalidArgumentException Malformed local input or mismatched reference.
	 */
	public function deleteDataExport(SandboxReference $sandbox, string $id): void;
}

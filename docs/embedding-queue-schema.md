# Shared embedding inventory and queue schema

## Ownership and migration

`Base3\MissionBay\Migration\EmbeddingQueueMigrationProvider` (technical ID `embeddingqueuemigrationprovider`) is the single schema owner for `base3_embedding_seen` and `base3_embedding_job`. It is active only when `IDatabase` is bound and the project selects the database migration runner. It runs before the historical ILIAS configuration provider, because Core sorts providers by their technical name.

Migration `20261208002` / `missionbay_embedding_queue_001_schema` creates the final scoped InnoDB schema on a new installation. It uses the same columns and indexes as the formerly ILIAS-owned scope migration. Existing compatible scoped schemas require no DDL. Known pre-scope schemas are upgraded in place: existing records become part of `default`, the scan token and version token constraints are established, and the affected indexes include `orchestrator_id`. Existing content IDs, job IDs, timestamps and fingerprints are retained. The default on a newly added scope column exists only during the backfill; future inserts must name the scope. No source or vector-store data is modified.

The old ILIAS schema migration source files are retired, not rewritten. Historical `base3_migrations` entries under `iliasembeddingqueuemigrationprovider` are left untouched. That provider still executes the original, unchanged ILIAS-specific filter and job-configuration migrations. Do not edit migration history/checksums to transfer ownership. Install matching MissionBay and MissionBayIlias versions together.

## Installation

1. Stop the worker, disable external invocations of the old jobs and take a database/configuration backup.
2. Install the matching plugin versions, remove the retired source files, regenerate ClassMap and run the regular migration runner.
3. Verify that `base3_migrations` records the new migration and inspect the two tables with `SHOW CREATE TABLE`. Verify that existing ILIAS row counts, content IDs, job IDs and orchestration settings are unchanged. Resume the worker only after successful validation.

## Standalone legacy XRM rebuild

The old XRM tables have a different `source_uuid`/`collection_key` layout. The shared migration inspects both tables before DDL and rejects an incompatible schema. It does not infer a target collection, delete rows, or silently overwrite old data. If the operator has explicitly approved a complete rebuild, back up the standalone XRM database, stop all embedding workers and execute the following **only in that standalone XRM database** before the new migration has run:

```sql
DROP TABLE IF EXISTS `base3_embedding_job`;
DROP TABLE IF EXISTS `base3_embedding_seen`;
```

Do not execute this on an ILIAS or shared inventory database. Do not delete any Memora source tables, connections, services, presets, cache tables or old vector collections. Never delete the migration history to force a repeat. If the new migration already ran, do not drop its tables; investigate and recover from backup instead. The new migration will create the two empty tables. The retired XRM worker and queue extractor must not be present in ClassMap. The new XRM source definition and collection schema are required before indexing can be enabled.

## Partial failures and recovery

The migration plans both tables before writing. If an earlier attempt left one newly created empty table, the next run can create the missing table. If an existing table has data but its partner is absent, stop and restore the database backup. If a known in-place scope upgrade was interrupted, the migration resumes from the actual column/index metadata. DDL is not assumed to be transactional. For a real rollback, restore the database and configuration backup plus the matching Git revisions and ClassMap. Do not regard a source rollback alone as restoring dropped XRM queue rows.

## Targeted refresh migration

Migration `20261208004` (`migration003embeddingrefreshrequests`) extends `base3_embedding_job.job_type` to `ENUM('upsert','delete','refresh')` and adds nonunique index `ix_refresh (orchestrator_id, job_type, state, source_kind, attempts, job_id)`. It leaves earlier migration files, existing job rows and inventory data unchanged. The migration checks actual column and index metadata, resumes a partially applied additive change and rejects incompatible definitions. No new table or manual data deletion is required for this migration.

Refresh rows contain the scope, provider kind, positive native integer ID, a deterministic request identity and a distinct event token. The content ID in a refresh row identifies a request only, never a vector point. No native content, tags, access grants or credentials are stored in the request. The enqueue job processes bounded snapshots ordered by attempts and job ID, groups selected requests for the same native ID, and deletes only successfully processed request rows. New requests arriving during processing remain pending. Failed requests keep their identity and attempts for retry; no unsuccessful request is treated as an empty source. The current vector worker excludes refresh rows and defers ordinary jobs for IDs with pending refresh requests. Candidate selection and claim update use the same predicate. During an incomplete first or changed selection, current upserts are eligible only if the existing seen row matches its scope, content identity, active scan token, source version and fingerprint and is not marked missing/deleted. No new state fields, table columns or indexes are needed. Other upserts and deletes remain deferred until selection reconciliation completes. The monitoring time windows use the same database clock (`NOW()`) as the stored queue timestamps. Successful requests have no separate audit history. Pending requests are retained until reconciliation; the existing cleanup job does not purge them. The existing queue monitoring shows pending refreshes separately from indexed content.

Stop the worker and back up the database and configuration before applying the matching source patch. Run the regular migration runner; inspect `SHOW CREATE TABLE base3_embedding_job` and migration history. Do not rerun or edit earlier applied migrations. DDL is not assumed transactional. A rollback after the enum extension requires restoration of the pre-patch database backup together with the pre-patch source files; do not shrink the enum while refresh rows exist.

## Inventory status presentation

Queue completion counts only recorded contents and outstanding deletes. The status projection reports `inventory_in_progress` when the current selection has an open scan token, `inventory_pending` for the established pending/refresh condition, and `inventory_last_completed_at` from the existing `last_run_at` StateStore value. An open scan is displayed as inventory scan in progress (in batches), while a not-yet-started pending reconciliation remains pending. The last completed timestamp is displayed when available. No change to scan frequency, batching, cursor, queue writes or deletion safety.

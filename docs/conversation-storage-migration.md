# Persistent and anonymous conversations: router, migration and encryption

## One configured memory slot

Agent memory profiles continue to select **one** `IAgentConversationMemory` resource. Select the new `routedconversationmemoryagentresource` as the one memory preset. Its two required docks are `authenticated` and `anonymous`; connect these to separate component presets of type `databasememoryagentresource` and `sessionmemoryagentresource`, respectively. The docks use the shared `IAgentConversationMemory` interface, so additional backends can implement either role. The database backend always enforces native identity itself. Both child presets are constructed during preset materialization, but neither touches its storage until selected. The router uses the current trusted `IUsermanager::getUser()` identity. `null` means anonymous; an authenticated user with a malformed ID fails closed rather than being treated as a guest. Any valid native ID, including `0` when the host genuinely uses it, is preserved verbatim. It never reads ILIAS-specific globals.

Conceptual component presets in `agent-component-preset`:

```json
[
  {
    "id": "conversation-memory",
    "type": "routedconversationmemoryagentresource",
    "enabled": true,
    "config": {},
    "docks": {"authenticated": ["conversation-database"], "anonymous": ["conversation-session"]}
  },
  {"id": "conversation-database", "type": "databasememoryagentresource", "enabled": true,
   "config": {"namespace": "default"}, "docks": {}},
  {"id": "conversation-session", "type": "sessionmemoryagentresource", "enabled": true,
   "config": {"namespace": "default"}, "docks": {}}
]
```

This is an illustration of three individual stored presets, **not** a single settings-store array. Only the router preset is attached to the agent's memory profile. The two child presets are referenced through its docks.

The database resource independently refuses guests. It never falls back to the session store. Authenticated owners are identified by `owner_type='user'` and the verbatim host-native user ID from `IUsermanager`; there is no numeric-only assumption. The session resource derives an opaque SHA-256 session owner identifier from `ISession::getId()`; no raw session authentication token is persisted as the owner ID. It can delete only its **currently accessible** session and throws if asked to erase another session: the host session backend must handle installation-wide session expiration and physical deletion. Anonymous users are not written into the database by the router. Logging in does **not** import anonymous conversation content into a user account. Logging out does not expose a previous authenticated database conversation.

## Database migration before runtime use

`MissionBayConversationMigrationProvider` owns version `001` (`Migration001ConversationIdentityAndEncryption`). A project must bind the correct `IDatabase` and activate a real `IMigrationRunner` during BASE3 bootstrap. With `NoMigrationRunner`, tables are **not** created automatically. The database memory constructor and resource `init()` never issue schema DDL. Do not use `ensureTable()` for this domain schema.

The current schema DDL targets a MySQL/MariaDB-compatible `IDatabase` backend (`information_schema`, InnoDB and `DATETIME(6)`). The resource and router remain host-neutral; an installation using a different SQL dialect needs a supported migration implementation before enabling the database branch. The presence of a database binding does not imply that standalone or other hosted installations have selected persistent memory.

The migration preserves all existing conversation and message rows. It:

- adds `owner_type`, `owner_id` (binary-collated string), and the chat object's `chatbot_config_group`/`chatbot_config_name` to conversations;
- adds `encryption_method` and `encryption_key_id` to **both** conversations and messages, defaulting legacy rows to `none` / `NULL`;
- expands `title` from `VARCHAR(255)` to `LONGTEXT` for ciphertext and creates new owner indexes;
- makes the historical `owner_key` nullable, retaining it **only for old, as-yet-unattributed data** and the migration period;
- keeps the message relationship and `ON DELETE CASCADE` to delete history when a conversation is deleted.

After migration, new database conversations use only the explicit `owner_type`/`owner_id` columns. When a known user next accesses the database resource, their legacy rows with `owner_key = SHA256('user:' + native_id)` are reassigned to the real ID. `deleteConversationsByOwner('user', native_id)` can delete both migrated and not-yet-reassigned legacy rows for the **specified known ID**, including after native user deletion. Host delete-user handlers must call this lifecycle method with the original trusted native user ID.

The scheme cannot automatically invert hashes for **already deleted** users or expired anonymous sessions. `IUsermanager::getAllUsers()` may not enumerate all users on every host. Unresolved legacy rows therefore remain explicitly visible as an aggregate in the privacy diagnostics; they must be reviewed and cleared through a documented, authorized data-cleanup process. Do not drop the legacy column until those records are addressed. There is no automatic mass deletion in this migration.

Chatbot context already carries `chatbot_config_group`/`chatbot_config_name`. New database conversations record them. When the original chatbot channel is encountered again, older records in that channel can be associated with the same trusted configuration reference; other historic references remain unknown. Non-chatbot agent conversations do not necessarily refer to a chatbot settings object.

Before binding or creating a persistent conversation in a `chatbot:` channel, the database resource now requires a nonempty group and name (maximum 191 bytes each). Incomplete references raise an error before an INSERT, instead of producing another unresolvable chat-object reference. This does not make historical rows attributable retroactively. Channels outside `chatbot:`, including scheduled agents, retain their independent conversation identity rules and are not required to have chatbot configuration metadata.

## Optional encryption of persisted content with KeyHarbor

**Default: no selected encryption profile.** `DatabaseMemoryAgentResource` exposes
`encryptionprofile` through its normal schema. The existing component preset editor
lists the empty value and available profile IDs supplied by `IEncryptionProfileService`.
Create the profile under **Credentials / Encryption Profiles**, then select its ID
under **Agents / Component Presets / databasememoryagentresource**. For example:

```json
{
  "namespace": "default",
  "max": 20,
  "trim": false,
  "priority": 80,
  "encryptionprofile": "chat-conversation-encryption"
}
```

### Upgrade from legacy target assignments (conversation migration 002)

Install CredentialFoundation, KeyHarbor and MissionBay changes together in a
maintenance window. Stop all request and worker writers before deployment. Back
up the complete SettingsStore, migration journal, conversation database, code and
all original key sources/master key securely. Run the supplied obsolete-file
removal script before the first bootstrap so classmap discovery uses the current
contracts. The existing migration runner executes
`Migration002MemoryEncryptionProfileReference` in `missionbayconversationmigrationprovider`
after version 001, before serving requests. Do not enable traffic until it succeeds.

The step derives the same `missionbay:preset_...` resource ID from each stored
preset as the former provider did. It validates the entire mapping, copies each
legacy `profile_id` into the corresponding preset's `config.encryptionprofile`,
reloads and verifies every destination, then removes the old assignment entries.
Other preset fields and key definitions are unchanged. Identical copied references
are safe to resume after interruption. Missing profiles, orphaned target IDs,
ambiguous preset identities and conflicting values stop the step without discarding
legacy assignments. Resolve such a conflict using the backed-up authoritative
configuration before rerunning. The step never guesses a replacement profile.
Verify a migrated preset, its actual new write key and historical read key before
reopening the application.

For exact rollback, stop writers again and restore the consistent pre-upgrade code,
settings and migration journal backup with all historical key sources. Do not
restore only the old code, which would no longer find its assignments. The migration's
explicit `down()` can also transfer current literal selected IDs back to the old
representation before removing the fields, under maintenance; it is not invoked
by normal bootstrap and does not replace an exact backup restore. Preserve new
conversation records and any new key sources if downgrading after resumed writes.
Do not restore an earlier key catalog over new ciphertext that needs later keys.

**Historical encryption keys:** Existing encrypted records require their historical key IDs and **original secrets** in KeyHarbor. The central service requires globally unique key IDs across profiles. Reusing a key ID with different key material cannot decrypt old ciphertext. KeyHarbor does not import historical secrets automatically. Do not delete external secret files or environment variables while their ciphertext is still needed.

Each conversation has its own method/key metadata for `title` and `opening_message`; each message has separate method/key metadata for `content` and serialized `payload`. A new encrypted message may be appended to an old unencrypted conversation. Reading always uses each row's **stored** method and key ID via `IEncryptionProfileService::getReadKey()`; it never depends on the current profile selection. An empty or changed selection cannot make encrypted rows readable without their original key. New writes resolve the selected active profile through `IEncryptionProfileService::getWriteKey()`; invalid references or missing key sources throw rather than writing plaintext.

New encryption algorithms are `ICrypt` implementations registered by the BASE3 classmap; built-in methods are owned by `Base3Framework`, not MissionBay. `SodiumCrypt` uses `xchacha20poly1305-v1`. The legacy `aes-256-cbc-legacy-v1` method remains available to read existing ciphertext; CBC does not authenticate ciphertext and should **not** be selected for new sensitive chat data.

An ad hoc database-memory resource can set the same explicit profile ID in its
configuration. Empty or absent selection writes plaintext by design; a nonempty
invalid or unavailable ID fails closed. The previous assignment provider and
runtime lookup are removed, not retained as fallback paths.

Encryption is server-side at rest, **not** end-to-end encryption. Authorized server-side sharing may decrypt for another permitted user if sharing is later implemented; permission decisions belong solely to `IAuthorizationService`. Encryption does not automatically protect content in session backends, logs, configured providers, model requests or backups. The database resource does not query conversation history to decide whether a key may be removed. KeyHarbor warns on destructive key changes but cannot establish absence of historical references in every consumer.

## Privacy diagnostic interpretation

MissionBay's `conversationmissinguserdiagnosticcheck` aggregates counts per native owner and calls `IUsermanager::getUserById()` for each. The interface returns `null` for either an absent account **or an unsupported lookup**; a missing result is therefore a **warning**, not proof that the user was deleted. Legacy rows without typed owners are also warnings. The check never exports user IDs or message text.

`conversationmissingchatobjectdiagnosticcheck` compares known chatbot config group/name references against `ISettingsStore::has()`. Missing objects are **failed** with aggregate conversation/message counts. Missing historical references are **warnings**. Both checks operate on the whole persistent store, not the current user's session. A successful result cannot establish physical session garbage collection, external provider deletion or expiry of backup copies.

## Deletion and remaining limitations

Application entrypoints must separately authorize requests before invoking lifecycle deletion. Normal conversation operations require the bound owner and current trusted identity; the dedicated lifecycle operation intentionally permits deletion for a user who is no longer logged in. The active host's user-deletion adapter must pass the original native ID *before* discarding that event payload. ILIAS integration currently does this in `Base3IliasLab` without embedding ILIAS APIs into MissionBay.

No automatic time-based database conversation retention job is introduced here. Anonymous conversation lifetime and physical removal remain responsibilities of the configured `ISession` backend. Neither the migration nor a successful diagnostic proves deletion from backups, logs, AI providers, downstream tool stores, caches or all host sessions. The operator's retention policy and verified deletion workflow remain necessary.

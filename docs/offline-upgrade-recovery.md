# Offline upgrade recovery material

Bundle creation checks destination free space before creating output: allow room for all five artifacts plus at least 1 MiB for its manifest and filesystem metadata. This check is not a reservation; an interrupted copy remains subject to the same integrity checks.

An executable [private file-tree capture/restore path](private-file-tree-recovery.md) is available through the same CLI for quiesced files. It does not extract the opaque bundle tar artifacts, restore databases or enable updates.

This tool prepares and checks **operator-staged offline material** for a future control-plane upgrade recovery rehearsal. It does not run `mariadb-dump`, stop services, create a live snapshot, extract archives, restore a database, change a release symlink, or enable installer updates. The existing fresh-install-only guard remains in force.

## What is implemented

`php bin/install-recovery.php create` copies five fixed, nonempty artifacts from a private immutable staging directory into a new private bundle. Source staging is left unchanged. Existing destinations, including incomplete candidates, are never replaced. Files are streamed rather than loaded into memory, protected with owner-only permissions on supported Unix hosts, and recorded with SHA256 and exact byte length. Creation syncs each artifact, writes and syncs a temporary manifest, then publishes `manifest.json` and syncs the bundle and its containing directory before returning the trusted digest. Storage must support these sync operations. A failed command does not provide a trusted digest, even if a manifest is visible. These checks do not replace a power-loss or restore rehearsal. A partial copy or partial manifest is not accepted as a complete bundle; retain failed candidates for operator inspection rather than blindly retrying into them.

### Keep one staging generation

Stop the export and rotation jobs before capture and keep staging immutable until the command returns. Creation takes a nonblocking shared lock on every input before copying any of them. A busy input stops the operation before a destination is created. Use a local filesystem with reliable advisory locks and stable file identities.

Budget three streaming reads of each source file and one verification read of each destination file. The first pass records the staged bytes. The copy is bounded by the measured size and must match that first pass. Before publishing the manifest, the command reads the held files again and checks their identities against the original names. A replacement, a changed digest or an incomplete read prevents publication. Keep incomplete output for inspection and use a new destination after reconciling all five inputs.

Advisory locks cannot stop a process that ignores them. These checks detect differences at the observation points. They cannot establish that independent exports represent the same transaction or replace a quiesced snapshot and restore rehearsal.

The inventory is deliberately fixed:

| File | Material the operator must prepare and independently validate |
| --- | --- |
| `database.sql` | Complete control-plane database dump at the agreed quiescence point, including schema/data/migration history as appropriate. |
| `shared-state.tar` | Preserved application environment, uploads, storage and any other shared paths affected by the proposed upgrade. |
| `host-configuration.tar` | Agreed Apache/systemd/DNS/mail and other relevant host configuration required for that particular recovery plan. |
| `installer-configuration.env` | The private saved installer configuration needed to reproduce the accepted installation. |
| `release.tar` | The complete accepted source/code release matching the declared source commit. |

These names describe required material; this tool treats each as opaque bytes. It cannot prove that a SQL dump is valid, that an archive contains everything required, that a release matches its declared commit, or that data captured at different times is consistent. Do not substitute builder JSON backups for these artifacts. Tenant PHP databases, mailbox history and files outside the agreed staging inventory are not automatically captured.

## Operator workflow for a disposable rehearsal

First establish and document a permitted maintenance/quiescence procedure, the exact authoritative source commit, target commit, source inventory, verified dump/archive creation, off-host encrypted storage and recovery owner. Preparing these artifacts on a live machine requires separate deployment authorization. The source-only tests use synthetic text files and perform none of those host operations.

On an already prepared disposable offline staging directory:

```text
php bin/install-recovery.php create /private/staging /private/new-bundle SOURCE_40_CHARACTER_COMMIT TARGET_40_CHARACTER_COMMIT
php bin/install-recovery.php verify /private/new-bundle TRUSTED_MANIFEST_SHA256 SOURCE_40_CHARACTER_COMMIT TARGET_40_CHARACTER_COMMIT
```

Use the exact lowercase commit IDs, not branches. Save `manifest_sha256` from the create result in an independently trusted restricted record. Verification requires that digest and both versions. Reading a digest from a potentially modified bundle and passing it back is not independent trust. Checksums detect byte changes relative to that trusted record, not malicious replacement of both the material and its trusted metadata. Trusted ownership and immutable staging remain prerequisites; shared file locks are advisory, not a live snapshot protocol.

The output contains allowlisted metadata only: integrity state, scope, versions, manifest digest, count and explicit `not_demonstrated` restoration/database/code rollback states. `updates_enabled` is always false. Neither file contents nor private source paths appear in normal output. CLI failures use generic actionable guidance and a nonzero exit code instead of raw I/O exceptions.

Unix staging/bundle directories must be owner-private, artifacts must be owner-private regular files without symlinks or hard links, and paths must be canonical. Windows portable tests cannot establish Unix ownership or permission enforcement. Owner/group identity itself is supplied by the operator's private staging environment; this tool does not repair permissions on existing customer material or escalate privileges. The new bundle can contain secrets: keep it encrypted off-host and restrict access. Do not upload a real recovery bundle to public source control or ordinary support logs.

## Status and rollback boundaries

Installer JSON now explicitly records `recovery_evidence: not_recorded` and `update_automation: blocked_pending_recovery`. The human status reader gives older records the same conservative meaning and rejects attempts to promote those fields to accepted/enabled. It separately prints database rollback and code rollback as not demonstrated. Bundle integrity output cannot be passed as installer acceptance.

Reversing a `current` symlink restores code selection only. It does not undo MariaDB DDL, shared environment/data changes, uploaded files, application writes, queued effects, mail or provider operations. Database and shared-state recovery need their own consistent restore and reconciliation procedure. There is no automatic rollback command in this milestone.

## Remaining acceptance before any update can be enabled

1. On permitted Linux, exercise private modes, symlinks/hardlinks/FIFOs, source mutation, actual short writes/disk-full and process termination during every copy/manifest boundary. Check retained incomplete directories cannot pass verification and that secrets stay out of argv/status/logs. The portable suite includes an injected partial-write regression; it is not a kernel disk-full test.
2. On a disposable Ubuntu 24.04/MariaDB appliance, create real-format quiesced artifacts with synthetic tenants, restore them into an isolated target and reconcile schema/data, uploads/files, code and host configuration. Verify excluded tenant databases/mail separately. Record hashes/counts and achieved recovery time/data-loss window.
3. Test failed/interrupted migrations and application startup, and reconcile any post-checkpoint effects before rollback. Prove the decision between continuing forward and restoring database/shared/code state, including compatibility of old code with restored schema.
4. Only a separately reviewed change backed by those results may replace the installer update block. This milestone preserves that block even when every bundle integrity test passes.

See [appliance installation](appliance-installation.md) and the [production launch gap map](hosting-runtime-foundation.md). A disposable VM and complete recovery rehearsal remain pending; no fresh-machine or production-readiness claim is made here.

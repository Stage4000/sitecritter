# Snapshot integrity and restore boundary

New backup summaries record `integrity.sha256` and `integrity.size_bytes` for the exact JSON file bytes. Backup creation writes a private temporary file in the destination directory, checks the complete byte count and staged digest, then publishes by rename before marking the database record completed. Failed staging/publication removes its temporary file and leaves any previous destination intact. Atomic replacement is intended for the supported Linux appliance filesystem; this is not an fsync/crash-durability guarantee or a transaction across filesystem and database.

The restore queue rejects snapshots without valid verification metadata. The worker independently reads at most the saved byte count plus one byte (to detect extra content), checks the exact size and SHA-256, then decodes that same verified string before changing website records/output. This also bounds reads of old Builder metadata snapshots without imposing a new fixed size limit on legitimate saved copies. A mismatched or unreadable snapshot stops restoration and records a failed restore. Restore and offsite verification resolve the generated filename for the exact service and backup under the configured local backup root. A different receipt path or a symlink below that root is treated as unavailable, even if the bytes elsewhere happen to match. This also covers files changed after a restore was queued.

If a completed backup's snapshot disappears or becomes a directory after queueing, the identified same-service restore attempt records a failure and its service event. A fresh valid restore can then be queued. Record and backup ownership mismatches fail before changing restore state.

Legacy snapshots are retained but cannot be queued/restored automatically. The admin screen explains that a new backup is required. Do not fabricate verification metadata by hashing an untrusted old file; separately inspect legacy recovery material and establish a reviewed recovery procedure when a fresh backup cannot be made.

Completed restore deliveries are no-ops after record ownership validation. A failed delivery for an older restore request is also a no-op once any newer request exists for the same service, including a newer failed request. The latest failed request can retry when the service has no running restore. Superseded failed requests retain their existing history. Each queued request competes for the service's restore admission when its worker runs.

The [restore execution claim](restore-execution-admission.md) serializes cooperating Builder restore workers per service. Website metadata can commit before output synchronization finishes. When the worker cannot confirm the outcome, the restore stays running for administrator review and blocks further effects for the service. Staged output and rollback still require protected-host acceptance.

For a private local verification, the operator command checks the saved bytes,
rereads the exact completed receipt, then checks the file identity again. A file
that is rotated while that receipt is being reread is **unconfirmed**. This is
a bounded read-only check, not a filesystem/database transaction or assurance
that the backup will still be available for a later restore.

An unkeyed checksum detects corruption relative to trusted database metadata. It is not authentication against an attacker who can change both the file and database. Trusted backup directory ownership and database permissions remain required. Offsite transport encryption is a separate existing mechanism.

This increment does not expand backup coverage. Existing snapshots contain builder metadata/revisions, not complete custom PHP files, application databases, uploaded assets or mailboxes. Full hosting recovery, tenant/path checks, workload isolation and isolated appliance acceptance remain separate release gates. No live backup, restore or infrastructure activation is performed by publishing this source.

## Offsite SFTP server identity

Offsite replication remains disabled by default. Before an approved pilot,
set `BACKUP_OFFSITE_SFTP_KNOWN_HOSTS` to an absolute path readable by the
worker. The installer accepts the corresponding
`INSTALLER_BACKUP_OFFSITE_SFTP_KNOWN_HOSTS` setting. Keep the file outside the
web root, managed by operators and not writable by the worker. It must contain
one plain OpenSSH known-host entry for the configured storage host: use
`hostname key-type public-key` for TCP port 22 or
`[hostname]:port key-type public-key` for a nondefault port. Blank lines and
comments are fine. Do not use a general-purpose known-hosts file or a wildcard.
Obtain the public host key through a trusted provider or administrator channel
and verify its fingerprint independently; the application does not learn or
replace host keys automatically.

On a fresh Ubuntu 24.04 installation, enable replication only after preparing
the dedicated file. Enter its absolute path when prompted or supply the
installer setting above. Before creating the database, the installer runs
the check as the application user against the rendered settings. Startup and
rollback health checks repeat the same local validation under
`config:backup.sftp_trust`. If this check fails, confirm the host, port,
file permissions and single matching entry. Follow the installation recovery
procedure if setup has already written shared files. Do not rerun over them.

A passing check confirms only the local settings and entry format. The
installer never connects to storage. Actual host identity, credentials,
transport and recovery still require separate verification.

The worker refuses absent or wrong-endpoint trust before retaining a transfer
receipt. A fresh SFTP connection verifies the configured key before sending
credentials and payload. A transfer failure after receipt creation still
requires operator review, even if a mismatch is suspected. A planned key
rotation needs independently verified replacement key material; it does not
make an ambiguous prior upload safe to retry. No live transport, offsite
read-back or restore acceptance is implied. See
[libcurl's SSH known-hosts option](https://curl.se/libcurl/c/CURLOPT_SSH_KNOWNHOSTS.html).

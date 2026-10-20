# Snapshot integrity and restore boundary

New backup summaries record `integrity.sha256` and `integrity.size_bytes` for the exact JSON file bytes. Backup creation writes a private temporary file in the destination directory, checks the complete byte count and staged digest, then publishes by rename before marking the database record completed. Failed staging/publication removes its temporary file and leaves any previous destination intact. Atomic replacement is intended for the supported Linux appliance filesystem; this is not an fsync/crash-durability guarantee or a transaction across filesystem and database.

The restore queue rejects snapshots without valid verification metadata. The worker independently reads the file once, checks its size and SHA-256, then decodes that same verified string before changing website records/output. A mismatched or unreadable snapshot stops restoration and records a failed restore. This also covers files changed after a restore was queued.

If a completed backup's snapshot disappears or becomes a directory after queueing, the identified same-service restore attempt is recorded as failed with its error and failure event. It no longer remains queued and blocks a fresh valid restore. Record/backup identity and cross-service mismatches still fail before changing restore state. This uses the existing worker failure/retry behavior; it does not add retry serialization or make filesystem/database restoration atomic.

Legacy snapshots are retained but cannot be queued/restored automatically. The admin screen explains that a new backup is required. Do not fabricate verification metadata by hashing an untrusted old file; separately inspect legacy recovery material and establish a reviewed recovery procedure when a fresh backup cannot be made.

An unkeyed checksum detects corruption relative to trusted database metadata. It is not authentication against an attacker who can change both the file and database. Trusted backup directory ownership and database permissions remain required. Offsite transport encryption is a separate existing mechanism.

This increment does not expand backup coverage. Existing snapshots contain builder metadata/revisions, not complete custom PHP files, application databases, uploaded assets or mailboxes. Full hosting recovery, tenant/path checks, workload isolation and isolated appliance acceptance remain separate release gates. No live backup, restore or infrastructure activation is performed by publishing this source.

# Backup restore destination checks

The restore worker requires the restore record and backup record to belong to the same service. Before changing website records or output, it checks the snapshot service ID, website path, page slugs and existing output destinations.

Accepted snapshots must name the configured canonical `paths.sites/service-{id}/public` directory. Snapshots from another installation, an old storage location, or another service fail closed; there is no automatic path remapping. Operator-reviewed relocation/import remains separate work. Page paths must be `/` or slash-separated letters, digits, underscores and hyphens. Existing destination directories and output files must not be symbolic links; each nested page directory is checked. Duplicate page addresses, including case and trailing-slash aliases, and multiple homepage flags are rejected before changing stored pages or public output.

Run `php bin/test.php` on the supported non-root Linux appliance/CI environment for link and filesystem regressions. Windows runs the portable destination tests; Linux-only link tests are excluded there. Database and provider interactions in these regressions use synthetic fixtures.

These preflight checks assume trusted directory ownership and no concurrent replacement of destination directories or files between validation and publication. They do not provide an atomic filesystem/database restore or defend against hard-link aliases created by a privileged process. A production restore still needs isolated PHP/MySQL lifecycle tests and backup/rollback acceptance.

The existing backup format contains builder metadata and revisions. It excludes Forms receipts and delivery history, complete custom PHP files, application databases, uploaded assets and mailbox contents. Restoring Builder content preserves receipts and delivery history already stored for the destination website. An older verified snapshot can restore Builder content without overwriting that history. Receipts that were deleted before this change require separate recovery evidence.

## Upgrade for Forms receipt preservation

Pause form submissions and Builder page replacement during migration 043, including restore, import and template jobs. This keeps old writers from creating receipts without source-page information and keeps page deletions from using the old cascade before the migration finishes. Resume with the updated application after the migration completes.

The migration copies the source page ID and title only for receipts with an exact same-website page match and two empty source fields. It keeps the receipt's website and delivery records and clears only the live page reference when a page is removed. Records with unverified legacy page bindings remain unavailable after page replacement.

Builder metadata still commits before public files are synchronized. Full-site recovery and production rollback require separate verification.

## Replayed backup captures

Once a Builder backup is completed, repeated delivery of its capture job does
not replace its snapshot, checksum, completion history, or offsite copy request.
Concurrent workers on MariaDB recheck the row under a database lock before
publishing. Request a new backup to capture newer edits or replace an unusable
copy; redelivering the original job does not repair it.

If offsite copying is enabled, the initial copy request and its queued job are
recorded in the same SQL transaction as the completed local backup. No transfer
runs inside that transaction. If recording the copy fails, the backup is marked
failed, not available for restore or copy, and can be retried. An unpublished
local file can remain after a database failure; the next attempt can replace it
while the record is not completed. This is not an atomic filesystem/database
backup or proof of a remote copy or restore.

## Verify a saved local backup without restoring

For a separately approved operator check, the default-disabled CLI can compare
the current local file with a completed backup's saved SHA-256 and byte count.
It checks one exact service/backup pair. Use the configured, trusted backup
directory, a local MariaDB socket DSN, and a dedicated account granted SELECT
on the backups table only. Use these environment variables (not command-line
credentials):

- SITECRITTER_PRIVATE_LOCAL_BACKUP_VERIFY=1
- SITECRITTER_LOCAL_BACKUP_VERIFY_DSN
- SITECRITTER_LOCAL_BACKUP_VERIFY_DB_USER
- SITECRITTER_LOCAL_BACKUP_VERIFY_DB_PASSWORD
- SITECRITTER_LOCAL_BACKUP_VERIFY_ROOT

`php bin/local-backup-verify.php SERVICE_ID BACKUP_ID`

The command only reads the exact generated snapshot name and caps the read to
32 MiB. A missing or unmatched receipt, wrong path, unexpected file change or
bad integrity check never returns verified. It prints an outcome and backup
reference, not the file, saved path, hash or credentials. Files in a directory
writable by an untrusted process are outside this check's trust model. A match
means the available bytes match the saved receipt at the time of checking, not
that a restore works or that application databases, uploads or mail are covered.
It does not change a record, queue a job, download offsite data or test a restore.

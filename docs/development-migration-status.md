# Read-only migration status for a prepared release

`php bin/migration-status.php` compares the target release's migration files with
the control-plane database's migration-name ledger. Run it from a trusted,
verified candidate release with its protected application configuration already
connected to the intended database. It does not create the ledger, run SQL,
change files, stop services or switch the active release.

```sh
php bin/migration-status.php
```

The command emits one JSON object. `pending` names each unapplied target file and
the SHA-256 observed for its bytes. `unknown_applied` names ledger entries absent
from the target. Exit codes are:

| Code | Status | Meaning |
| --- | --- | --- |
| 0 | `current` | Every target name is recorded and no unknown names were found. |
| 3 | `pending` | Target files remain unapplied. This is an inventory, not approval to run them. |
| 1 | `blocked_unknown_applied` | The database records names not in this target; investigate before any update. |
| 2 | No JSON | Configuration, ledger or target inventory could not be read or validated. No migration was run. |

The tool rejects an absent ledger, duplicate or malformed ledger names, unexpected
directory entries, symlinked migration files/directories and empty or oversized SQL files. It prints a
fixed error instead of database exception text. It reads only the migration-name
column; it does not inspect customer rows. The command takes no arguments and
cannot be used to apply changes.

## Before applying a migration

The status command, installer health check and migration runner use the same
literal directory inventory, including release paths with brackets. The runner
checks every entry before creating a ledger or executing the first SQL file.
It refuses unexpected entries, linked files, blank SQL, files over 1 MiB,
duplicate receipts and receipts outside the release. Before each pending
migration it reads the SQL again and compares its digest with the initial
inventory. This comparison covers only the current run. Existing receipts
record names and cannot attest to the bytes originally applied.

A migration can stop while applying SQL or while recording its receipt.
The second case means the SQL returned successfully but the receipt was
not confirmed. Check the actual schema, data and ledger before proceeding
in either case. Neither failure undoes changes already committed.

The runner reports the migration name, failure stage and validated SQLSTATE
and driver number when available. A missing table may be named if it appears
in the migration. Raw driver messages can contain row values and are omitted.
Use the reviewed SQL and private database records for diagnosis.

If a check fails, keep producers and workers stopped. Verify the release
against its trusted artifact and reconcile the ledger with the database
backup. Do not delete receipts or mark a migration applied to get past the
check. If a file changed after execution began, earlier changes may already
be committed. Follow the reviewed recovery plan before any retry.

This is a point-in-time planning report. It does **not** prove the database schema
matches its ledger, that a migration will succeed without locking or partial DDL,
that the target source is authentic, or that old code can run after a failed
update. Verify the archive separately, rehearse database and shared-file restore
in a disposable target, and keep the existing installer update block in force.
See [offline upgrade recovery material](offline-upgrade-recovery.md) and the
[development release audit](development-release-audit.md).

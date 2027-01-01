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

This is a point-in-time planning report. It does **not** prove the database schema
matches its ledger, that a migration will succeed without locking or partial DDL,
that the target source is authentic, or that old code can run after a failed
update. Verify the archive separately, rehearse database and shared-file restore
in a disposable target, and keep the existing installer update block in force.
See [offline upgrade recovery material](offline-upgrade-recovery.md) and the
[development release audit](development-release-audit.md).

### Confirm raw hosting approval storage

After matching the ledger, run `php bin/install-healthcheck.php` with the
reviewed release and the quiesced database. For a
[rollback inventory](appliance-installation.md#migration-receipts-and-code-rollback),
supply the verified candidate migration directory to that command.

On MariaDB, `schema:raw_hosting_approval` checks the transactional tables,
one grant per customer and the customer and approver references introduced
by migration 087. From migration 104 it also checks the unsigned revision
counter and its initial value. This uses schema metadata only.

A failure exits 1 even when `schema_migrations` is `ok`. Keep services stopped
and compare the restore with the reviewed migrations. Preserve grants,
revisions and receipts. Never reset a revision or rerun DDL to clear the
check. A pass still requires separate reconciliation of restored data,
a synthetic grant and revocation through the admin interface, and operator
acceptance of the release.

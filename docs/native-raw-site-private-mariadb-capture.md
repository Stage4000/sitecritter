# Raw-site private MariaDB capture component

`native/raw_site_recovery_database.py` captures a private, bounded
logical dump of an already authorized raw site's prepared MariaDB schema.
The trusted caller supplies the exact existing native FPM database target
and independently measured immutable binary hashes. The module is not
called by the existing worker, launcher, customer or admin routes.

The component verifies the existing Unix relay before and after, runs
fixed client arguments as the native tenant UID and primary GID with
supplementary groups cleared, and confirms the exact MariaDB account and
schema. It accepts only safe named InnoDB base tables, with a cap of 128
tables and 8 MiB of dump output. The client ignores user defaults, uses
the tenant socket only, needs no password or privileged DB login, and
uses a single transaction without locking or emitting triggers, stored
routines, or events. Timeouts, diagnostic output, changed table inventory
or changed listener fail closed. The caller must keep schema changes
quiesced and coordinate the protected file/DB consistency point; an
observed matching table inventory is not a lock.

No SQL is imported or published here. The bounded dump may still contain
private data and executable SQL. A separate approved importer must reject
unsafe scopes and restore only to a new private target. Encrypt and store
the file and SQL artifacts privately with durable receipt verification
before advertising raw-site backup coverage. No mail or production
database is touched by this component proof.

Contract tests: `python3 -B tests/Integration/RawSiteRecoveryDatabaseTest.py`.

## Require complete schema visibility

The caller must pass `read_admin(schema, statement, *, max_bytes, deadline)`
to `capture_database`. Both inventory calls receive the same monotonic
capture deadline and an explicit 32 KiB byte bound. The component refuses
evidence already past that deadline or larger than the bound. The reader
must enforce both constraints while it reads; a late return is not accepted.
Keep this separate from tenant dump credentials. The caller commissions
a fully privileged metadata reader on the same pinned server and schema
with complete object visibility, a fixed timeout within the capture
deadline, a 32 KiB response bound, no reconnect and refusal on diagnostics.
Return the exact batch/raw output bytes without headers. The operator
identity string alone cannot prove the connection or grants.

The component compares the full table inventory to the tenant's exact dump
list before and after capture. It refuses missing evidence, views, changed
tables, non-InnoDB engines, triggers, routines and events. Keep the write
and schema freeze throughout. Two reads can miss intervening changes.
No production metadata reader is wired to the worker by this change.

## Rehearse the combined limits

On an unprivileged Linux account with MariaDB client and server tools,
PHP CLI, POSIX and Python 3, run

```sh
python3 -IB tests/Integration/RawBackupCapacityTest.py -v
```

This exercises the inventory SQL under an isolated administrator, then
checks a synthetic 8 MiB upload with 1,024 total entries at depth 16
alongside a real 128-table dump padded to exactly 8 MiB with a SQL comment.
The PHP envelope and private store must return identical bytes after the
next oversized inputs fail. Verify the upload bytes and import only that
synthetic dump into a fresh schema. The test also refuses a one-byte
excess and an extra file or table.

These measurements do not establish a customer quota. The rehearsal
uses the test runner's file ownership, local storage and a new database
on the same temporary server. The native broker, offsite transfer, plan
enforcement, alerts and full separate-host restore still need acceptance.

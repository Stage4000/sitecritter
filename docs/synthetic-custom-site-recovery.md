# Bounded synthetic custom-site recovery acceptance

Tracking: https://trello.com/c/C3H9uRiM

## Inventory and boundary

Reviewed main `f59bf2f04f686c17609fa6ea26b9721bc88c922f` (merged #77, including #71–75)
and open draft #76 before implementation. #76's Builder access changes are not
included here. No installer/support work is changed. No checkout AGENTS.md or
.agents/skills files were present in the repository tree; available workspace
.agents directories were empty.

Production `BackupService::buildSnapshot` captures service/website Builder
metadata and page revisions; offsite replication encrypts that snapshot rather
than adding hosting coverage. `BackupSnapshotIntegrity` verifies bytes.
`BackupRestorePolicy` validates same-service canonical destinations.
`BackupRecoveryScope` permits only `builder_metadata`. Existing SQL admission,
queue ownership, publication and interrupted-worker protections remain unchanged.
This harness is deliberately outside those workers: it does not add a new
production scope or route an isolated archive through a live restore.

## Reproduce

On unprivileged Linux with Python 3.12 or later:

```sh
PYTHONDONTWRITEBYTECODE=1 python3 tests/Integration/CustomSiteRecoveryTest.py
```

The test creates a private disposable workspace, one stopped synthetic custom
site with HTML, CSS, an uploaded SVG and a SQLite application database, plus a
second tenant sentinel. It builds a ZIP containing exactly four allowlisted
regular files and uses the SQLite backup API for a consistent database image.
No downloaded input, credentials, provider calls, production paths, live restore,
migration, retention change, purchased storage or deployment is involved.

This is a supported **test fixture format**, not support for arbitrary customer
applications, PHP execution or MySQL/MariaDB database recovery. The read-only
Python fixture application serves static assets and a tenant-filtered database
route. HTTP checks use only 127.0.0.1 and synthetic Host headers, not the native
Apache/FPM admission path. Existing production admission tests still run in the
repository's normal CI; this harness neither replaces nor weakens them.

## Manifest and verification

Each run prints its manifest and trusted manifest receipt in the CI log. The
manifest records format, fixture application/schema/runtime versions, tenant,
checkpoint and capture timestamps, file and archive SHA-256/length, consistency,
coverage and the test-workspace lifetime. Retention is descriptive of disposable
test files; no production retention policy is changed. Mailboxes are explicitly
unsupported; Builder metadata, MySQL/MariaDB, provider configuration and secrets
are not covered. There are no secrets or real customer records in these artifacts.

The receipt hashes the manifest outside the package. Restore checks that trusted
receipt before trusting the manifest, reads bounded regular files without
following links, verifies archive bytes and every member, and rejects unknown
versions, missing or unexpected names and link entries. ZIP members are written
through an exact allowlist, never extractall. Checksums detect corruption against
trusted metadata; this is not a signing/authentication system.

SQLite backup can change database file bytes. Its captured image has its own
byte checksum; pre/post application verification compares logical table schema,
all rows and checkpoint, static asset bytes and route responses. Original source
file bytes (including the database) and the other tenant sentinel are checked
after each outcome. Loopback HTTP verifies homepage, dynamic catalog, CSS,
uploaded SVG, nonexistent route, private other-tenant route and denial of direct
database access, for both tenant Host identities.

## Publication and uncertain attempts

Each restore atomically reserves a new attempt directory. Only its private stage
is written; after byte, DB and route verification the complete directory is
renamed to `published`. A completed state is written last by temporary-file
rename. The test fixture does not serve an incomplete stage.

A partial write or failed verification records `failed_requires_inspection`.
SIGKILL tests stop workers after the first file, after verification and after
publication but before completion. All retain `staging` with automatic retry
false; same-attempt execution is refused even if a published tree exists.
No uncertain attempt is automatically replayed. A stopped operator would need
to inspect the disposable attempt and choose a fresh identity. Completed attempts
also cannot be reapplied. This is not a cross-filesystem transaction, fsync/crash
durability proof or production process-quiescence procedure.

Assumptions: trusted ownership of the private disposable parent directories and
a stopped source throughout capture. This is not hardened against a privileged
concurrent filesystem attacker. There is no generic CLI accepting live paths.
TemporaryDirectory cleans up only the test's own synthetic workspace.

## Measured evidence and remaining gates

Local cloud acceptance: 16 tests passed on Python 3.12.14 / SQLite 3.53.1.
One measured run: archive 12,940 bytes; backup 0.004399 seconds; restore plus
byte/database/application verification 0.004623 seconds. Restore timing excludes
the separate HTTP acceptance test and cold appliance provisioning. The manifest
and exact timings are emitted afresh each run; ZIP timestamps and runtime details
can change checksums between runs.

Checkpoint sequence 1 was fully recovered. A separate test resumes only the
disposable source after capture and commits checkpoints 2 and 3. The isolated
target serves checkpoint 1, omitting the two post-capture commits, while the
source still serves checkpoint 3 and the other tenant remains unchanged.
The restore receipt describes the captured checkpoint boundary, not a
zero-data-loss guarantee. Checkpoint-to-capture timestamps and the number of
excluded commits are fixture observations, not an SLA, production RTO/RPO,
durable-storage benchmark or full-site recovery claim.

The dedicated workflow runs all fixture failures and HTTP acceptance. The normal
repository CI remains responsible for PHP and MariaDB regressions. Local PHP
tests could not run because this cloud environment has no PHP binary.

Production files/database capture, application-specific consistency, restore into
a real isolated native runtime, MySQL/MariaDB import, secrets/config recovery,
mailboxes, offsite loss, power-loss durability and operator acceptance remain
unproven. Customer backup status and the production metadata-only scope remain
unchanged. This increment does not satisfy production backup/recovery gates or
migration032/042 safeguards.

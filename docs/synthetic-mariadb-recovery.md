# Synthetic MariaDB and native PHP recovery acceptance

This increment follows the SQLite fixture merged in #78. It implements a real
MariaDB logical capture/import and executes the recovered synthetic PHP site,
without adding a production restore entry point.

## Boundaries and reproduction

The combined `mariadb-recovery.yml` workflow provisions an ephemeral MariaDB
11.4 service at 127.0.0.1:3307, PHP 8.2 with PDO MySQL, and native MariaDB clients.
It requires an explicit `RECOVERY_TEST_ALLOW_CREATE=1` plus the exact loopback
fixture DSN. Credentials are supplied only for that disposable test server.
No project bootstrap, production configuration or migration CLI is invoked.

```sh
RECOVERY_TEST_ALLOW_CREATE=1 \
RECOVERY_TEST_DSN='mysql:host=127.0.0.1;port=3307;charset=utf8mb4' \
RECOVERY_TEST_USER=root RECOVERY_TEST_PASSWORD=recovery-fixture-only \
PYTHONDONTWRITEBYTECODE=1 python3 tests/Integration/MariaDbRecoveryTest.py
```

Run only against a dedicated disposable server. The suite creates randomly named
`sc_recovery_*` schemas and ephemeral SQL users and removes only those exact
registered fixture objects at test cleanup. Passwords are generated in memory;
native clients receive them via environment and the PDO helper via stdin.
They are never in command arguments, archive contents or reported evidence.
The PHP HTTP process receives only its scoped fixture connection and PATH.
No credentials or data from production are needed.

Current main reviewed: `f821b8dc23568e84474c5ccb1be1aacfe3719271`.
Workspace .agents directories and repository AGENTS/skill inventory were checked;
no applicable local files were found. The production BackupService,
BackupRecoveryScope, BackupRestorePolicy, native SQL grant/admission protections,
installer recovery material and open #76 remain unchanged.

## What is captured and restored

The stopped custom fixture contains PHP routing code, HTML, CSS and an uploaded
SVG. Its InnoDB database contains categories, related products and checkpoint 1:
UTF-8 text, binary BLOB bytes, exact DECIMAL values, NULL and multiline text,
primary/unique keys, a foreign key and auto-increment columns.

Capture runs actual `mariadb-dump --single-transaction` with no trigger, lock,
tablespace or DROP TABLE export. A read-only source user has SELECT/SHOW VIEW
only. The manifest includes exact archive/member lengths and SHA-256, schema and
format versions, native PHP/server/client versions, timestamps, consistency,
coverage and descriptive test-workspace retention. The manifest receipt remains
separate trusted test metadata. Existing bounded regular-file/integrity helpers
from #78 are reused.

Restore verifies the receipt, archive and members, stages only allowlisted
regular files and uses the actual MariaDB client to import SQL into a unique,
new empty database. Its target principal has SELECT/INSERT/CREATE/REFERENCES
only on that one target schema (database-pattern underscores are escaped and a
lookalike-schema denial is tested); it has no privileges on the original or other
tenant database. SQL is never placed in the public directory. The target database
is chosen by the trusted harness, not by a manifest path or SQL claim.

Restoration compares every table row, binary bytes, schema column definitions,
keys and foreign-key relationships against the pre-backup checkpoint. Only then
are verified files renamed into the new attempt's published directory. The test
executes that recovered PHP with the native PHP built-in server bound to
127.0.0.1. Source/restored HTTP responses must match for homepage, dynamic
database catalog, CSS and upload; foreign Host and private SQL/manifest paths
must deny. Separate real SQL queries prove that the target user cannot read the
source or other tenant schema, and that the source user cannot write.

## Failure evidence

Corrupt, truncated and missing archives must fail before creating any target
tables. An intentionally failing SQL import demonstrates that MariaDB DDL can
leave partial target state; it must remain unpublished, failed and unreplayable.
A trusted-test mutation attempts `USE original; DROP TABLE products` and must be
denied by SQL grants while source and other tenant state remain unchanged.

A live claimant is held after staging files but before importing SQL. A second
worker cannot claim the same attempt or change its files, state or empty target
schema. After release, only the original worker imports and publishes.

A child worker is SIGKILLed after import finishes but before verification and
publication. Its committed target rows remain for inspection; state stays
staging with automatic retry false, no public tree exists, and the exact
attempt cannot execute again. The database/files are not one transaction.
Original file hashes, all original logical rows/schema and the other tenant
sentinel are checked after every test outcome. Uncertain attempts are never
automatically repaired or replayed.

## Evidence limits

Each successful native recovery emits actual elapsed capture and
restore/database/file verification durations, manifest, trusted receipt and
versions in the CI log. HTTP comparison is a separate acceptance phase.
The capture uses a stopped source. A separate case commits two later changes
to a disposable source database. SQL and the served PHP catalog show the later
title on the source and the captured title on the isolated target; a different
Host cannot read either catalog. This verifies the captured
checkpoint boundary, not a production RPO, recovery SLA or power-loss
guarantee.

This demonstrates MariaDB logical recovery for this synthetic schema and native
PHP execution. It does not demonstrate arbitrary customer schemas, routines,
events, triggers, live write consistency, MySQL vendor compatibility, Apache/FPM
jails/admission activation, full appliance restore, offsite loss, crash
durability, mailbox recovery, secrets/config recovery or production acceptance.
Mailboxes remain unsupported. The source fixture has no production queue or
settings integration. Production backup and migration032/042 safeguards remain
open.

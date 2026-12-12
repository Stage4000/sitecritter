# Synthetic development schema upgrade rehearsal

The MariaDB migration CLI suite now rehearses the same **migration-file boundary**
observed on sc-dev: the 84 tracked files through `101_mailbox_storage_observations.sql`
are applied to a randomly named disposable database, two synthetic customers with
distinct custom-site services and websites plus queued jobs are inserted, then
every later target migration is applied by the real `bin/migrate.php` command.
The test checks the exact ledger, preserved tenant and hosting rows,
new index, columns and tables, then runs the CLI again to prove it does not replay
the DDL. The source directory is copied into a private fixture root; neither the
deployed database nor customer data is read or modified.

This case runs in the existing Backend CI migration step on its ephemeral MariaDB
service. To reproduce it outside CI, use only a dedicated disposable loopback
MariaDB server with permission to create and drop randomly named fixture schemas:

```sh
MIGRATION_TEST_ALLOW_CREATE=1 \
MIGRATION_TEST_DSN='mysql:host=127.0.0.1;port=3307;charset=utf8mb4' \
MIGRATION_TEST_USER='<fixture-user>' \
MIGRATION_TEST_PASSWORD='<fixture-password>' \
php tests/Integration/MigrationCliTest.php
```

The test is forward-schema compatibility evidence for synthetic rows only. It does
not capture or restore a real database, prove old-code compatibility after a
partial DDL failure, measure live locks, verify application start against the new
schema, or accept an in-place upgrade. Existing update and deployment gates remain
in force. Use the [read-only migration status](development-migration-status.md)
for a candidate inventory and the [offline upgrade recovery plan](offline-upgrade-recovery.md)
for the separate protected restore requirements.

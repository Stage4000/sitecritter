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

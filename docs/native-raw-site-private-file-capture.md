# Raw site private public-file capture component

`native/raw_site_recovery_files.py` captures an already authorized and
quiesced tenant's public files from a directory descriptor held by a
trusted worker. It does not take paths from requests. The worker must
bind the customer, service, UID, GID and descriptor to the same protected
authorization before using this component; the module does not provide
that authorization. No live request path imports the component.

The traversal accepts only bounded, same-device, single-link regular files
and safe tenant-owned directories. Symlinks, nonregular files, foreign
owners, unsafe modes, hidden/nonportable names and case collisions fail
closed. It verifies file and directory identities during traversal and
re-reads every file and compares hashes to catch same-size writes even when filesystem timestamps match. The pilot bounds are
1,024 entries, 8 MiB total file bytes, and 16 nested directory levels. The
result is deterministic, scoped to the source service and owner, and
contains private file bytes and hashes, not a published backup result.
Only a separate trusted store may encrypt and retain it. It should never
be logged, passed to a browser or made available as a public file.

## Size review before enrolling a test site

A trusted worker can call `measure_files` with the same protected identity
and quiesced directory descriptor. It returns logical source bytes, the
entry count, directory depth, and whether the source bytes fit the 8 MiB
capture ceiling. It reads metadata twice, not payload bytes; it emits no
filenames, creates no archive, and proves neither content stability nor
restore eligibility. It can count an over-limit photo tree up to 64 MiB
while keeping the same entry and depth bounds as capture. Unsafe entries,
a changing source or a larger tree refuse the review rather than
returning partial totals.

Size the eligible directory, not a compressed ZIP, and check SQL and
serialized package limits separately. A passing size review, local
checksum or successful small rehearsal is not proof that an existing site
will be protected. The tests exercise the exact source byte limit, a
one-byte excess, and a synthetic 48 MiB logical tree; copying verified
component bytes to a separate fixture does not exercise the native
restore worker or recover a database.

This is not a command, runtime enablement, database capture, storage
commit, customer backup promise or restore. Require a separately
authorized and verified MariaDB export before recording full raw-site
coverage. Restore must use a distinct private target and the existing
one-attempt execution guards. Do not use this on customer data during the
isolated test or enable a production backup flow from this component.

Tests: `python3 -B tests/Integration/RawSiteRecoveryFilesTest.py`.

## Estimate growth before a custom migration

Use a reviewed source checkout for this private planning step. It applies to
an individually reviewed PHP and MariaDB site. Builder releases use different
backup paths. The tool never reads a tenant directory, connects to a database,
enables an offer or changes quotas.

Measure one quiesced source. Use the logical bytes, entries (including
directories) and maximum directory depth from the file review above. Count
the actual logical dump bytes with the intended capture options. Count
InnoDB base tables and independently inventory **all** other tables, views,
triggers, routines and events on that schema. An empty tenant-visible list
cannot establish zero. Stop on missing information or a changing source.
Never paste paths, account identifiers, filenames or SQL.

Supply whole, nonnegative monthly increases for the same five dimensions.
Use a conservative scenario based on observed changes and planned imports.
Depth growth means extra nested directory levels. Choose 1–120 months.
This synthetic property site uses eight photographs, five tables and a
12-month scenario. Its measured database dump fits today but adding
384 KiB each month crosses the limit in month nine.

```sh
python3 -ISB native/raw_site_capacity.py <<'JSON'
{
  "months": 12,
  "measured": {
    "source_bytes": 3610371, "entries": 14, "max_directory_depth": 3,
    "dump_bytes": 5144505, "innodb_tables": 5
  },
  "monthly_growth": {
    "source_bytes": 262144, "entries": 2, "max_directory_depth": 0,
    "dump_bytes": 393216, "innodb_tables": 0
  },
  "schema_objects": {
    "other_tables": 0, "views": 0, "triggers": 0, "routines": 0, "events": 0
  }
}
JSON
```

The report shows signed headroom now and at the horizon. The first month
over each limit is zero if already over or null if no breach is forecast.
Exit 1 means unsupported objects, an exceeded limit or no remaining reserve.
The example exits 1 with a projected dump deficit of 1,474,489 bytes.
Exit 2 means incomplete or invalid input. Exit 0 only means the measured
dimensions have reserve through the scenario. Rerun after changes to the
source or schema. New kinds of objects require a fresh review.

Keep enrollment on hold until the operator has separately verified source
identity, the complete schema, serialized archive and encrypted storage
limits, a coordinated private backup and a restore on a separate target.
Compare the restored files, application rows and their references and
record the result before making any coverage commitment.

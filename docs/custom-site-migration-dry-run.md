# Custom-site migration dry run

Run this from the repository against the bundled disposable source and target.

```sh
php bin/plan-site-migration.php tests/Fixtures/CustomSiteMigration/source tests/Fixtures/CustomSiteMigration/target
```

The command inventories a static page, a PHP entry file, a stylesheet asset,
and a logical export of one SQLite table. The target has the same static page,
a missing PHP file and stylesheet, and a different database export. Keep the
source and target in separate local fixture directories. Each declares the
Harbor Notes fixture ID, PHP version and database engine in `fixture.json`.

The preflight lists the declared `public` webroot, the `/` and PHP health
route mappings, the two declared PHP runtimes, and PDO SQLite for a later
database rehearsal. The fixture declares zero scheduled jobs. The report
shows which configuration an operator must verify on the rehearsal target,
including the document root, PHP route handling, and availability of PDO
SQLite, plus what falls outside the supported fixture scope.

The report gives source and target counts, SHA-256 checksums, and the fixed
source-to-target IDs. Static, PHP, and asset checksums cover the file bytes. The
database checksum covers the named table and its valid rows ordered by ID.
JSON formatting and row order do not affect that checksum. The snapshot
checksum covers the ordered artifact observations. A missing artifact
has no checksum.

To compare runs, save the first report as a `.json` file and pass it as the
optional third argument on a later run. The report distinguishes an unchanged item, an added
item, a missing item, and changed content on each side. Stable IDs identify
the same logical items even when the contents change. Use a prior report from
the same fixture pair. Earlier reports still compare the original three
artifact IDs. The first stylesheet observation has no historical comparison
when the previous report did not track it.

Exit code 0 means the comparison is available for review. Exit code 2 means
the rehearsal is blocked. An incompatible declared profile or missing source
artifact gives reasons in the JSON report. An unsafe or malformed input gives
a short error without echoing the path or data. The tests exercise a complete
copy whose declared PHP version and database engine are incompatible.

## Verify a staged candidate against a recorded source

When you review the source inventory, record its `source.snapshot_sha256`
in an independently trusted record. Use that exact lowercase SHA-256 after
staging the candidate in a separate fixture directory.

```sh
php bin/plan-site-migration.php --verify-candidate SOURCE_FIXTURE TARGET_FIXTURE EXPECTED_SOURCE_SHA256
```

Exit code 0 with `decision: verified` means the current source still matches
the recorded checkpoint, every declared mapping matches on the target, and
the declared profiles are compatible. Exit code 2 means verification is
blocked. Review the report's `blockers` and the per-artifact `comparison`
values. A changed source blocks verification even if both sides match each
other. Retain the earlier trusted checksum to detect this drift.

The checkpoint covers only the declared artifacts. For the database export
it compares the named table and canonical row values. The PHP file is checked
by content at its mapped target path. Actual route responses, installed
runtime, recovery, and cutover each require separate verification.

## Pin the reviewed runtime declarations too

For a new rehearsal, save the plan's top-level review_checkpoint_sha256 in a
separate trusted record before filling the candidate. This version commits to
the source artifact snapshot, exact mapping, and both canonical PHP/database
profile declarations. It deliberately does not pin the candidate's original
incomplete files.

    php bin/plan-site-migration.php --verify-checkpoint SOURCE_FIXTURE TARGET_FIXTURE REVIEW_CHECKPOINT_SHA256

Even a change to another compatible declared PHP version blocks this mode
until the plan is reviewed again. JSON formatting and member order in the
profile do not change the checkpoint. Keep using --verify-candidate for an
existing artifact-only checkpoint; it does not pin either declaration.
Neither mode proves installed runtime, routing, rollback, or live availability.

## Rehearse migration and rollback locally

Run the disposable Harbor Notes rehearsal from the repository with Python 3
and its `sqlite3` module, plus PHP CLI with `pdo_sqlite`.

```sh
python3 tests/Integration/CustomSiteMigrationRehearsalTest.py -v
```

The test prepares separate temporary directories for the source, prior target,
candidate, archive, and restored target. It records the source checksum before
staging, checks that an incomplete candidate is blocked, and copies only the
bundled fixture artifacts. PHP on `127.0.0.1` serves the staged HTML, stylesheet
and mapped `/health.php`. A fixture-only `/notes` route reads actual SQLite rows
from outside the public directory using a read-only connection. The rehearsal
also checks the exact legacy path and query with GET and HEAD, verifies the
redirect and output, and refuses unrecognized legacy variants.

After previewing the prior target, the test stops its PHP process and captures
its files and closed SQLite database through `install-recovery.php capture-tree`.
It retains that manifest checksum separately from the archive. A modified copy
of the archive is rejected. `restore-tree` reconstructs the verified prior
target in a fresh directory, and the test compares its file checksums and
HTTP responses against the earlier target. A synthetic write to the stopped
candidate's private database remains visible after restarting it and after
serving the independently restored prior generation. The restored generation
does not contain that newer row. This tests data and code separation, not an
operator-approved policy for reconciling real writes after a cutover.

The `Synthetic site and MariaDB recovery` GitHub Actions workflow runs the same
rehearsal. For a handoff, record the source commit and test result together. An
operator-led rehearsal also needs the source checkpoint, the separately retained
prior-target archive checksum, and the route, row, and file checks before and after
restore. If the candidate or the rollback target fails those checks, stop before
switching traffic.

This rehearsal exercises the fixed fixture and loopback PHP runtime. Protected
Apache/PHP-FPM serving and isolation, live database recovery, and an authorized
traffic cutover still require separate acceptance.

## Fixture scope and limits

The command reads only declared files and writes the report to standard output.
It skips undeclared paths, including hidden configuration, and leaves file
contents and database rows out of the report. It does not execute supplied PHP
or SQL, open a database, connect to a host, or invoke the Builder importer.
Use stable, disposable fixture directories. The path checks do not isolate
reads from a hostile concurrent filesystem writer. The version checks apply
only to the declared fixture profile. Real runtime dependencies, database
compatibility, production paths, and host acceptance need separate validation.

Each artifact is limited to 512 KiB. The version-one database export accepts
up to 1,000 rows with unique positive integer IDs and messages up to 4 KiB.
Each profile is limited to 4 KiB and a previous report to 32 KiB. The fixture
profile recognises PHP 8.2 through 8.5 and SQLite. The target's declared PHP
version must meet the source's declared minimum.

The cutover and rollback sections list steps for a future operator-led
rehearsal with a verified backup. Running this command does not start a cutover.

## Operator acceptance before switching traffic

- Keep a verified archive of the existing code and a separate recovery point
  for editorial data. Inventory original URLs and real bookmark queries;
  check the exact path and query against the staged host, including its
  redirect destination and content. Use a known-safe rollback target.
- Verify desktop and mobile rendering with local runtime assets present and
  third-party resources blocked. Test external store, booking and newsletter
  links only up to their intentional handoff. Check contact links without
  relying on markup rewritten by the old hosting or CDN.
- If the site has an editor, write only synthetic content on staging and
  verify it survives a service restart. Rehearse code rollback without
  losing the candidate data; verify private storage cannot be served.
- If the editor uses emailed sign-in links, a local mail sink demonstrates
  application behavior, not inbox delivery. Verify the authorized sender,
  actual hosting relay and inbox receipt with an approved test recipient
  before disabling a working sign-in.
- Record the test results and unresolved dependencies. These steps and the
  loopback fixture do not constitute native-hosting or client acceptance.

### Inspect saved upload storage after an uncertain queue result

A separately approved operator can take a read-only, counts-only inventory of
one customer's Builder import source directory. Set
`SITECRITTER_PRIVATE_IMPORT_SOURCE_INVENTORY=1` and use
`SITECRITTER_IMPORT_INVENTORY_DSN`, `SITECRITTER_IMPORT_INVENTORY_DB_USER`,
`SITECRITTER_IMPORT_INVENTORY_DB_PASSWORD`, and `SITECRITTER_IMPORT_INVENTORY_ROOT`.
Use the configured private import root and a dedicated local MariaDB socket
account granted SELECT only on services and import jobs.

`php bin/builder-import-source-inventory.php CUSTOMER_ID SERVICE_ID`

Output separates exact linked sources, unmatched files, missing sources,
unusable receipt paths or duplicate references, and unrecognized directory
entries. It reads neither file contents nor archive members and caps each side
at 1,000 entries. An unmatched file is **not safe to delete**: it can reflect
an in-progress upload, an uncertain transaction, or a bad reference elsewhere.
Stop and independently reconcile the exact job/commit before taking any
action. This command never cancels an import, changes a record, removes a file,
or verifies an imported draft or backup.

## Exercise an owner-managed PHP and MariaDB move

From an unprivileged Linux account with PHP CLI, PDO SQLite, PDO MySQL,
Python 3 and local MariaDB server and client binaries, run

```sh
python3 -IB tests/Integration/CustomSiteMariaDbMigrationTest.py -v
```

The rehearsal uses fixed synthetic data, a new private socket-only server,
a read-only PHP account and temporary loopback HTTP listeners. An unsupported
view stops the fixture before staging. Check the old and new routes, redirect,
stylesheet, uploaded file, notes and foreign key. A deliberately broken PHP
update forces a switch back to the prior code while keeping the latest
customer row and upload in a fresh copy. Preserve both earlier generations.

One shared scheduler record models a single active generation. An invocation
from an inactive generation or a repeated slot must do no work. During
reconciliation every generation is paused. This simulates cron ownership on
one machine. Verify actual scheduling on both hosts before a customer move.
The rehearsal assumes a write freeze and the fixture's exact schema. Stop if
the prior data changed independently or an unreviewed dependency is present.
It provides no general-purpose import or export access to customers.

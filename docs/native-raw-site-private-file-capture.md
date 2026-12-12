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

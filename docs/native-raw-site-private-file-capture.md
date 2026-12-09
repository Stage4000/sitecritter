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

This is not a command, runtime enablement, database capture, storage
commit, customer backup promise or restore. Require a separately
authorized and verified MariaDB export before recording full raw-site
coverage. Restore must use a distinct private target and the existing
one-attempt execution guards. Do not use this on customer data during the
isolated test or enable a production backup flow from this component.

Tests: `python3 -B tests/Integration/RawSiteRecoveryFilesTest.py`.

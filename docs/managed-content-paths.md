# Managed content paths: policy foundation only

This source adds a single Application-owned path policy shared by builder page
creation/editing/template application, page publication/lifecycle rendering,
import application and backup metadata restoration. It does not publish Blog
articles, reserve a directory, enroll a website or change native hosting authority.

The production composition explicitly uses `NoManagedPathEnrollment`, preserving
existing page behavior. A trusted typed registry can return per-service reserved
subtree roots. Each check resolves the current service/customer identity from the
database; unknown identities, registry exceptions and malformed roots fail closed.
There is no request parameter or environment flag to enable or disable protection.
An empty result is deliberate non-enrollment, never an exception fallback.

For an enrolled context, entire batches are validated before metadata/file changes,
and final rendering checks again. Exact roots and descendants collide; neighboring
paths do not. Noncanonical paths cannot bypass reserved roots via percent encoding,
case, traversal or backslashes. Whole-site template/import/metadata-restore checks
include both incoming pages and the existing page rows that would be replaced.
Draft edits check both old and new paths, preventing a rename away from a reserved
path. A collision refuses the operation before metadata or directory changes.
These remain preflight checks, not cross-writer locking or filesystem isolation.
Tests supply an isolated in-memory registry;
the source does not install that registry in production.

## Remaining gates

Persistent enrollment and its ownership/collision transaction are not implemented.
Neither is cross-writer locking, native directory ownership, race-free path access,
atomic generation activation, recovery or an FTP/file-manager reservation contract.
Application preflight is not filesystem isolation: a registry change or tenant
writer can race a check. Do not enable a real registry and claim safe publication
until every writer and native ownership boundary has accepted the complete design.
The lifecycle adapter's no-customer-file-edit invariant remains unchanged.

The next publisher must stage a checked immutable generation, activate a reserved
real subtree atomically with a supported native operation, reconcile uncertain
activation before reporting publication, and preserve unrelated files and newer
generations during rollback. Two PHP directory renames are not atomic activation.

Verification in this slice is source/SQLite-fixture policy behavior only. No host,
native activation, production enrollment, live files or customer data were changed.

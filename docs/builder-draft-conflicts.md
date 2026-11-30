# Builder draft save conflicts

Every existing-page editor includes exactly one saved revision field in its main
POST form, including pages that have already been published. The field is separate
from the unpublished page-access controls and independent image-search form.
Create-page requests do not need an existing revision.

The customer web edit handler rejects missing, nested, noncanonical or oversized
revision values before calling the save service. It retains bounded submitted text
in the request-local error response. The existing save transaction locks and reads
the current page before comparing its saved revision; a stale request cannot
append a revision, change page metadata or emit save events/audits. The rejected
response preserves the original stale token, rather than silently authorizing a
retry against newer content. Owners can open the saved page in a new tab, compare
their edits and reapply them from the current editor. No authored content is put
in the session.

Draft saving does not publish. Routed SQLite regressions use actual publication
for the published-page case and compare the resulting public file bytes and
published revision pointer across stale rejection and a corrected draft save.
They also exercise missing/malformed tokens with raw routed requests, bypassing
the ordinary form fixture's fresh-version helper. Browser checks cover native
form ownership, saving, retained errors and independent search. These are local
synthetic checks, not supported-database concurrency or hosted-site acceptance.
Direct internal service callers retain their existing API; the mandatory version
requirement applies to the customer web edit handler.

Creating and editing drafts both refuse ambient transactions and require exception-reporting
SQLite or MySQL/MariaDB connections. On MariaDB, the transaction pins service,
plan, website, page, revision, event and audit table definitions before verifying
that each uses InnoDB. Engine checks precede all draft writes and schema locks
remain held until commit/rollback. Fault checks on SQLite exercise revision,
page/homepage, event and audit failures and preserve unrelated caller work.
Both operations check for duplicate page addresses under the website lock. A
competing request sees the committed address and receives the existing field error.
The disposable MariaDB integration suite passed all 12 checks on MariaDB 11.4.14
for Windows, including engine refusal, schema-lock lifetime, create/edit address
contention, and same-revision edit contention. The address race reproduced two
successful writes on the previous source. It now admits one write and one conflict.

All 137 builder/access PHP checks and PHPStan passed locally. The 29 Chromium
editor checks passed before the database-only changes. Windows fixture SQLite
cleanup warnings remain. Linux CI and live platform acceptance remain open.

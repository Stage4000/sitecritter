# Inspect and restore saved article drafts

This source increment stacks on PR31's private article workspace. A saved-version
view identifies the source version and current draft version separately. Preview
is read-only, escaped, and never publishes content or uses a remote photo URL.

Restoration requires explicit confirmation and the current version loaded by the
editor. It appends the source's exact stored JSON as a new immutable revision;
older source and previous-current revisions remain unchanged. A changed current
version produces a conflict rather than silently replacing another person's edit.
The transaction rechecks current customer/service ownership and builder enrollment,
locks the article, binds the source by article plus version number, verifies any
selected photo still belongs to that site and is safe, updates the current pointer
with a compare-and-swap and records source/new version numbers in the audit log.
All writes share the existing seven-table transactional profile. No external or
filesystem effect occurs inside it. Uncertain commit errors do not invite retries.

If a historical photo was deleted, transferred, or has an unsafe path, the preview
shows its absence rather than loading foreign content. Restoration refuses that
version; it does not silently discard or replace its photo. Text can still be
viewed and manually copied into the current draft. Restoring the currently saved
version is permitted and creates a new version; the interface must make the
append-only consequence clear. Historical revision numbers are not global IDs.

Automated synthetic SQLite coverage includes read-only preview, exact immutable
source copy, unchanged website publication state, stale/missing/foreign/revoked
requests, absent/foreign/unsafe media and audit-trigger rollback. Controller/view
coverage and real MariaDB CI acceptance are reported separately. Browser/human
acceptance remains unrun; no deployment or live publication is claimed.

Human acceptance checklist: open Saved versions; identify which old version is
being viewed; return safely to the current draft; explicitly confirm restoration;
verify a new saved version appears; encounter another-tab conflict without losing
work; understand a missing-photo warning; navigate by keyboard and at enlarged text.

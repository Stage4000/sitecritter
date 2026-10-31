# Private article drafts

This source increment stacks on the Forms delivery draft PR30. It adds a real customer article list, title-first draft editor, immutable saved versions and private escaped preview. It does not publish, schedule, write hosting files, send notifications or activate providers. Saving an article cannot publish another page's draft.

Every read and write rechecks the current service/customer relationship and existing BuilderEnrollmentPolicy. Saves repeat that check under a database lock, validate a same-website image and use optimistic revision matching. A stale editor cannot silently overwrite a newer revision. Earlier JSON snapshots are retained. The initial PR31 workspace listed timestamps; the subsequent saved-version workflow now provides read-only review and explicit restoration as a new private draft (see blog-saved-versions.md). The current revision counter selects the exact immutable snapshot, avoiding a foreign revision pointer.

Input is UTF-8 plain text, with bounded field lengths and an ASCII lowercase URL slug. HTML remains text in previews. A blank slug is generated from the title; a title with no ASCII letters/numbers requires an explicit slug. Blank bodies are valid unfinished drafts. The image selector accepts only existing same-site assets with the platform's local `/uploads/service-ID/filename` image path; no remote image URLs, path traversal or visitor-controlled links. Search title/description fall back to title/summary in preview. No uniqueness/public URL allocation is promised before a targeted publisher exists.

An owned transaction covers article/revision/audit writes. The exact seven-table profile includes websites, services, plans and website_assets so ownership/eligibility/media locks are transactional too. MySQL requires InnoDB; SQLite supports synthetic fixtures. Ambient transactions and unsupported drivers fail closed. There is no automatic retry after uncertain commit or rollback. No schema is applied live by this source work.

## Targeted publication remains separate

The existing BuilderService publishWebsite publishes all page drafts and updates database state before renderPublishedSite writes output. It is not safe to reuse for an individual article. A future publisher must snapshot only the selected article revision plus already-published article/index inputs, render to a separate staged artifact, verify output before activation, and record the exact activated revision only after successful output replacement. A failed output write must preserve prior public files and publication metadata. Hosting adapter/output atomicity and reconciliation of an uncertain activation need separate acceptance; this draft adds no fake publish button.

## Acceptance

Fixture tests exercise immutable revisions, optimistic conflict, foreign/revoked ownership, malformed fields, same-site assets, audit-trigger rollback, ambient-transaction preservation and pagination across 53 articles without writes. Controller and escaped-view acceptance are reported separately. No local MySQL execution, browser keyboard/mobile test, live hosting output, or provider acceptance is implied by SQLite results.

Human/browser checklist (unrun): start at Articles; create title-only draft; add paragraphs and photo; save then open saved preview; compare two tabs after a conflict without losing edits; recover from a failed save; use keyboard and 200% zoom; understand private/not-published status and that preview excludes unsaved changes.

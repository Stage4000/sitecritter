# Private article drafts

The article workspace includes a list of saved drafts, a title-first editor,
immutable versions and a private preview. Saving a draft or its layout keeps
the changes in the website workspace.

Every read and write rechecks the current service/customer relationship and existing BuilderEnrollmentPolicy. Saves repeat that check under a database lock, validate a same-website image and use optimistic revision matching. A stale editor cannot silently overwrite a newer revision. Earlier JSON snapshots are retained. The initial PR31 workspace listed timestamps; the subsequent saved-version workflow now provides read-only review and explicit restoration as a new private draft (see blog-saved-versions.md). The current revision counter selects the exact immutable snapshot, avoiding a foreign revision pointer.

Input is UTF-8 plain text, with bounded field lengths and an ASCII lowercase URL slug. HTML remains text in previews. A blank slug is generated from the title; a title with no ASCII letters/numbers requires an explicit slug. Blank bodies are valid unfinished drafts. The image selector accepts only existing same-site assets with the platform's local `/uploads/service-ID/filename` image path; no remote image URLs, path traversal or visitor-controlled links. Search title/description fall back to title/summary in preview. No uniqueness/public URL allocation is promised before a targeted publisher exists.

After a conflict, an invalid draft version, or a save whose result cannot be
confirmed, the editor keeps the submitted text on the page. A recovery link
opens the latest saved draft or the article list in a new tab so the writer can
compare and copy their changes. The recovery page cannot submit another save.
Validation errors with a known draft version still allow corrections and retry.

## Private article layouts

Open **Edit website → Blog layout** to choose a single-column reading layout or
a photo feature layout. The feature layout places a saved photo beside the
headline on wider screens and stacks them on phones. Author and topic can be
hidden in either layout. Save the layout, then follow the preview link to see it
with the site's most recent saved draft. Any saved article's preview also links
back to the design page.

**Preview article list** shows the site's saved draft titles and summaries in
the current layout. Reading uses one column. Photo feature uses two columns
on wider screens. The author and topic choice applies to the list as well.
Open a title to preview the corresponding saved draft. Older drafts are
available through the preview's pagination links.

**Preview topic archive** uses the same saved layout and website accent. Open
it from a saved article or from Blog layout when the most recent draft has a
topic. Visible topics in the article and list previews also open their
archives. The archive filters this website’s current saved drafts by the
exact topic before paginating. Capitalization, accents and punctuation are
significant. When a draft changes topic, it appears in its new archive after
save. An unused topic shows an empty archive.

In **Articles**, choose the topic on any saved draft or enter the exact topic
and choose **Filter drafts**. Open a filtered draft by its title to edit it. The topic
stays selected while paging through older drafts. **Clear topic** returns to
the full list.

Topics remain labels in saved drafts. The private preview links use the exact
label within the website’s workspace and have no public category identity or
public URL. Published archives require their own routing and authoritative
published article and theme snapshots.

Existing sites start in the reading layout. Layout saves create immutable site
revisions and use the revision shown in the editor to reject stale changes.
Layout revisions and audit records are written in one transaction. The layout
save leaves saved article revisions, page settings, published files and
publication state untouched. A website without a saved article links to the
article editor.

An owned transaction covers article/revision/audit writes. The exact seven-table profile includes websites, services, plans and website_assets so ownership/eligibility/media locks are transactional too. MySQL requires InnoDB; SQLite supports synthetic fixtures. Ambient transactions and unsupported drivers fail closed. There is no automatic retry after uncertain commit or rollback. No schema is applied live by this source work.
Layout writes use the same checks and also verify the layout revision table.

## Checks for a saved draft

In **Preview saved draft**, open **Checks for this saved draft** to review the
displayed revision. The preview flags a missing body, reserved article web
addresses, and existing Builder pages at the proposed Blog address or below
it. It links back to the corresponding editor to review each issue. A stored
page address outside the canonical format or an unavailable path check is
reported for review. A clear result means only those checks passed. Current
hosting files and live publication authority need separate checks.

## Targeted publication remains separate

The existing BuilderService publishWebsite publishes all page drafts and updates database state before renderPublishedSite writes output. It is not safe to reuse for an individual article. A future publisher must snapshot only the selected article revision plus already-published article/index inputs, render to a separate staged artifact, verify output before activation, and record the exact activated revision only after successful output replacement. A failed output write must preserve prior public files and publication metadata. Hosting adapter/output atomicity and reconciliation of an uncertain activation need separate acceptance; this draft adds no fake publish button.

## Acceptance

Fixture tests exercise immutable revisions, optimistic conflict, foreign/revoked ownership, malformed fields, same-site assets, audit-trigger rollback, ambient-transaction preservation and pagination across 53 articles without writes. Controller and escaped-view acceptance are reported separately. The draft recovery views generated by the controller were checked in Chromium at 390 px and 1440 px. On conflict and an unconfirmed new save, Enter left the retained edits in place and the recovery link opened the saved state in a new tab. A validation error still allowed a corrected submission. These pages used disposable sample data and intercepted responses.

Human/browser checklist (unrun): start at Articles; create title-only draft; add paragraphs and photo; save then open saved preview; compare two tabs after a conflict without losing edits; recover from a failed save; use keyboard and 200% zoom; understand private/not-published status and that preview excludes unsaved changes.

### Browser history recovery

When browser history restores edited fields after a save submission, the editor
restores its leave-page warning and explains that the restored edits may differ
from the saved draft. Open the saved draft in a new tab to compare before saving
again; the original revision still governs the next save. This does not save
edits to browser storage, confirm the previous save, or retry a write. A fresh,
unchanged editor retains its normal saved-state message. Leave warnings require
JavaScript and the browser's own confirmation support.

Automated history tests use the actual editor template and script with a local
HTTP fixture, a synthetic save acknowledgement and real Chromium history and
leave dialogs. They verify restored text on phone/desktop with history caching
enabled/disabled. Server conflict/failure and website authorization remain
covered by the existing focused PHP tests. These tests do not constitute novice
or assistive-technology acceptance.

# Organize saved article topics

Open **Organize article topics** from saved drafts, or use the editor's new-tab
link while keeping unsaved text in its original tab. The directory counts the
current saved revision of each owned website's drafts, including drafts on
older pages. Published releases and historical draft labels are not counted.

Topic spelling, capitalization and accents remain significant. The directory
pages 50 exact labels at a time. The draft list separately pages 25 articles,
with exact-topic, unclassified and literal title-search controls. Changing a
topic filter starts its newest article page; changing directory pages retains
the article filter. Suggestions use the visible directory page, and the owner
can enter another exact label. Empty states provide clear navigation back.

To organize drafts:

1. Choose up to 20 saved drafts on the current page.
2. Choose an existing or new exact topic. To remove topics, select that explicit
   option and leave the new-topic field empty.
3. Review every old/new label and saved version, plus any private time plans
   and pending release approvals that will lose eligibility.
4. Confirm the changes and their planning effects in the separate form.

Every changed article receives an immutable new saved revision. Other saved
fields, media choices and earlier revisions are retained. A selected draft
already using the target topic blocks the whole review; it is not silently
skipped. Topic input is bounded to 80 UTF-8 bytes. Oversized text is retained
for explicit correction. These forms work without JavaScript.

Active private time plans are cancelled with an optimistic plan-version
increment. Their original local time and named timezone stay recorded for
later individual review. Pending approvals become `needs_review`. These
changes, the new draft revisions and all audits commit together. The workflow
does not select a release, rewrite public files, alter an existing selected
release or create a new publication capability.

Confirmation refreshes account identity and CSRF, locks current actor/site,
selected articles, plans, recorded approvals and media, then recomputes the
review digest. The digest binds exact source JSON bytes, revisions, destination
and planning state; it identifies the reviewed proposal and does not replace
authentication. Stale drafts, changed plans/approvals, missing photos or lost
authority refuse the entire batch. A late second-article or final-audit failure
rolls back every revision, plan and approval. Uncertain outcomes disable actions
and offer a fresh copy in a new tab; the application never retries them itself.

Focused PHP checks cover bounded navigation, exact counts, immutable copies,
metadata retention, scoping, no-ops, stale sources, revocation and HTTP recovery.
Native Chromium scenarios cover phone/desktop, light/dark, no-JavaScript
beginner authoring, exact directory paging, clearing topics, authority changes,
rollback recovery, keyboard focus and enlarged text. Browser redirects use the
existing synthetic refresh adapter; actual HTTP statuses and locations are
asserted separately through the real PHP controllers.

The explicit disposable MariaDB suite applies migrations, exercises native
JSON projection and real checked publication, proves an unchanged worker can
publish, then proves captured/revived old workers cannot publish after a topic
change. Two independent processes confirming the same review produce one whole
winner and one stale refusal. The fixture creates/drops only its random test
database and uses no providers or live customer data.

Human novice and assistive-technology acceptance, production enrollment,
deployment and broad publication/launch gates remain open. Owner and Dot retain
GitHub review and CI ownership.

# Magazine Blog layout

In **Edit website → Blog layout**, choose **Magazine** and **Save layout**. The
article list and topic archives give the first card extra space, with the
remaining cards in a two-column grid on wider screens. An owned cover photo
sits beside the lead copy when space permits. Single articles have a wider
photo, centered headline and bounded reading column. Phones use one column;
long text and 200% text enlargement reflow without horizontal page scrolling.
Photos retain their content through `object-fit: contain`.

The first card follows the existing list order. Authenticated previews show
current saved drafts, newest-created first, with existing 25-draft paging;
checked releases keep their existing stable article-ID order and contain only
selected published copies. Magazine changes presentation, not editorial order,
publication eligibility or visibility. Topic filters and author/topic visibility
keep their existing behavior. Missing or unavailable cover references produce
no substitute image. Covers use only the selected website's safe asset paths
and its authored image descriptions; original filenames and library metadata
are not substituted.

Saving is explicit. Native forms work without JavaScript. The existing enhanced
save confirms a scoped canonical receipt and retains later choices while a save
is pending. Stale or uncertain saves pause and keep the original choices for
comparison; recovery names a saved Magazine layout accurately. Author/topic
visibility stays independent. The existing immutable layout ledger stores the
new fixed token without a schema change.

A later checked-release review captures the saved Magazine choice and renders
the index, topic archives and article pages from the same approved snapshots.
Only that explicit existing selection changes served release bytes. Saving a
different layout later does not rewrite the selected release. Reverting to a
Reading/Photo feature layout uses the same review flow. Existing authority,
revision, image, Builder binding, stale-review and publication fences remain.
New Magazine geometry is included only in Magazine artifacts; the prior layout
outputs remain byte-for-byte compatible for the tested plain/structured cases.

Verification includes routed SQLite controller/service and actual checked-release
selection, canonical receipts and repeat/stale decisions, owned cover projection,
immutable selected bytes, and the existing layout/release regressions. Registered
Chromium journeys save Magazine, follow private list/article previews, select two
checked fixture releases, and inspect the exact resulting index/archive/article
files and photos off-network at 320px dark without JavaScript and 1440px light
with enhancement. They also check keyboard navigation, 200% text, lead/grid
geometry and later-layout immutability. Screenshots are synthetic fixtures;
human novice, assistive-tech, physical-device and actual-host acceptance remain
separate.

The existing disposable MariaDB workflow fixture additionally checks Magazine
receipts, repeat behavior, a second connection, private preparation, explicit
fixture selection, checked bytes and exact rollback to the original Blog release,
with unchanged Builder release and jobs. Native checks run only in
hosted disposable CI; no local service is started. No provider, permission,
schema, listener, live website or deployment change is introduced. SiteCritter
mascot artwork is not added to customer-owned published pages.

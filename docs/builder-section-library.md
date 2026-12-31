# My sections

Customers can save a named copy of one block from a saved public Builder page,
then insert that copy into another page on the same website. This complements
whole-page duplication. It does not create a linked component or synchronize
later edits.

## Customer flow

Open **My sections** in Builder tools on the website overview. In a saved
public page, select a block and open **Block settings → Save to My sections**.
A separate tab reviews the saved block at that position. If the page has changed,
review its current blocks and select one again. The editor stays open.
Unsaved edits must be saved to the draft before using this shortcut.

The library also has a **Save a section** action. Choose a saved page, pick a
block, review its preview and confirm. Both paths read the stored revision.
Editing the page locally never changes what the server can capture. Legacy
pages explain why they must first be saved with the block editor. Members-only
pages cannot supply public reusable sections. The picker reads up to 25 saved
page summaries at once and inspects one revision at a time, up to 6 MiB per
revision. A page above that limit is marked unavailable without blocking the
other page choices; nothing is changed.

Search matches the library name, original page title, block type and saved
heading. The same literal search works across result pages. Card illustrations
identify a block type. **Quick preview** opens the actual saved section in the
current site theme. Move between results with **Previous** and **Next**. On larger
screens **Phone width** switches the same preview to 390 pixels. **Close** or
Escape returns focus to the last section inspected. The list loads no preview
documents or authored images until requested. Sections with externally hosted
images offer a separate preview link so the owner decides whether to contact
another site.

## Place a saved copy

Use **Choose a page** on the save receipt, the library card or the detail
screen. Search saved pages by title or start a blank page. Each result
shows the page address and, where available, the number of blocks. The list
checks up to 25 revisions at a time, each within the editor's 256 KiB submission
limit. Legacy, restricted, unverified and full pages explain why placement is
unavailable. A page with a form cannot take another one.

The editor opens the selected copy in context. On Preview, move the insertion
point up or down. On a phone, **Review & add** opens the order and position
controls. Only **Add** changes the editor. Undo and Redo apply to the whole
selection. Check the page before saving the draft and reviewing a release.
The preview and both reads of the selected version are private. They never
select a release. A change in the source library entry or the destination
revision means the owner must review the latest version again.

The recent-page links still open the editor without proposing a copy. If the
destination is already open, keep unsaved work in that tab and use **Add block
→ My sections** there. Without JavaScript, page search and page links still
work. Interactive placement requires the enhanced editor.

Choose a library entry to insert an independent copy into the current stack.
Normal **Save → Preview → Publish** remains necessary. Refused insertion retains
the draft and choice, including the 30-block limit, one contact-form limit and
protected-page restrictions. Native pages support capture, preview, search,
rename, confirmed deletion and historical operation receipts without JavaScript.
Help is optional; direct library and operation links remain available. Existing
private Builder scene artwork is reused; public customer content gets no mascot.

Deletion only removes the library entry. Previously inserted copies, saved page
revisions and published releases remain unchanged. Missing managed images prevent
preview/insertion but leave rename and deletion available. A website has at most
200 entries, with bounded 25-item search/paging and 100-character names.

## Boundaries and recovery

Every operation checks the current customer, actor, role, service, Builder
enrollment and website. Staff, mixed staff/customer roles, support-session markers
and account switching cannot use this customer library. Captures bind the current
saved page revision, block position and canonical SHA-256 digest. Managed images
must still belong to the current website and exist in its upload directory;
absolute platform upload URLs use the configured top-level `url`. Allowed external
HTTPS references retain existing Builder policy and cause no server-side fetch.

Previews use the real Builder renderer and current site theme, with scripts/forms
disabled and private no-store responses. They are independent of fictional starter
template previews. This branch includes the identical shared-renderer CSS fixes
already tested in #486: authored card actions, explicit tones, focus and narrow
process reflow. A new actual library-preview test records the prior phone/200%
failure before the fix. The shared cache-token assertion also overlaps #487;
other overlaps are additive route, CI and screenshot/asset registrations.

Capture, rename and delete atomically write the entry, audit event and durable
operation receipt. Native transactions pin all participating tables to InnoDB,
lock current authority before source/entry/media and reject ambient transactions.
An exact successful replay returns its original account/actor-bound receipt.
Changed payloads, stale revisions and unknown commit outcomes cannot silently
overwrite or rebase. Recovery retains the original name, source/revision, digest
and operation key; a separate receipt/current-state comparison does not mutate
the original review. Reads never create library rows, receipts, jobs or releases.

Captured public-business content follows a legitimate website ownership transfer,
like saved Builder pages. Former owners lose access. Operation receipts remain
bound to the original customer, actor and service and do not transfer.

Migration `090_builder_section_library.sql` adds the library and operation tables.
No existing application-data migration is required by this source work. **Unused
library entries are not included in current backup/export formats.** Inserted
copies saved into pages retain those pages' existing backup behavior. Do not
present the library as a separate disaster-recovery system.

The private JSON reference download reads one verified library entry at a time.
It returns a complete document of at most 6 MiB, including all punctuation, or
an error with no attachment. It does not export rendered HTML, whole sites,
account metadata or operation receipts.

## Reproducible verification

Off-network SQLite and routed browser fixtures create only disposable synthetic
data and uploads:

```sh
php bin/test.php
php bin/lint.php
node --test tests/Browser/BuilderSectionLibraryTest.mjs
```

Browser runs require the repository's existing Playwright/Chromium and local
Bootstrap CSS environment variables. New tests cover the author/capture/dirty
insert/save/preview/checked-publication lifecycle, native recovery, tenant/media
denials, support markers and authored preview reflow. Existing authoring and
inline-draft assertions are retained. Screenshot inventory includes every new GET
and PHP view; HTML preflight is distinct from inspected PNG/browser evidence.

`tests/Integration/BuilderSectionLibraryTransactionTest.php` supplies 14 native
groups, including actual two-process competitors, current authority/source locks,
receipt isolation, audit/commit faults, capacity and MyISAM refusal. It refuses
absent explicit fixture DSNs. Run it only in the existing disposable GitHub
MariaDB 11.4/11.8 Backend profiles; do not start a native database on sc-dev.
Native source/syntax checks alone are not native execution proof. Human novice
and assistive-technology acceptance, live service activation and deployment are
separate gates.

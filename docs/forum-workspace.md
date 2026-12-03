# Forum workspace

From a builder-enrolled website, choose **Forum** in the website navigation.
The category list belongs to that website. **Add category** opens a form for a
name and optional explanation. **Save category** returns to the list. **Edit
category** opens the saved category and its archive or restore action. Archiving
retains the category and description. Names are unique per website, including
archived categories, and are compared without case distinctions.

Every query uses the signed-in customer, selected service and current builder
enrollment. An edit or status change checks the category revision in the same
database statement as the change. If another tab saved a different version, the
form keeps the submitted text and opens a fresh copy for comparison. Visitor
routes and rendering remain future work.

## Private threads

From **Forum**, open **All threads** or use **View threads** on a category. Start
a thread in an active category and save a title and opening message. An operator
can then read the saved message, edit it, lock or unlock the thread, or move it to
another active category. Archive a category to keep its threads readable while
stopping new or edited threads there. Move an archived category's thread to an
active category to resume editing. Moving preserves the message and lock status.

Each write checks the current customer, website enrollment and category revision.
Editing, locking and moving check the thread revision too. Moves check the target
category is current, active and on the same website. Replaying a new-thread form
cannot create a second copy. Opening messages render as escaped plain text.

## Owner reports

Open a thread and choose **Report thread** to save a private issue with a reason.
**Owner reports** in the Forum lists open and resolved reports for that website.
Review the report and follow its thread link to inspect or lock the thread. Resolve
or reopen the report with a decision reason. Each action keeps the prior decisions,
the actor, and the time. The history records the report decision separately from
the thread's lock state.

The report records the version of the thread it describes. The queue remains
available for threads in archived categories. A change to the thread, category,
or another report decision invalidates a stale form and preserves the entered note
for review. The current customer account, role and website enrollment govern
access. The operation is for owners, with member submissions and site moderator
permissions still to implement.

## Member and moderation workflows to implement

- Add member replies, author and activity filters, and separate site moderator
  permissions to the thread workspace. A locked thread stays readable to members
  who already have access and closes to new replies. A moderator sees the thread
  and the effect of the change before confirming it.
- **Members** lists memberships of the selected website. An operator opens a
  member to review their status and site role, resend an invitation, adjust site
  permissions, or revoke access. Revocation applies to that website and keeps
  moderation history. Members from separate websites are never selected by a
  bare account ID.
- **Reports** opens the selected website’s open reports with a reason, affected
  content and handling state. An active member can report a thread or reply for
  spam, harassment or another issue. Show the reporter a receipt and keep the
  report details private to the site’s moderators and owner. A moderator can
  dismiss a report, lock a thread or hide a reply while retaining the evidence.
  The report remains open until a moderator records a dismissal or action.

| Role in this website | Access |
| --- | --- |
| Owner | Manage categories, memberships and moderators. Review reports and make moderation changes. |
| Moderator | Review reports, lock or unlock threads, and hide or restore replies. Membership and role changes stay with the owner. |
| Active member | Read allowed categories, participate in unlocked threads and submit reports. |
| Visitor or revoked member | Private categories, drafts, reports and member details are unavailable. |

For a moderation action, show the affected content, the requested change, and
what members will see afterward. The operator enters a reason and chooses an
action-specific confirmation or cancels. The write verifies the moderator’s
current role, website and content revision. On a stale request, keep the report
open, show the current state and let the operator review it again. The recorded
decision keeps the actor, time, reason and prior visibility state.

Theme inheritance, visitor access, member roles, reports, moderation, retention
and browser and human workflow acceptance remain open.

## Category component contract (private workspace)

The category index now uses `ForumCategoryRenderer` and the `category-v1` CSS
hook. This is a presentation function, not an authorization boundary: pass only
categories already returned by the selected website's private workspace query.
It emits one list item, escapes names and plain-text descriptions, preserves
input order, and constructs only existing service-scoped control-panel links.
The same input produces the same bytes; there are no timestamps, random IDs,
queries, scripts or writes. Active and archived states have explicit text.

Styles inherit the surrounding font and the builder's `--accent` token through
`--forum-accent`, falling back to the standard site accent. Accent is decorative;
reading colors, link colors and focus colors remain paired with a white surface.
The private category and thread lists now load only the saved decorative accent
(see below). There are no theme controls in daily operations.
Cards wrap long text and actions, with 44px minimum link targets and visible
keyboard focus. Existing save forms and saved-state messages are unchanged.
There is no new preview or publication action.

This contract covers category cards only. Member components, broader saved
site-theme binding, public rendering and human acceptance with assistive technology
remain open. It creates no visitor route, member permission, migration or
deployment capability.

### Automated browser acceptance

`tests/Browser/render-forum-fixtures.php DIR` renders the actual private index
and app stylesheet with synthetic categories, long names, archived state and
script-shaped plain text. `FORUM_TEST_HTML_DIR=DIR node --test tests/Browser/ForumCategoryTest.mjs` runs Chromium acceptance (use
`PLAYWRIGHT_MODULE` and `CHROMIUM_BIN` as in CI when needed).

The checks cover 320px, 768px and 1280px viewports, no horizontal page overflow,
44px action targets, inherited white/black/magenta decorative accents with stable
reading colors, escaped content without executable elements, visible keyboard
focus on every card action, and two keyboard navigation/return cycles. Requests
are intercepted synthetic GET responses; these browser fixtures do not claim to
exercise server authorization. `ForumWorkspaceTest.php` separately exercises the
actual route/service scope, CSRF, foreign websites, revoked access and stale
writes. Both layers are necessary. Screen-reader and human visual acceptance,
including integration with saved site themes, remain open.

## Thread card contract (private workspace)

The private thread list uses `ForumThreadRenderer` with the `thread-v1` hook.
It accepts only already-scoped saved thread/category data, returns one stable list
item and performs no queries or writes. Titles and category names are escaped plain
text. Its links open the saved thread or its category inside the selected service;
lock and archived-category states are explicit text. An archived thread remains
readable, with guidance to move it to an active category before editing.

Thread cards share the category card's font and decorative `--accent` inheritance,
paired reading colors, wrapping, 44px minimum link targets and visible focus.
The private lists bind the saved decorative accent; other theme properties, public
rendering, replies, member/moderator roles and member cards remain future work.
The builder controls appearance/layout and the panel controls daily discussion
operations. This presentation slice adds no preview, save or publication action;
the existing saved-message, conflict and new-tab comparison states remain intact.

`ForumThreadTest.mjs` drives actual private routes/controllers/views with a
persistent disposable SQLite fixture (`forum-thread-workflow-fixture.php`). Run
with `PHP_BINARY`, `FORMS_BOOTSTRAP_CSS`, `PLAYWRIGHT_MODULE` and `CHROMIUM_BIN` as
in the other routed browser tests. It checks empty-to-created thread flow,
escaped long titles/messages, repeated keyboard navigation, immutable create-key
replay, stale editor retention, lock/archive display, tenant and revoked-writer
denial, and pale/dark/decorative accents at 320px, 768px and 1280px. HTTP is
intercepted; verified controller redirects use fresh local navigation. No real
host, publication or provider is contacted. Optional `FORUM_SCREENSHOT_DIR` saves
synthetic PNGs to an existing directory. Automated browser checks do not establish
human novice, screen-reader, cross-browser or physical-device acceptance.

## Saved accent on private lists

Category and thread lists read the selected website's saved Builder accent through
its existing customer/service/enrollment-scoped query. Only a validated three- or
six-digit hex color is projected to `--accent`; raw theme JSON and other settings
are never passed to these views. Missing, malformed or unsafe values use the
standard blue accent. Reading, link and focus colors remain paired with their
fixed surfaces even for black, white or vivid accents. Changes appear on the next
list request; no discussion write, publication or cache invalidation is required.

Use Builder to edit design. Forum remains the daily discussion workspace and
adds no theme form or save action. This binds only decorative list-card accents,
not typography, backgrounds, member roles or public Forum rendering. Existing
Paid Access member records do not establish Forum membership or moderator roles;
those need a separate reviewed workflow and data contract.

The routed Chromium suite tests saved colors in disposable SQLite (not DOM-only
style injection), category→thread navigation, repeated/Back navigation, distinct
website accents, corrupt and injection-shaped values, and recovery to a later
valid accent at390/1280px. The existing three thread journeys retain stale/replay,
tenant/current-writer, lock/archive and keyboard coverage. Theme fixtures do not
mutate discussion rows or contact a provider. Unit tests separately exercise
customer isolation and ensure unrelated theme details stay out of view context.
Human novice, screen-reader, physical-device, cross-browser and actual-host
acceptance remain unrun. No migration or production activation is introduced.

## Private owner replies

Open a saved thread and choose **Private replies**. Read its opening message and
saved replies, enter a follow-up and choose **Save reply**. The confirmation says
that the reply was saved and nothing was published. Replies are append-only,
newest first, with older/newest navigation and the recorded time. Each stored
reply retains its current owner actor and the thread/category revisions it used.
There is no reply edit, delete, member invitation or public participation action.

This uses the existing private owner/customer role, selected service, website
and enrollment contracts. Every insert rechecks the active actor and current
customer role inside its own transaction. Reply storage must be transactional.
The insert pins thread and category revisions and refuses locked threads and
archived categories; saved replies remain readable. A used form key cannot add
a duplicate. Moving/editing/locking a thread or changing its category can make
an old reply form stale without deleting its text.

Invalid text stays editable. A stale request, expired session or unconfirmed
storage failure retains the text and pauses saving. **Open a fresh copy in a new
tab** lets the owner compare saved messages while keeping the rejected text in
the original tab. **Back to thread** returns to the saved thread. Unsaved/retained
reply text gets a browser leave warning when JavaScript and browser support are
available; there is no local storage, offline save or automatic retry guarantee.
On loss of current write permission the existing unavailable response is used.

Source migration `044_forum_private_replies.sql` adds only private reply storage.
It has been exercised in disposable SQLite and real MariaDB fixtures, including
repeat migration, storage failure/rollback, foreign-key cleanup and refusal of a
nontransactional reply table. No production migration has been run. Missing
reply storage returns a recoverable unavailable page with a path back to the
existing thread, without attempting a reply write or automatic schema repair.
Migration043 write pause,032/042 recovery, verified backup and deployment gates
still apply; this source migration does not authorize bypassing any of them.

`ForumReplyTest.mjs` exercises actual private routes/services/views with synthetic
identity and disposable SQLite at390/1280px. It covers saved/escaped messages,
duplicate forms, invalid correction, stale/lock/archive states, deliberate
navigation/Back, keyboard leave cancellation, fresh-tab comparison and recovery
from a storage failure, tenant/member/revoked-writer denial and readable wrapping.
PHP tests also cover all current-actor changes, enrollment, pagination and missing
schema. The migrated MariaDB integration tests cover the new storage and engine
fence. Member runtime permissions/replies, member-role moderation, broader member
components, public Forum activation and human novice/assistive/device/cross-browser
and actual-host acceptance remain unfinished.

## Owner review of reply visibility

From **Private replies**, choose **Review reply visibility**. The owner sees the
saved message, its current Visible/Hidden state and the effect of the requested
action. Enter a decision reason and choose **Hide reply** or **Restore reply**,
or cancel. Hiding removes the text from reply-list data and HTML; it does not
delete the original. The owner-only review page retains that evidence. Restoring
shows it in the private list again. This does not resolve thread reports, grant
member access or activate public rendering.

Each decision is appended with the current actor, reason, time, visibility state
and thread/category revisions. The current owner and selected website/enrollment
are checked inside a transaction, including transactional reply/decision storage.
A replay, competing decision or stale thread/category version cannot overwrite
a newer decision. Owners can review locked threads and archived categories;
those states still prevent adding replies, while moderation remains available.
History is newest first, with paging; actor deletion retains the decision record.

Invalid reasons stay editable. Stale, expired-session and unconfirmed-storage
responses retain the submitted reason, pause confirmation and offer a fresh copy
in a new tab for comparison. The leave warning also protects decision reasons.
Missing storage fails closed with links back to private replies and the saved
thread, without automatic repair. There is no automatic retry or offline save.

Source migration045 adds the decision ledger after044. Neither production
migration has been run. Reply-list reads require the decision ledger so missing
moderation state is not silently treated as visible. Existing migration043 write
pause,044 production gate,032/042 recovery, verified backup and release safeguards
remain. Disposable SQLite and real migrated-MariaDB tests exercise tenant and
current-role/enrollment denial, stale/replayed decisions, history, preserved text,
rollback and nontransactional storage refusal. The 390/1280px routed browser
journeys cover explicit confirmation, cancel/Back, hidden-list redaction, fresh-tab
recovery, keyboard focus, wrapping and revoked-writer/member denial.

This increment uses the existing owner authority only. Forum member identity,
site moderator runtime roles, member-management components, reply reporting,
public participation and human novice/assistive/device/cross-browser/actual-host
acceptance remain separate unfinished work. No Paid Access member is implicitly
granted a Forum role, and no provider, host or public activation is added.

## Local private reply preview

With JavaScript enabled, **Preview reply** shows the current text exactly as plain
text before saving. It focuses the preview heading; **Return to reply** focuses
the editable draft without changing it. Editing invalidates the old snapshot.
Preview never sends a request, stores text, confirms a save or publishes anything.
It is also available for retained text after a failed/stale write, without enabling
paused saving. Existing leave warnings remain active. Without JavaScript the
preview controls stay hidden and the normal server-backed save remains available.

The routed browser acceptance covers repeated keyboard preview/edit cycles,
long unbroken and script-shaped text at390/1280px, focus and wrapping, zero preview
requests, recovery after storage failure, and saving without JavaScript. Existing
current-actor/tenant/replay/lock checks still apply to every actual save. This adds
no member identity, role, schema or public access contract. Forum membership and
moderator identity still require a separately reviewed design; Paid Access member
records are not implicitly Forum members. Human novice/assistive/device/cross-browser
and actual-host acceptance, plus existing migration/recovery/release gates, remain.

## Thread edit navigation protection

The private thread editor now shows its unsaved state for title/message edits.
With JavaScript and browser support, leaving the page warns before discarding
those edits. Canceling keeps the form and keyboard navigation on the same page.
A separate Lock/Unlock action asks for confirmation **before** sending its POST
when edits would be discarded; it does not implicitly save them. Saving the
editor itself proceeds normally, with existing revision/current-authority checks.
Failed/stale text stays protected while the owner opens a fresh comparison tab.
Back/forward restored field values are checked again when a page is shown.

This is a local navigation warning, not local storage, offline recovery, an
undo ledger or a guarantee against closing/crashing a browser. Without JavaScript,
normal server saving and retained error responses remain available, but these
warnings are unavailable. The routed390/1280px journeys exercise repeated canceled
navigation, cancellation before a Lock POST, explicit discard/Lock, intentional
save, stale comparison and tenant/revoked-writer denial. Phone/desktop rendered
states are inspected separately from unrun human novice/assistive/device/browser
acceptance. No member identity, permission, schema, public route or production
activation is introduced; all existing migration/recovery/release gates remain.

## Category and report edit navigation protection

Category name/description edits and private report/decision notes now show an
explicit unsaved state. With JavaScript/browser support, leaving warns before
discarding text. Cancel retains it. Category Archive/Restore asks before its
separate POST when edits would be discarded; confirming does not silently save
those edits. The intended Save category/Save report/Resolve/Reopen submission
still uses the existing server checks and needs no extra leave confirmation.

Stale category fields and readonly submitted report notes retain protection while
a fresh comparison tab opens. History-restored fields are checked on pageshow.
Without JavaScript, ordinary server saving and existing retained error screens
remain available; navigation warnings are unavailable. This is no offline store,
automatic retry or guarantee against browser closure/crash.

Routed390/1280px browser journeys cover repeated canceled departure, canceled and
confirmed Archive before POST, intentional saves, stale comparison and retained
readonly notes, deliberate departure and tenant/role denial. A no-JavaScript
journey saves a category, reports a thread and resolves it. Existing thread/reply
safeguards, source044/045 and production/recovery/release gates are unchanged.
Human novice/AT/device/cross-browser/actual-host, member/runtime-role and public
Forum acceptance remain incomplete.

## Private appearance preview

From Forum, choose **Preview appearance**. The authenticated page shows fixed sample
index/category/thread presentations using the existing card renderers and the
selected website's saved decorative accent. Reading colors stay paired; font and
layout follow the shared workspace. Black/white/unsafe accents retain readable
content through the existing validated-token/fallback contract. Other raw theme
settings are not projected.

No discussion, hidden reply, report or member data is rendered. Sample component
links use local anchors, even if their sample IDs collide with real records.
**Edit design in Builder (new tab)** hands off to the existing selected-site Builder;
**Manage community** and **Close preview** return to the private daily workspace.
This adds no appearance editing form, publication, membership/moderator grant,
public route or write action. It is a sample appearance check, not a public Forum
simulation. Broader typography/background inheritance and member cards remain open.

Native links work without JavaScript, including sample navigation and browser
Back/Forward. Routed390/1280px and no-JavaScript checks cover repeated navigation,
Close/return, interrupted load/retry, separate-site accents, current-role/tenant
denial, and unchanged discussion rows. Unit checks seed hidden moderation evidence
and confirm it cannot enter this view. Builder handoff URLs are checked; actual
Builder theme-edit/save roundtrips and human novice/AT/device/cross-browser/host
acceptance remain unrun for this increment. Existing migration043 pause,source044/045,
032/042 backup/recovery and release gates remain unchanged.

## Triage threads by lock status

The private thread list can show all lock states, only unlocked threads, or
only locked threads. The filter combines with title search and the selected
category before pagination. Category links keep the applied search and lock
state while returning to the newest results in that category.

Opening a thread from filtered results offers **Back to thread results** with
the same category, title, lock state and older-page position. Clear search and
Clear lock filter work separately and reset pagination. Lock status describes
the saved thread flag; an archived category remains read-only independently.
Invalid lock filters show a correction message and no thread results until the
filter is corrected. These read-only controls never lock/unlock a discussion.

Focused routed PHP and browser checks cover combined filters, paging, return
context, malformed query values, empty results, same-site access and unchanged
saved discussion data. Human, screen-reader, physical-device and public Forum
acceptance remain separate gates.

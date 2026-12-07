# Editorial planner and authoring limits

The editorial planner is a private planning workspace for enrolled, owned
Builder websites. Open **Editorial planner** from saved articles, an article
editor, or its saved preview. The editor link opens a separate tab so the
original form can keep unsaved text.

## Plan a saved draft

1. Choose a month, display timezone, and agenda or calendar view.
2. Choose a day and a saved draft without an active private plan.
3. Review its prefilled 09:00 local time in the existing time-check workflow.
4. Check the time, review the exact UTC result, then explicitly save the plan.
5. Return to the planner using its fixed, same-service navigation link.

The display timezone changes the month boundaries and displayed date/time.
Each plan still displays its original local time, named timezone and UTC
instant. **Go to today** uses the displayed timezone, selects that date, and
resets both page cursors while keeping the view and search filters. Calendar day labels describe the display timezone. A new draft's
initial time uses that timezone; an existing plan's individual time check
uses its original timezone. Nothing saves when opening a date or time check.

Only saved current revisions are shown. Title searches treat `%` and `_` as
literal text. Exact topic matching preserves capitalization, accents and
spelling. The same title and topic filters apply to the draft chooser.
The native filters, links, review and confirmation work without JavaScript.

## Bounds and navigation

- Months run from January 2000 through December 9998.
- Named IANA zones and UTC are accepted; raw numeric offsets are refused.
- The plan page contains at most 100 entries in UTC-instant/article-ID order.
- The calendar represents the current page, with a visible total and a More
  plans link when necessary. It does not imply that every plan is on screen.
- The draft chooser contains at most 25 unplanned or cancelled-plan drafts,
  ordered by descending article ID, with older/newest navigation.
- Plan cursors are canonical, range checked and constrained to the selected
  month in the display timezone. Invalid navigation returns an explicit
  recovery view for the current month in UTC with status 422.
- Time-check return context is validated and reconstructed from a fixed set
  of planner fields. It cannot supply an arbitrary return URL.

## Review a batch move

Select between 1 and 20 eligible future plans and enter a nonzero calendar
day offset between -365 and 365. Review shows each old and proposed local
time, zone, UTC instant, saved article version and plan version. No plan moves
until the separate confirmation checkbox and submit action are accepted.

The offset changes calendar dates while retaining each plan's own local
clock and timezone. It is deliberately not a fixed multiple of 24 hours.
For example, moving a New York plan across a daylight-saving transition can
change its UTC hour while keeping its local 09:00 time.

A missing or repeated local time, past source or destination, cancelled
plan, changed draft, already selected matching release, missing article,
or changed approval blocks the entire move. There is no partial success.
Use the individual time check to resolve a problematic plan first.

Confirmation locks current actor authority, website, selected articles,
plans and recorded approvals. It recomputes the proposal under those locks
using the current clock and compares the review digest. The digest identifies
the exact reviewed change; authentication, CSRF and transactional authority
checks remain independently required. Another tab's edit produces a stale
refusal rather than silently replacing that edit.

Every successful plan increments its existing optimistic plan version.
Matching recorded pending approvals become `needs_review` in the same
transaction, including the per-plan and batch audit records. Previously
captured workers cannot publish the old approval. Existing worker checks
also reject the old plan version if its approval status is revived later.
An audit or second-plan write failure rolls back every plan and approval.

A temporary failure disables batch actions on the returned page. Open the
current planner in a new tab to inspect saved state before trying again.
The application does not automatically replay an uncertain move.

## UTF-8 authoring feedback

The article editor progressively adds byte feedback for bounded text fields
and the article body. The body shows its 50,000-byte budget at all times;
other fields show feedback near their limits. Multi-byte characters count
by UTF-8 bytes, matching server validation. An oversized value remains in
the form for correction and is not submitted by the enhanced editor.

Native form fallback counts submitted CRLF line breaks. Optional fields
inside closed details are revealed before native invalid-field focus.
Existing help references and unrelated custom validation errors are kept.
Canonical save receipts and discarded local edits refresh displayed counts.
Without JavaScript or TextEncoder, server validation remains authoritative.

## Scope and validation

This change does not create candidates, select releases, activate native
delivery, provision providers, or publish files. A private plan is not a
promise of publication. Checked publication retains its existing separate
review, eligibility and deployment gates.

Focused PHP checks cover query boundaries, scoping, paging, HTTP statuses,
authority changes, DST transitions, transactional rollback and old workers.
The real MariaDB suite creates and drops an explicitly authorized disposable
database, applies migrations, exercises native JSON queries and races two
independent confirmation processes. One whole batch wins; the other refuses.

Chromium exercises the routed PHP controllers and saved state, native
no-JavaScript forms, beginner draft-to-plan flow, phone/desktop layouts,
light/dark appearance, keyboard focus and enlarged text. Its fake-origin
transport follows recorded real controller redirects through a deterministic
refresh adapter; PHP tests separately assert the actual 303 and Location.
All browser network routes are synthetic and providers are excluded.

Human novice walkthroughs and assistive-technology review remain open.
These checks do not certify live publication or broad launch readiness.

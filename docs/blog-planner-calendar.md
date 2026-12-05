# Download a private editorial calendar

Open the Editorial planner, apply a month, display timezone, title search and/or
exact topic filter, then choose **Download private calendar (.ics)**. The native
link works without JavaScript. **About calendar downloads** is optional guidance.

The download contains the complete matching month, including later plan pages.
It ignores plan/draft navigation cursors while retaining the applied filters and
cancelled-plan choice. Empty months produce valid empty calendars. At most 1,000
plans are exported; larger or inconsistent results return filter recovery without
a partial attachment. Invalid navigation never downloads a different fallback
month. The ordinary planner remains paginated at 100 entries.

## Calendar semantics and privacy

Each event uses the recorded UTC instant. Its description retains the plan's
original local time and named timezone. Active events are tentative; included
cancelled plans are cancelled. Stale drafts and release approvals needing review
remain explicitly described. There is no invented duration, confirmed-publication
state, alarm, attendee, invitation, remote subscription or external calendar write.

The file contains private article titles and planning metadata, with private and
transparent event markers. It omits article bodies, photos, SEO text and account
details. Treat the downloaded file as private. It is a snapshot; later changes do
not synchronize, and duplicate/import handling depends on the calendar app.
Event identifiers are stable for the same configured application URL, website
and article. The saved plan version supplies the event sequence.

The formatter follows [RFC 5545](https://www.rfc-editor.org/rfc/rfc5545): CRLF content
lines, escaped TEXT values, UTC DATE-TIME values, and 75-octet folding at complete
UTF-8 character boundaries. Formatting failures produce no attachment.
Missing current/planned revisions and inconsistent local/UTC time records also
refuse the file rather than silently omitting or changing an event.

## Authority and verification

Existing planner sign-in, customer, ownership and Builder enrollment checks apply.
Ownership and actor identity are checked again before returning the file. Calendar
reads do not create or change drafts, plans, approvals, audits, jobs or public
bytes. Responses use an attachment filename built from the validated month,
`text/calendar; charset=utf-8`, `private, no-store` and `nosniff`.

`BlogPlannerCalendarTest.php` covers formatter boundaries, injection/folding,
stable identifiers, exact filters, later pages, the 1,000-plan limit, timezone
boundaries, cancellation, malformed state, missing storage and denied actors.
The existing `BlogEditorialPlannerTest.mjs` entry also runs native download cases
from `blog-planner-calendar-cases.mjs`, including phone/dark/enlarged text and
read-only state assertions. Existing planner and batch-move tests remain intact.
The planner browser suite and disposable MariaDB planner/export script are
explicitly included in both existing CI profiles. Local MariaDB execution needs
the repository's separately authorized disposable `MIGRATION_TEST_*` setup;
SQLite or static checks do not substitute for that hosted result.

These are isolated fixture checks. No external calendar import, physical device,
screen reader, live publication or deployment is claimed.

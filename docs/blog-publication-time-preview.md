# Blog publication time preview foundation

The article editor links to a read-only publication-time check in a separate tab.
From a saved draft, the same page can save, replace or cancel a private editorial
plan. A saved plan records a time and the article version reviewed by the owner.
Saving a plan does not schedule or publish an article.

Eligible checked Blog releases can use the saved time after the owner
[reviews and schedules the exact release](blog-checked-releases.md#schedule-a-checked-release).

## Existing state and boundary

The Blog workspace stores immutable article drafts and layout revisions.
Migration 025 has no publication/schedule fields. Migration 049 stores only
editorial plans, tied by foreign key to exact article revisions.
The time-preview helper interprets time. The pure release
renderer is not an authoritative publication-intent loader or an activation
capability. There is no persisted Blog site-timezone setting to infer here.

Do not add a schedule button or reuse whole-site Builder publication on the
strength of this helper. A unique instant means only that a local time has
one interpretation; it does not mean an article is ready or authorized.

## Explicit interpretation

Call BlogPublicationTimePreview::check with a minute-resolution local value
in YYYY-MM-DDTHH:MM format, an explicit IANA timezone identifier (or UTC), and
a DateTimeImmutable reference clock. The helper never reads the browser,
server default timezone or wall clock. It accepts named IANA aliases but
rejects abbreviations such as EST/CET, raw numeric offsets and blank zones.
Callers must identify the intended timezone explicitly; there is no implicit
site default or saved timezone in this increment.

Invalid calendar values or unsupported timezone names raise DomainException.
Successful checks return the unchanged localTime and timezone plus:

- unique: exactly one instant, including its UTC ISO timestamp and exact offset
  in seconds. relativeToNow is past, present or future using the supplied clock.
- ambiguous: all matching UTC instants in chronological order. No instant is
  selected and relativeToNow is null.
- nonexistent: no matching instant. The input is not rolled forward;
  relativeToNow is null.

For example, 2026-11-01T01:30 in America/New_York is ambiguous: it could mean
05:30Z or 06:30Z. The helper does not select the earlier or later occurrence.
2026-03-08T02:30 there does not exist. A caller must retain the entered value,
explain the issue and ask for a different unambiguous time, or implement a
separately reviewed explicit occurrence choice. Never silently adjust the time.

The conversion enumerates actual timezone offsets and round-trips each UTC
candidate to the exact local minute, including zero seconds. This handles
non-hour changes and skipped days. Inputs and UTC output use years 0001–9999;
a conversion outside that calendar is rejected. Results use the runtime's
timezone database, so future rule updates can affect a fresh preview. A
future persisted schedule needs an explicit policy for retaining the selected
instant, timezone and wall time and handling subsequent timezone-rule changes.

Past times are reported by the time check. A plan requires a unique future time
when it is saved. The release review supplies publishing authority through a
separate confirmation. Scheduled selection uses the stored UTC instant.

## Verification and remaining work

Synthetic unit coverage includes malformed dates/zones, leap-day recovery,
explicit UTC, seasonal/fractional offsets, UTC date boundaries, DST gaps and
folds, half-hour transitions, a skipped day, clock equality including subsecond
precision, repeated checks and ambient-timezone independence. No database,
customer records, queue, live clock or filesystem publication is involved.

## Editor workflow

From a new, saved or recovery editor, choose **Check a publication time (new
tab)**. Unsaved article text remains in the original tab, under the existing
leave protection. The check page asks for a date/local time and an explicit
timezone; it never infers or saves a site timezone. **Check time** only sends a
GET to the currently authorized website workspace. Article text is not sent.
Time inputs appear in that tab's URL/history, not in an article revision.

Invalid values remain available for correction. A clock gap explains that the
time does not exist. A repeated time lists both UTC instants but selects
neither; choose an unambiguous time to continue. A unique result shows UTC and
past/present/future, always labelled as a preview. No Schedule or Publish action
is offered. **Cancel time check** clears the check while retaining article
context. Back and repeated checks operate in this tab. Close it or switch to
the original editor to continue writing; save the article there when ready.
The time-check workflow uses native links/forms and does not require JavaScript.
The original editor's existing leave warning still requires JavaScript and
browser confirmation support; the native journey only promises retained fields.

Every request refreshes the user and requires the customer role, then uses the
existing owned Blog workspace/eligibility checks, including the optional saved
article identifier. Revoked access and foreign articles are denied. The check
GET makes no article, plan, audit or queue writes. The optional controller clock exists
for deterministic synthetic fixtures; normal requests use an explicit UTC
reference clock.

Automated controller/view checks cover retained input, repeated validation,
clearing, actual tenant/role denial, escaping and unchanged database writes.
The registered Chromium journeys exercise the actual controller/helper/views
at 390 and 1440px: unsaved original text, gaps/folds, invalid-zone recovery,
repeated checks, Cancel/Back, an interrupted request and retry, keyboard focus,
44px targets, overflow and retained original leave protection. Browser results
must be reported separately from source checks. These fixtures are not human
novice or assistive-technology acceptance.

## Save an editorial plan

Open **Plan a publication time** from a saved draft preview, check a future time,
and confirm the exact UTC result with **Save planned time**. The save rechecks
the current actor and site, the reviewed article and plan versions, and the
UTC result inside the transaction. The stored local minute, named zone and UTC
instant are retained even if later timezone rules change. A fresh check is
required for a replacement.

A new draft revision leaves the plan on the version originally reviewed. The
page shows when the version changed or the time passed. The owner can replace
the plan after another check or cancel it. Cancellation retains its time and
version and increments the plan's version so an older form cannot restore it.
Plan changes and audit events commit together. The audit keeps the version and
exact time of each save, including plans that were later replaced.

Cancelling or replacing the plan withdraws any matching pending release
approval. Save a time and review the release again to schedule a replacement.
Plans are private Blog data and are outside the existing website backup.

No production deployment, migration or worker activation is part of this work.
Migration 043's write pause, source-only 044/045 and migration 032/042 backup
and recovery safeguards remain unchanged.

# Website statistics: display and collection limits

The website overview links to `/services/{id}/statistics`, outside the builder.
The controller refreshes the actor on every GET, requires the customer role and
an owned hosting service. Website metadata is optional: custom hosting without a
Builder website record can open Statistics using the service name. Administrators
go to their own workspace; member-only roles, foreign services, non-hosting
services and missing services cannot read the dashboard. Custom hosting does not
require Builder enrollment or create a website record.

The custom site's Website menu includes Statistics, while Builder and content
modules that require a website record remain hidden. Its report keeps unknown
traffic as dashes and explains that collection is not connected. Same-site links
return to the hosting checklist or open Website connection; DNS/HTTPS checks do
not supply visitor statistics. Dates, timezone and previous/next completed-period
navigation work on this screen without JavaScript. Existing owner-role menu
restrictions and non-hosting-service restrictions remain in place.

## Inventory and live state

At main `ffad897f0df1389cc3f11ebbc8082b41612bcd67`, no traffic aggregate source,
visitor tracker or analytics table was found. Service events, audit logs,
provisioning diagnostics, error capture, form receipts and billing/paid-access
events are operational records, not a visitor data source. Open Builder release
PR #97 is independent. The existing site ownership query model, workspace colors,
PHP test harness and Chromium workflow are reused; no provider is introduced.

With the pilot disconnected (the default), application code returns **Collection not connected**, unknown
sampling/update time, null totals and missing daily buckets. Query parameters
cannot select a fixture or a source. No demo metrics ship as real traffic.
There is no collector, injection, ingestion endpoint, visitor store,
cache, export, background work or external request. Browser fixture entry points
are CLI-only and populated previews are explicitly labelled synthetic.

## Bounded presentation contract (not an approved collection design)

`StatisticsPeriod` accepts 7/30 completed-day presets or 1–31 custom completed
calendar days from year 2000 onward. It validates an IANA reporting timezone,
defaults to UTC and counts date labels through DST, even when a local day
starts after midnight. If a zone skipped an entire local date, that date is not
counted as missing or zero. The same number of immediately preceding dates that
existed in the reporting timezone forms the non-overlapping comparison. The timezone is a
report filter, not an invented persisted site timezone. Bad filters return 422,
explain recovery and display the default period; no writes occur.

`StatisticsAggregate::build` is a pure deterministic function exercised only by
synthetic tests/previews. A future adapter must obtain all of the following from
trusted server state, never a browser-supplied tenant or host header:

- Exact customer/service/website identity and matching reporting timezone.
- At most 10,000 bounded events, 500 currently approved public page IDs and 62
  explicit completed local dates across current/previous periods.
- Strict UTC update/event times and site-local day-scoped opaque visitor tokens.
  An event has only identity, event ID, token, timestamp, integer page ID and
  trusted bot/internal boolean flags. Extra URL/IP/path fields are refused.

A view is one eligible distinct event ID. Exact duplicates count once. A
conflicting duplicate or foreign identity invalidates the whole report rather
than choosing an arbitrary record. Exclude flagged bots/internal traffic and
page IDs absent from the current public allowlist. This slice neither generates
tokens nor classifies bots, and it does not prove a future classifier's accuracy.
Public IDs appear as generic page labels: no titles, URLs, queries, fragments,
referrers, devices or private page paths can be disclosed by the contract.

Estimated visitors are distinct day-scoped tokens counted within each day, then
summed across the range: **visitor-days, not distinct people or range uniques**.
Repeat visitors on separate days count again. This deliberately makes daily
totals additive without a cross-day identifier. Both summary and methodology
explain the limitation. No claim of exact people or historical collection is made.

A completed date with no eligible events is zero; a date absent from coverage
is null. Any missing current day withholds range totals/rankings. Missing previous
coverage withholds comparison. A zero previous total has no invented percentage.
Rank ties sort by integer page ID. Data older than 24 hours is visibly stale.
Invalid source/time/size metadata throws rather than returning fabricated totals.
The retained in-memory results contain counts, dates and public page IDs only.

## UI and acceptance limits

Native GET navigation works without JavaScript, uses the browser's loading and
retry behavior, and has no asynchronous partial update or local persistence.
Reload/opening from the dashboard recovers an interrupted request. Site lookup
failures render a generic 503 recovery page, not an empty report. Unauthorized
requests show generic 404 without site names. No request is retried in background.
The bar chart has labels and an expandable exact daily table. Missing days are
hatched; zero is explicitly numeric. Phone/wide layouts, keyboard focus/filter
submission, no-JavaScript rendering and invalid-filter recovery are browser-tested.

**Views by day of the week** uses the same verified page views. A complete
selection needs at least two actual dates for each weekday. The report divides
each weekday’s total by its own number of dates, including recorded zeros.
For example, three Thursdays with 36 views average 12 views, while two Fridays
with 28 views average 14. Each disclosure shows the unrounded totals and dates.
A complete previous period appears on the same scale, matched by local weekday
even when the periods start on different days of the week. A gap in the
previous period hides that comparison. A gap in the selected range hides the
whole weekday chart. This view describes the selected dates and makes no
forecast or claim about unique people.

On a saved report, opening a date and following **Back to the original date
range** restores the weekday and keyboard focus, including without scripting.
The server checks access and coverage on each request. The chart needs no new
collector, saved fields or third-party request.

Statistics supplies an opaque dark surface so headings, dates, methodology and
overview links do not inherit the light application canvas behind dark-mode
text. Recovery pages use explicit readable text/link colors in both schemes;
navigation and recovery outlines remain visible against the surrounding surface.
The browser fixture loads the same Bootstrap and shared application CSS as the
app. Its contrast checks resolve transparent ancestor backgrounds before comparing
visible text colors, including outside-card content, expanded methodology,
navigation, forms and recovery states at390/1280px with JavaScript disabled.
Sampled text must reach4.5:1 and sampled focus outlines3:1, using the
[W3C contrast calculation](https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum.html).
Background images or opacity effects in sampled ancestry are refused rather
than silently treated as solid colors. These targeted computed-color checks
and screenshot inspection do not establish whole-site WCAG or human acceptance.

Live collection remains a separate owner-approved design and acceptance gate:
verify source/origin binding, current tenant/role/public-page identity, daily token
generation/rotation, abuse/rate/size limits, nonblocking site delivery, retention
and deletion, update delay/completeness/sampling, actual bot/internal exclusions,
custom-hosted and builder-hosted integration, privacy notice and any consent
requirements. Cookieless does not mean consent-exempt. No full-IP storage,
fingerprinting, replay, cross-site profiling or sensitive paths are authorized.
Actual visitors, live history and runtime collection remain unavailable.

Migration 043 pause, 044/045 production gates and all existing backup, restore,
release and owner/live acceptance safeguards are unaffected. Development preview
and test results do not authorize main merge, production schema changes or
collection activation.

## Isolated dual-site delivery rehearsal

`StatisticsDeliveryPilotTest.php` publishes the existing checked Builder test
fixture, serves the resulting public bytes from one loopback origin, and serves
the existing custom-site fixture from another. The test client receives normal
HTTP responses before recording fixed-size, site-bound synthetic observations.
Collection is off by default even in that client. Neither serving process loads
analytics code or waits on an observer. The unit-suite rehearsal compares the
existing aggregate against exact view, visitor-day and public-page ranking
totals, and checks that a rejected cross-site batch and a full observation
buffer do not affect HTTP delivery. URLs, query data, cookies and referrers are
not retained by the observer; test-only server access logs are discarded.

This proves the isolated path only: the allowlists, time, day tokens and
bot/internal classifications are furnished by the test job. It neither captures
live traffic nor establishes a production source, a real-host latency budget,
retention and deletion procedures, or privacy notice and consent acceptance.
The customer Statistics controller remains disconnected by default.


## Read-only daily totals pilot

The optional pilot prepares an aggregate-only reader for a single server-pinned
hosting service. It is disabled when STATISTICS_PILOT_SERVICE is absent, zero or
invalid. STATISTICS_PILOT_TIMEZONE declares the source's exact IANA timezone
(default UTC). Its authorized, unfiltered route uses that zone; an explicit
mismatch provides a recovery link without reading or relabeling any totals.
It preserves the 7- or 30-day preset or the requested custom dates when they
are valid completed source dates. Otherwise it explicitly offers the last
7 completed days in the source timezone instead.
An invalid declared source timezone fails closed. Do not enable it in a shared or production environment without approval
for the source, data handling and retention. Migration 097 adds an empty table. The application and website delivery do
not populate it. The optional, manual batch tool below has no scheduler,
collector, provider request or site-delivery dependency. Use disposable
fixtures only until source and operational acceptance are complete.

The stored identity is the exact service, current customer and website row (or
zero when a raw site has no website row). The read rechecks the ownership and
website binding in the same statement, enforces the selected date window and
exact reporting timezone. Reports, downloads, access redirects and failed reads
request no caching, indexing or referrer forwarding. A raw site does
not need to enroll in Builder. A future writer must invalidate old rows before a
site is repurposed without changing its service or website ID; this is not a
replacement for source identity, deletion or privacy approval.

The pilot accepts only finalized completed-day counts, with a strict local
midnight boundary, capped values and a UTC finalization time. A day that
started after midnight because clocks advanced does not move the following
day’s cutoff later. A known zero is
displayed as zero. Missing current or previous rows withhold the corresponding
totals; missing ranges, broken storage and stale historical totals are distinct
states. It deliberately carries no page ranking, paths, URLs, visitor identifiers,
sampling claim or filtering claim. Publisher integration and genuine collection
accuracy remain separate.


When only part of the selected date range has saved totals, **Show complete
dates** opens the longest consecutive run inside that range, favoring the newer
run on ties. It keeps the site's reporting timezone and includes verified zero
days, but never bridges a missing day or fills it with zero. The normal report
checks still govern totals, previous-period comparisons and CSV downloads for
the shorter selection. If no selected day has data but a shorter verified run exists in the previous
period, a separate link opens those earlier dates in the same timezone. It never
adds them to the selected totals. Nothing is written or collected. If neither range
has saved days, a direct owner can jump to the nearest verified saved date before
or after both ranges when available. These links open one-day reports in the same
source timezone and do not imply coverage across the gap.

### Local aggregate batch boundary

The private CLI accepts only aggregate totals on standard input. It is disabled
unless explicitly enabled as `SITECRITTER_PRIVATE_STATISTICS_IMPORT=1`, uses a
dedicated non-root local MariaDB socket account, and does not inherit the web
app's database login. Pin `STATISTICS_PILOT_SERVICE` and
`STATISTICS_PILOT_TIMEZONE` to the approved source's service and IANA timezone.
Configure the socket DSN and credentials through
`SITECRITTER_PILOT_STATISTICS_DSN`, `SITECRITTER_PILOT_STATISTICS_DB_USER` and
`SITECRITTER_PILOT_STATISTICS_DB_PASSWORD`, not shell arguments. The account
needs read access to services and websites and read/insert access to migration
097's aggregate table, not permission to edit website, billing or owner
records. Use the canonical local database and an approved operator.
Keep the flag off in shared and production installations until acceptance.

```json
{
  "service_id": 10,
  "customer_id": 1,
  "website_binding": 0,
  "timezone": "America/Los_Angeles",
  "days": [
    {"date": "2026-11-01", "views": 0, "visitor_days": 0, "finalized_at_utc": "2026-11-02T08:00:00Z"}
  ]
}
```

On a disposable pilot, run `php bin/statistics-daily-import.php --preview < batch.json`
first. Preview compares ownership, the current exact website binding and existing
days without saving. The preview reports `batch_sha256` for those exact input
bytes. To apply, run `php bin/statistics-daily-import.php --apply --reviewed-sha256=VALUE < batch.json`
with that value and the same file. Even formatting changes require a fresh
preview. The checksum is not a permission grant; apply rechecks the active
owner, website binding and existing days under its transaction. A batch contains 1–31 unique,
completed local days; extra fields (including URLs or visitor identifiers),
unfinished dates, repeated JSON fields (including escaped aliases), non-list
day collections, wrong site/timezone, and conflicting replays abort the whole
batch. An exact repeat reports unchanged and never replaces saved totals. A true
zero remains zero; an absent date is still unknown. A views-only source must
send the required field `visitor_days: null` explicitly after migration 112.
That day still counts toward page-view coverage, but the period visitor total
is unavailable if any estimate is missing. CSV leaves those estimate cells
blank, not zero. Never invent or backfill an estimate by replaying a finalized
day. An older reader cannot use views-only rows; do not begin importing them
until the updated reader is available with the updated importer. Stop and reconcile any
uncertain run before retrying or repurposing the site. Tool output contains only the byte checksum and
the counts of new and unchanged days, not the batch. The approved source,
actual host collection, attribution, privacy notices/consent and retention
still require separate acceptance.

**Download both periods** adds the immediately preceding, equal-length period
to a private CSV and labels every row Selected or Previous. Both periods must
have verified saved totals for each day in the same source timezone. The existing
single-period download remains available when only the selected period is complete.

### Day-by-day visitor estimate comparison

When both selected and previous periods have complete saved counts in the
same timezone, the owner can compare the first day of each period, then the
second and so on. The table labels the actual dates, reports differences as
counts, includes recorded zero, and does not estimate missing dates or count
unique people across the period. This is a read-only presentation of saved
data, not collection or attribution evidence.

### Read-only retention inventory

Before proposing a retention period or repurposing a pilot site, an operator
can preview how many **aggregate day rows** precede a proposed local cutoff
(exclusive). The report also counts current rows at or after the cutoff and
other binding/timezone rows **for the same current owner** separately. The
oldest and newest eligible local dates are included (both null if nothing is
eligible). These are bounds on saved rows, not a continuous date span. The
preview never reports visitor/view counts, identifiers, or per-day data. Wrong ownership,
ambiguous Builder binding and future/invalid cutoffs fail closed; an empty
valid scope reports zeros. The output is a point-in-time estimate of stored
row inventory, not a purge plan, proof of purge or a count of dates with traffic.

From a disposable pilot only, set `SITECRITTER_PRIVATE_STATISTICS_RETENTION_PREVIEW=1`,
use the pinned service/timezone and socket DSN from above, and supply
`SITECRITTER_PILOT_STATISTICS_PREVIEW_DB_USER` and
`SITECRITTER_PILOT_STATISTICS_PREVIEW_DB_PASSWORD` for a dedicated account
with `SELECT` only on services, websites and the daily aggregate table. For
example, with fixture customer 1 and no Builder row:

`php bin/statistics-retention-preview.php 2026-11-01 1 0`

After migration 109, operators can append `--include-page-breakdown` and
grant the same dedicated account column-level `SELECT` on `service_id`,
`customer_id`, `website_binding`, `reporting_zone` and `local_date` in the
page-day table. No permission on `page_counts_json` is needed. The preview
counts stored page breakdowns for the exact eligible and retained daily rows. Omit the flag for the
daily-only preview and its original permissions.

No delete or apply mode exists. Historical rows for previous customers and
data held by backups or the upstream source are outside this inventory.
Retention duration, deletion, backup expiry, notices/consent and production
operation still require separate acceptance.

The private aggregate import verifies that the service, website and aggregate tables use transactional InnoDB on MySQL/MariaDB. It refuses preview and apply if their engines cannot be confirmed. A late immutable-day conflict must roll back every new day in the batch. This check does not enable any traffic collector.

### Reconciling popular pages to saved views

When every selected day has a complete, reconciled breakdown of still-approved
public revisions, the report separates views of the listed top pages, other
eligible public-page views, and views not assigned to an approved public page.
The three counts reconcile to the saved daily view total. Missing or withdrawn
breakdowns withhold all three counts, preserving the independent site totals.
No new collection, URL, page path, or visitor data is exposed.

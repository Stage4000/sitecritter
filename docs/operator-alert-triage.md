# Recorded operator alert triage

The administration alert queue at /admin/alerts lists existing operator-alert records beyond the eight recent records on the overview. The default unresolved view includes open and acknowledged records. Filters cover review state, severity, recorded source, alert or job number, and recent recording windows. Filters apply before the fixed 25-record descending-ID page limit, and detail/back/pagination links preserve their canonical context.

**Older alerts** advances by 25 matches. **Newer alerts** moves one page toward the newest matches when that page is separate from **Newest matching alerts**. Both directions use the current filters, including the alert or job number. After another review changes the matches, the queue uses the nearest remaining records. An empty older page keeps the same return options.

The dashboard keeps the open count separate from unresolved work. Under Recent operator alerts, Critical, Errors and Warnings link to the matching open and acknowledged records across **all** pages. Only severity groups with matches appear. Recent activity filters still search the eight-row preview. The full queue also includes informational alerts and records with an unknown severity. Counts reflect the time the dashboard loaded. If a saved review state, revision or resolution is inconsistent, the dashboard shows **Unavailable** and keeps the queue link. Check the saved decision history before relying on totals. Acknowledging an alert leaves it in these links until resolution.

This is recorded-alert triage, not a new error collector or the whole central error-capture workstream. It does not activate platform or hosted-site ingestion, browser collectors, cross-page recurrence aggregation, raw exports, retention changes, external delivery, automatic remediation or provider actions.

Every read and decision requires a direct session, a current active administrator role, and owner or delegated full-panel authority. Mutations repeat those checks under transaction locks. Ordinary administrators without that authority, support sessions, customer previews, customers, inactive users and revoked delegates cannot read the queue or record decisions.

Queue and detail data use fixed safe summaries, normalized source/severity/state values, validated timestamps and numeric references. Historical titles, messages, arbitrary context, personal operator names and job payloads are not projected. A related-job link opens the existing authorized administration record; this feature does not claim to change that separate page's diagnostics.

An open alert can be acknowledged as reviewed or explicitly resolved. An acknowledged alert can be resolved. A resolved alert can be reopened for another review. Resolution uses only the fixed choices Reported fixed, No action needed or Superseded; reopening records Needs another review. Resolve/reopen require a separate confirmation. No freeform notes or assignments are collected.

Every action carries the displayed revision and captured source fingerprint. Stale records return a paused recovery view with the selected structured decision and the latest observed saved state shown separately. Unknown outcomes, including a committed transaction whose response was unconfirmed, also pause mutation controls and offer a fresh tab for comparison. No automatic retry occurs. The first acknowledgement, original source payload, structured decision history and audits remain preserved.

The previous dashboard acknowledgement endpoint now routes through the new controller. A legacy form without a body revision and fingerprint opens the current detail page with neutral guidance and performs no acknowledgement. Query parameters cannot supply CSRF, decision, reason, confirmation or receipt fields.

Migration083 adds triage heads and append-only decision records while preserving existing alert rows. Reads do not backfill history or create heads. Status compatibility keeps the existing open-count semantics; resolved heads take precedence over the legacy acknowledged field. Reopening restores the legacy open state without discarding prior acknowledgement or history.

Verification uses the actual application routes, controllers and services with disposable SQL fixtures. OperatorAlertControllerTest.php checks private headers, current authority, native decision receipts, filtered returns, query-body separation and stale/unknown recovery. OperatorAlertTriageTest.mjs covers phone/no-JavaScript and desktop/dark filtering, older pages, acknowledge/resolve/reopen, structured recovery and denied access. Independent privacy, projection and native transaction suites validate storage and concurrency separately. Human novice testing and actual live error collection are not claimed.

## Repeated job alerts

The operator queue summarizes repeated alerts for a recognized job type and
severity on the currently filtered page. The counts are alert records, not
distinct jobs, sites, or root causes. First and last dates are from the
displayed records, and the review link opens the highest numbered matching
alert while preserving filters and the current page. Single records and
unknown or missing jobs remain in the normal alert list but are not grouped.

The summary adds no capture, retention, automated repair or retry. It reads
only the related job ID and fixed type for already-authorized page records.
Raw payloads, source text, and private diagnostics are neither selected nor
displayed for the summary.

## Retained platform errors by day

The private request-reference summary can display aggregate errors kept in
the current journal for today so far and the previous six UTC dates, split
into application, database and application-type errors. A zero means the
journal contains no retained errors for that date and category, not that every
request succeeded. Future-dated entries do not count toward the daily history.
The capacity warning distinguishes nearly full, room for only some error
categories, and no room for another error record. It uses the saved log
size and actual record format, not a write attempt. Existing counts and
reference lookup remain available if the full journal is still readable. The
alert queue also shows a capacity warning and links to the saved counts, even
when there are no matching alerts.
The table does not display error references, raw request data, worker jobs or
customer-site events, and does not change capture or retention.

## Download retained request-error counts

The private request-reference summary offers JSON with the current bounded
aggregation, not the raw journal. The report supplies the exact 24-hour UTC
window, daily retained totals, latest non-future error time, future-dated count,
and storage warning. The format stays at version 1: the existing
`journal_near_capacity` flag is unchanged, and `journal_capacity_state` adds
`room`, `near`, `limited` (some new record categories fit), or `full` (none fit).
This is a storage measurement, not proof the collector is receiving telemetry.
The report includes no request references, event rows, messages,
paths, tenant records, headers, addresses or credentials. Results can change
between preview and download if new records arrive.

Each download rechecks direct full-panel administrator authority and the
existing capture flag. A busy, corrupt or otherwise unavailable journal
returns an error instead of an empty file. No changes to logs, collection,
retention, alerts or external delivery occur.

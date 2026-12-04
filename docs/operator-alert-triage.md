# Recorded operator alert triage

The administration alert queue at /admin/alerts lists existing operator-alert records beyond the eight recent records on the overview. The default unresolved view includes open and acknowledged records. Filters cover review state, severity, recorded source, alert or job number, and recent recording windows. Filters apply before the fixed 25-record descending-ID page limit, and detail/back/pagination links preserve their canonical context.

This is recorded-alert triage, not a new error collector or the whole central error-capture workstream. It does not activate platform or hosted-site ingestion, browser collectors, recurrence grouping, exports, retention changes, external delivery, automatic remediation or provider actions.

Every read and decision requires a direct session, a current active administrator role, and owner or delegated full-panel authority. Mutations repeat those checks under transaction locks. Ordinary administrators without that authority, support sessions, customer previews, customers, inactive users and revoked delegates cannot read the queue or record decisions.

Queue and detail data use fixed safe summaries, normalized source/severity/state values, validated timestamps and numeric references. Historical titles, messages, arbitrary context, personal operator names and job payloads are not projected. A related-job link opens the existing authorized administration record; this feature does not claim to change that separate page's diagnostics.

An open alert can be acknowledged as reviewed or explicitly resolved. An acknowledged alert can be resolved. A resolved alert can be reopened for another review. Resolution uses only the fixed choices Reported fixed, No action needed or Superseded; reopening records Needs another review. Resolve/reopen require a separate confirmation. No freeform notes or assignments are collected.

Every action carries the displayed revision and captured source fingerprint. Stale records return a paused recovery view with the selected structured decision and the latest observed saved state shown separately. Unknown outcomes, including a committed transaction whose response was unconfirmed, also pause mutation controls and offer a fresh tab for comparison. No automatic retry occurs. The first acknowledgement, original source payload, structured decision history and audits remain preserved.

The previous dashboard acknowledgement endpoint now routes through the new controller. A legacy form without a body revision and fingerprint opens the current detail page with neutral guidance and performs no acknowledgement. Query parameters cannot supply CSRF, decision, reason, confirmation or receipt fields.

Migration083 adds triage heads and append-only decision records while preserving existing alert rows. Reads do not backfill history or create heads. Status compatibility keeps the existing open-count semantics; resolved heads take precedence over the legacy acknowledged field. Reopening restores the legacy open state without discarding prior acknowledgement or history.

Verification uses the actual application routes, controllers and services with disposable SQL fixtures. OperatorAlertControllerTest.php checks private headers, current authority, native decision receipts, filtered returns, query-body separation and stale/unknown recovery. OperatorAlertTriageTest.mjs covers phone/no-JavaScript and desktop/dark filtering, older pages, acknowledge/resolve/reopen, structured recovery and denied access. Independent privacy, projection and native transaction suites validate storage and concurrency separately. Human novice testing and actual live error collection are not claimed.

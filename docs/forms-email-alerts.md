# Website email alerts — disabled-by-default source workflow

This increment stacks on integrated PR29 (`2a663354`). No live activation, email,
worker, migration or deployment is performed by this change's development tests.

## Operator/customer workflow

`FORMS_EMAIL_ENABLED` defaults to `0`; only exact environment value `1` activates
platform sending. The application accepts only boolean `true` after config parsing.
Each website separately requires a customer-selected, validated single recipient
and explicit enable. Billing email is never a fallback. Settings are guarded by
refreshed customer authentication, ownership, CSRF and optimistic revision checks.
Saving identical settings is a no-op; edits/disable cancel unclaimed queued/held/
preflight-failed intents. They cannot recall an email already being handed off.

Settings bind website, service and customer. A transferred site hides and does
not reuse the previous owner's recipient for new messages. The new owner must
explicitly save settings. Existing intents retain immutable recipient/config and
ownership snapshots; old messages never silently retarget to a new address.

Every stored submission has at most one unique email intent. Disabled messages
are recorded as disabled; enabled settings with platform sending off create held
intents without jobs. Both enabled creates an ID-only `forms.deliver` job in the
same transaction as submission, event, audit and intent. A log backend records
locally only, not email delivery. Native mail true is 'accepted by the mail system',
never proof of inbox delivery. The subject is constant; recipient/sender addresses
reject CR/LF and visitor values never populate headers.

## Transaction and worker boundary

The explicit transaction profile is now nine tables: website_form_submissions,
service_events, audit_logs, form_delivery_settings, form_delivery_intents, jobs,
job_attempts, websites and services. MySQL metadata reads precede InnoDB verification
for every table; unsupported drivers, silent PDO errors and ambient transactions
are refused. SQLite is a fixture-supported driver. No automatic transaction retry.
The receipt's published-form check remains a snapshot, not publication serialization.

Worker claims verify current job/attempt/payload/worker identity and intent job
binding. Website/settings/intent locks follow consistent ordering. Current ownership,
settings revision and immutable recipient are rechecked. A conditional `sending`
claim/token is committed before invoking the adapter, outside any SQL transaction.
Only the matching token/state can publish its result. Once handoff begins, any
exception, false response or duplicate in-flight invocation becomes unknown, not
an automatic resend. Jobs allow one generic queue attempt. User retry is available
only for held/preflight-failed, unchanged-owner/config intents, with platform active
and fewer than three attempts. Settings changes never retarget an old retry.

A process killed during handoff can leave `sending` plus a running job. The UI
labels this outcome unconfirmed, not confirmed ongoing progress. A replay turns it
unknown without another adapter invocation; this change does not invent an automatic
running-job recovery scheduler. Operator reconciliation remains necessary for
unconfirmed outcomes. No exactly-once or confirmed-delivery guarantee is made.

Recipient settings and snapshots follow existing deletion lifecycle: settings
cascade with website deletion, intents cascade with their stored submission.
Job payloads/audits contain IDs/state metadata, not recipient or message bodies.
Customer status views exclude raw provider errors, IP and user-agent data.

## Evidence and pending acceptance

Unit/SQLite tests use injected fake senders exclusively, including accepted, log,
false, exception, duplicate claim, persisted sending replay, settings/ownership
changes, capped retries, controller CSRF and transactional outbox failures. No real
PHP mail function is invoked by tests. Disposable MariaDB CI uses the existing
explicit fixture environment and injected transport for actual transaction/claim,
unique intent, engine rejection and deletion-cascade acceptance. A deterministic
two-PDO connection interleaving checks that a second worker observes the committed
sending fence and cannot invoke another sender or let the first overwrite unknown;
this is not a proof of all arbitrary concurrent executions. Local MariaDB and
browser/mobile/human acceptance are unrun unless separately reported.

Before any eventual production activation: deploy migrations in a backed-up,
accepted staging workflow; configure the approved sender/transport and each actual
recipient; confirm mail-system readiness. Do not enable from these tests alone.
Spam/rate controls, retention policy, mailbox-delivery receipts and richer operator
reconciliation are not claimed complete by this increment.

## Interrupted private settings edits

Email alert settings now show unsaved state for recipient and enable-checkbox
changes and warn before leaving when JavaScript/browser support is available.
After a conflict, expired-session check or unconfirmed save, saving is paused.
**Open a fresh copy in a new tab** lets the owner inspect current saved preferences
while retaining the original address and checkbox state. A normal invalid address
remains editable and can be corrected and saved. Successful saves use the existing
confirmation; no new autosave, retry, mail send or offline persistence is added.
Without JavaScript, ordinary server saving, validation and paused recovery screens
remain available, but the browser leave warning is unavailable.

Synthetic routed390/1440px journeys cover checkbox/address leave cancellation,
server validation correction, competing settings, fresh-tab comparison, deliberately
leaving edits, audit/storage failure rollback and recovery, tenant/admin boundaries
and no-JavaScript saving with platform sending disabled. Existing receipt history,
published-revision, spam/privacy/atomic outbox and fake-delivery tests remain
required. Browser checks do not establish human novice/AT/device/cross-browser or
actual-host acceptance. Migration043 submission/page-replacement write pause,
verified backup/recovery, source044/045 and release safeguards remain unchanged;
no live sender/provider activation or production migration is authorized here.


## Private settings responses

Email-alert settings responses, including validation and edit-conflict recovery,
request no browser or shared-cache storage and no referrer transmission. This
also applies to JSON save responses, denied requests and redirects. The policy
is independent of whether mail sending is enabled. It does not change what is
saved, send mail, or invalidate older browser history.

## Sample email preview

The email-alert settings screen has a native, keyboard-accessible preview of a
synthetic contact alert. It uses the same fixed subject and plain-text formatter
as delivery, but never loads customer submissions, sends mail, queues work, or
saves settings. It does not test deliverability. Contacts and message text in the
sample are fictional; actual alerts can contain the visitor's contact details.

## Finding interrupted handoffs

**Failed or unconfirmed alerts** includes notices whose recorded handoff began
at least 15 minutes ago and still has no result. A fresh handoff does not count
yet. The same database-clock cutoff is used for folder counts, review results,
the detail return link, and this filter's CSV export. This is a read-only
triage signal; it does not change delivery status, clear a claim, resend mail,
or make an unconfirmed handoff safe to retry.

A queued alert with an exact saved job that has failed also appears in **Failed
or unconfirmed alerts**. The inbox, folder counts, detail and filtered export
use the same saved job binding. A swapped or unrelated job does not qualify.
This is a cautious display status only: the visitor’s message remains saved,
the alert is not moved, and the screen does not retry, resend, or infer delivery.


A worker can also reserve an alert but stop or slow down before it starts
sending. When its exact current job has been reserved for at least 15 minutes
and the alert is still queued and unclaimed, the same review filter shows it as
not started. This is not proof the worker stopped. A fresh reservation or a
regular wait in the queue is not flagged. This read does not restart jobs,
send email or change the saved visitor message.

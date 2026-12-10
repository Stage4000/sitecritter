# Transactional notification outcomes

The customer portal's recent updates come from durable notification records and
remain available independently of email delivery. The email worker records only
what its configured transport establishes:

| Status | Evidence |
| --- | --- |
| `queued` | Waiting for a transport attempt, including a retryable failure. |
| `submitting` | One worker holds a committed send claim. This can also reflect a worker that stopped before saving the outcome. |
| `logged` | Stored in the local log, or an in-app-only notification. No email delivery is established. |
| `submitted` | PHP `mail()` accepted the message for sending. Recipient delivery is unknown. |
| `failed` | The configured attempts were exhausted after a transport refusal. |
| `superseded` | The overdue billing notice no longer matched an exact past-due invoice before send. No transport was called. |
| `unknown` | The transport could not confirm an outcome. |
| `delivered` | Historical status retained without reinterpretation or replay. The old implementation also used this for log and PHP-mail acceptance. |

New log and PHP-mail outcomes leave `delivered_at` empty. The timestamp in
`notification_deliveries.attempted_at` records the attempt, and each successful
attempt retains its provider and reference. A worker commits its claim before
calling transport. Completion and delivery history then commit together. A
second worker cannot acquire an active claim. If the transport explicitly
refuses the send, normal bounded retries remain available. An ambiguous exception
holds the notification in `unknown`. If result persistence fails after the
transport call, the prior `submitting` claim remains and a replay leaves it held.
The admin dashboard counts both as **Unconfirmed notifications**. An operator
must check the transport before any new send. Historical rows remain intact.

Missing customers and blank billing addresses use the same bounded failure path
as transport errors: each attempt is recorded, retryable notifications stay
`queued`, and the final attempt marks them `failed`. No transport is called for
these attempts. Correcting the recipient allows an explicitly retried job to
submit later while preserving its earlier failure history. Reopening a failed
notification requires the first attempt of a fresh retry, a currently valid
billing address and at least one historical attempt. Every historical attempt
must record only the exact missing-recipient preflight failure, with no provider
or send reference. Missing, mixed, unconfirmed or transport-failure history does
not qualify. The row is locked and claimed in the same transaction; overlapping
retries cannot acquire the same send. This does not reset the exhausted job's
attempt budget or reopen `submitting`, `unknown` or completed notifications.

Overdue billing emails recheck the current invoice and its exact owned order
and service at the transport-claim boundary. A paid, waived, unbound or otherwise
no-longer-overdue invoice leaves one terminal `superseded` attempt and no send
reference; the outdated notice is omitted from the customer's recent list.
A storage failure keeps the notice eligible for the normal queue retry but
calls no transport. This does not recall an email already claimed or sent. The
worker does not hold an invoice lock across an external mail call.

This corrects the existing transactional email worker. It does not implement
browser push, preferences, device enrollment, read/unread state, receipt tracking,
or deduplication across independently created notifications. A worker can stop
after claiming but before calling the transport. Its outcome then requires
reconciliation as well. Actual mail transport acceptance and inbox delivery
require their own authorized environment checks.

`NotificationDeliveryStateTest.php` uses real SQLite persistence, a temporary
local log, and an injected mail callback. It verifies log-only and submitted
states, absent delivery timestamps, terminal replay, preserved historical rows,
retryable and final refusals, an overlapping invocation, and an outcome write
failure after transport acceptance, using synthetic recipients and no real mail.

`NotificationDeliveryWorkflowTest.php` runs against a separately authorized,
disposable MariaDB schema with actual migrations and claimed queue jobs. It
checks corrected recipients with two overlapping application connections,
ambiguous and missing history, byte-exact diagnostics despite case-insensitive
collation, a post-transport persistence fault, row-lock contention and refusal of
nontransactional delivery tables. Its transport is an injected callback; it
sends no mail. The primary and compatibility CI lanes run this fixture.

## Superseded mailbox setup notices

Before claiming a queued setup-failure email, the worker checks the exact
mailbox, service, owner and original record time. A mailbox that recovered,
changed ownership, was replaced, or is no longer awaiting initial setup
recovery does not generate a stale failure email. The worker records
**Superseded** without contacting the transport. This is a saved-state check at
claim time, not a statement about live mail connectivity. It never reopens
an uncertain or already submitted delivery.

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

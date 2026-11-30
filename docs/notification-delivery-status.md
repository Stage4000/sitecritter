# Transactional notification outcomes

The customer portal's recent updates come from durable notification records and
remain available independently of email delivery. The email worker records only
what its configured transport establishes:

| Status | Evidence |
| --- | --- |
| `queued` | Waiting for a transport attempt, including a retryable failure. |
| `logged` | Stored in the local log, or an in-app-only notification. No email delivery is established. |
| `submitted` | PHP `mail()` accepted the message for sending. Recipient delivery is unknown. |
| `failed` | The final configured transport attempt failed. |
| `delivered` | Historical status retained without reinterpretation or replay. The old implementation also used this for log and PHP-mail acceptance. |

New log and PHP-mail outcomes leave `delivered_at` empty. The timestamp in
`notification_deliveries.attempted_at` records the attempt, and each successful
attempt retains its provider and reference. Replaying an already `logged`,
`submitted`, or historical `delivered` notification does not send it again.
The existing queue attempt limit and failed-attempt history remain unchanged.
No old rows or schema are rewritten by this change.

Missing customers and blank billing addresses use the same bounded failure path
as transport errors: each attempt is recorded, retryable notifications stay
`queued`, and the final attempt marks them `failed`. No transport is called for
these attempts. Correcting the recipient allows an explicitly retried job to
submit later while preserving its earlier failure history.

This corrects the existing transactional email worker. It does not implement
browser push, preferences, device enrollment, read/unread state, receipt tracking,
or event-level deduplication. A send followed by a process or database failure
before status persistence can still have an unknown outcome; this change does
not establish exactly-once transport delivery. Actual mail transport acceptance
and inbox delivery require their own authorized environment checks.

`NotificationDeliveryStateTest.php` uses real SQLite persistence, a temporary
local log, and an injected mail callback. It verifies log-only and submitted
states, absent delivery timestamps, terminal replay, preserved historical rows,
and retryable/final failures without sending real email.

# Builder restore execution claims

Migration 051 adds a nullable execution claim to Builder content and settings
restore records. Existing running records remain blocked. Checked release repair
retains its separate transaction and rejects any record claimed by this worker.
Both paths take the same service row lock in MariaDB. A running restore defers
checked release repair and preserves its recorded status. A checked repair that
has started holds the service lock until its transaction ends.

Apply the migration before switching restore workers to this implementation.
Older worker code can bypass the claim, so the guarantee starts when every
restore worker uses this protocol.

The worker locks the service, backup and restore rows and rereads ownership,
backup availability, completion and failed-request supersession. It can claim
a queued request or the latest failed request if no restore is running for the
service. The worker reads the snapshot only after the claim commits. Completed
replays and older failed requests leave the restore history unchanged.

The worker can mark a claim failed when read-only snapshot verification stops
before restoration begins. Once metadata replacement starts, an interruption
can leave metadata committed and the website output only partly synchronized.
The claim remains running when the worker cannot confirm the effect outcome.
Claims have no expiry and the admin restore history displays the review required
when a worker is interrupted. Two separate services can make progress concurrently.

Only the exact running claim can publish a terminal result. Status, service event,
notification, delivery job and success audit commit in one SQL transaction.
If completion cannot be confirmed, the row remains running or already reflects
the committed result. Either state prevents effects from running again.

A running record requires investigation before any separately approved
reconciliation. Check whether the original worker has stopped and inspect the
actual metadata and published files. This claim protects cooperating restore
workers. Native file operations and ordinary Builder edits use separate controls,
and the restore remains limited to Builder content and settings.

# Builder restore execution claims

Migration 051 adds a nullable execution claim to Builder content and settings
restore records. Existing running records remain blocked. Checked release repair
retains its separate transaction and rejects any record claimed by this worker.
Both paths take the same service row lock in MariaDB. A running restore defers
checked release repair and preserves its recorded status. A checked repair that
has started holds the service lock until its transaction ends.

## Queue admission before execution

A checked repair or legacy Builder restore queues under the service row lock.
The restore request, service event, notification and its delivery job, audit
entry, and restore job commit together. If an insert fails, none are published;
an ambiguous commit should be checked in history before retrying. A concurrent
request for any snapshot on the same service sees already-queued or running
work instead of creating a duplicate. The queue never reads snapshot bytes,
restores files, changes a release, or sends email during admission.

## A deferred request that exhausts its job budget

A retryable refusal leaves the waiting restore queued. If its exact job attempt
finally fails, the queue changes that restore to failed in the same transaction
as the job and attempt. It does this only for the bound service/backup/request,
while the request is still queued and both its execution claim and start timestamp
are null. The fixed history message says that this request did not start and asks
the operator to review other pending restores before requesting another.

The queue takes the service lock before its job/attempt locks, then rechecks the
locked job payload and restore ownership. Every participating table must be
transactional. A failure to record the service event rolls back the restore,
job and attempt together. A commit that cannot be confirmed raises an error.
Stale attempts, changed payloads, malformed identifiers and foreign bindings
cannot close a restore. Terminal recording is idempotent and cannot publish a
second history event.

Legacy Builder restores have a durable claim before effects, so an unclaimed,
unstarted queued record proves that they never entered restoration. Checked
repairs have a separate transactional path. Those requests additionally require
the explicit `RestoreExecutionDeferred` refusal produced before any repair
effect. An arbitrary checked-repair failure is not evidence that
effects never started and does not automatically clear a queued request.

The original running/unresolved restore is never cleared by this transition.
Once that original finishes through its own claim, the exhausted sibling no
longer leaves a permanently queued row preventing a fresh user request. This
does not add claim expiry, takeover, automatic reconciliation or extra retries.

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

The focused queue regressions exercise bounded attempts, fresh enqueue after
resolution, stale/foreign deliveries, prior execution evidence, checked-repair
deferral, transactional recording faults and ambiguous commits. The disposable
MariaDB integration also checks real concurrent admission, terminal rollback and
nontransactional job-attempt refusal. These are isolated recovery workflow tests,
not full custom-site files/database/mail recovery or native hosting acceptance.

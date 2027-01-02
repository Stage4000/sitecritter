# Recover an interrupted lifecycle job

Scope is `service.provision`, `service.suspend` and `service.reactivate`.
Use the provider-specific reconciliation procedure for payments, registrar
operations, outbound messages, backups and restores.

## Inspect before acting

In **Admin → Jobs**, open the job in a direct administrator session. The
lifecycle section reports the service, attempt ID, remaining retries, intent
and any unresolved hold. Check the worker and saved steps. The attempt ID
is distinct from its sequence number. A running job may still be active.

Use an authorized operator shell on the matching release. This read-only
command reports identifiers, a digest of the worker name, the intent check
and a review digest. It omits private payloads and exception text.

```sh
php bin/recover-lifecycle-job.php --review --job="$JOB_ID" --attempt="$ATTEMPT_ID"
```

If review fails, keep the job isolated. Check for mismatched ownership,
worker or payload, a newer request or unbound legacy work. A review does
not stop any process, establish that a provider action succeeded or grant
permission to retry.

## Record an effect decision

Stop all workers and isolate the original execution. Confirm it cannot resume.
Record the operator, job, service, attempt, runtime and provider observations
and child holds in the private incident record. Obtain the SHA-256 of that
evidence and repeat the review after quiescence. Set REVIEW_SHA256 to the
returned review_sha256. Choose the effect from the following table.

| Effect | Required observation | Result |
| --- | --- | --- |
| unknown | The result cannot be established | Keep the job reserved and hold the attempt for reconciliation |
| none | No external change occurred and a retry is safe | Requeue only the latest eligible request within budget |
| reconciled | External and dependent state have been reconciled and replay is safe | Apply the same intent and budget checks |

```sh
php bin/recover-lifecycle-job.php --workers-stopped \\
  --job="$JOB_ID" --attempt="$ATTEMPT_ID" --effect="$EFFECT" \\
  --review-sha256="$REVIEW_SHA256" --evidence-sha256="$EVIDENCE_SHA256"
```

The operator attests to quiescence and evidence. The command validates the
format and the reviewed database state. It cannot independently verify
process termination or the contents of an incident record. Do not use it
for a slow worker. Missing or duplicate options fail before application boot.

The decision locks the service, job and latest attempt. Changed reviews
require a fresh inspection. A hold changes the attempt to `held` while
the job remains reserved as `running`. This prevents a normal claim,
rejects late results and keeps the queue rollback inventory blocked.
Reconcile the external action and related mailboxes, preserve independent
holds, notify the responsible operator and obtain a **new** review and
evidence digest before releasing the hold. Leave an uncertain result held.

A safe requeue preserves the job identity and consumed attempts. The next
claim spends another attempt. Superseded or exhausted work closes failed
without replay. A decision and its audit entry commit together. Exit 0
means requeued, 1 means held, closed or blocked, and 2 means invalid options.
Verify the outcome and current service intent before restarting workers.
Actual runtime and mail effects still require independent acceptance.

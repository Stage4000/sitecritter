# Recovering an interrupted lifecycle attempt

A worker crash can leave a lifecycle job `running` after a runtime or mailbox effect. The queue now has an explicit recovery boundary for this condition; it does not automatically expire leases or replay potentially live workers. All worker completion/failure results are accepted only for the exact current running attempt with matching attempt number and unchanged payload bytes. Stale results are reported as ignored.

New provision/suspend/reactivate requests capture `expected_customer_id`; handlers validate the binding before effects. Existing unbound jobs retain their execution compatibility, but automatic recovery of an unbound legacy job is refused. Invalid bindings, changed tenant identity, a changed payload, a mismatched attempt or an ambient recovery transaction fail closed without repointing work to another service.

For a genuinely interrupted job, an operator must first stop **all** workers and establish that the attempt cannot still execute. Only then run:

```text
php bin/recover-lifecycle-job.php --workers-stopped --job=N --attempt=N
```

The flag is an operator assertion, not proof of process termination. The command does not stop/signal a process, inspect a provider or execute runtime/mail effects. Identify the exact job/attempt from operator job details and inspect the uncertain provider state first. Do not use this command for live or merely slow workers. Invalid/missing/duplicate arguments fail before application bootstrap or database access.

Recovery locks service, job and current attempt in that order. A newest tenant-bound lifecycle intent with remaining retry budget is requeued with the **same job identity**; the interrupted attempt is recorded, and the next claim consumes another attempt. Superseded/conflicting and exhausted jobs are closed failed without replay or a budget reset. The operation is audited atomically. A queued outcome exits 0; a closed-failed or blocked outcome exits nonzero with guidance. It does not reset a permanently failed job or make recovery of billing/payment/delivery jobs safe.

After inspecting recovery output, restart workers only through the approved operations procedure. The lifecycle handler rereads current intent and uses the existing parent/child database publication fences. Custom child holds retain provenance, so replay can reapply an interrupted hold/unhold without adopting unrelated independent holds. Synthetic acceptance demonstrates a stopped partial reactivation converging through the actual handlers and stateful fixture backend. Real MariaDB acceptance exercises competing recovery processes, exact-attempt ownership and stale-result rejection.

This provides controlled at-least-once recovery, not provider exactly-once execution, a distributed runtime fence, process quiescence detection or automatic compensation. Mail/runtime adapters must support reviewed idempotency and state reconciliation before production activation; uncertain external effects still need operator inspection. Production runtime and installer updates remain disabled. No deployment, live migration or provider acceptance follows from these source tests.

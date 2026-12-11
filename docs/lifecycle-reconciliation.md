# Late runtime results and lifecycle reconciliation

The control plane checks lifecycle intent before runtime work and now re-reads it after that work, before publishing success or follow-on mailbox changes. It also re-reads intent before recording a failure. A result from an old attempt must not overwrite the status of a newer suspension, activation or provisioning request, or publish success for a service rebound to another customer.

`HostingIntentChanged` distinguishes stale work from a current attempt's backend failure. `HostingRuntimeService::assertStillCurrent` reads current service identity/state and the latest persisted lifecycle job, rejects a changed tenant binding or superseded request and records `hosting.runtime_superseded` with service, operation and job IDs. No provider output or credentials are added to that audit context.

Website provisioning checks again before active publication. Custom-site suspend/reactivate checks after the runtime call, after the parent mailbox operation and before parent status publication. Failure handling checks that the attempt still owns the current intent before marking the service failed. Existing builder-enrolled and email-only operation paths retain their existing behavior.

Deterministic synthetic interleavings exercise a new hold arriving inside provisioning/reactivation, an old runtime failure after a newer hold, and tenant rebinding during an in-flight call. The newer queued hold can then reconcile runtime state to suspended. These tests run the actual service/queue/database orchestration with SQLite and a synthetic backend; they do not use live tenants, sockets or host services.

## Limits and next acceptance

These checks do not cancel or undo a runtime operation already in flight. A stale call may have changed runtime state before its result is rejected; the newer request remains authoritative and must reconcile that state. Nor do these checks roll back a mailbox effect already applied. They prevent further checked publication after a detected change.

There is still a check-to-write window, and child mailbox cascades can partially complete before a changed intent is observed. Real per-service worker serialization, monotonic backend fencing, crash recovery and reconciliation across runtime/mail/database are required before claiming atomic lifecycle execution. Stale jobs currently flow through the existing bounded worker retry/failure policy; no new queue success semantics or schema are introduced here.

The production runtime remains unavailable by default. Linux/MariaDB lifecycle concurrency acceptance has not run in this task; the separate Linux validation task was unable to download the handoff or clone source. Do not route around those restrictions or treat portable interleavings as multi-process Linux acceptance.

The prior offline recovery-material milestone remains unpublished and unchanged. Installer updates remain fail-closed until real backup, restore and interruption acceptance. A code symlink reversal is not database or shared-state rollback. See [the launch gap map](hosting-runtime-foundation.md) and [offline recovery tooling](offline-upgrade-recovery.md).

Initial certificate requests stop before invoking the issuer when a later saved
DNS delegation check failed. Attempts still retry normally. If the job ends and
every recorded attempt for that exact request stopped before the issuer, the
pending certificate is marked failed with the terminal queue result. After DNS
recovers, the customer can request a new certificate. A prior uncertain attempt,
a second job for the receipt, a changed target, or missing attempt history
leaves the receipt pending for staff review. This does not replay any provider
operation or change existing certificates or renewal scheduling.

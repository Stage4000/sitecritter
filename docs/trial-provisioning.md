# Trial website setup and revocation

The accepted trial ledger now reserves one `service.provision` job, separately
from terms acceptance. Customer setup is a native POST from `/trials/{plan}` to
`/trials/{plan}/setup`, with current direct customer authority, CSRF, account
identity, the immutable accepted terms hash and explicit setup confirmation.
GET never dispatches a job. Trial dates still begin at terms acceptance.

## Admission before a trial starts

Showing terms and accepting a **new** trial require both an eligible ordinary
website offer and independently accepted trial support. The catalog uses the
same decision. A provision-only adapter cannot authorize a trial. A trial-aware
broker that stops at preparation still cannot deliver a new website. No current
production composition meets both requirements. Leave signup trials disabled.

For a new claim the server checks the locked offer before recording dates,
service, subscription or receipt. A stale confirmation cannot start billing.
For an existing claim the recorded status, exact replay and cancellation keep
their own authorization checks. Setup still requires a separate confirmation,
target checks and current policy at the point of effect.

The ledger tests use a test-only positive control to exercise accounting and
concurrency. It cannot perform setup. The default application and an ordinary
provision-only control exercise the customer-facing refusals in
`SignupTrialJourneyTest.php`. Neither constitutes appliance acceptance.

## Queue and recovery

Migration 078 adds the nullable unique job reference and queue timestamp. The
transaction locks customer, actor/roles, enrollment, service and subscription;
checks InnoDB storage, database UTC and the accepted subscription snapshot; and
commits the job, active ledger, queued service, event and audit together. Billing
remains `trialing`. No invoice, payment, order, domain or website is created by
this request.

A repeated POST returns the original job after validating its exact type and
payload. It does not require the runtime readiness check again after a committed
request. A lost response followed by a policy outage therefore cannot produce a
replacement. Deleted jobs null the FK but retain the consumed queue timestamp;
these, failed jobs and inconsistent records require operator review. Cancellation
and expiry do not grant a new setup opportunity.

The page distinguishes environment readiness, queued/running work, processed
setup, failed/missing work, expiry, cancellation and paid conversion. A completed
job is not a claim that a website is available. Its bounded native activity pager
uses service-scoped cursors and fixed safe event labels, never worker errors,
job payloads or raw operator event messages.

## Effect and native authority

`TrialEntitledHostingRuntime` requires broker-owned preparation and a trusted
accepted-policy verifier in addition to isolated runtime capabilities. The application
cannot select its legacy directory-writing preparation path for a trial. The default adapter remains
unavailable. The held native adapter accepts a verifier only through its trusted
constructor seam; no HTTP field or application environment setting supplies it.

Runtime intent checks re-read the grant before effect, after policy observation,
and before publishing confirmation. Cancellation during an admitted backend call
cannot be undone by a late success receipt. Suspension remains a cleanup path;
this change does not claim that cancellation has removed host resources.

The pure native grant validator reproduces the canonical consent snapshot and
checks its accepted price, dates, customer/service/plan, subscription, queue intent,
claim terms hash and database UTC. Existing lifecycle/attempt, ownership, domain,
fence, generation, root readiness and frontend activation checks still apply.
Admission appends its projection to the existing fresh primary statement; it does
not add a stale cache or another SQL snapshot to an admission decision.

Only independently hashed protected native configuration can select integer
`trial_entitlements_version: 1`. Legacy and activation grant profiles acquire
exactly three additional SELECT grants: `signup_trial_enrollments`,
`subscriptions`, and `service_events`. Trial consumers cannot mutate them or read
identity/payment tables. Native and frontend source manifests independently pin
`trial-entitlement.php`; changing source/configuration invalidates old acceptance.
Default native composition remains paid-only. Protocol fields cannot opt in.

## Local validation and remaining acceptance

Unit fixtures cover canonical consent corruption, UTC boundaries, exact grant
profiles and protected source/configuration changes. Disposable MariaDB scripts
exercise actual controller writes and rollback, two-process queue contention,
claimed runtime effects with fake transports, cancellation during effects, fresh
native SQL readers, inventory and conditional root-to-SQL handoff. Browser tests
consume actual integration-rendered HTML at 320px without JavaScript and 1280px.

These are source and isolated fixture checks. They do not accept an installed
native runtime, restricted database principals, OS isolation, live frontend,
provider billing or human/assistive-technology behavior. No public trial flag,
root configuration, credentials, DNS or deployed service is changed by this PR.

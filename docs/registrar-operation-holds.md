# Durable registrar operation holds

Source baseline: private draft PR18
`4150a876e8ae7db189b236592b5c8c78e1266919`. This implements a bounded durable
intent/review foundation, **not** paid registrar dispatch or live acceptance.
NameSilo purchase/renewal still refuse before transport in `RegistrarService`.
No dispatch API, enable flag, live credentials, scheduler or paid
success-publication path is introduced. Simulated registrar behavior is retained.

## Connected queue behavior

New registration and renewal jobs bind their selected provider. NameSilo jobs
also bind the expected customer, and renewal binds the current domain name and
expiry. Before processing a job, the handler compares its queued provider with
the current adapter. A mismatch stops before domain, DNS, ledger or notification
writes. A simulated registration also refuses to replace a domain already managed
by NameSilo. Historical payloads without any binding fields can still run on the
simulated adapter. Payloads with a malformed or incomplete binding are refused.

The claimed NameSilo handler writes a held operation before its registrar
mutation branch and then reports that the job is held. It does not set domain registrar
state to failed, attach a domain, invent an expiry, emit a success event/notice or
call NameSilo. `DomainService` has an optional server-side registrar dependency
for explicit fixture reads; default application composition is unchanged.

`RegistrarOperationLedger::hold` uses the real service/queue/attempt rows. It
requires the latest running exact job/attempt, worker, attempt number, immutable
payload bytes and decoded payload, plus a current paid active/runtime-ready
hosting service, active customer and exact domain ownership. `JobQueue::claimNext`
now returns the current reserved worker rather than the pre-claim null snapshot.
Unbound old NameSilo jobs and stale/foreign/missing claims refuse; no identity is
invented. Existing simulated/manual paths are unchanged.

A unique job binding gives a stable operation ID across valid queue retries.
The immutable, canonical, strictly validated context records provider, operation,
job/service/customer/domain/years, renewal expiry snapshot and payload digest,
with a context digest.
Attempt history retains attempt ID/number, worker name and payload digest even
if the original queue records are later deleted. No API key, raw provider reply,
free-text evidence or credential config is persisted by this ledger.

The global unique nullable `active_domain` slot prevents two unresolved jobs,
including jobs on different services, from independently allocating the same
name. Held/uncertain operations keep their slot. No timeout expires a hold and
no retry clears uncertainty. A crash after hold commit but before job failure
leaves the committed hold; an interrupted transaction rolls back its intent and
attempt history together. The ordinary queue may retry a held job, but no paid
request is attempted on any retry.

## Checking a website request as the customer

Open the website service and choose **Domains**. The direct customer sees up
to five current holds, newest first. **Earlier requests** keeps the connected
domain filter and pages only this service. A page has no provider calls.
A held request stopped before dispatch. An unknown outcome needs a support
check before any further payment or submission. Give support the service
number and domain name. Keep transfer codes and payment details private.

Missing or inconsistent saved evidence shows an unavailable state. The list
omits cancelled requests and jobs that have yet to reach the hold writer.
An empty list cannot confirm an order, a charge or an expiry. Staff can
reconcile retained records under **Jobs → Registrar holds**.

A stale form for the same website, customer and name cannot enqueue another
NameSilo request while an existing hold is open. The guard runs before a
registration availability lookup. Missing ledger storage stops that request
with a neutral error. Simulated operations keep their own behavior. Concurrent
jobs queued before the first hold still require the worker’s global domain
fence. Paid dispatch, standalone sales and provider acceptance remain open.

## Finding a retained hold

In **Jobs → Registrar holds**, staff can page saved held or uncertain operations
even when the original job is no longer in the recent jobs list. Operations
without a valid original job/site binding show only the hold reference; review
links and domain names are withheld until that binding can be verified. A
missing or unavailable ledger is not an empty queue. Opening or paging the
queue does not cancel a hold, call the registrar, or confirm a transaction.

## Review state machine

| Current state | Source review action | Result |
| --- | --- | --- |
| held, no dispatch fence | cancel-unexecuted | cancelled; release the internal domain slot; old job can never reopen it |
| held or uncertain | quarantine | uncertain; retain the slot and require reconciliation |
| uncertain, or any nonnull dispatch fence | cancel-unexecuted | refuse; an assertion/hash cannot establish nonexecution |
| cancelled, malformed record or stale revision | any review | refuse |

Reviews require a currently active application administrator via the existing
users/roles tables and an exact expected revision. State change and append-only
review history commit together; competing/stale reviews cannot duplicate a
release. Only a SHA256 evidence reference is accepted, not raw provider content.
That digest is an **audit reference**, not proof of execution or permission to
charge. There is no source API to set a dispatch fence or publish paid success.
A future dispatcher must commit its fence before any effect and cannot infer
paid authority from a held intent or an administrator review.

The admin job detail offers these local review actions on verified records. The
POST request requires a fresh admin session, CSRF token, operation ID, exact
revision, and evidence digest. Within the ledger transaction it locks the job
before the operation, compares the current payload with the original digest,
and rechecks the actor. A stale or failed submission directs the admin back to
the job to inspect saved state. A cancelled intent cannot be reopened by the
original job. The job-detail screen omits cancellation when the outcome is
uncertain.

The operation's current service ID must also equal the exact lifecycle service
row locked for the review. The initial service lookup is only a routing hint;
same-customer ownership cannot substitute for this lock identity if a record is
rebound between lookup and transaction. A deterministic SQLite trigger fixture
interleaves such a coherent record/context rebind at writer reservation, then
checks refusal and rollback for both review actions. It is a source validation
test, not a claim of real MariaDB concurrency or provider reconciliation proof.

Cancellation here means this code path was never fenced/dispatched. It does not
assert that nobody registered or renewed the domain through another client.
It authorizes no payment and creates no successful registrar/domain state. A new
request after internal cancellation needs a new explicitly queued operation.
An actual unknown registrar outcome cannot be resolved by this increment: it
stays quarantined until an independently reviewed reconciliation path can bind
real account/order/domain evidence to the exact authorized operation.

## Transactions and retention

Migration023 creates three InnoDB tables, with no cascading foreign keys that
would erase uncertainty on queue/service deletion. Each owned transaction locks
the service first. Holds lock job, latest attempt, customer/domain and operation
rows; reviews lock operation then current administrator role rows. All operations
are bookkeeping only; no transaction spans network/host effects.

Before writes, MariaDB metadata locks are acquired for the eleven fixed
participating tables using bounded zero-row reads; information_schema must report
InnoDB base tables. Complete unique identity/history/domain keys must also be
verified through engine metadata (SQLite index/primary-key metadata in fixtures).
Preexisting nontransactional tables or missing/partial unique fences fail closed. SQLite uses
the existing `ServiceLifecycleTransaction` writer reservation. Ambient
transactions are refused, preserving the caller's work. A failed review audit
insert rolls back state/release together.

Deletion leaves the global hold/history intact. The source API cannot review an
orphaned operation after its service is deleted; orphan reconciliation remains
an explicit unresolved administrative dependency. Likewise, coherent record
corruption, provider/owner/expiry changes and historical uncertainty are never
silently repaired or replayed. The ledger is not a complete paid authorization
or revocation model; tuple checks do not claim protection against every out-of-
band registrar/SQL ABA change. Future dispatch needs its own fresh authorization.

Migration023 is source only here. Applying it or changing a deployed writer's
restricted table policy/grants is not part of this task. No existing account,
grant, security setting, production database or host was modified. Restricted
production role composition must be reviewed separately; no blanket grants are
proposed/applied.

## Validation and remaining gates

`RegistrarOperationLedgerTest.php` has16 connected SQLite cases using real queue,
domain handlers, ledger and administrative review over synthetic rows. They
cover exact propagation, retries/stale attempts, provider/customer/domain
rebinding, duplicate global holds, malformed context, pending fences, role/revision
checks, write interruptions, missing schema and ambient transaction refusal.
Registration availability uses one explicitly injected XML fixture; all other
paths have no transport. No form or live registrar request is submitted.

`RegistrarOperationConcurrencyTest.php` adds9 opted-in disposable MariaDB cases:
actual migration023 engine/claim, separate suspension lock/revocation, competing
cross-service domain intents, review lock/CAS contention, audit-trigger rollback,
MyISAM/missing-unique-fence refusal, replacement attempts and deletion retention. They run migration023
unchanged against synthetic surrounding tables, **not** the full production
schema/triggers. The existing migration CLI suite separately applies all source
migrations. These are SQL/source tests, not live NameSilo acceptance or actual
account/grant enforcement proof.

PHP/MariaDB are absent in the authoring executor. Tests are authored/source-
reviewed, with runtime validation pending parent/CI. Run PHP unit/lint/PHPStan7
and the existing full CI suite, including the newly wired dedicated MariaDB test,
before publication. No screenshot or denied-download/capture retry is included;
Trello placement is untouched.

Remaining paid-path prerequisites: immutable price/maximum-cost and restoration
consent, a reviewed durable pre-effect fence/transport, exact account/order result
binding (including completed fallback301/302), crash-safe domain-state acceptance
and notice dedupe, and genuine authorized sandbox/live observations. Read-only
domain presence alone cannot attribute a renewal charge. These prerequisites
remain unmet and paid dispatch stays unavailable.

# Frontend serving and activation protocol — proposed source contract

Baseline: draft PR18 `a56d7dd655ccbe84e7850efe4ac7a49063c4d901`.
Status: design for review only. No runtime imports, migrations, factories, enable
switches or installation changes. The companion JSON and pure oracle test selected
protocol invariants; they are not full schema validators, SQL tests or host proof.
Existing denied fragments and unavailable defaults remain unchanged.

The subsequent dormant [v2 serving evidence contract](frontend-serving-v2-contract.md)
documents the separate reader/producer, durable hold and receipt binding. Its
source tests do not supply the remaining real host observer or activation wiring.

## The problem and chosen ordering

Migration022's `sc_adm_services_update` rotates `intent_epoch` on status changes.
`CurrentFrontendPublicationAuthority` requires the exact latest running maintenance
claim, its immutable payload epoch and a `runtime_ready` service. Therefore its
pre-transition snapshot cannot authorize work after changing status to `active`.
Neither a disabled coordinator receipt nor a completed provision permits frontend
mutation. `ServiceLifecycleService::markActive` also emits a success notice and
must not be called to perform the preparation transition described here.

Keep the trigger and every existing admission condition. Add a mandatory native
activation ledger gate, not an exception to the epoch check. Perform the SQL
status transition while that gate denies delivery; reprove at the **actual new
primary epoch**, then accept. No future-epoch proof is predicted or accepted.
Raw `services.status=active` is an internal preparation condition until the ledger
is accepted. Native UI/API/status aggregation, billing-triggered reconciliation,
builder enrollment and all active-notification paths must understand this held
condition before this protocol can be enabled. Missing ledger or mixed legacy/
native ownership denies native delivery. Legacy services retain their existing
behavior; a mode cannot be selected by a request/header or a missing ledger.

This is an engineering choice, not a new owner preference. It avoids altering
revocation triggers, teaching existing admission to accept a non-active service,
or retaining a database transaction across Apache/FPM work. If any existing raw
status consumer cannot be isolated, source activation remains unavailable until
that consumer is corrected; displaying raw active as success is not an alternative.

## Durable identity and authority

A proposed private InnoDB activation ledger has a primary-generated positive
activation ID; unique `(maintenance_job_id,maintenance_attempt_id)`; immutable
service/customer, prepared target fingerprint, ordered hosts/digest, completed
runtime origin job/attempt, original payload digest/epoch E0, inventory/source/
profile/bundle pins, and parent/candidate frontend generations. It records the
observed post-transition epoch E1, phase/revision, accepted manifest/observation
commitments and notification identity. Split commitments explicitly: the stable **route core**
is the activation/service/customer, immutable claim/origin/payload, E0/E1, target,
hosts, source/profile/bundle tuple. Its activation generation, original inventory
and initial artifact/serving manifest digests remain immutable provenance. The
current **global installation** commitment is separate: current generation,
parent, complete inventory, both current manifests, publication claim/approval and
all route-core digests, committed in the root generation ledger. An accepted SQL
route ledger does not require its original global manifest to remain current.
Initial observation digests are audit history, not a lock to one lease timestamp. The renewal rules below define mutable observation leases.
It has no independent `accepted=true`
input. No schema is added in this design. Journal/root records bind that same ID
and the full immutable tuple, not the ID alone. Retain history/floors on deletion;
never permit a reused service ID, attempt or hostname to adopt an old record.

Before transition reuse `CurrentFrontendPublicationAuthority`. After transition a
new narrowly scoped activation reader must join this ledger, the **same latest
running maintenance job/attempt**, and the original canonical immutable payload.
Reuse/factor `CurrentFpmAuthority::claimedPayload`, current-origin checks and
primary inventory bracketing; do not copy a second exact-pair authority policy.
It accepts E1 only through the exact committed ledger edge E0→E1 and held active
state. It must check the latest maintenance claim, original payload, actual worker,
attempt number, origin, service/customer/website/builder/billing/domain state and
all pins afresh, just as before. No arbitrary epoch offset or changed payload is
accepted. Unrelated drift, even back to the same values, revokes the edge.

The running maintenance claim authorizes frontend publication only. Completed
origin authority is used solely by the **existing readonly FPM refresh path** and
conditional FPM acceptance, which already permit completed provision refresh in
active state. It cannot authorize start, stop, artifact installation, frontend
publication, retirement or recovery. Failed FPM re-observation requires hold and
a separately authorized running lifecycle operation; never start via refresh.
After exact maintenance completion, readonly admission/lease observation may
validate the accepted ledger; it does not become configuration-mutation authority.

## Two distinct manifests and the proof producer

Do not reinterpret the coordinator's existing context/history/fragments manifest
as `frontend_evidence.Store`'s routes manifest. Define a new version2 serving
contract and a versioned reader/producer together, retaining rejection of unknown
or mixed versions. Existing v1 consumer and disabled coordinator stay unchanged
until separately reviewed implementation.

The immutable artifact manifest remains the complete ordered byte/ownership
inventory, with default-deny, exact panel, tenant/tombstone fragments. The version2
serving manifest names its digest and the complete candidate digest, generation
and parent, accepted profile, rendering bundle, primary source, global inventory
and legacy-cutover evidence digests. It has a bounded sorted complete route list:

- An admission route binds activation ID, maintenance and runtime origin pairs,
  E0/E1, service/customer, target fingerprint, canonical sorted exact hosts and
  host digest. Its prepared paths come only from verified targets, not the manifest.
- A held/retired route binds retained service/customer ownership and exact names;
  it has no public/data path, PHP socket, admission grant or substituted origin.

The complete inventory plus retained ownership must map to those routes exactly;
reject missing/duplicate/conflicting services or hosts and panel-origin overlap.
For a carried-forward admission route, retain its previously accepted activation
ID, original transition epochs and maintenance/runtime pairs; validate that ledger
and current primary/FPM binding readonly. A new global frontend generation does
not fabricate a new claim for every unchanged tenant or rewrite those activations.
The global generation belongs to the new complete manifest/proof, while each
route's original activation generation remains provenance. Any route ownership,
host, epoch, target, profile or bundle change requires its own authorized held
transition; profile/panel changes require a full cutover. The current manifest must explicitly project the exact stable route core digest
from each carried SQL ledger; producer and admission both verify this relation,
plus its fresh primary/FPM binding. The new global installation is approved and
observed under its own current running publication claim and root journal, not
under a completed carried route's old claim. The producer checks all carried
routes under the same inventory brackets and affected leases. Migration022's
global domain insert/update/delete rotates every service epoch: unchanged own
hosts alone therefore do NOT qualify. A domain rollout can revoke every old
activation and must remain held until each affected service has a separately
authorized transition/reproof. This proposal specifies the initial runtime_ready
activation edge only; it does not introduce an active-service reproof enqueue path
or automatic recovery of those revoked services.
A new target still cannot serve until its own SQL ledger becomes accepted; already
accepted unchanged routes may resume under the newly observed global proof. This
contract makes no uninterrupted service promise during the global hold.
Unknown/default hosts never become routes. Retained tombstones and the first
permanent deny vhost survive last-tenant removal. Both manifests are immutable,
canonical, bounded, independently approved together and linked by digest; neither
can be assembled from a different source, epoch or generation. Approval pins
parent selector/ledger, exact running mutation claim and both manifests. Hashes
identify bytes and never establish acceptance on their own.

The producer is a trusted fixed-composition observer, not an application JSON
submission endpoint. Its protected bundle/root ownership, executable/module and
profile pins must be independently accepted. It validates the full profile and
both manifests, current queue/SQL authority, actual target/FPM evidence and
root-generation journal/holds. It requires observations of exact process/boot/
argv/listener/module/config identities; actual effective worker/cohort generation;
controlled HTTP/HTTPS requests, SNI/Host/default/panel separation, authorizer
server-set generation; and old-cohort drain before retirement. An exit code or
one successful probe is insufficient. An observation commitment binds the exact
manifests/profile/activation/epoch, producer identity, boot, monotonic observation
and bounded expiry, worker cohort, TLS and request-probe inventories and drain
scope. Evidence must cover **every applicable condition**, not a boolean or a
syntactically valid opaque attestation ID. The accepted profile defines the finite
required observations and measured bounds; missing evidence refuses.

The producer alone writes a root-owned short-lived version2 serving record after
observation and authority rechecks. It is bound to the immutable serving manifest,
activation/E1 and the SQL arm commitment below. Existing no-follow owned writes,
leases, monotonic generation floors, atomic replacement/fsync and uncertain-state
journal apply. Reader and producer must validate the same schema and scope;
`held=false`/`healthy=true` are conclusions, never independently trusted inputs.
The admission decision keeps all current FPM, primary, epoch, boot, expiry and
server-generation checks, adds the exact accepted activation ledger in the same
fresh primary statement, and brackets it with matching version2 root evidence.
No SQL/root/config effects are atomic together; any mismatch denies.

## Phases and SQL boundaries

Shared global configuration lease precedes affected service leases, then existing
root journals. Use short owned SQL transactions, service/fence/activation/job/
attempt locks in a single reviewed order across all participating entry points.
Recheck exact authority after taking locks. Never hold an SQL transaction across
root, process, transport, parser, reload or probe I/O. Future implementation must
resolve current fence-first versus service-first callers and test MariaDB
contention; a deadlock/uncertain commit causes reconciliation, not proof replay.

1. **prepared (E0):** exact running claim and `runtime_ready`; persist ledger and
   durable root hold before effects. All root/config approvals refer to this
   activation. Refuse any pre-existing uncertain journal or conflicting activation.
2. **sql-active-held (E1):** under service/fence locks recheck E0 authority and
   canonical payload; update only service status to active **without notification**.
   Let migration022 rotate epoch normally. Read back E1 and require E1=E0+1 with
   overflow checks and unchanged other bindings. Commit the ledger edge in this
   same transaction. Do not call `markActive`, suppress a trigger, update payload,
   or cache a predicted E1. Unknown commit means read durable truth, no host replay.
3. **reproved:** with post-transition running activation authority, re-observe
   existing FPM via exact completed-origin refresh and republish its conditional
   primary acceptance at E1. Build/test/reload/observe the complete frontend through
   a future accepted coordinator/producer; public delivery remains held by the
   activation gate. All output pins E1, not E0. No receipt from the current disabled
   coordinator can enter these phases. Recheck inventory/epochs and both origins
   around each effect. Failed observation, drain or lease retains uncertainty.
4. **armed:** in a short owned SQL transaction under the same running activation
   authority, store the exact stable route core, initial global installation/
   observation commitments and FPM binding at E1.
   Armed is not accepted; admission denies. No notification or job completion.
5. **proof-published:** producer freshly verifies the arm, SQL authority, root
   state, manifests and observations, then atomically publishes unheld serving
   evidence for that arm/E1. SQL remains armed, so requests still deny. Persist
   write intent first. Missing/expired/uncertain evidence cannot advance.
6. **accepted:** re-read root evidence outside SQL; recheck the same running
   activation authority, epoch, exact arm, origin and FPM acceptance under SQL
   locks, and record accepted commitment. No root I/O in this transaction. A root
   change after observation cannot create a serving window: every request still
   requires the same fresh root record and all independent current guards.
   SQL accepted alone is never evidence that a request would now pass.
7. **completed:** after a fresh matching post-commit SQL/root check, complete only
   the exact maintenance job/attempt via existing `JobQueue.complete` in its own
   owned transaction. It cannot join the acceptance transaction today; do not
   claim atomic acceptance+completion. Wrong/interrupted attempt completion refuses.
   Existing JobQueue.complete does not check latest service intent or epoch: a
   suspension/new maintenance can race after the postcheck while the old exact
   attempt remains running, and historical completion may still succeed. This is
   allowed as an accurate record of that attempt, never current delivery authority.
   Admission and notice rechecks must reject its superseded ledger. No claim that
   existing completion atomically rejects stale service intent is made.
   Maintenance-family completion does not rotate migration022's epoch. Completion
   alone never grants delivery; a later retry/new attempt invalidates the ledger.
8. **notice-eligible:** only a completed exact pair plus current accepted ledger,
   epoch, target and fresh serving observation can release a uniquely keyed
   activation notification/outbox record. No `service.active` message at steps2–6.
   Notification delivery rechecks this binding and suppresses queued success after
   revocation. Use a historical, time-bounded “delivery accepted at …” event, not a
   promise of indefinite current health; no transaction can prevent a later outage
   or suspension after a send. No exactly-once external-mail guarantee is claimed.

A future native status view shows “public delivery held/pending reproof” through
step5, “acceptance committed, completion pending” until step7, and last accepted
state with current health/holds thereafter. It never equates raw active with live
public delivery. This consumer audit and mandatory native ledger gate are part of
the same future enablement prerequisite, not optional UI polish.

## Observation-only renewal after completion

Define a separate capability of the independently accepted **root producer/monitor**,
not a worker command and not continued mutation authority of a completed job.
A bounded readonly primary enumeration discovers already accepted native ledgers;
no caller selects arbitrary paths, profiles or generations. Renewal requires the
same accepted core tuple, current complete serving/artifact manifests and a matching projection of each
stable SQL route core (original global hashes are provenance), unchanged
profile/bundle/source, exact completed latest maintenance pair and runtime origin,
current service/epoch/hosts/target and conditional FPM acceptance. It requires
clear root journals/floors, the same boot, no hold or reconciliation marker, and
fresh complete applicable process/TLS/cohort/request observations. Bracket all
reads with primary and root identity checks under the normal ordered leases.

It may only replace the short-lived observation envelope over the unchanged
accepted core and current global generation; it cannot render, reload, start,
stop, install, publish a different generation, change selectors/manifests/floors,
retire files, create a SQL acceptance or send success. Use a monotonic per-generation
lease sequence, exclusive staged owned writes and atomic replacement, with prior
owned identity checks. The immutable SQL route core and initial arm provenance are unchanged;
new observation digest, sequence and monotonic times belong to the current lease.
The reader validates the core against SQL and fresh observations against that
lease. Initial observation hashes remain immutable audit history only. No expired
lease is replayed or extended from cached observations. An otherwise unchanged
expired lease may be replaced after a full **new** readonly observation; it denies
until then. A boot change, hold, unknown journal, drift or replaced metadata cannot
be repaired by renewal; require held operator reconciliation/bootstrap acceptance.

An uncertain renewal write can only leave the prior bounded lease, a complete new
same-core lease, or unreadable/missing evidence which denies. Read durable truth,
never repeat host effects or reset the lease sequence. Concurrent new maintenance,
suspend/delete, FPM refresh, generation replacement or root hold invalidates the
renewal through the independent fresh request guards even if it raced the write.
This capability observes existing accepted state; completed-job identity is a
binding to check, not permission for configuration effects. Production monitor
composition and its server observation backend are still unimplemented.

## Crash, retry and revocation rules

Before acceptance, every crash leaves at least the ledger gate or root hold
closed. Before/within a SQL commit, resolve its exact durable edge/commitment and
root journal; never infer from a timeout. A new attempt cannot adopt a partial
activation or reuse approvals. No automatic retry may restart config effects,
advance a generation, clear uncertainty, complete an old claim or send success.
Operator reconciliation must establish the exact SQL/root/journal outcome and
quiesce old workers before separately authorized resumption; absent that, retain
hold. This design does not add a generic recovery command or new cleanup authority.

After acceptance a valid already-published proof may continue permitting requests
until its existing bounded expiry; a worker crash is not magically observable at
the instant it happens. This is an accurately committed acceptance, not an unsafe
replay. Readonly reconciliation may recognize that exact tuple; no regeneration
or mutation follows from recognizing it. Expiry, boot change, new generation,
root hold, uncertainty affecting observations, primary epoch/identity drift,
newer maintenance attempt or superseding suspend/delete immediately fails the
corresponding fresh request checks. Emergency FPM stop retains its existing bypass
of artifact/global leases; the protocol must not imply all FPM mutation is blocked.
A root failure between final checks cannot be made atomic with SQL or messages;
request denial and explicit pending/reconciliation status are the safety boundary.

## Software decisions versus future server inputs

Source implementation can specify and test schemas/limits, dual-manifest mapping,
ledger/claim readers, native admission/status gates, SQL transition/reproof order,
protected peer operation and fixed argument composition, atomic owned writes,
notification deduplication, version refusal and crash/race models. No additional
owner policy choice is needed for these conservative invariants.

Still required from an authorized disposable server: actual panel URL and identity,
panel FPM pool and route/session compatibility, exact addresses/families/listeners,
Apache executable/modules/config/unit hashes and process identity, complete TLS
certificate/SNI inventory (references/observations, no private key in an artifact),
legacy listener/worker cutover proof, actual generation/cohort observation mechanism,
controlled request corpus/results, measured drain/keep-alive/HTTP2/overload budgets,
boot/lease behavior and protected peer/permissions/isolation evidence. Values and
successful observations cannot be inferred from proposed paths or synthetic tests.
Missing evidence leaves all factories and public fragments unavailable/denied.

Next coherent source implementation is the versioned dual-manifest and activation
ledger/authority/admission gate **together**, with synthetic MariaDB epoch tests,
then producer/protected-peer composition with explicit fake observers, and only
then real host adapters and acceptance. This design does not claim any of those
runtime changes have been made. Parent review precedes publication.

## Dormant SQL handoff source increment

`native/frontend-activation.php` now contains a source-only ledger/authority,
initial held activation orchestrator, completed-status projection and guarded
historical notice release. The observer/producer interface has no production
implementation: its default refuses before SQL mutation. The dormant schema is
`native/frontend-activation-schema.sql`, outside automatic migrations/installers.
It is NOT installed or selected by any worker, scheduler, transport or application
factory. The source run consumes an actual claimed maintenance job and reuses the
shared claim/origin readers plus existing conditional FPM acceptance. It reads
migration022's actual status-transition epoch, arms SQL before root publication,
then accepts and completes the exact claim in separate transactions. The returned
eight-field conditional FPM binding is persisted and rechecked against the exact
SQL acceptance and generation fence at every later authority/notice boundary. Existing
conditional acceptance now locks service before fence, matching lifecycle order;
no observer call is made inside an SQL transaction.

`CurrentAdmissionAuthority::currentActivated` adds ledger/latest-maintenance checks
to the same existing bounded primary domain/FPM snapshot. Ordinary `current` is
unchanged and is NOT a substitute for that mandatory native-v2 gate. The dormant
activation admission composition additionally brackets SQL with the observer's
fresh serving verification and requires the trusted server-set frontend generation.
No HTTP header can supply that argument. Future protected FastCGI/transport
composition must use this new path plus a real v2 reader; it is not wired here.
The default native factories remain unavailable and all existing fragments denied.

The protected native SQL helper now supports the explicit
`admission_policy: "activation-v2"` configuration. In that mode the admission
role accepts only `admit-activated` and calls `currentActivated`. Its exact
`activation-admission-v2` grant policy requires SELECT on the existing eight
authority tables plus `hosting_frontend_activations`. Extra table access,
writes, roles and grant options are rejected. The pinned native code inventory
includes `frontend-activation.php`, and the PHP helper rechecks primary
configuration, code and grants after the authority query before returning.

The operation returns the FPM binding and current activation ID, lease sequence,
context digest and maintenance claim status from the same primary statement.
The caller supplies the tenant and exact Host through the existing bounded
request. Activation identity and server generation cannot be supplied as SQL
authority fields. Legacy admission continues to use its existing explicit
operation. A native v2 serving reader and proof producer are still required for
public request admission. The default admission engine has no frontend reader.

The MariaDB activation integration test also accepts
`MIGRATION_TEST_NATIVE_ADMISSION=1` with the existing explicit disposable
database configuration and a `unix_socket` DSN. That profile creates a new
local admission SQL account, grants exactly the nine read-only tables, exercises
the actual native primary factory and authority query, then checks pending
renewal and grant revocation. The account is removed after the scenario.
Its file/Unix identity metadata and host observer remain explicit test fixtures.

The injected observer is a trusted composition boundary, not a host-proof parser
implemented by this PHP class. It must independently validate the complete two
manifests and all current root/profile/worker/TLS/probe/drain observations under
existing ownership/lease/uncertainty rules. The compact context-bound receipts
here cannot themselves establish those facts or be accepted from a job/request.
The only implementation supplied in this increment is an explicitly synthetic
test adapter. Positive fixture outcomes are not host acceptance.

This bounded source implementation supports only a first runtime_ready→active
activation. Any existing activation row blocks automatic rerun or a new attempt;
unknown SQL/root outcomes need operator reconciliation. No observation-only
renewal, carry-forward/new-global-generation publication, active-service reproof
queue or automatic recovery is registered. Notice release writes only a uniquely
keyed dormant activation outbox; it never queues generic notification delivery.
Explicit deliverNotice requires a separately supplied sink (unavailable by default),
rechecks completed authority/FPM/root evidence, claims pending→sending, rechecks
again before the send boundary, and requires an exact context-derived payload.
Unknown sending outcomes retain sending and block retry. No real sink, worker or
production notification transport is registered. A historical send cannot be
undone by a revocation racing after the last guard; no exactly-once claim is made.
On proof expiry or global-domain epoch revocation the source admission/status
paths deny; there is no fallback or implicit renewal. Sustainable serving requires
the separately reviewed renewal/global-producer and active-service paths described
above. Native application UI/status consumers and the dedicated outbox worker
must still be audited/wired before any enablement; the existing raw-active paths
are not claimed safe merely because this dormant helper exists.

Connected PHP fixtures use actual JobQueue dispatch/claim/completion, shared SQL
authority, conditional FPM acceptance, ledger and activated admission. SQLite-only
adapters strip MySQL lock syntax, adapt its upsert and report synthetic engine
metadata; a fixture status trigger models epoch rotation. They do not establish
MariaDB locks/trigger/concurrency behavior or any OS observation. Pure 26-case
protocol tests are now wired alongside the existing contract tests in CI. PHP
execution/analysis must be independently validated before source publication.

## Dormant observation renewal and active-service reproof source

This source increment supplies explicit `FrontendActivation::renew` and
`FrontendMaintenance::enqueueReproof` paths. No scheduler/worker/production
observer, lease writer, transport, grant or enable switch selects them. The
updated dormant schema remains outside migrations and installers. Existing
migration022 is unchanged. These are SQL/control integration paths behind trusted
observation interfaces, not a real Apache/TLS/worker/drain evidence producer.

Renewal requires a separately implemented `FrontendObservationRenewal` capability,
the latest accepted activation and exact completed claim, fresh primary/FPM
acceptance, unchanged core/manifests/generation/profile, same accepted boot and
fresh complete observations. The old lease may be expired; the observer must read
actual current state, never extend cached timestamps. The source validates a
five-second monotonic boot-bound envelope and its exact receipt/context/generation
and sequence. The independently accepted observer must also compare first renewal
against the original root acceptance boot and verify the full observation scope;
compact SQL receipt hashes alone cannot establish those facts.

After readonly observation, an owned service/fence transaction reserves the next
sequence and persists `renewal_state=pending` with the exact candidate envelope
before any lease write. All ordinary native-v2 admission/status/notice paths deny
pending. Only the narrowly scoped completed observation operation can check its
own exact pending sequence. The provider may atomically replace an owned readiness
lease only; it must enforce a durable ROOT sequence floor per accepted core/current
generation too. It cannot render, reload, start/stop, alter manifests/generation,
change SQL FPM acceptance or emit notices. Root freshness and primary binding are
rechecked before SQL clears the pending reservation. Unknown writes or pending
commits block retry/reproof; no automatic repair or floor reset is added. An
uncertain final clear commit is resolved from exact durable SQL/root truth, never
by replaying the old envelope. Expiry still denies even if SQL says clear.

A global domain change invalidates accepted epochs even if the service's own
hosts are unchanged or later restored. Explicit reproof enqueue requires a latest
accepted predecessor, its exact completed maintenance attempt and unchanged
current customer/service/website/runtime-origin/own-host binding; it does NOT call
ordinary current(oldActivation), which correctly rejects revoked E1. It uses a
separate readonly ancestor identity reader sharing the same canonical claim and
latest-attempt SQL. Ancestor identity never authorizes configuration effects.
Current service must still be active and eligible; an unrevoked activation,
changed own route/owner/origin, builder enrollment, unknown generation/renewal
state or uncertain sending notice cannot silently enter this path.

Enqueue explicitly rotates the primary fence under the service lock and dispatches
a NEW `service.frontend_publish` job whose immutable payload pins the observed new
epoch, mode `reproof` and predecessor activation ID. The new job's actual latest
running attempt/worker is the sole frontend mutation authority. Its lineage binds
immutable predecessor context and receipt hashes. A reproof may advance the
frontend generation only, retaining the same profile/bundle/source contract;
profile cutover and hostname reassignment remain separate reviewed operations.
The service is already active, so reproof makes no status update: Eafter equals
its actual pinned enqueue epoch exactly. Initial runtime_ready activation still
requires the normal status-trigger Eafter=Ebefore+1. There is no generic epoch
exception, trigger suppression or predicted future proof.

The same activation phases and existing conditional acceptance re-observe FPM at
the new epoch using the completed origin's existing readonly refresh capability.
That origin cannot start/install/stop a pool or authorize frontend mutation. A
reproof must acquire a new readiness generation if the conditional FPM floor has
advanced; stale binding/floor refusals remain. Each reproof step checks current
claim/worker/epoch/lineage and all existing revocation rules. SQL pending renewal
and running reproof mutually exclude one another under service/fence guards.
Interrupted/prepared/uncertain successor work cannot be adopted by a replacement
attempt. No automatic recovery command is introduced.

The actual frontend-only inventory router now accepts this validated claimed
reproof mode. The pinned read/render bundle grows from eight to **nine** required
bodies by adding frontend-activation.php; strict approvals, body hashes and class
location checks still apply. Old eight-body approvals refuse. The Provider and
Pipeline preserve the positive predecessor ID along with runtime and mutation
pairs, while ordinary FPM effect parsing still rejects maintenance claims. The
connected PHP→Python fixture exercises the real source factory/dispatcher/
provider/renderer; all resulting fragments remain permanently denied.

This does not broaden real native SQL access: `NativeGrantPolicy` still describes
the existing eight-table contract, and a real restricted helper cannot read the
two activation tables without a separately reviewed versioned grant/policy and
protected readonly composition. Missing privileges or unapproved extra grants
refuse. Synthetic PDO metadata does not enforce grants and must not be presented
as proof of that access. No security/access settings are changed here. The
production producer/v2 serving reader, protected factory, status/UI integration
and real server acceptance remain separate enablement prerequisites.

A stable `notice_activation_id` retains the initial outbox key across successors.
After current serving acceptance and exact completion, a still-pending notice is
rebound to the exact newly derived context under the same service/fence guard;
no second notice row is inserted. A sent notice is never resent; an uncertain
sending predecessor blocks new reproof. Delivery resolves the stable key through
immutable history to the latest accepted activation and requires its exact typed
canonical payload plus all current primary/root guards before the sink boundary.
Readonly accepted lineage permits its own sending reservation; mutation/ancestor
validation does not bypass sending uncertainty. Renewal never changes notices.
Historical sends cannot be undone by a later raced revocation; no exactly-once
external-delivery guarantee is claimed.

New connected PHP cases cover expired/post-completion renewal, lease shape/boot/
sequence/profile drift, pending/uncertain commits, mutual exclusion, actual new
queue claims, global-domain ABA, exact worker/attempt ownership, rejected own-route
changes, reproof lineage, coalesced/sent notices and renew→reproof→renew floors.
The dedicated disposable MariaDB script is extended from five to twelve authored
scenarios, using actual migrations/transactions/row locks and separate processes
with explicit fake OS observations. Those extensions require their own CI result;
passing older SQL cases is not evidence that they ran. Local PHP/MariaDB execution
is unavailable in this executor; parent validation precedes publication. No fresh
server observations, host installation, production migration or acceptance is
inferred from any fixture result.

## Root renewal sequence and restricted read composition (source only)

`frontend_renewal.Coordinator` composes the existing fixed source channel's new
bounded pending-only `renewal` and clear-only `renewal-check` projections with `FrontendActivationLedger::renewalState`. It
reads only an accepted ledger row with a currently pending exact sequence, the
latest completed maintenance job/attempt, current epoch/FPM acceptance and stable
lineage. Fresh repeated reads bracket every root write; no application-provided
context, lease, path or proof is input to this coordinator's request API.

The explicit `activation-read-v1` grant policy is config/acceptance-hash pinned.
It requires SELECT on exactly the original eight tables plus both activation
ledger/outbox tables, rejects every write (including legacy acceptance/fence
writes), active roles and excess grants, and is valid only for the DB identity.
The existing `legacy-v1` eight-table policy is unchanged. Readonly composition
cannot enter the ordinary SQL mutation bridge. This is source policy validation,
not SQL GRANT execution, account provisioning or proof of server enforcement.
No installer selects it or changes privileges. Applying an independently reviewed
future principal/profile and proving its actual permissions remains a server gate.

Root sequence state reuses private Registry SQLite/leases (`synchronous=EXTRA`)
and owned no-follow Files primitives. Shared ArtifactJournal global then service leases exclude configuration/FPM
coordination, followed by renewal-journal global then service leases for renewal
serialization. Shared artifact/frontend uncertainty refuses before reservation. Reservation persists a pending per-service generation/core floor
before an exclusive immutable sequence lease file is written and fsynced. A
same-generation request requires the identical context core, exact next sequence,
same boot and strictly later observation. A new generation starts at sequence1;
old generations and missing-floor sequence jumps refuse. Every incomplete
reservation blocks automatic renewal across this journal. No adoption, deletion,
cleanup or automatic reconciliation is provided. Immutable older lease files may
remain; currentness requires the journal's exact completed floor and matching
bytes, plus fresh SQL and independent observations, never a file alone.

The constructor-injected root observer must independently verify an already
accepted v2 serving core/receipt/profile/bundle/route/generation/boot and every
fresh parser/worker/drain/TLS/serving observation. SQL hashes are assertions to
compare against those independent roots, not trust anchors. There is no production
observer, v2 serving producer/reader registration, root transport entry point or
activation switch. Default composition refuses. The existing v1 evidence consumer
is unchanged and cannot consume these renewal artifacts or establish v2 trust.
The store writes only the derived readiness renewal namespace in explicitly
provided owned trees, never Apache configuration or services. Production packaging,
prior-root acquisition, peer authorization and consumer wiring remain held.

Fifteen Python owned-tree/policy cases and four authored PHP unit groups cover connected
source/channel/store boundaries, restart/floors, malformed/stale identities,
revocation, role/source drift and uncertain writes. The PHP connected fixture uses
actual SQLite authority and dispatcher calls through a Python pipe, explicit fake
prior-root observations and owned temporary files; it is not host acceptance.
Five additional disposable MariaDB policy scenarios consume synthetic grant rows,
verify actual dormant table availability and refuse the actual privileged fixture
identity. They create no principals or privileges and do not prove permission
enforcement under a restricted account. PHP/MariaDB execution is pending parent
validation/CI; local Python results are recorded in the handoff.

The optional `grant_policy=activation-read-v1` config field is recognized by both
PHP primary and Python root source policy only under the independently pinned
config/acceptance hashes. It is an explicit **readonly source profile**, not a
production activation switch: ordinary Python SQL and PHP mutation bridge entry
paths refuse this profile. It cannot simultaneously serve as the legacy writable
DB principal, and an installer must not replace the active legacy grants with it.
No account/grant migration or coexisting-writer configuration is supplied. A
future runtime rollout must compose an independently approved readonly source
principal/profile alongside the separately authorized conditional-acceptance
writer; the current source profile is sufficient for isolated renewal reads and
is intentionally incapable of those writes. Admission-role borrowing refuses.

## Coexisting reader and protected renewal peer (source only)

The optional `frontend_read_version` integer1 plus distinct positive
`frontend_uid` are an all-or-nothing coexistence contract. They cannot be mixed
with the earlier isolated `grant_policy` profile. Native acceptance must pin
exactly db/admission/frontend configuration hashes. The writer retains its
existing `sitecritter-native-db` Unix identity, fixed `sitecritter_native` DB
principal, eight-table policy and conditional-acceptance permissions. The
frontend reader uses distinct `sitecritter-frontend-read` Unix UID/primary GID,
fixed `sitecritter_frontend` DB principal and only
`/etc/sitecritter/native-frontend-db.json`; its policy is SELECT-only ten tables.
The reader gets only its primary/readiness groups, never control or writer
membership. The PHP process reads only its own credential file. Root validates
all credential hashes and identities before fixed-argv reader execution. No
request chooses role, credentials, path, source, groups or policy.

The new reader's config-byte hash is a new source identity. Existing activation
cores pinned to an old credential config deliberately refuse this channel, even
if both connect to the same database. A new coexistence activation must acquire
its pins through the new reader from the outset. A held old-core transition or
reinstallation/cutover policy is not implemented or silently inferred.

The existing control frame/connection handler now recognizes three additional
strict version1 identity-only operations: `frontend-renewal-write`,
`frontend-renewal-pending`, and `frontend-renewal-current`. Their entire payload
is operation/version plus positive activation_id/job_id/attempt_id/sequence.
Only the configured worker peer may request them, only in the coexistence
profile. DB and frontend-read peers cannot impersonate this client. The client
requires kernel root peer identity, bounded framing/deadlines and an exact
operation/identity/hash/generation confirmation. Pending confirmations cannot
stand in for clear-state confirmations or public serving acceptance.

`frontend_renewal.peer_factory` explicitly composes the existing Coordinator.
It derives every core/lease from fresh protected SQL and requires the independent
root observer and durable journal/floors/owned files. The ordinary installed
root factory refuses these operations before opening state. No listener, default
connector, service registration, worker activation or observation implementation
is enabled. `PeerFrontendActivationObserver` keeps observation production in its
separate trusted delegate, while publication/current checks use the identity-only
peer. The default peer and ordinary observation provider stay unavailable.
All root effects remain readiness-only, with existing shared configuration leases
and uncertain-state fencing. PHP rechecks the exact pending/clear SQL projection
before and after each confirmation; SQL clear occurs only after pending-root
verification, followed by clear-root verification.

Connected fixtures use two PDO connections to one owned temporary SQLite file,
synthetic process/grant metadata, actual PHP authority/ledger/source dispatch,
Python fixed-source transport, an owned Unix socketpair with explicitly faked
kernel-role mapping, and actual owned root sequence journal/files. They exercise
writer/read separation, pending-to-clear checks, unknown acknowledgements and
retry denial. These are software boundary tests, not actual restricted-account,
protected-host-socket, observation or deployment acceptance. No users, privileges,
security settings, credentials, production data or host paths are created/changed.
Fresh-server privilege/peer/isolation/Apache/TLS/worker/drain/reboot acceptance
remains external. Production packaging/connector registration, a genuine observation
producer and any reviewed old-core cutover remain source/rollout work outside this
increment; none is enabled here. No main merge, deployment or native enablement is implied.

## Fixed client connector and pinned dependency closure (source only)

The existing native bundle allowlist now includes `frontend_inputs.py`,
`frontend_transport.py`, `frontend_generation.py` and `frontend_renewal.py`.
Existing native installer approval and policy verification require this complete
closure; an old twelve-file approval is not silently expanded. No source staging,
installation or acceptance is performed by adding the allowlist. Existing generic
release packaging carries these tracked bodies; the independently approved root
bootstrap must still stage/verify them before any accepted native command.

The explicit fixed command `control_plane.py client-frontend-renewal` selects
worker policy before constructing it. It reads one identity-only line plus EOF,
at most4096bytes, under an overall four-second deadline; roles/credentials/paths
are not arguments. After verifying the entire bundle it loads the existing four
core dependencies and frontend inputs→transport→generation→renewal, registers
only the verified control module under its canonical import name, and rejects
foreign loaded modules. The isolated tests cover canonical and simulated
`__main__` alias contexts as well as source drift/missing bodies.

`frontend_renewal.Connector` verifies the fixed control socket's root-owned,
nonwritable no-follow ancestors and exact socket UID/GID/mode/link metadata,
connects only the existing fixed path, requires kernel root peer identity, and
compares endpoint identity again after exchange. One monotonic budget covers
connect/send/reply/confirmation. It delegates protocol/floor checks to the
existing peer exchange and coordinator. Constructor metadata/socket seams are
trusted owned-fixture dependencies only, never worker request fields.

`NativeFrontendRenewalPeer` is an explicit concrete PHP adapter, not a default
observer registration. It invokes only the fixed isolated Python command with a
minimal environment. Its existing-process adapter checks argv, full-duplex
nonblocking pipes, one4KiB combined output bound, stderr/exit status, a4.5second
absolute deadline and child cleanup. Replies require a unique exact JSON roundtrip,
operation/identity/purpose/digests/generation and one terminal newline; the outer
observer still compares independently derived context/receipt commitments and
brackets SQL pending/clear authority. A timeout or uncertain acknowledgement
never retries; SQLpending and root sequence floors retain their existing truth.

Tests use owned pipes/child processes/socketpairs/temporary trees and explicit
fake metadata/observations. The connected PHP test composes the concrete adapter
through an injected process seam and real Python connector/root coordinator;
the local process implementation is tested separately with an owned PHP child.
This is composed software-boundary coverage, not execution of an installed fixed
CLI or evidence of a protected host socket. PHP/MariaDB validation remains pending
in the local executor and must be supplied independently before publication.

The ordinary root factory still refuses these frontend operations before opening
state, and no genuine observation producer is supplied. The default PHP peer
remains unavailable. Native configuration stays disabled; no listener, accounts,
grants, credentials, service, security setting, host files or production state is
created or changed. Real privilege/peer/isolation/Apache/TLS/worker/drain/reboot
acceptance and deliberate runtime wiring remain held for the owner-supplied
fresh server and subsequent reviewed source integration.

## Alternative measured runtime coverage (test only)

The cloud coding executor has Python but no Apache/PHP/MariaDB; it makes no new
Apache result claim. Existing exact-head CI already measured54 rootless Apache
mapping requests and56 admission requests for the single-tenant renderer. The
new test-only suite targets the previously unmeasured complete
`ApacheFrontendCandidate` output: multiple vhosts, permanent default/panel denial,
held/retired tombstones, removal of the last tenant, and hostname rebinding.

`ApacheFrontendParserFixture.php` invokes the actual pure renderer without an
Application/database and emits five source candidates. Python validates their
framing/disabled latch/digest and uses already installed Apache/PHP only. CI uses
`--require-tools`: a missing parser or module fails that step; it never installs
packages or changes host policy. Local capability mode explicitly reports
UNVERIFIED instead of counting unavailable parsing/HTTP probes as passes.

The harness uses Apache's documented `-t` syntax test and `-S` vhost dump,
then a separate rootless `-X` process with owned config/log/runtime files and a
loopback ephemeral listener. See the [Apache command reference](https://httpd.apache.org/docs/2.4/programs/httpd.html).
It verifies a deliberately invalid directive is rejected, observes the actual
deny-first default, and checks the selected vhost's fixture response header
alongside403 denial for static/PHP/index/hidden paths and case/port Host variants.
The full candidate is also exercised without authorizer, setenvif, authn, proxy,
or rewrite modules. All normal vhost/Require ordering and requirements remain;
only exact fixture ports/backend endpoints are relocated and a response-header
marker is added. No production path, port991 or tenant FPM socket is contacted.
A separately rendered admission-enabled single-vhost positive control must first
reach both the permissive synthetic authorizer and responder canary through real
Apache. Only then are counters reset for the unchanged disabled candidates. This
excludes unavailable apparatus as a reason for apparent denial. Candidate
responder contacts and content exposure fail. The control is test apparatus, not
a production acceptance or a modification of any candidate authorization.

These assertions measure the actual installed parser, vhost selection and source
candidate's permanent denial. They do NOT prove positive serving acceptance,
TLS/SNI/certificates, real tenant PHP/FPM, kernel identity separation, protected
endpoint ownership, SQL freshness, graceful worker drain or fresh-server install.
No native activation, system service/configuration, users/grants/credentials,
security/network settings or production resources are touched.

`AlternativeRuntimeEvidenceTest.py` separately measures real SO_PEERCRED over an
owned Unix socket and child process: observed PID/UID/GID must match the child,
not a forged payload. A real unprivileged socketpair is rejected by the existing
root-peer check before transmission. These positive kernel measurements do not
claim a root daemon or cross-account isolation. The remaining tests self-check
the Apache harness digest, instrumentation and synthetic FastCGI wire endpoint.
Runtime source and unavailable defaults are unchanged by this test increment.

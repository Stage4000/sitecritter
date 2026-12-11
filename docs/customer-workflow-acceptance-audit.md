# Customer workflow acceptance audit

Reviewed against `platform-development-plan.md` (product summary, resolved v1
decisions, Phase 1–6 exit criteria and operational stories), the routes in
`bootstrap/app.php`, implementation services, views and the actual test suite.
Audit baseline: `7e8df08901267df352aebd15269db7e258c11a6f`. This is an implementation
inventory, not production or fresh-appliance acceptance. Tests using SQLite,
synthetic providers, fake runtime adapters and generated browser fixtures establish
only their stated component boundaries. Passing more helper tests does not make
the purchase-to-live-site or real-mail journeys work.

| Customer workflow | Actual implementation | Default/disabled behavior and missing code | Source evidence and existing proof | Missing end-to-end acceptance |
| --- | --- | --- | --- | --- |
| Signup/account | Customer+user+role creation in a SQL transaction; password verification, portal sessions, login/register rate limits, logout and role-aware navigation. Failed forms now retain only bounded, escaped identity fields; legacy session credentials are scrubbed and unexpected errors are redacted. Empty CSRF values fail and rejected logout reports failure. | The routed /account workflow edits personal and shared business names with fresh authorization, atomic writes and stale-tab conflict handling. A queued mail-only, one-use password reset flow has generic request feedback, bounded admission and session generation checks. Its job stores only a reset row ID; a private configured recovery key lets the worker derive the link from a stored nonce, while only the token hash persists after delivery. The default log transport or missing key leaves recovery unavailable. Verified contact-email changes remain absent. Retained identity is one shared session slot, not per-tab draft storage; users must re-enter passwords after errors. | `AuthController`, `AuthService`, `Support/helpers.php`; rate-limit and adversarial auth privacy tests. `Integration/AuthPrivacyTest` exercises actual MariaDB signup, role assignment, password verification, duplicate/rollback errors, retry/logout and real PHP session files using synthetic identities. | Browser-to-deployed-host session lifecycle, configured key and mail delivery, worker availability, and verified contact-email changes. Synthetic reset route/MariaDB/Chromium proof does not establish production cookie or mail delivery behavior. |
| Billing/subscriptions | Orders, invoices, payments, local recurring subscriptions, renewal/collection sweeps, hosted Stripe Checkout and signed webhook settlement. Recurrence generates invoices; it is not a Stripe-managed automatically charged subscription. | Stripe needs configured credentials and webhook delivery. Before this change, signed completed-but-unpaid or mismatched sessions could settle invoices. This change requires paid status, amount/currency/tenant binding and serializes settlement. No customer cancellation/refund/credit/payment-method-management routes; immediate Stripe payment-failure handling is absent. Stripe dispatch/settlement explicitly supports the existing USD catalog only: exact positive cents, up to 99,999,999, without rounding or currency conversion. Unsupported imported currencies, mismatched invoice/order amounts or currencies, and inconsistent linked subscription/customer state fail closed. Multi-currency pricing/display is not implemented. | `BillingService`, `StripeService`, `WebhookController`; `StripeServiceTest`, renewal/enrollment tests; new `BillingSettlementAcceptanceTest` and `Integration/BillingSettlementTest` exercise real settlement and purchase/queue behavior. | Authorized Stripe test-mode checkout/webhook/delayed-payment/retry acceptance. No real API calls in this work. Renewal payment, eligible reactivation state and the tenant-bound SQL job now commit together. Real MariaDB failure/retry and concurrent same/different-invoice cases exercise this handoff. Queue durability is not proof of successful native activation or notification delivery. |
| Purchase/provisioning | Customer plan purchase creates order/service/invoice/subscription; paid settlement queues a tenant-bound provisioning job. Worker records steps, attempts and lifecycle events. | Production application constructs `UnavailableHostingRuntime`. Website provisioning preflights that adapter before creating site state, so a normally purchased hosting service cannot become active in the default application. Native identities, per-service PHP execution/resource limits, database creation and customer vhost serving are not implemented by the optional coordination wrapper. | `CustomerController::createOrder`, `BillingService`, `ServiceLifecycleService`, `ProvisioningService`, `Application`, `HostingRuntimeService`; runtime/enrollment/interleaving tests with explicit synthetic backends. New MariaDB billing test stops at the durable provisioning queue and asserts the unavailable runtime. | Accepted native runtime implementation plus privileged single-node isolation/provisioning rehearsal. A queued job is not a live site. |
| Hosting/domain/DNS/SSL | Domain attachment, registrar search/register/renew/sync jobs, DNS records/presets, delegation lookup, BIND zone renderer/reload adapter, certificate queues and certbot RFC2136 adapter. | Registrar, DNS runtime and SSL default to simulated modes. Namesilo HTTP and BIND/certbot adapters exist but are not activated or accepted. Simulated SSL tracks dates, not a served certificate. No accepted customer-domain Apache/PHP vhost/TLS binding is supplied by the control-plane HTTP vhost. | `DomainService`, `RegistrarService`, `DnsService`, `BindAuthoritativeDnsService`, `SslService::issueCertificateMaterial`, `AcmeDnsCertificateService`, `InstallerRenderer`; registrar/delegation/BIND/ACME policy and synthetic-command tests. | Authorized registrar test resources, controlled authoritative delegation and ACME staging, plus native serving/binding implementation and rehearsal. Domain registration billing/renewal reconciliation also needs an explicit accepted business workflow. |
| DIY builder/publish | Template/blank start, multiple-page creation/editing, structured draft revisions, preview, section ordering, settings, uploads/Pixabay adapter, forms, quality checks and file rendering/publish/unpublish. | Usable editor behavior is tested on synthetic/already-active sites; it does not bypass the unavailable provisioning runtime for a new paying customer. No page-delete or revision-restore routes exist, so README “CRUD” is broader than exposed page operations. Imports are best-effort JSON/HTML/ZIP parsing, not proven site.pro fidelity. | `BuilderController`, `BuilderService`, `ImportService`, `PublicFormController`; real SQLite controller/service/view tests and native browser editor regressions; existing rendering/enrollment/quality tests. | Normal paid-customer launch through an accepted hosting backend, real domain serving, multipart browser upload/public form journey, and representative import-fidelity acceptance. No real Pixabay calls/downloads were used. |
| Email management | Hosting-child email records, mailbox/password/status/quota/responder/forwarder UI and SQL, Maildir creation, JSON metadata, generated DNS guidance and drift checks. | Mailbox “active” follows local directory/JSON creation, not confirmed Dovecot authentication or Postfix routing. No native mail auth/routing/forwarder/responder adapter consumes this state; package installation alone does not implement it. Password changes/holds alter SQL/JSON, with no proof of login/sending/receiving control. | `EmailService::handleMailboxProvision`, `persistMailboxState`, `applyServiceHold`; `ProvisioningService::provisionEmailService`; mailbox policy/lifecycle tests. Source has no Postfix/Dovecot userdb/passdb integration. | Native mail implementation and accepted synthetic-account IMAP/SMTP login, send/receive, holds, forwarder/responder and restoration tests on an authorized isolated host. This is missing code as well as missing integration proof. |
| Suspension/reactivation | Queue-backed lifecycle transitions, parent/child holds, builder hold-page rendering and restoration of published output; stale intent and publication fences. | Custom hosting stays blocked by unavailable runtime. Mail holds currently change metadata rather than established native access. A successful synthetic lifecycle test does not establish website interception or disabling mailbox login/sending/receiving. | `ServiceOperationsService`, `ServiceLifecycleTransaction`, `HostingRuntimeService`, `EmailService`; runtime/interleaving/child publication tests and actual MariaDB contention/interruption cases. | Accepted real website and mail interception/restoration under staff and overdue-payment actions, including worker interruption and conflicting generations. |
| Backups/restores | Local builder content/settings snapshot creation, integrity checks, admin restore history, daily sweep, encrypted offsite payload/SFTP adapter; separate offline file-tree/recovery-material tooling. | Routed `BackupRecoveryScope` supports only `builder_metadata`; custom files, application databases, uploads and mail are explicitly false. Standalone file-tree tooling and valid checksums do not establish full routed service restore. Offsite replication is disabled by default. Unpublished structured-database recovery work is owned by the offline desktop and is untouched. | `BackupRecoveryScope`, `BackupService`, backup snapshot/encryption/replay/scope tests, recovery CLI tests. `docs/hosting-runtime-foundation.md` documents the launch boundary. | Integrate/review offline recovery work after reconciling main, then authorized full custom PHP/database/assets/mail restore and encrypted offsite/interruption rehearsal. Never infer file/provider rollback from SQL transactions. |
| Installation/updates | Ubuntu bootstrap, renderers, migration/health/status CLIs, immutable target selection, verified private local artifact option, ownership/recovery guards. | Privileged bootstrap has not run in this environment. Hosted Ubuntu CI is preloaded; component tests are not a minimal fresh install or reboot. Updates/interrupted migration recovery remain blocked. The original requirement is one GitHub-distributed bootstrap automatically fetching all payloads: credential-free local acquisition is an alternative, not proof that the private-repo one-file download requirement works. | `install/ubuntu-24.04/bootstrap.sh`, `release-artifact.py`, installation guide; 22 unprivileged installer checks, 20 artifact checks, actual migration CLI acceptance. Private exact-source packaging was verified without upload. | Authorized privileged disposable rehearsal; clean restartable host for minimal-machine/reboot proof. If retaining the original automatic private GitHub route, separately approve/test a legitimate release access/distribution design; local artifacts need only trusted handoff. |
| Administrator operations | Admin guards/CSRF, customer/service/job/audit dashboards, product+plan creation, templates, lifecycle actions, sweeps, alert acknowledgement and restore queueing; automatic worker retries and restricted lifecycle recovery CLI. | Operational foundation, not full staff/RBAC/customer-management tooling. No failed-job retry route, plan-edit/delete journey or general account-recovery UI. Several provider failures/native states cannot be repaired through current portal actions. | `AdminController`, `CatalogService`, `JobQueue`, `OperatorAlertService`, `bin/recover-lifecycle-job.php`; admin-view, interrupted-job, queue/lifecycle tests. | Supported-DB browser authorization/action acceptance; then synthetic real-host failure diagnosis/retry/restore and delivery of operator alerts. |

## Shared customer-controller role boundary

The shared customer guard now requires the `customer` role and a customer binding
before dashboard/catalog reads or billing, domain, SSL and mailbox actions. Signed-in
staff, member and roleless identities no longer pass this guard merely because they
are not administrators. Administrators retain their existing `/admin` redirect.
`CustomerControllerAccessTest.php` exercises each guarded action with these denied
identities and verifies that an ordinary customer still reaches the existing CSRF
guard. This is controller-level regression evidence; it does not establish full
application RBAC or supported-database/browser authorization acceptance. The
separate site-detail and manual-backup authorization checks remain in place.

## Highest-impact safe change selected

Payment authority is an executable service defect, independent of native-host
access and the offline recovery lane. Signed Checkout completion used to be enough
to mark an invoice paid, even without paid status or matching invoice value and
tenant. The fix waits on unpaid completion, accepts later asynchronous paid
confirmation, requires a complete payment-mode Checkout Session and canonical
invoice/customer metadata, matches positive amount and currency, and locks the
invoice before deciding whether it was already settled. MySQL/MariaDB settlement
requires all participating tables to use InnoDB. Canceled or inconsistent
invoices fail closed. Duplicate delivery cannot advance the same invoice twice.
Tests include invalid signatures, malformed/mismatched evidence, delayed payment,
retry after SQL failure, ambient transaction preservation and actual MariaDB
cross-process contention, late-transaction rollback/retry and nontransactional-table
rejection. Native runtime and update gates stay disabled.

This is not complete Stripe acceptance, refund handling or a distributed payment
ledger. The existing catalog and dollar-only views establish a USD boundary; arbitrary-currency multiplication is no longer allowed at the payment boundary.

Renewal reactivation now uses the existing SQL jobs table as the durable handoff:
payment, subscription advancement, reactivating state, customer-bound job and
audit/notification records share the owned settlement transaction. Locked service
and subscription reads serialize different invoices for the same service; a
reactivating service does not receive another automatic reactivation. Queue or
later SQL failure rolls the entire handoff back, so signed delivery can retry.
Foreign service/subscription links and duplicate service items fail closed.
Native preflight remains capability/target validation only; unsupported custom
hosting stays suspended with a transactional blocked audit entry. Manual holds
and already-active services are not reactivated. No worker, filesystem or provider
effect occurs inside settlement. Tests include persisted builder jobs after the
webhook process exits, tenant-transfer rejection before worker effects, and actual
concurrent renewal deliveries.

This closes the new-payment-to-queue interruption window, not all lifecycle
execution semantics: workers retain existing retry/exhaustion and stale-intent
policies. No host/mail worker was executed in this milestone. Previously paid
invoices stranded by the old boundary are not automatically repaired; existing
operator actions remain necessary. Native acceptance and mail delivery remain
separate gates.

Stripe's primary references describe [payment status and delayed-success events](https://docs.stripe.com/checkout/fulfillment.md?payment-ui=stripe-hosted),
[Checkout Session fields](https://docs.stripe.com/api/checkout/sessions/object),
and [signed webhook delivery/retries](https://docs.stripe.com/webhooks).
No example instructions to install a CLI, register endpoints or call providers
were executed during this audit.

## Exact USD payment boundary

The current `CatalogService` creates USD plans and the UI formats dollar amounts.
Checkout and signed settlement now require consistent USD invoice/order money and
linked subscription currency/tenant binding. The same parser reads DECIMAL strings
as exact positive cents, rejecting whitespace, signs, exponents, grouped numbers,
partial cents, non-finite/lossy floats and values outside 1–99,999,999 cents. It
preserves existing valid integer/float helper calls; database invoice insertion
now passes decimal strings. No exchange rate or altered plan price is introduced.
Unsupported imported currencies fail visibly instead of being multiplied by 100.

The eight-digit range follows the [PaymentIntent amount contract](https://docs.stripe.com/api/payment_intents/create),
and [Checkout unit amounts](https://docs.stripe.com/api/checkout/sessions/create)
use integer minor units. [Stripe currency rules](https://docs.stripe.com/currencies)
distinguish currency exponents and payment-method/account limits. Representable
one-cent fixtures do not prove that a real payment method/account accepts a
one-cent charge; provider-specific minimums and availability remain external
acceptance. No provider request occurred: Checkout responses use synthetic closures.

Tests cover exact cent boundaries through actual MariaDB DECIMAL persistence,
mocked Checkout failure/retry, signed amount/currency mismatch, duplicate delivery,
unsupported/mismatched money and rollback/retry of initial or renewal subscription
currency conflicts. Checks before Checkout are snapshots; signed settlement
revalidates authoritative invoice/order state under its existing transaction.
There is no lock held across provider I/O. Catalog authoring now validates exact USD decimals before opening its transaction,
stores canonical DECIMAL strings and rejects partial cents, overflow, malformed or
non-finite values without partial product/plan/audit writes. Zero and the full
DECIMAL(10,2) storage range retain their exact values. Purchase and renewal entry
paths independently reject unsupported currency or amounts outside the existing
payable range before creating orders, services or invoices; stored prices are
never rewritten. Zero-price/free activation and larger-charge payment policies
are not invented by this guard. Real MariaDB acceptance drives the actual admin
and customer POST routes, authorization/CSRF, catalog rollback, client price
spoofing, stored-price rejection and corrected renewal retry. Multi-currency catalog/display/ledger support requires an
explicit product decision and implementation, rather than a generic exponent map.

## Remaining workflows ranked by customer impact

The [native source assessment](native-hosting-source-assessment.md) now documents
the concrete architecture and an implemented per-service PHP-FPM configuration
renderer/read-only CLI. Actual generated INI and database/CLI negative binding
tests replace a missing configuration-generation component; they do not establish
daemon acceptance, Unix isolation or live serving. The default adapter and all
activation/update gates remain closed.

Tenant Apache HTTP configuration and ownership-bound read-only rendering are now
implemented as the next source component: canonical document roots, fixed chroot
FastCGI mapping, explicit domains/Host checks, conservative cross-service/control-
plane origin exclusion, and deny-only held lifecycle output. Domain/path/injection
and database lifecycle rendering regressions are supplemented by an unprivileged
request fixture using already installed Apache modules and a synthetic FastCGI
wire responder. An explicit request PASS in CI establishes static delivery, exact
Host denial, actual forwarded script/query parameters, traversal/symlink denial
and held/reactivated behavior for that temporary configuration. Missing tools
are reported as unverified with no package installation. The fixture relocates
only the port and socket; it does not execute PHP-FPM or establish OS isolation.
Privileged publication, TLS, native execution and negative OS isolation acceptance
remain open.

Native account/directory preparation now has a create-only, hold-first source
orchestrator and fixed tenant policy, with adversarial fake-backend regressions.
It requires current authorization and verified ownership/state at each boundary,
preserves partial resources for re-observed retry and returns no runtime receipt.
The default backend is unavailable and the component is not wired into purchase
or runtime activation. Privileged native effects, durable host registry/fencing,
existing unmanaged-directory reconciliation and accepted OS isolation remain
missing integration requirements; fake preparation is not paid-site delivery.

1. **Paid purchase to a live isolated site:** default hosting runtime is unavailable;
   native identities, PHP/database/resource isolation and customer vhost/TLS binding
   still need implementation and authorized isolated-host acceptance. A durable
   provisioning job does not close this primary service-delivery gap.
2. **Usable business mail:** native Postfix/Dovecot authentication, routing, holds,
   forwarders/responders and accepted send/receive remain missing/unverified.
   Current Maildir/SQL/JSON state does not establish a functioning mailbox.
3. **Complete service recovery and safe updates:** reconcile the offline database
   recovery work with current main, review/integrate it, then prove full files,
   databases, uploads/mail and offsite restoration/interruption on an authorized
   target. Runtime/update activation stays closed.
4. **Real billing lifecycle:** controlled Stripe test-mode checkout/webhook/delayed
   payment acceptance remains; cancellation/refunds/payment-method management and
   immediate payment-failure handling are missing customer operations. No real
   payment, refund or provider action has been performed here.
5. **Installation and domain delivery:** privileged minimal-machine/reboot rehearsal,
   legitimate release handoff, controlled registrar/DNS/ACME staging and real-domain
   serving acceptance remain. Existing components/adapter tests are not full install
   or live-domain proof.
6. **Account and operator self-service:** configured real-mail recovery delivery, verified contact-email and
   verification journeys; staff/RBAC/account management, failed-job retry UI and
   broader plan management remain source-implementable gaps. Recovery must be
   designed without claiming mail delivery from queued/logged notifications.

## Grouped remaining dependencies

1. **Implementation backlog, no owner machine intrinsically required:** account
   recovery/profile/verification; missing customer/admin workflow operations. Native
   hosting/mail still need real implementation, not just acceptance paperwork.
2. **One explicitly authorized disposable appliance lane:** native runtime/mail
   isolation and access implementation validation; privileged install, serving and
   failure/retry rehearsal. Existing hosted CI can exercise a preloaded host if
   separately authorized; minimal-machine/reboot proof needs a clean restartable
   target. No privileged work is authorized or executed here.
3. **One controlled external staging lane:** Stripe test-mode events, registrar
   resources, delegated test DNS/ACME staging and mail delivery identities. Keep
   real production customers/payments/mail out of acceptance.
4. **Recovery integration lane:** offline desktop work reconciled against the new
   main, followed by full site/database/assets/mail and offsite restore rehearsal.
   Updates stay closed until that acceptance exists.
5. **Distribution choice:** trusted local artifact/script handoff needs no new
   access service. Original automatic private GitHub delivery remains separately
   unverified and must not be counted as closed by the local alternative.

These are not all owner-dependent blockers: the first group contains meaningful
remaining product work. No claim of overall service completion is justified.

## Customer profile source milestone

`ProfileController`, `CustomerProfileService` and the `/account` routes provide
name self-service for active customer-role users and active customer accounts.
The existing sign-in/billing email addresses are read-only; credentials, roles,
activation, ownership and payment data are not editable. Shared business-name
changes are scoped to the current customer account; personal names to the current
user. No messages, provider actions or background jobs are dispatched.

Profile writes lock current customer, user and role state, atomically save both
names with a value-free audit record, and reject stale versions. Identical repeated
submissions are verified no-ops. Conflict responses display current saved names
alongside retained submitted edits for an explicit review/retry. Field/save errors
preserve the original version, preventing silent stale-tab overwrite after errors.
Bounded noncredential drafts are rendered inline only after authorization and CSRF;
they are never put into session old-input storage. Account identity binding rejects
forms from a different signed-in user/customer before retaining submitted names.

With JavaScript, Save names posts to the same scoped route and updates the page
inline. The JSON acknowledgement contains only the authorized identity, saved
names and revision captured inside the write transaction. A single request may
run at a time; typing remains available and edits made during a save stay unsaved.
Conflicts show the current saved names before a second explicit save can use that
revision. Validation retains the original revision, and access/session failures,
redirects, malformed responses, network loss and timeouts retain the draft without
automatic retries. A restored-page generation cannot consume an earlier pending
acknowledgement. Status and field errors are announced inline without moving focus;
unsaved or pending edits retain the leave-page warning. Native page submission
remains available when JavaScript or the fetch APIs are unavailable.

`CustomerProfileInputTest`, real MariaDB `Integration/CustomerProfileTest`, and
intercepted browser `Browser/CustomerProfileTest.mjs` cover limits/escaping, atomic
failure rollback, retries, multi-user/tab conflicts, authorization and canceled
navigation/Enter/button behavior. Browser cases also cover two viewport widths,
no-reload saves, receipt normalization, typing during delayed responses, duplicate
submission, conflict comparison, lost acknowledgements, safe error display and a
simulated persisted pageshow. This is component/browser fixture proof, not
deployed session/transport acceptance or account recovery/email verification.

The application native runtime remains unavailable. The separately reviewed
preparation broker milestone below implements part of the executor source; it
does not make the customer hosting workflow usable or enable execution.

## Preparation broker source milestone

The [native source assessment](native-hosting-source-assessment.md#preparation-broker-source-milestone-not-installed-or-activated)
describes the separate Python executor, root-owned policy/registry boundary,
standalone read-only PHP primary authority and default-disabled PHP client.
The protocol accepts only operation/job/attempt identifiers and independently
requires current tenant-bound paid provisioning intent. Durable generation floors,
private resource attestations, no-follow descriptor creation, exclusive directory
publication and conservative pending-state reconciliation are implemented in
source. The application, worker and installer do not invoke or install them.

Owned unprivileged tests exercise actual directory/SQLite/lock/socket/process
behavior, while account commands and ownership changes remain synthetic. Real
MariaDB tests exercise the standalone authority class, not its privileged entry
or production credentials. Client tests cover disabled defaults, bounded frames,
binding and redacted failures. A receipt is only `prepared_unpublished`; private
registry held state is not an authoritative Apache/FPM hold or proof of isolation.

Remaining native gates: independently accepted root-owned installation and
never-published root inventory, dedicated worker identity/read-only authority
credential/socket provisioning, disposable privileged account/filesystem rehearsal,
authoritative admission/denial, real FPM/resource isolation and safe customer
artifact publication. Existing/unmanaged application directories require explicit
reconciliation; no name-based adoption or file rollback is provided. No host,
credential, runtime/update gate or provider setting changed. Offline database
recovery work remains separate and must reconcile the new main before publishing.

## Request-admission decision source milestone

The [native assessment](native-hosting-source-assessment.md#request-admission-source-milestone-disabled-and-not-installed)
now documents a default-disabled bounded admission handler, root-owned readiness
reader, standalone primary PDO authority and empty acceptance-generation table.
It requires exact current host/service/customer/lifecycle bindings and matching
root readiness generation, with no positive cache. Held/missing/malformed/stale
evidence denies; health leases expire after five suspend-aware seconds from the
observation start and cannot cross boot IDs. Real MariaDB and owned-file tests
exercise this decision logic; readiness/health remains synthetic.

No customer workflow is activated by this source milestone. Protected FastCGI
transport, Apache enforcement for all static/PHP requests, root health producer,
conditional lifecycle publication and real isolated FPM remain missing integration
and acceptance. Existing unavailable runtime/update gates and the offline recovery
lane are unchanged. New SQL acceptance rows alone cannot authorize a request;
the separate root readiness binding must match and remain current.

## FastCGI and Apache source integration

The native admission module now parses bounded FastCGI authorizer frames and
returns fixed allow/deny CGI status, while the new default-held
`ApacheAdmissionConfig` requires fresh admission for both static and PHP mappings.
Separate fixed-guest authentication and fresh authorization avoid combined authnz
decision reuse. Missing modules, failed transport or denied authority never grant
fallback access. The existing application/installer/runtime gates are unchanged.

Wire fixtures exercise real framing and owned sockets. The existing CI Apache
fixture now tests actual HTTP requests through the transport/core using synthetic
SQL/readiness and PHP responder state, with only unprivileged ephemeral endpoints.
This is not protected endpoint-substitution acceptance or real FPM health. The
legacy read-only site renderer remains source-only and unaccepted for installation.
Protected listener/service lifecycle, root health publication, primary composition,
conditional lifecycle acceptance and privileged isolation acceptance remain open;
see the [native assessment](native-hosting-source-assessment.md#fastcgi-transport-and-apache-enforcement-source).

### Tenant FPM lifecycle/readiness source milestone

The native source now derives root readiness from fresh unit/process/cgroup,
configuration, socket and built-in FPM ping observations, rather than accepting a
synthetic health flag. Tenant-bound durable generations hold delivery before
start/stop and preserve uncertainty after crashes; late probes cannot overwrite a
newer hold. Suspension does not depend on tenant-owned directory integrity.
A standalone PDO reader fences current customer/job/attempt intent. Owned-file,
crash/concurrency and disposable SQL regressions cover the implementation with
fake system effects only. Default execution remains unavailable and no platform
gate, service or host setting changed.

This closes an implementation dependency, not live hosting acceptance. Approved
root composition and protected monitor/listener installation, primary acceptance
publication and real FPM/service/isolation/fresh-machine/reboot proof remain open.
The conservative generated bare-PHP profile also needs application compatibility
acceptance. See the [source assessment](native-hosting-source-assessment.md#tenant-fpm-lifecycle-and-root-readiness-source).

### Conditional admission handoff and transactional revocation

A disabled-by-default source coordinator now accepts only completed current
customer/job/attempt intent matching fresh root generation, target, host set and
revocation epoch. Existing application lifecycle/domain/ownership/path writes
invalidate SQL acceptance transactionally through migration triggers. Reversing a
change cannot revive old readiness. Durable generation floors survive acceptance
and service deletion. Real disposable MariaDB plus owned lifecycle fixtures cover
handoff races, stale proofs, failures, application suspension and retries.

Implemented/source-tested: SQL publication, binding checks, current-read locking,
transactional revocation and root epoch propagation. Integration-unverified:
trusted root transport/policy composition and background refresh/installation.
Acceptance-dependent: actual FPM and protected endpoint behavior, application
compatibility, privileged failure/reboot and OS isolation. Runtime/update gates
remain disabled. SQL and filesystem publication are not an atomic transaction;
admission requires both sides. DDL/restore maintenance requires a held coordinated
reconciliation; offline database-recovery work remains separate.

### Protected composition and disabled installation source

The root broker/FPM observer, nonroot SQL publisher/monitor and separate admission
reader now have fixed protected entry points, strict accepted-manifest gates and
service/socket templates. Healthy same-intent renewal preserves its generation;
actual intent changes still rotate while held. Owned unprivileged tests cover
policy, peer/binding failures, overload, resource cleanup and interrupted disabled
installation. Real disposable SQL tests cover the composed dispatcher. No service,
account, credential, protected listener or runtime/update gate was activated.

Remaining source work includes application runtime adapter wiring, managed tenant
FPM/Apache configuration publication/reload, full native bootstrap orchestration
and held reconciliation/upgrade flows. Real grant, protected endpoint, capacity,
FPM/PHP compatibility, fresh-host/reboot and OS isolation acceptance remain separate.
The [full native inventory](native-hosting-source-assessment.md#full-native-hosting-readiness-inventory-after-composition)
records these boundaries; the new opt-in staging entry is not a complete appliance
installer.

### Native mail recipient lookup
The source-only lookup resolves a provisioned local inbox from a fresh primary
query. It requires matching customer, parent hosting service and domain and
refuses held, inactive, ambiguous, stale and malformed records. It returns no
credential or supplied absolute path and does not treat database failure as a
permanent recipient rejection. It is not connected to Postfix, Dovecot, DNS or
any listener. Maildir isolation and permissions, delivery-time authority, IMAP
and SMTP authentication, aliases and forwards still require protected native
integration and synthetic pilot verification.

A private pilot operator can exercise the lookup with
`bin/mailbox-recipient-plan.php CUSTOMER_ID EMAIL_SERVICE_ID`, passing a single
recipient on stdin. It refuses unless `SITECRITTER_PRIVATE_MAIL_PILOT=1` and a
dedicated local read-only database account is supplied via
`SITECRITTER_PILOT_MAIL_{DSN,DB_USER,DB_PASSWORD}`. The database endpoint must be
a Unix socket. Outside the exact expected customer/service scope, it returns
only an ineligible decision. A database outage exits 75 with no recipient or
database details. Keep the preview on the isolated pilot; it never opens a
listener, modifies an inbox, authenticates a user or sends a message.

Append `--local-alias` to preview a single saved forwarder whose destination is
a provisioned inbox on the same active email service. Both domains must still
belong to its active hosting parent. A source address that is also an inbox,
alias chains/loops, external destinations and holds are ineligible. The normal
inbox preview is unchanged and does not fall back to an alias. The local alias
reader additionally needs read access to `mail_forwarders`. This is a private
lookup, not a Postfix map, external relay or proof of native message delivery.

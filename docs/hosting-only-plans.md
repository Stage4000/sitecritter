# Hosting-only plans and explicit builder enrollment

Plan entitlement is not ownership of website files. Builder access and output now require both `plans.builder_enabled` and an explicit `websites.builder_enrolled = 1` on the destination website. Missing, null, or unknown enrollment values fail closed. Email service operations are unchanged.

## Compatibility and release gate

Migration `019_website_builder_enrollment.sql` only adds a `builder_enrolled` column defaulting to zero. It does not adopt existing websites from plan settings, page/revision history, publish status, or recognizable HTML. Existing pages, revisions, assets, plan assignments, and files are preserved.

This intentionally disables builder editing and automated output/lifecycle changes for legacy websites until their ownership is reviewed. Do not deploy this source as an unattended compatibility update. Back up the database and runtime before a staged rollout, inventory existing sites, verify ownership with the customer/operator, and accept migration and lifecycle behavior in staging before production. No migration or rollout is performed by adding these source files.

Legacy adoption is outside this increment. A populated directory, historical builder pages/assets, or unresolved import requires operator review; there is no force-adopt or overwrite option. A legacy provisioning placeholder is existing content too and is never silently removed or treated as proof of ownership.

## New paid Builder orders

For a new monthly Builder purchase, the order transaction saves `builder_month_from_ready` and the agreed rate on the subscription. Settlement records the invoice and one `builder_hosting_prepaid` event. While setup is queued or awaiting recovery, the customer can check the receipt on the service page. The subscription has no start, expiry or next invoice date.

Only the claimed customer job can create a workspace for this contract. It checks for an unused destination and an empty writable public directory before runtime setup, then rechecks the directory after the runtime confirms the exact active target. Under the current service and attempt locks it verifies the customer, plan, paid receipt and absence of any existing website. The workspace, enrollment, service activation, first month and audit commit together. The customer can begin with a blank page or a saved starter. Publication and its destination checks remain separate.

The first payment covers one calendar month in UTC with the shorter-month adjustment. The existing coverage and waiver tables also record these orders. The normal renewal sweep processes the new Builder contracts independently of the private pilot switch. A gap to the first of the month uses the same prorate and waiver rule below. An already aligned anniversary skips that step. Renewal settlement preserves the quoted dates, even when paid late.

On **Dashboard → Subscriptions**, an active first Builder month with matching dates, bound invoice and intact terms shows how billing moves to the first of the month. The anniversary is a calculation boundary. It can pass without an invoice. For example, a November 30 noon anniversary on a $12.50 plan leaves half a day in a 30-day month. That works out to $0.21, so the estimate shows $0.00. At $30.00 per month the same interval costs exactly $0.50.

The **service page** uses the verified first receipt for both Builder and pilot hosting. A recorded free period replaces the estimate with the exact waiver. For a balance or proof of payment, open the invoice. These read-only summaries never create a renewal or change coverage. Removing the presentation changes leaves all original receipts and scheduled work in place.

For recovery, reconcile the observed runtime, job attempt, event and original payment before retrying the original job. Never delete a conflicting website or file to force enrollment. A failed acceptance transaction leaves no new workspace or billing dates. A completed retry preserves the original dates and the owner's work.

Use a consistent release for HTTP, workers and schedulers before accepting orders. For a rollback, pause new sales and affected jobs, preserve all receipts and reconcile open invoices. Keep a compatible processor for accepted orders. Older code can start the subscription too early or fail to recognize the new contract. No adapter, domain binding, pilot access or sales switch is installed by this change.

## Existing sites and other enrollment paths

Historical subscriptions, earlier unpaid invoices, free plans, trials and approved invoice waivers keep their existing terms. Provisioning alone creates no pages, revisions or homepage output. The paid workspace path never adopts existing websites.

For eligible unenrolled websites the customer explicitly confirms “Enable builder” on the service details page. The POST requires authentication, a nonempty valid CSRF token, and the explicit confirmation field. The enrollment service then rechecks:

- The authenticated customer owns the existing website service.
- The service is active, is website hosting, and its current plan includes the builder.
- The stored destination is the configured canonical `paths.sites/service-{id}/public` directory. Every path component must be an existing real directory, not a symbolic link.
- The public directory is readable, writable, and completely empty, including dotfiles and subdirectories.
- No existing builder pages or assets exist, and no queued/processing import is pending.

The website and current entitlement are locked in a database transaction on MySQL/MariaDB. A conditional website-and-service-scoped update records enrollment, sets the empty site's publication state to draft, and saves an audit record in the same transaction. Enrollment itself writes no website files, creates no revisions, and performs no publishing. A retry of an already enrolled website rechecks authorization, entitlement, active status and destination, then leaves existing pages/publication untouched without duplicating the audit.

Filesystem checks assume trusted directory ownership and no concurrent out-of-band deployment or path replacement. Database locks do not serialize FTP, shell changes, or other publishers. Do not deploy arbitrary custom content into an enrolled builder webroot. Output manifests, isolation and a safe de-enrollment/custom-runtime transition are separate work.

## Enforced boundaries

- Customer builder routes and import uploads require entitlement and enrollment. Queued imports recheck both before parsing or changing pages.
- Output synchronization preserves unenrolled website files, including during backup metadata restoration.
- Backups cannot grant enrollment. Restores preserve an existing destination row's enrollment; newly created rows remain unenrolled. Snapshot-supplied enrollment is not authority to adopt files.
- Suspension/reactivation requests and workers reject unsupported website services before mailbox holds, queue dispatch, lifecycle changes or child-service cascades. Replacing HTML is not a safe suspension mechanism for arbitrary PHP applications; a verified hosting runtime adapter is required.
- Dashboard, service details and onboarding distinguish availability in the plan from actual enrollment.

Disabling plan entitlement preserves enrollment, metadata and files, but removes builder access and automatic output regeneration. Re-enabling entitlement only restores access for sites that were explicitly enrolled; it never enrolls an existing custom site.

Billing collection sweeps record `billing.suspension_blocked` for unsupported website candidates and continue supported services. Renewal payments still settle normally for previously billing-suspended unsupported sites. Automatic reactivation records `billing.reactivation_blocked`, leaves their runtime unchanged, and continues supported builder and email services on the same invoice. Payment settlement does not mean an unsupported site was reactivated.

This is a source-level ownership boundary, not a hosting runtime, complete backup, or migration-readiness claim. Current snapshots contain builder metadata/revisions, not complete PHP files, application databases, uploads or mailbox backups. Custom-site runtime suspension/reactivation, reviewed legacy adoption, and full recovery acceptance remain release prerequisites for those workflows.

## Selected-customer raw hosting pilot

The draft admin approval records eligibility for a customer, separate from a plan or a website's Builder enrollment. No customer is approved by default. Only direct administrator sessions may grant or revoke it; approval and its audit record are transactional. Approval alone does not make an offer available, run provisioning, move files, or change a site's current lifecycle. The paid pilot order path enforces this approval separately before any new service or invoice is created. Existing services must remain usable regardless of the flag.

The first acceptance target is one isolated hosting server. Do not identify the site or customer using an edge IP or a future node assignment; existing service identity remains stable. No multi-server routing, migration execution, or live database change is part of this draft.

### Paid pilot offer

Code supports a single explicitly designated paid raw plan. The trusted application configuration keys are `billing.raw_hosting_pilot_plan_id` and `billing.raw_hosting_pilot_sales_enabled`. No plan ID or enabled value ships by default. Designation hides the offer from public and ordinary customer catalogs. When enabled, it additionally requires a direct session, an active approved customer, a Builder-disabled paid plan, and runtime declarations for provision, suspend/reactivate and file/database recovery. Declarations are not acceptance; do not enable sales on their basis alone.

The order path rechecks approval under the customer lock before creating an unpaid invoice. Raw offers cannot use the free signup, trial enrollment or initial invoice waiver route. Test payments are signed local fixtures, not provider activity. Successful payment queues hosting; it does not claim the website is deployed, restored, or available publicly. No pricing, setup or public routing is enabled by this code.

An initial paid raw pilot service still in setup or held before serving does not generate a renewal. Once active, renewal keeps the saved subscription amount even if the offer price changes or the admin removes eligibility for new raw orders.


Pilot classification is stored on the offer's `plans.raw_hosting_pilot` row;
changing or clearing the selected plan ID cannot expose an old marked plan to
ordinary orders or remove its pre-serving renewal guard. No existing plan is
marked by the new migration. Pause sales with the sales flag off; retire an old
marked plan rather than clearing its classification. The marker and matching
configuration are both required to accept a new order. Removing a customer
approval blocks new orders only; it does not cancel an already-issued invoice.

### Recording verified raw-hosting availability

The billing clock adapter can only be passed explicitly to the protected
frontend activation worker. The default worker does not call it, and the
sales setting does not enable it. The completed initial activation must
still pass the current serving proof and locked authority check. Reproofs
and restore activity do not start a new first paid period.

The adapter verifies the original Stripe-settled single-service invoice,
then snapshots the UTC first period in the same transaction as the
subscription change and activation notice. It never creates an invoice,
charges a card, or changes the runtime state. Replay reads the same first
coverage; rollback leaves neither the period nor a started subscription.

Do not enable customer sales from this slice. The protected worker still
needs scoped commissioning and the next-period invoice/late-settlement
path must be verified separately.

The separate raw renewal sweep is disabled unless the protected billing
configuration explicitly opts in. Apply migration 116 before running it.
The worker locks the service and verifies the original paid coverage.
An anniversary at midnight UTC on the first goes straight to monthly
renewal. Otherwise, the partial month runs from the anniversary up to the
next first. Its price uses the actual seconds in that UTC month, rounded
once to the nearest cent (half up).

- At $0.00 through $0.49 the worker records a single immutable waiver,
  advances the coverage dates and writes a service event in one transaction.
  The first invoice and its payment stay unchanged. The customer can see
  the dates, calculated amount, waiver and $0.00 due on the first receipt.
  There is no order, payment request, reminder, hold or balance to carry forward.
- At $0.50 or more the normal unpaid invoice covers the exact partial amount.
  Late settlement keeps the saved dates.
- The next sweep due on or after the first verifies the previous receipt
  and any free period before invoicing the full monthly amount. If the
  first run after downtime finds both periods due, it records the waiver
  and issues just the monthly invoice in the same transaction.

If a sweep fails, investigate the stored receipt, coverage, waiver and event
before resuming. Pause the sweep for code rollback and retain the records.
Older workers cannot verify a waived period. The same calendar applies to
new paid Builder orders above. The private pilot still requires its separate
activation proof and sweep switch. Existing contracts and domain terms keep
their original billing paths.

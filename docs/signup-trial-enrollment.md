# Signup trial enrollment transaction

`SignupTrialEnrollment::start(customerId, planId, actorUserId, consent, termsHash)`
reserves a customer's only signup trial. It depends on the accepted billing terms
contract and migration 076 (`signup_trial_offers`). Migration 077 adds the
customer-keyed enrollment ledger; existing customers and contracts are untouched.

This backend entry point is disabled unless the internal application configuration
`billing.signup_trials_enabled` is exactly boolean `true`. No environment setting,
public route, registration hook, scheduler, provisioning job or payment call is
added here. Keep this setting absent until the complete trial flow is implemented
and validated. Configuring an offer alone cannot start a trial.

The transaction requires InnoDB for all account, authority, offer and billing
tables it uses. It locks the plan/product/offer, active customer, actor and current
role membership. The actor must be the directly signed-in active customer member;
admin, support, preview, inactive and foreign identities cannot consent. A new
claim requires no existing customer service at the locked eligibility check and
an enabled active paid website offer. Submitted price, duration and timestamps
are never accepted. The terms hash must match the current authoritative offer and
consent must be the explicit form value `1`.

Acceptance uses the database's UTC clock and records the exact price, labels,
duration, revision, actor, fixed end date and paid-conversion consent in JSON.
The matching service is `trial_pending` with billing status `trialing`; its
subscription is `trialing` with the accepted price and trial end as the future
invoice time. The subscription is not paid or activated. No order, invoice,
payment or job is created. The enrollment, service, subscription, event and audit
record commit together or roll back together.

A retry with the original explicit consent, plan and terms hash returns the same
owned service without restarting the clock or repricing the subscription, even
if that offer was later edited or disabled. Different plans/hashes are denied.
The customer primary key serializes competing trial claims. If a service is
deleted, its consumed enrollment remains with a null service reference and a new
claim is denied. A retry does not restart a canceled or converted trial.

Remaining integration work includes the public terms review and CSRF-protected
submission, customer-facing trial dates and cancellation, guarded lifecycle
admission, and exactly-once expiry conversion into existing paid invoices and
subscriptions. Existing regular order creation participates through its InnoDB
customer foreign key: inserting an order reserves a shared customer record lock,
which serializes with trial eligibility's exclusive customer lock across plans.
Native
hosting readers continue to require their existing paid/current provenance;
these pending records do not authorize hosting. Automatic paid billing must use
the existing settlement flow; a consent snapshot is not a stored payment mandate
or permission to mark an invoice paid.

Validation uses `tests/Unit/SignupTrialEnrollmentTest.php` and the disposable
MariaDB integration script `tests/Integration/SignupTrialEnrollmentTest.php`.
The latter requires all migrations including 076, explicit
`MIGRATION_TEST_ALLOW_CREATE=1`, and a server-only `MIGRATION_TEST_DSN` without a
database name. It creates and drops a random fixture database and checks authority,
stale offers, atomic failure, unchanged retry snapshots and two independent-PHP
connection races. It also holds the eligibility lock against a real paid-order
process, checks its timeout leaves no partial writes, lets an unrelated customer
order, and checks both paid-first and trial-first admission orderings. It does
not connect to a payment or hosting provider.

# Automatic conversion after a signup trial

This slice depends on the terms contract (#408), offer configuration (#412,
migration 076), and enrollment ledger (#415, migration 077). It adds the automatic
invoice conversion to the existing renewal sweep. The internal configuration
`billing.signup_trials_enabled` still defaults off; no public signup or hosting
admission is enabled by this change.

The sweep selects expired, active enrollments with an active customer and an
active, unheld, trialing website service. Each customer conversion owns a separate
InnoDB transaction and rechecks those conditions under locks. Pending enrollment,
future end dates, cancellation, inactive customers, suspended or held services
cannot issue an invoice. A failed trial conversion does not stop other eligible
trials or the existing paid renewal pass. The job reports the failure after
completed billing work has committed, so an ordinary queue retry can try again.

Before invoicing, `SignupTrialConversionTerms` reconstructs the canonical original
acceptance and verifies the stored customer, plan, revision, price, duration,
actor, explicit paid conversion, fingerprint and fixed UTC dates. Current plan
names, prices and sale availability do not reprice an accepted contract. The
trialing subscription must match the accepted terms and have no previous invoice
or paid activation. A pre-existing billing order also blocks conversion.

The transaction creates a renewal order and one unpaid invoice at the accepted
USD monthly price. It records the conversion invoice on the customer enrollment,
sets service billing to unpaid, and leaves the subscription pending paid
activation with no further invoice time. The original accepted terms and dates
are retained. The service event, audit, queued notification and all billing writes
commit together. No payment or hosting operation is performed by conversion.

The database UTC clock controls eligibility, including the exact end boundary,
and invoice due dates use the existing configured grace period. Repeated or
concurrent conversions return the same recorded invoice. Deleting an invoice
leaves the conversion consumed and does not permit another invoice. Later plan
edits or offer retirement do not alter the accepted amount.

Payment uses the existing Stripe checkout and signed settlement flow. A matching
verified payment starts the paid billing period through the renewal path and
records paid activation for the matching converted trial. Duplicate signed
deliveries do not create another payment, extend the period or create another
notification. Wrong amounts are rejected. Issuing an invoice does not mark it
paid or create a stored payment mandate.

This does not complete the trial feature. Public terms review/submission,
customer-visible dates and cancellation, and
guarded trial lifecycle admission still need implementation before public
enablement. Active trial states in the billing integration test are synthetic;
they do not establish any native runtime or public-serving acceptance.

Validation: `SignupTrialConversionTermsTest.php` checks canonical and corrupted
acceptance plus the default-disabled gate. The disposable MariaDB
`SignupTrialConversionTest.php` checks boundary dates, held/excluded states,
catalog changes, immutable terms, audit/notification/queue rollback, two actual
expiry processes, recurring-sweep retries and failure isolation, and synthetic
signed payment settlement with a provider transport that throws if called. The
existing native `BillingSettlementTest.php` and `SignupTrialEnrollmentTest.php`
also run against the assembled source with exact migration 076. Each test creates
and drops its own database under the explicit disposable-server configuration.
The enrollment test also verifies the existing paid-order InnoDB customer
foreign-key lock against trial eligibility, including different plans,
an unrelated customer and both admission orderings.

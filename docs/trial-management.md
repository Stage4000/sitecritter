# Customer trial management

This workflow joins Super Admin offer configuration, customer acceptance,
cancellation and recurring billing around one persisted enrollment per customer.
An offer alone cannot create a service or start billing.

## Configuration and acceptance

Direct Super Admins configure a paid website plan with a duration from1 to90 days.
Rows are absent or disabled by default. Changes carry an optimistic revision and
an atomic audit record; a stale form cannot overwrite another administrator.
Inactive, permanently free, unsupported-currency and seat-priced plans cannot be
enabled for trials. Existing ineligible offers can still be disabled.

The customer catalog exposes available offers only to eligible direct accounts.
The review states the duration, automatic post-trial price and invoice payment
flow. Acceptance requires an unchecked native checkbox, CSRF, matching account
identity and the current terms fingerprint. The enrollment transaction rechecks
authority and eligibility and stores the exact labels, price, revision, actor and
UTC start/end dates. A stale offer requires a fresh review.

## Recorded state and billing

| Enrollment | Customer behavior | Billing behavior |
| --- | --- | --- |
| Pending | See recorded dates; setup has not started; cancellation available | No invoice or provisioning job |
| Active | Original terms retained; cancellation available | Expiry requires an active, unheld trialing service |
| Canceled | Original terms plus cancellation time; cannot restart | Conversion stopped; next invoice time cleared |
| Converted | Review invoice/payment status on dashboard | One recorded renewal invoice; payment still required |

Cancellation and expiry acquire the customer/enrollment locks in the same order.
If cancellation commits first, expiry cannot bill. If conversion commits first,
trial cancellation cannot void the invoice. Duplicate requests do not restart
dates, create another cancellation audit or issue another conversion invoice.
Missing original services remain consumed, and foreign service/subscription
bindings cannot be adopted. Original consent is retained after cancellation.

Conversion reconstructs canonical acceptance and verifies the subscription before
issuing an unpaid invoice at the accepted price. Offer retirement and later plan
edits cannot reprice the contract. Signed exact-amount settlement starts the first
paid period through the existing renewal path; subsequent renewals retain that
subscription price. Repeated signed deliveries cannot extend a paid period twice.
An individual failed conversion reports an error after healthy trial conversions
and existing paid renewals have completed.

## Runtime boundary

The application flag `billing.signup_trials_enabled` remains absent/off by default.
The account/billing workflow does not authorize native hosting, mark an invoice
paid, collect a card mandate, send provider requests or confirm resource cleanup.
Cancellation revokes billing admission without falsely marking OS suspension or
deletion complete. Guarded trial provisioning and native serving acceptance must
be implemented and validated before public enablement. Synthetic active records
in the billing tests stand in for admission; they do not prove runtime acceptance.

## Validation

Disposable MariaDB tests require `MIGRATION_TEST_ALLOW_CREATE=1` and a server-only
`MIGRATION_TEST_DSN` without a database name. Each script creates and drops a random
fixture database. `SignupTrialJourneyTest.php` runs the joined owner/customer
workflow, including offer edits, stale consent, cancellation, retirement, expiry,
signed settlement and a subsequent renewal. The focused offer, enrollment, review,
conversion and existing settlement scripts cover revoked authority, foreign
bindings, audit/queue rollback and independent-process races.

`SignupTrialReviewTest.php` can export synthetic HTML to `SIGNUP_TRIAL_HTML_DIR`.
The matching Chromium test checks native consent/cancellation validation and
recorded UTC dates on phone without JavaScript and on desktop. Its POSTs are
intercepted; server writes are checked in MariaDB. Existing catalog/free-signup
tests cover the flag-disabled path. No live customer or provider is used.

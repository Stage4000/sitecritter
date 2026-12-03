# Customer trial terms review

The customer catalog links eligible first-service customers to `/trials/{planId}`
when `billing.signup_trials_enabled` is exactly boolean `true`. Customers with a
recorded enrollment receive a link to their original terms instead. The flag
remains absent/off by default; this change does not enable public trials.

The review shows the current duration, monthly USD price, automatic paid invoice
conversion and payment flow. Its required checkbox starts unchecked. The POST
accepts body fields only, requires CSRF and a matching signed-in actor/customer
identity, and delegates to the locked enrollment transaction. A stale price,
revision or duration requires a fresh review and acceptance. GET does not enroll
or create billing records. No JavaScript is needed for review or confirmation.

The confirmation displays the original accepted labels, price and fixed UTC start
and end dates, even after the catalog changes or the offer is disabled. Pending
requests explicitly state that website setup has not started. A repeated accepted
POST returns the same enrollment. A storage error reports an uncertain result and
asks the customer to reload its recorded state. Admin, preview, support, inactive
and foreign-account identities cannot accept customer billing terms. Responses
are private, not cached and excluded from indexing.

The review shares the offer/enrollment tables from migrations076/077 with the
configuration, cancellation and expiry services. Cancellation requires a second
unchecked confirmation and the original account/terms binding. A committed
cancellation stops automatic conversion, retains accepted terms and shows its UTC
timestamp. Once conversion commits, the trial control cannot void its invoice.
Guarded hosting admission still requires implementation and validation before
public enablement. No runtime, payment provider or live account is activated here.

Validation uses `tests/Integration/SignupTrialReviewTest.php` on an explicitly
authorized disposable MariaDB server with all migrations. It checks real router
resolution, HTML rendering, private headers, catalog links, authority, CSRF,
identity binding, stale offers, rollback and duplicate confirmation. Set
`SIGNUP_TRIAL_HTML_DIR` to an existing directory to export its synthetic review
and confirmation HTML. Run `tests/Browser/SignupTrialReviewTest.mjs` against that
directory to check phone/no-JavaScript and desktop native constraint validation,
explicit submission, escaped labels, recorded dates and layout. The browser POST
is intercepted; real server writes are covered by the MariaDB test. Existing
free-signup/catalog tests verify the disabled-flag path stays usable.

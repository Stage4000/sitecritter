# Standalone annual domain rehearsal

Roadmap [11A](https://trello.com/c/I1IrgoR5) uses simulated fulfillment. This exercise is for an isolated, disposable installation with synthetic users. It records a test order. It cannot reserve a real domain, change nameservers, send verification mail or collect money.

## Reproduce the customer journey

Use the existing disposable MariaDB test environment with migrations through 118. Both commands create a random schema and drop only that schema on exit. Supply `MIGRATION_TEST_USER` and `MIGRATION_TEST_PASSWORD` through that environment. The DSN must point at a loopback test server or local test socket with no database selected. Never use a shared account database. The browser run needs Playwright, Chromium and a local Bootstrap 5.3.3 CSS file in `FORMS_BOOTSTRAP_CSS`. Keep external networking disabled.

```sh
export MIGRATION_TEST_ALLOW_CREATE=1
export MIGRATION_TEST_DSN='mysql:host=127.0.0.1;port=3315;charset=utf8mb4'
php tests/Integration/DomainAttachmentTransactionTest.php
node --test tests/Browser/domain-order-journey.mjs
```

The fixture loads the application routes, a test-only catalog and the simulated registrar. The browser follows native redirects on loopback. It uses signup, Plans, **Find a domain**, a rejected name, a new review, explicit renewal selection and confirmation, then opens the saved receipt from the directory and dashboard. Set `SC_ORDER_SHOTS` to a private directory to inspect the synthetic screens.

## What to check

- A customer without hosting can see first-year and renewal amounts before confirming. Each suffix must map to one active annual domain plan and an explicit renewal price. Migration 117 creates an empty mapping. No price is derived from a plan name, existing hosting fee, or provider estimate.
- A review is scoped to the signed-in customer and user. It lasts 15 minutes. Up to eight tabs can hold independent reviews. After changing contact details or prices, start a new review. Neither an expired review nor stale terms can create a new registration.
- The service has no parent. The name is recorded once in the domain directory without a primary website or DNS target. Migration 118 stores the accepted annual terms, consent, actor, order and simulated dates independently. Automatic renewal records a preference only. The legacy registrar scheduler has no provider binding to act on.
- After an interrupted submit, open **Your domains** and check the saved terms first. Exact replay returns the same receipt. A different renewal selection cannot rewrite it. The database case holds a competing account lock and forces a late audit failure, then verifies rollback and a single successful retry. Another customer cannot read or replay the receipt.

## Boundaries and rollback

The application requires `APP_ENV=testing`, `REGISTRAR_PROVIDER=simulated` and `DOMAIN_ORDER_REHEARSAL=1` together. The fixture sets these values in memory. Leave all deployment configurations unchanged. Turning off the rehearsal hides its entry points and rejects submissions. Retain the additive tables and saved records when rolling back code. Never convert a test receipt to an active registration or payment.

Bundled ordering, later linking, nameserver control, transfers, registrant verification and paid NameSilo acceptance need separate evidence. A live purchase cannot be substituted into the database transaction. It needs separately authorized dispatch, reconciliation and recovery for uncertain outcomes.

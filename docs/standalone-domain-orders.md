# Standalone annual domain rehearsal

Roadmap [11A](https://trello.com/c/I1IrgoR5) uses simulated fulfillment. This exercise is for an isolated, disposable installation with synthetic users. It records a test order. It cannot reserve a real domain, change nameservers, send verification mail or collect money.

## Reproduce the customer journey

Use the existing disposable MariaDB test environment with migrations through 121. Both commands create a random schema and drop only that schema on exit. Supply `MIGRATION_TEST_USER` and `MIGRATION_TEST_PASSWORD` through that environment. The DSN must point at a loopback test server or local test socket with no database selected. Never use a shared account database. The browser run needs Playwright, Chromium and a local Bootstrap 5.3.3 CSS file in `FORMS_BOOTSTRAP_CSS`. Keep external networking disabled.

```sh
export MIGRATION_TEST_ALLOW_CREATE=1
export MIGRATION_TEST_DSN='mysql:host=127.0.0.1;port=3315;charset=utf8mb4'
php tests/Integration/DomainAttachmentTransactionTest.php
node --test tests/Browser/domain-order-journey.mjs
```

The fixture loads the application routes, a test-only catalog and the simulated registrar. The browser follows native redirects on loopback. It uses signup, Plans, **Find a domain**, a rejected name, a new review, explicit renewal selection and confirmation, then opens the saved receipt from the directory and dashboard. Set `SC_ORDER_SHOTS` to a private directory to inspect the synthetic screens.

## Existing website registrations

The MariaDB test seeds a managed registration before applying migrations 117–120. It checks the original customer, service, subscription price, next invoice date, order amount, expiry and opt-out before and after a different customer's complete checkout. The original customer still sees the registration in the website domain directory. The upgrade creates no standalone contract for that name. A hosting price or a past registration charge cannot establish a future domain price.

Both the short and root-dotted forms of a saved name block a second registration. Ambiguous records need an ownership review. An active registrar hold also prevents a standalone order, including one reviewed before the hold appeared. The buyer sees the same unavailable message as for other unavailable names. Retain the original records while reconciling. Moving custody, confirming renewal terms and accepting a paid registrar operation remain separate work.

## What to check

- A customer without hosting can see first-year and renewal amounts before confirming. Each suffix must map to one active annual domain plan and an explicit renewal price. Migration 117 creates an empty mapping. No price is derived from a plan name, existing hosting fee, or provider estimate.
- A review is scoped to the signed-in customer and user. It lasts 15 minutes. Up to eight tabs can hold independent reviews. After changing contact details or prices, start a new review. Neither an expired review nor stale terms can create a new registration.
- The service has no parent. The name is recorded once in the domain directory without a primary website or DNS target. Migration 118 stores the accepted annual terms, consent, actor, order and simulated dates independently. Automatic renewal records a preference only. The legacy registrar scheduler has no provider binding to act on.
- After an interrupted submit, open **Your domains** and check the saved terms first. Exact replay returns the same receipt. A different renewal selection cannot rewrite it. The database case holds a competing account lock and forces a late audit failure, then verifies rollback and a single successful retry. Another customer cannot read or replay the receipt.

## Boundaries and rollback

The application requires `APP_ENV=testing`, `REGISTRAR_PROVIDER=simulated` and `DOMAIN_ORDER_REHEARSAL=1` together. The fixture sets these values in memory. Leave all deployment configurations unchanged. Turning off the rehearsal hides its entry points and rejects submissions. Retain the additive tables and saved records when rolling back code. Never convert a test receipt to an active registration or payment.

## Change renewal for one registration

From **Saved terms**, open **Review current choice**. Expand the switch, check the domain and rate, and confirm. Reload the receipt. The current choice changes while the original checkout receipt and the choices on other domains stay intact. The directory highlights terms ending in the next 30 days and terms that have ended.

Migration 120 stores a decision history by service and revision with the account, user, rate, term, policy version and UTC timestamp. Reopening a stale form requires a fresh review. A customer can withdraw automatic renewal even after expiry. Choosing automatic renewal cannot reactivate an expired term. This is a simulation of the choice only. There is no reminder delivery, registrar request, payment or scheduled renewal.

## Link an existing website

After the first receipt, the browser fixture supplies an independent existing website. From the receipt, select an active site, confirm the link and follow **Review website domains**. Open the same registration there and remove the link. The test checks the original manual or automatic choice and counts orders and website rows independently.

Migration 119 stores a versioned relationship between the registration, hosting service and website. A link never changes the billing parent, primary domain or DNS records. A linked name is listed separately from connected addresses. An expired term cannot start a new link. When a site is suspended, cancelled, deleted or replaced, its registration remains available. A stale form cannot remove a newer association. Retain the link table and audit records when rolling back.

This is the account association only. Public DNS, certificates and runtime routing still need separate acceptance. Nameserver control, transfers, registrant verification and paid NameSilo acceptance need separate evidence. A live purchase cannot be substituted into the database transaction. It needs separately authorized dispatch, reconciliation and recovery for uncertain outcomes.

## Paired domain and Builder checkout rehearsal

In the same disposable test environment, run `node --test tests/Browser/domain-website-order-cases.mjs`. The fixture provides its own accepted test runtime. Follow Plans → Find a domain → Domain and website orders. Review the two annual rates, the first monthly hosting amount and timing, contact and renewal choice. The total covers one year of simulated registration and one month of hosting. Only the website produces an unpaid invoice. The simulated registration does not request money. Neither item changes payment preferences, attaches a name to a website or performs external work.

The rehearsal requires the existing simulated-domain gate, log-only mail, disabled Stripe checkout and an eligible paid Builder plan. The default unavailable hosting runtime cannot accept an order. Existing standalone registrations remain separate. A saved combined receipt is visible only to the direct customer who confirmed it.

Migration 121 stores accepted terms before either line runs. Keep these records with both underlying receipts on rollback. An identical form replay opens the same order. A second review for the same name on that account cannot create another invoice. If interrupted, open the order and retry only the missing item. Each write requires the original offer and contact. A changed price or contact requires reconciliation, never a substitution. Inspect both failure directions, restore the original fixture terms, retry and reopen both receipts. The rehearsals do not certify live registration, collection, provisioning or compensation after a provider timeout.

# Stripe billing environments

Use separate Stripe environments for SiteCritter production and testing. In an installation with APP_ENV set to production, billing Checkout accepts live server credentials and the signed webhook must report live mode. The exact configured test.sitecritter.com host is the exception: it remains sandbox-only even if its installer sets APP_ENV to production. Other local fixtures keep their existing behavior.

Use a restricted API key with only the permissions required for billing and keep it in the installation's secret store. Configure the correct webhook signing secret separately for each Stripe endpoint. New Checkout requires both the mode-appropriate API key and a usable signing-secret record. If the signing secret is missing or unreadable, SiteCritter does not reserve an invoice attempt or call Stripe. With a valid signing secret, an existing session's signed events can still be received when the outbound API key is unavailable. Never put real keys in source or logs.

Before enabling live Checkout, verify the [registered destination](https://docs.stripe.com/webhooks) in a dedicated sandbox on test.sitecritter.com. Use a disposable invoice and check the actual methods displayed to the buyer. For the first acceptance run use an immediate payment method; delayed failure and safe retry need separate verification. Correlate the signed delivery to the exact invoice, one payment row, and one lifecycle transition, then redeliver the event and verify those counts stay unchanged. A saved signing secret alone does not prove the destination is registered or delivering.

Stripe documents the [API key modes](https://docs.stripe.com/keys) and the [Event object](https://docs.stripe.com/api/events/object?query=livemode). These local checks do not enable a provider endpoint, make a charge, or substitute for sandbox settlement testing.

### What the synthetic billing tests establish

The [December 18 hosted MariaDB run](https://github.com/Stage4000/sitecritter/actions/runs/50300967108/job/155154674013)
at `178906167152b29c16f3aea68bde74a717367e9e` verified component behavior
with disposable accounts and locally signed fixture events:

| Check | What the fixture established |
| --- | --- |
| Payment replay | Simultaneous signed deliveries produced one payment and one subscription advance. Delayed failure did not settle an invoice. Retrying an unconfirmed commit reconciled once. |
| Hosted purchase | A local purchase and paid confirmation queued exactly one provisioning job. The runtime remained disabled. |
| Billed inboxes | A paused parent blocked the inbox order. After resuming, signed replay produced exactly two purchased seats; concurrent requests for one remaining seat did not increase the paid limit or change the fixed quota. |
| Collections | A concurrent payment could win the admission race; a qualifying overdue fixture queued one intent without invoking a runtime worker. |

These results do not establish that a Stripe sandbox can reach our chosen
webhook destination, that its real Checkout methods match the saved
configuration, or that a paid website and its inboxes can serve on the
protected host. Those are still separate acceptance steps. Keep provider,
production activation and customer data outside this fixture evidence.

### Delayed Checkout failures

Subscribe the invoice webhook destination to the signed
`checkout.session.async_payment_failed` event in each environment that
accepts delayed methods. The receiver records an internal audit entry only
for the current saved Checkout session of an unpaid or overdue invoice,
after checking the signed customer, amount and currency against the invoice
and its order. Duplicate deliveries reuse the recorded evidence; a late
failure cannot change a paid invoice.

This receipt never authorizes another Checkout or changes an invoice,
payment, or service. Until replacement eligibility is verified with Stripe,
review the existing invoice and Checkout instead of retrying from elapsed
time or changing a live provider setting.

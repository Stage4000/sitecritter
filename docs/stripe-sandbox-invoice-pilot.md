# SiteCritter invoice Checkout: sandbox payment methods

Do not change the account's default payment methods to test SiteCritter.
When separately authorized to run the invoice pilot in a dedicated Stripe
sandbox, create or select a sandbox-only [payment method configuration](https://docs.stripe.com/payments/payment-method-configurations)
for these invoices. Leave the optional server setting empty until this is
ready. Only the exact configured development host `test.sitecritter.com`
uses `STRIPE_SANDBOX_PAYMENT_METHOD_CONFIGURATION`, and only with a Stripe
test credential. Other hosts omit it. This setting is neither a credential
nor permission to enable Checkout.

Once a configuration is selected, each SiteCritter invoice attempt is bound
to it. Starting or resuming the attempt checks that Stripe returned that
configuration and that the session is in test mode. Missing or mismatched
provider evidence does not open the Checkout link. Changing or removing a
configuration after an invoice has a saved attempt requires reconciliation
for that invoice; the change does not create another payable session.
Keep the configuration unchanged during a pilot. A missing setting preserves
existing unscoped attempts and behavior.

For acceptance on a new disposable invoice, inspect the exact Checkout
Session and the methods rendered for its currency and test browser. Confirm a
payment settles the exact invoice once through a signed webhook, including after a
duplicate delivery. Confirm return navigation is not proof of payment. If
the initial pilot does not need delayed methods, leave them disabled in
this sandbox configuration. If delayed methods are required, test processing,
asynchronous success and asynchronous failure separately before enabling them.
The current unpaid/complete path does not establish final failure or safely
permit automatic replacement. Do not infer failure from elapsed time, and
do not treat a Checkout Session's complete status as confirmation of funds.
See [Stripe Checkout fulfillment](https://docs.stripe.com/checkout/fulfillment).

No account changes, real Checkout Session, webhook delivery, or configuration
was verified by local fixtures. This source change does not alter settlement,
add failed-payment recovery, or authorize deployment or live payments.

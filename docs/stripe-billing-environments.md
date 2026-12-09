# Stripe billing environments

Use separate Stripe environments for SiteCritter production and testing. In an installation with APP_ENV set to production, billing Checkout accepts live server credentials and the signed webhook must report live mode. The exact configured test.sitecritter.com host is the exception: it remains sandbox-only even if its installer sets APP_ENV to production. Other local fixtures keep their existing behavior.

Use a restricted API key with only the permissions required for billing and keep it in the installation's secret store. Configure the correct webhook signing secret separately for each Stripe endpoint. The signing secret is independent of the Checkout credential. Never put real keys in source or logs.

Stripe documents the [API key modes](https://docs.stripe.com/keys) and the [Event object](https://docs.stripe.com/api/events/object?query=livemode). These local checks do not enable a provider endpoint, make a charge, or substitute for sandbox settlement testing.

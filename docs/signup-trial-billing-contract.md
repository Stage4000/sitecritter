# Signup trial billing contract

Owner policy: a trial automatically converts to paid billing after the customer
clearly accepts the trial and paid terms. This contract is the first source slice;
it does not expose or start a trial, create an invoice, or enable a provider.

`SignupTrialTerms` captures an active paid website offer with a configurable
1–90 day duration, exact existing USD monthly pricing, offer revision, plan/product
labels and a deterministic terms hash. It reuses the existing positive-price and
invoice-size limits. Email seat pricing, free website grants and other currencies
remain outside this first contract.

An acceptance requires the exact checkbox value `1`, authenticated positive
customer/actor IDs, and the fingerprint of the current offer. The returned record
includes accepted UTC time, fixed trial start/end, paid-billing start, monthly
interval and the exact paid price. Later plan edits must not reprice that record.

The fingerprint is a stale-choice check, not authentication or a signed payment
mandate. The caller must load/lock the current offer, refresh the customer's
authority and eligibility, then atomically persist acceptance and enrollment.
Never construct authoritative terms from submitted prices or labels.

Remaining implementation before the trial feature is usable:

- Store/version disabled-by-default trial offers and provide guarded admin controls.
- Show the complete trial/paid terms and explicit acceptance at signup/enrollment.
- Enforce once-per-customer eligibility and idempotent transaction/queue boundaries.
- Admit valid trial service preparation through the existing guarded lifecycle.
- Convert due accepted trials exactly once through the existing subscription and
  invoice flow; preserve holds, collection, settlement and renewal contracts.
- Verify races, expiry, changed/retired offers, denied actors, partial failures,
  invoices, lifecycle and customer-facing dates with disposable fixtures.

No public trial offer or runtime/provider/payment activation is supplied by this
contract. Existing paid subscriptions, invoices and free-site grants are unchanged.

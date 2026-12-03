# Store order and payment lifecycle

## Private checkout quote

The website owner chooses **Prepare quote** from a saved product or variant in
Products. For a product with variants, this opens a list of available choices
with recorded stock. Selecting a variant opens its quote form. The panel saves
one immutable price estimate with the site's SKU,
selected product and variant revisions, number of units, USD unit price and
subtotal. **Checkout drafts** lists the estimates for the current website and
owner. These records are separate from hosting invoices and future storefront
orders.

The form uses the current catalog price. A product must be available. Products
with variants require an available selection with enough recorded stock. A
simple product has no stock count in the current catalog. A quote uses a
positive whole-unit quantity and exact integer arithmetic on USD cents. The
quote persists its original terms when a product or its stock changes. The
shopper cart, inventory reservation and order submission start at later gates.

The service binds each request key to the website, customer, item revisions and
quantity. A matching replay returns the same saved quote. A changed payload
under a previously used key is refused. The quote and audit entry commit
together. Scope checks, stale catalog revisions, malformed input and price or
quantity bounds are enforced on the server.

## Saved quote presentation

Opening a saved quote now presents a private, cart-style item panel and estimate
summary. The SKU, option, quantity, unit price and subtotal remain the exact
recorded quote terms even when the catalog changes. This preview shows one
quote, not a combined shopper cart. It does not reserve stock, submit an order,
take payment or calculate taxes, delivery or a final checkout total.

The decorative accent comes from the website's current saved Builder theme,
using the same strict color projection as the saved-product preview. Text and
background colors stay paired for readability. Other business/theme settings
are not projected. Builder still owns appearance; panel operators manage saved
products and quotes. Configurable storefront/product/cart templates remain open.

From a product draft, **Preview saved quotes (new tab)** opens the website's
saved estimate list without navigating away from unsaved product edits. Open a
quote to review its saved presentation; **Back to checkout drafts** returns to
the list. **Review current products** opens the catalog without implying that
the recorded item is still available. Empty lists and unavailable records retain
their existing truthful states. Current quote ownership/role and website
eligibility rules remain unchanged, including the stricter quote-role fence.

Synthetic routed tests cover unchanged price/stock snapshots, safe accents and
escaping, repeated reads without writes, foreign-site/current-role denial and
missing quote-storage recovery. Registered phone/wide Chromium journeys cover
keyboard list/quote/Back repetition, theme/readability, long text, edit-preserving
new-tab navigation, retained #85 leave protection and failed-storage recovery.
Actual novice/human, assistive technology, physical-device and live storefront
acceptance must be reported separately; these tests do not complete the Store
module or authorize public commerce.

## Multi-item private planning

The separate [multi-item estimate workspace](store-multi-item-estimates.md) lets
owners assemble current products/options, edit a working estimate and explicitly
save fixed copies with history and safe reuse. Existing single-item checkout
quotes keep their original routes and snapshots. This planning workflow does
not activate a shopper cart, orders, stock reservation, payments or fulfillment.

## Order desk and permissions

The future order desk starts with an order list grouped by payment and
fulfillment state. Order detail shows the frozen lines, amount and currency,
authorized next actions and a timeline. Preserve the filter and scroll location
when the merchant returns from a detail. On narrow screens, stack amounts and
actions under the relevant status. Display the amount and consequences before a
fulfillment, cancellation or refund action.

| Actor | Read access | Actions |
| --- | --- | --- |
| Website owner | Current website's checkout quotes and, once enabled, its orders and audit history | Save and review quotes now. Later manage order, fulfillment and refund permissions for that website. |
| Future merchant order reader | Current website's orders and minimal shopper details necessary to identify the order | Read order detail and timeline. |
| Future fulfillment staff | Authorized website orders eligible for fulfillment and their delivery details | Record shipments or fulfillment separately for authorized line quantities. |
| Future refund operator | Authorized website orders, captured amount, prior refunds and refund request history | Prepare a refund within the remaining captured amount. |
| Future refund approver | The pending refund, authoritative capture evidence and audit trail | Approve the exact amount and reason. Reject if authority or available refundable amount changed. |
| Future shopper | Their own bound checkout intent, order receipt and allowed status | Submit the bound cart and follow the provider's handoff when enabled. |
| Provider adapter | References needed for one bound payment, refund or verification attempt | Hand off and reconcile only that attempt through the configured adapter. |

Only the current owner and private quote actions are implemented. Future staff
permissions must be explicit, per website and checked again at each write or
handoff. Hosting account billing permissions and support access grant no
merchant refund authority. A transferred site keeps historical quote data
outside the new owner's view. Order and buyer data transfer requires its own
reviewed rule.

## Proposed state and authority

State belongs to the lane that owns the evidence. Persist accepted transitions
and append their audit evidence together. Treat failed and unknown attempts as
different outcomes.

| Lane | States and gates |
| --- | --- |
| Order | `pending_payment` follows server validation of the cart and reservation. `confirmed` requires verified capture for the exact frozen amount and currency, plus a valid inventory decision. `cancelled` needs a recorded decision and the appropriate reservation release. Use `needs_review` for a late capture, uncertain authority or inconsistent evidence. |
| Payment attempt | `ready` → `dispatching` after the attempt is claimed. `authorized` records authorization evidence. `captured` requires verified capture. `definitive_failure` requires evidence the attempt did not charge. Missing or ambiguous acknowledgement becomes `unknown` until reconciliation. |
| Fulfillment | `not_ready` while the order is unconfirmed, then `ready`, `partially_fulfilled` or `fulfilled` based on recorded line quantities. A cancellation or reversal has its own event and explicit stock-handling decision. |
| Refund | `requested` → `approved` → `dispatching` → `settled` with verified evidence. Use `rejected` or `definitive_failure` for known outcomes and `unknown` for ambiguous handoff. Preserve partial refund history and compute the remaining ceiling from the capture and settled or unresolved refund commitments. |

The buyer return page reads the current attempt state. The return URL cannot
confirm payment. A verified event or an authenticated provider status query can
advance it only after matching the shop, currency, amount, payment attempt and
provider reference. Duplicate evidence may repeat the response but must never
repeat the transition. Conflicting evidence or payment arriving after an
inventory reservation expires goes to reconciliation. Production confirmation
also requires a tested lock order for inventory and reservations.

## Provider-neutral adapter boundary

The internal order service owns the cart snapshot, exact minor-unit amounts,
attempt identities, stock reservations and authorization. An eventual adapter
receives an immutable operation with the operation key, currency, amount,
scoped merchant account and local attempt reference. It provides these
capabilities:

1. Prepare an approved payment handoff and return its opaque reference or
   a classified outcome.
2. Query the status by the same reference or documented operation key.
3. Verify events before accepting their normalized reference, event ID,
   outcome, currency and amount.
4. Request an approved refund and reconcile its reference independently.

Require a test-mode adapter that can report definitive refusal, success,
timeout, duplicate delivery, rounding mismatch and wrong merchant. Retain a
bounded evidence record and redact raw payment or shopper details from logs.
Provider selection, credentials, event verification and limits are separate
review gates.

## Failure, retry and idempotency

- Replaying a client checkout key with the same frozen cart returns the same
  intent. Reusing it with changed lines, delivery method, amount or currency
  requires a new intent. Claim dispatch under lock and persist its operation
  identity before calling an adapter outside the database transaction.
- Retry after a classified pre-handoff failure can reuse the same operation if
  its reservation and authorization still hold. An ambiguous handoff keeps
  the attempt fenced and reconciles the original identity. Retrying with a fresh
  key could duplicate the charge or refund.
- Release or extend a reservation through the order state transaction. Keep an
  authoritative stock count and test concurrent reservations, expiry racing
  capture, partial fulfillment and a conflicting delayed event.
- Each fulfillment and refund action has its own stable key. Bind it to the order
  and exact line quantities or refund amount, then accept matching replays once.
  Use revision checks and preserve the original decision if a stale tab resubmits.
- Buyer and merchant views expose plain statuses such as “Checking payment” or
  “Refund requires review.” Unknown outcomes lead to reconciliation guidance
  so the operator can review evidence before acting again.

## Acceptance gates

Verify stock admission against server snapshots with concurrent MariaDB
connections, and test customer and website isolation for every read and write.
Before activating an adapter, exercise wrong-scope and wrong-amount events,
capture preceding return, return preceding capture, duplicate and out-of-order
events, ambiguous handoff, lost acknowledgement, late capture after expiry,
and overlapping partial refunds. Include keyboard and small-screen workflows,
status clarity, pause and recover actions and a complete audit trail. Confirm
applicable privacy, retention, tax, delivery and refund requirements before a
real store accepts orders.

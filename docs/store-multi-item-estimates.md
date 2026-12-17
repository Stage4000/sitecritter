# Private multi-item estimates

This workspace lets a website owner assemble several current catalog items into
one private estimate. It extends the panel's existing single-item quote workflow;
existing checkout drafts and their snapshots are unchanged.

## Owner workflow

1. Open **Products → Multi-item estimates → Start an estimate**. Give the working
   estimate a useful name and optional private notes.
2. Choose **Add an item**. Find a saved available product by name or SKU. Products
   with options require an available option with recorded stock.
3. Enter a positive whole quantity. The working line records the product/option
   identity, revisions, name, SKU, unit price and subtotal at admission.
4. Edit the name, notes and quantities in the single working form. **Save working
   estimate** saves all entered quantities together. **Save fixed copy** includes
   all entered values and freezes the result in the same transaction.
5. If catalog terms changed, open **Review current terms**. Compare the saved and
   current item, SKU, unit price and recorded stock. When available, compare the
   item totals for the same saved quantity, without treating edits to the form
   as saved or reserving any stock. Explicitly accept the current terms and quantity. Missing items/options must be removed or selected again;
   the workspace never substitutes another option automatically.
6. Review the fixed copy and its item total. Later working edits, removals and
   catalog changes do not alter that copy. The fixed-copy history has cursor
   pagination; every copy remains scoped to its original website and customer.
7. To recover removed lines or revisit an earlier plan, choose **Use this copy for
   a new estimate**. This creates a separate working estimate from the recorded
   terms. It leaves both the old copy and original working estimate unchanged.
   Changed or unavailable sources still require review before a new fixed copy.

Use **Find by estimate name** to search the current website's working estimates.
Older and newer result links retain the search. Opening a result keeps a link
back to that list page; searching and browsing never edit an estimate.

The workspace has no autosave. Totals in the editor describe saved working
values until a Save action includes the entered values. When JavaScript is
available, changing a quantity previews the item total using exact saved cents
without writing anything. Invalid quantities or changed item terms withhold the
preview. The Save actions still verify current prices and availability. Fixed copies can be
printed with the browser's Print command; navigation/account controls are
omitted from the print layout.

## Commerce boundary

These are item estimates, not orders or payment receipts. The module does not
reserve, decrement or restore inventory; select/activate a payment provider;
create hosting invoices; submit shopper orders; fulfill/refund anything; send
mail; publish a storefront; or calculate tax, delivery or a final checkout total.
Recorded stock checks only bound the explicit estimate operation at that time.
They do not promise future availability. Products without options currently have
no tracked stock count, matching existing single-item quote behavior.

Current builder enrollment and website ownership are required. A customer role
is required, and admin/support roles do not gain merchant quote authority. Each
write checks the current active actor and role records again under lock. Website
transfers do not expose the previous customer's estimates or copies.

## Storage and transaction protocol

Migration `080_store_estimate_workspaces.sql` adds five InnoDB tables:

- `website_store_estimates`: mutable name, notes and optimistic revision.
- `website_store_estimate_lines`: up to 50 distinct recorded product/option lines.
- `website_store_estimate_copies`: immutable copy metadata, total and content hash.
- `website_store_estimate_copy_lines`: frozen ordered line terms.
- `website_store_estimate_operations`: scoped operation key, bound request hash
  and completed result for safe replay.

Composite foreign keys carry the estimate/copy, website and customer scope
through child records. Catalog source IDs deliberately do not cascade: removing
a current product or option must not erase recorded private estimates.

Writes use the existing Store actor/role/website lock order and transactional
engine checks. The website lock serializes catalog and estimate writes. A form
binds the complete intended edit to one expected working revision. A stale form
cannot merge its values into a newer draft silently.

Every operation uses a random 64-hex key. Its hash is unique within website and
customer, and the request hash includes actor, action, target, expected revision
and normalized values. A matching replay returns the original result before
reapplying a mutation. Reusing a key for another action/payload is refused.
Current actor and website authority are checked even for a successful replay.
The mutation, revision, audit event and operation result commit together.

Saving a fixed copy rechecks all current source revisions, names, SKUs, prices,
availability and option stock under the guard. It creates at most one copy per
working revision, including concurrent saves with different keys. Exact integer
USD cents support zero-price lines. Per-line multiplication and aggregate sums
are bounded before arithmetic; no floating-point total or invoice-payment limit
is reused. Reads verify a fixed copy's line amounts, ordered content and hash.

## Recovery and deployment

Validation errors retain bounded entered values. Conflicts pause the action and
show those values alongside a fresh saved-estimate link in a separate tab.
Unconfirmed saves instruct the owner to check the working estimate and history
before retrying; no recovery page automatically repeats a write or generates a
new operation. A commit whose acknowledgement was lost can be replayed safely
with its original key and payload.

Apply migration 080 before exposing the new workspace. Missing/untrusted storage
fails closed and keeps existing single-item quote routes independent. Code and
tests do not deploy a migration or activate public commerce.

Local automated coverage is in `StoreEstimatesTest.php`,
`StoreEstimatesTransactionTest.php` and `StoreEstimatesTest.mjs`. The MariaDB test
requires the repository's explicit disposable `MIGRATION_TEST_*` configuration,
creates only a random `sitecritter_estimates_test_*` database and drops it in a
finally block. It exercises independent competing processes, lock contention,
nontransactional storage and rollback. Browser coverage uses local routed PHP,
synthetic data and a real commit followed by an injected lost acknowledgement.
Actual novice users, assistive technology, physical devices, production capacity
and any live commerce acceptance remain separate, uncompleted gates.

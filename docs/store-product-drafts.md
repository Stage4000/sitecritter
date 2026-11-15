# Private store product drafts

The Products link in the website workspace opens a draft catalog for the selected
website. Add a product, enter a name, SKU and USD price, and save it. Reopen the
draft from Products to edit its details or preview the saved product in a new tab.
The availability label is part of the preview.

The control panel uses the existing customer identity and builder enrollment
checks. Product reads bind the current customer, service and website. Saves check
CSRF, recheck ownership under lock, and commit the product revision and audit
record together. Each SKU is unique within its website. Prices use exact USD
decimals and never pass through floating-point arithmetic. A stale or unconfirmed
save keeps the submitted values visible while the user opens the saved draft.

## Variants and stock

Open **Manage variants and stock** on a saved product draft. Each option has a
name, its own SKU, an availability setting and a whole-unit stock count. It
inherits the product's USD price. An available option with zero units is shown as
out of stock. A manually unavailable option keeps its recorded stock count.

Product and variant forms check both sets of SKUs under the same website lock.
Variant rows also have a composite foreign key to their own website and product.
Each stock edit records the previous and new count with its revision in the
same transaction. The quantity is the owner's recorded stock on hand.

## Store settings

Open **Store settings** from Products or Variants and stock. The low-stock
threshold is off at zero. For a positive threshold, the private variant list
shows Low stock for available variants whose on-hand quantity is between one
and the threshold, inclusive. Out-of-stock and manually unavailable variants
keep their existing states. The threshold belongs to the selected website,
uses the same stale-save and audit protection as other drafts, and leaves prices
in USD.

Owners can save a [private checkout quote](store-order-lifecycle.md) from a
saved product or variant. The draft catalog is separate from SiteCritter's hosting plans. Stock
reservations, themed public storefront pages, carts, orders, fulfillment,
refunds and payment integration remain open.

The routed SQLite acceptance test starts from the website overview and exercises
the production route registry, controllers and views with sample data. It
verifies draft creation and editing, private preview, site and customer isolation,
stale revision recovery, exact price formatting, duplicate SKU handling, and
rollback when the audit record cannot be written. Live deployment and human
usability testing remain open.

Chromium checks with intercepted sample data at 390 px and 1440 px covered
keyboard navigation, saving and previewing a draft, retaining an old tab's edits
after a conflict, and refusing a different site or customer. The variant
checks covered adding a variant, changing its stock to zero, displaying the
out-of-stock state and retaining a rejected stale stock edit.
The settings checks covered saving a threshold, identifying the Low stock state,
recovering a stale setting and keeping other websites' thresholds separate.

## Retained edit protection

Product, variant and stock-threshold editors warn before leaving changed or
rejected edits. A stale or unconfirmed save keeps its existing recovery screen
and opens the saved copy in a separate tab. Invalid input can still be corrected
and saved. Browser history restoration also rechecks restored fields. These
warnings require JavaScript and browser confirmation support; they do not store
edits, retry a write or confirm a save. Save transactions and revision checks
remain authoritative.

`StoreWorkflowTest.mjs` uses the production route registry/controllers/views and
a disposable SQLite database. From the dashboard it selects a website and tests
product creation/editing, variant stock, a low-stock threshold, variant selection
and saving/reopening an immutable USD quote. At 390px and 1440px it checks native
keyboard focus, wrapping, stale/invalid recovery, comparison in a new tab and a
real leave dialog. It also checks another website/customer, support-only quote reads,
and writes after actor/role changes. Browser transport is intercepted and uses
a fresh local navigation after each verified controller redirect. Billing tables
are empty fixture dependencies; no provider or financial transaction is run.
Human/novice and assistive-technology acceptance remain separate and unverified.

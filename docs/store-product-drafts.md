# Private store product drafts

The Products link in the website workspace opens a draft catalog for the selected
website. Add a product, enter a name, SKU and USD price, and save it. Reopen the
draft from Products to edit its details or preview the saved product in a new tab.
The availability label is part of the preview. When opening a draft from a
filtered or older results page, use the editor's Back link to return to that
same list, even after saving a revision. Clearing a filter starts at the newest
matching drafts; opening a draft directly goes back to the full Products list.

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

## Saved product and option presentation

**Preview saved product** now shows the saved description, exact USD unit price,
product availability, and paged saved options with stock/low-stock states. Its
cards bind the selected website's saved decorative accent; only a validated hex
color is projected, with paired white/dark reading colors and wrapping text.
Other theme settings are not passed through. Builder remains the place to change
appearance; this read-only panel preview adds no theme form or publishing action.

Available, stocked options of an available product link to the existing private
quote editor. That editor and its save recheck current authority, availability and
price; a preview neither reserves stock nor creates a quote/order/payment. Empty
options lead back to variant management; unavailable storage shows the existing
recoverable Products unavailable screen, rather than a fabricated empty catalog.
Existing customer/site-scoped catalog reads and stricter quote-role checks are
unchanged. Unsaved product edits stay in their original tab under the existing
leave protection; preview reads only saved data.

Routed Chromium acceptance at390/1440px covers safe saved accents, long and
script-shaped text, keyboard preview→quote→Back cycles, retained edits in a second
tab, empty/stock/unavailable states and recovery after missing option storage.
PHP checks also cover pagination and separate-site/role boundaries. This is a
bounded saved-data presentation increment; configurable Builder storefront,
product/cart layouts, public commerce, orders/providers and human novice/AT/device/
cross-browser/host acceptance remain unfinished. No production migration or
publication is introduced; migration043 pause,044/045 source-only and032/042
backup/recovery/release prerequisites remain unchanged.


## Stock count worksheet

From **Variants and stock**, download the stock count worksheet (CSV) for the
current product. The file includes every saved option matching the applied
name/SKU and stock-status filters, across older pages. It records the download's
UTC time, website and product, variant IDs and revisions, saved quantities and
statuses, and the low-stock threshold used for the report. An unavailable
product is labelled separately from each option's saved status.

Fill in the blank **Counted units** and **Count notes** columns in a spreadsheet
or on paper. Downloading or editing this file does not update SiteCritter. Review
any differences in the existing variant editor before making a stock change.
The worksheet does not reserve stock or report live checkout availability.

The download includes up to 5,000 matching variants. Larger results return a
plain-language recovery page and require narrower filters; a partial CSV is
never returned. Empty results contain column headings only. The UTF-8 CSV uses
standard quoting and neutralizes text that spreadsheet software could treat as
a formula. Keep downloaded files private; they contain saved website inventory.

Source/local checks cover all-page filtering, export limits, tenant and current
actor restrictions, bounded counts, malformed input and read-only recovery.
Browser checks exercise a real download and keyboard navigation on a narrow
screen without JavaScript and on a desktop with JavaScript. Human stock-count,
screen-reader and physical-device acceptance remain open.

## Saved stock history

Open **View saved stock history (new tab)** from a saved variant. The separate
tab keeps any unsaved quantity or other edits in the original editor. History
shows the currently saved option and its earlier retained save records, newest
first, with native links to older records and back to the same filtered list.

A record distinguishes the initial count, a quantity change, and a save that did
not change stock. It shows previous/saved units, the change, recorded time,
editor and saved variant version when those details are available. Missing or
invalid older quantity details are labelled incomplete rather than shown as
zero. The editor name reflects the current account name; unavailable editor
identities are not guessed. Some older saves may have no history record.

History is read-only. Use the existing variant editor to make a deliberate new
stock change after reviewing any discrepancy. Reading records does not undo a
save, reserve stock, create an order or contact a payment provider. History for
deleted options is not exposed by this workspace.

Migration `081_store_variant_history_index.sql` adds an entity/action lookup
index on existing audit records. The owner read verifies the current customer
actor, website/product/variant and each record's website/product context before
showing a bounded page. Arbitrary audit context is never rendered.

Local checks cover record projection, exact integer bounds, native paging and
return context, incomplete legacy records, current actor/tenant restrictions,
unchanged stock/audits, SQL-engine behavior and no-JavaScript/mobile recovery.
Automated browser/source checks are separate from human, assistive-technology,
physical-device and live-publishing acceptance.

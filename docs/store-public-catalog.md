# Approved public Store catalog

The public catalog is a visitor-facing reading experience with a searchable product grid, product details, option names and approved photos. It uses a platform address at /store/{server-generated-key}. It does not enable a custom-domain storefront, checkout, shopper accounts, order submission, payments, stock reservation, fulfillment or refunds.

Owners start at /services/{id}/store/publication. A native form retains checked products across name search and older pages, including without JavaScript. Selected off-page or unavailable products can be removed explicitly. An available product is eligible to be selected; that flag never grants publication approval or withdraws an existing public copy.

Review is a separate POST and can create only private key metadata. It shows the actual trusted configured visitor address and the complete public projection: website name/accent, product names/descriptions, canonical exact USD prices, every currently available option name, and the selected product photo with its authored image description. An empty authored description remains explicitly decorative; library alt text and original filenames are never substituted.

Up to 50 products, 100 available options per product, 500 options overall and 2 MiB of snapshot JSON are accepted. No first-page option truncation is allowed. Approved photos are supported owned raster images of at most 2 MiB each and 16 MiB of distinct bytes overall, subject to dimension/pixel limits. Typed validation explains a rejected selection without claiming a partial catalog was prepared.

A website owner can link a button directly from the visual editor. Open the block’s settings, choose **Edit link** and then **Store**. Choose **Entire catalog**, **Shopping list** or a published product. Search by product name and use the price, photo and product number on duplicate names to tell items apart. Select **View address** to check the destination. **Review Store** opens publication in a new tab if the catalog needs attention.

**Apply link** checks the publication again. If it changed, review the new choices. A failed check leaves the button untouched. Only the approved visitor copy is available here, even if a newer private product draft exists. The owner can also use **Get published Store link** in a separate tab to copy the catalog address for a text link.

Save the page and publish a checked website release to share the button. It stores an ordinary web address. If you later withdraw the catalog or remove a linked product from publication, update the affected buttons and publish the website again. Editing a button never publishes a catalog or creates a shopping list.

The separate authenticated preview uses the same reviewed projection and authenticated reviewed-media routes. Native visitor search uses q/page independently from selection_q/selection_before, so searching, paging and opening a preview product never lose the chosen products, fingerprint or owner return context. Preview GET and HEAD requests never create metadata or publish content.

Publishing requires a separately checked confirmation, the reviewed fingerprint and expected publication revision. The service rechecks current direct customer authority, exact ownership/hosting binding and product/option/photo sources under transaction locks. The snapshot, all approved image bytes and audit commit together. Public HTML is standalone: no application navigation, authentication identity, scripts or external assets. Its native search form only reads the approved snapshot.

Public data and image URLs read the approved copy rather than mutable product or Media rows. Search finds literal text in published product or option names only. An option-only match shows the first matching approved option under its product; it never checks current availability or private variant data. Later private edits, option changes or source-image removal do not alter that copy. A new explicit review and publication replaces it. Withdrawal clears public catalog and approved-media access while preserving the publication key and private Store records; it does not promise revocation of historical raw upload URLs.

Held sites can prepare and preview privately with publication disabled. Exact-bound current owners retain a limited withdrawal screen after Builder de-enrollment without inaccessible catalog controls. Stale and unknown outcomes retain the chosen IDs, distinguish observed saved truth from the unconfirmed action, pause mutation controls and offer a fresh comparison tab. No automatic retries, jobs, mail or provider actions are introduced.

Migration084 adds the publication and approved-media tables. Existing private product/variant/stock/quote/estimate behavior remains separate. SKU, on-hand counts, thresholds, private quotes, internal audit/customer/provider data and Media-library metadata never enter the public projection.

StoreCatalogOwnerTest.php and StoreCatalogPublicationTest.mjs use actual application routes/services and disposable SQL/media fixtures. They exercise native phone/no-JavaScript and desktop/dark selection through visitor photo delivery, complete options and exact prices, private-preview search, immutable data/bytes, explicit replacement and withdrawal, typed source-photo errors, stale/unknown recovery and held/de-enrolled cleanup. Independent service/privacy/native transaction tests cover concurrency and source/storage failures. Human novice, assistive-technology, physical-device and provider acceptance are not claimed.

## Visitor shopping list

The approved public catalog links to a script-free shopping-list planner. A
visitor can enter quantities of up to 99 units per published item and choose
among its published options. Options inherit their product's approved price,
as in the panel, and the planner calculates the entire subtotal in integer USD
cents. A private edit cannot change an approved estimate. No tax, shipping,
stock or availability is inferred. A published product's detail page can start a
new estimate for that product with a quantity and, where applicable, an
explicitly chosen published option. The handoff uses the same public-revision
check as the full planner, uses a native form without JavaScript, and is not
available in private previews. Visitors can download a completed estimate as
plain text with its approved items, option names, quantities and merchandise
subtotal. It carries no checkout, shopper data or order; the download is
refused if the approved catalog revision changes.

Each estimate line links back to the relevant option or quantity. **Update list**
recalculates using every current field. **Remove** omits the selected product
and its option from that calculation, including any edits to other lines.
Submitting with Enter still calculates the list. The download reflects the
resulting quantities, with no removal command or hidden shopper identifier.

The form carries the current public revision and only catalog item/option
IDs and quantities. It has no name, contact, account or payment inputs;
there is no server-side cart or intent record. Refreshing an estimate
against a replaced publication requires starting over, and withdrawal,
service holds, or lost eligibility makes the planner unavailable just like
the catalog. It does not submit orders or change any inventory, prices or
payment state. Native GET and HEAD have no write side effects and the
planner is not offered in private draft previews.

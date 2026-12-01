# Product photos from shared Media

Product drafts use the website's existing Media collection. Expand **Product photo**,
then choose or upload a photo in another window. The image and a usable default
description return to the existing editor; authored descriptions and other unsaved
fields are retained. Save the product draft explicitly, then open its saved private
preview. Choosing/uploading a photo does not save a product, publish a storefront,
reserve stock, create a quote or take payment.

Without JavaScript, save the product text first. The Media link on the saved draft
opens a library tied to that product. Upload/search/page normally, choose **Use this
photo**, then save the fresh product editor that opens in that tab. The return URL
is derived from the currently owned service/product; there is no arbitrary return
destination. The GET only prefills a selection, clearly marked unsaved. It uses
the current saved product fields/revision. A successful save removes the prefill
query from the URL. New products should be saved before this native flow.

Choose **No photo** and save to remove a product's photo and its product-specific
description. The image stays in Media. A missing/unreadable saved image is reported
without silently dropping the reference. Choose a different image or No photo.

## Binding and persistence

Apply additive migration `061_store_product_media.sql` before deploying the new
Store code. It adds a nullable image reference and description to existing product
rows, with a unique `(website_id,id)` asset index and a composite foreign key.
Existing products start without photos. Used images are restricted from deletion
or reassignment until their product references are removed; future tenant deletion
tooling must remove product references before assets. No delete operation is added.
Follow the existing migration runner's failure/reconciliation policy rather than
blindly replaying a partially applied DDL file. Existing code can continue to use
the additive schema during a code rollback.

The product's existing owned transaction covers actor, website/plan, product,
variants, audit and image-table metadata/engine checks. The chosen asset row is
locked and reread after website authority. `WebsiteMedia::reference` verifies fresh
customer authority, explicit enrollment, the same website, canonical service image
path and actual readable supported raster bytes. The schema independently rejects
cross-website bindings, including two websites belonging to the same customer.

Photo saves use the same product revision fence and audit event as other product
edits. Confirmed failure rolls back the product and audit; a lost commit response
keeps the existing paused recovery flow and never retries automatically. Older
forms that omit photo fields preserve the saved binding. All Store form CSRF tokens
now come from the request body. Pricing, availability, stock and quote calculations
retain their existing rules; a photo is ordinary revisioned product metadata.

Only authorized Media metadata is projected into the editor. Thumbnails use the
existing authenticated no-store Media image endpoint. Website image files retain
their established public-file policy; the product draft/preview remains private.

## Verification

`StoreMediaTest.mjs` reuses the real-session/multipart loopback HTTP fixture from
`MediaWorkspaceTest.mjs`. It covers phone/wide light/dark selection, newly uploaded
images, retained edits, explicit save and escaped saved preview, native no-JavaScript
upload/search/return/removal, foreign and malformed IDs, missing image bytes, audit
rollback and lost acknowledgement. Native MariaDB adds direct composite-FK refusal
and an actual held image row changed while a save waits. Both hosted PHP/MariaDB
lanes run SQLite and native Media/Store acceptance.

```sh
node --test tests/Browser/StoreMediaTest.mjs
```

Use the same `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN`, `FORMS_BOOTSTRAP_CSS` and optional
disposable loopback MariaDB environment documented in `shared-website-media.md`.
`STORE_MEDIA_SCREENSHOT_DIR` retains actual browser renders. SQLite fixtures project
the new columns and a single-ID FK; only native migration acceptance proves the
additional composite website constraint. Focused PHP cases cover older forms,
body-only CSRF, structured IDs and corrupt/symlinked paths. Existing Store workflow,
navigation, Media and full source checks remain required.

This implements private product photos, not public storefront/cart publication,
payment/order fulfillment, variant-specific galleries, unified profiles or staff
permissions. Independent review and human novice/assistive/device/cross-browser
acceptance remain open.

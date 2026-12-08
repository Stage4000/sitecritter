<?php $quoteAccent = $previewAccent ?? '#0d6efd'; ?>
<div class="site-workspace store-quote-preview" style="--store-quote-accent:<?= e($quoteAccent) ?>">
    <?php
    $storePageTitle = 'Checkout quote ' . $draft['id'];
    $storePageAction = null;
    $storeNavigationSection = 'quotes';
    $storeNavQuotesUrl = $quotesReturnPath ?? $quotesPath;
    $storeHideTabsForPrint = true;
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <a class="site-link mb-3" href="<?= e($quotesReturnPath ?? $quotesPath) ?>">Back to checkout drafts</a>
    <?php if (isset($productListReturnPath)): ?>
        <a class="site-link mb-3 store-quote-preview__screen-only" href="<?= e($productListReturnPath) ?>">Back to product results</a>
    <?php endif; ?>
    <p><strong>Private quote preview — not published.</strong></p>
    <p>Saved <?= e($draft['created_at']) ?> (recorded time)</p>
    <p class="store-quote-preview__screen-only">Use your browser’s Print command to print this saved estimate or save it as a PDF.</p>
    <p>This is a saved item estimate, not an order or a working checkout. No stock is reserved and no payment is taken.</p>
    <div class="store-quote-preview__screen-only mb-3" data-quote-reference>
        <label class="form-label fw-semibold" for="store-quote-reference">Quote reference</label>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input class="form-control" style="min-height:48px;max-width:12rem" id="store-quote-reference" type="text" readonly
                value="#<?= e((string) (int) $draft['id']) ?>" aria-describedby="store-quote-reference-help">
            <button class="btn btn-outline-secondary" style="min-height:48px" type="button" data-quote-reference-copy hidden>Copy quote reference</button>
        </div>
        <p class="form-text" id="store-quote-reference-help">Select this reference to copy it, then use it in this website’s checkout draft search. The estimate remains private.</p>
        <p class="small mb-0" data-quote-reference-status role="status"></p>
    </div>
    <a class="site-link mb-3" href="<?= e($quotesPath . '/' . (int) $draft['id'] . '?download=text') ?>">Download saved quote (.txt)</a>
    <div class="store-quote-preview__layout">
        <section class="store-quote-preview__panel" aria-labelledby="quote-item-heading">
            <h2 id="quote-item-heading" class="h4">Saved item</h2>
            <h3 class="h5"><?= e($draft['product_name']) ?></h3>
            <?php if ($draft['variant_name'] !== null): ?><p>Option: <?= e($draft['variant_name']) ?></p><?php else: ?><p>No option selected for this item.</p><?php endif; ?>
            <dl>
                <dt>SKU</dt><dd><?= e($draft['sku']) ?></dd>
                <dt>Quantity</dt><dd><?= e((string) $draft['quantity']) ?></dd>
                <dt>Estimated unit price</dt><dd><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($draft['unit_price_minor'])) ?> <?= e($draft['currency']) ?></dd>
            </dl>
            <p class="mb-0">These item details and prices were recorded when the quote was saved. Current product names, prices and stock may differ.</p>
        </section>
        <section class="store-quote-preview__panel" aria-labelledby="quote-summary-heading">
            <h2 id="quote-summary-heading" class="h4">Estimate summary</h2>
            <dl>
                <dt>Estimated subtotal</dt><dd class="store-quote-preview__subtotal"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($draft['subtotal_minor'])) ?> <?= e($draft['currency']) ?></dd>
            </dl>
            <p>Taxes, delivery and a final checkout total are not calculated here.</p>
            <p class="mb-0">This preview shows one saved quote. It does not combine items into a shopper cart.</p>
        </section>
    </div>
    <a class="site-link mt-3" href="<?= e($quotesPath . '?related=' . (int) $draft['id']) ?>">Saved estimates for this recorded item</a>
    <p class="mt-3 store-quote-preview__screen-only">The decorative accent uses this website's current saved design. The estimate keeps its original saved amounts.</p>
    <?php if ((int) ($draft['current_product_id'] ?? 0) > 0): ?>
        <?php
            $currentItemPath = $productsPath . '/' . (int) $draft['current_product_id'];
            $currentItemLabel = 'Review current product draft (new tab)';
            if ((int) ($draft['current_variant_id'] ?? 0) > 0) {
                $currentItemPath .= '/variants/' . (int) $draft['current_variant_id'];
                $currentItemLabel = 'Review current variant draft (new tab)';
            }
        ?>
        <p class="store-quote-preview__screen-only">Compare the current item in a separate tab. This saved quote keeps its original details and prices.</p>
        <a class="site-link" target="_blank" rel="noopener" href="<?= e($currentItemPath) ?>"><?= e($currentItemLabel) ?></a>
        <?php if ($draft['variant_name'] === null || (int) ($draft['current_variant_id'] ?? 0) > 0): ?>
            <p class="mt-3 store-quote-preview__screen-only">Prepare a new estimate using this quantity and the current item terms. Review before saving; this quote stays unchanged.</p>
            <a class="site-link" target="_blank" rel="noopener" href="<?= e($currentItemPath . '/quote?quantity=' . (int) $draft['quantity']) ?>">Prepare another estimate with this quantity (new tab)</a>
        <?php endif; ?>
    <?php else: ?>
        <p class="store-quote-preview__screen-only">The original item is not available in this website’s current drafts. You can still review this saved estimate.</p>
        <a class="site-link" href="<?= e($productsPath) ?>">Review current products</a>
    <?php endif; ?>
</div>
<style>
.store-quote-preview { overflow-wrap:anywhere; }
.store-quote-preview__layout { display:grid; gap:20px; margin:20px 0; }
.store-quote-preview__panel { min-width:0; padding:24px; border:1px solid #64748b; border-inline-start:6px solid var(--store-quote-accent); border-radius:8px; color:#0f172a; background:#fff; }
.store-quote-preview__panel dt { margin-top:12px; font-weight:700; }
.store-quote-preview__panel dd { margin:0 0 12px; }
.store-quote-preview__subtotal { font-size:1.5rem; font-weight:700; }
@media(min-width:48rem) { .store-quote-preview__layout { grid-template-columns:minmax(0,2fr) minmax(0,1fr); } }
@media print {
    /* Scoped to this saved estimate; the browser's own Print command also works without JavaScript. */
    body:has(.store-quote-preview) { background:#fff !important; color:#000 !important; }
    body:has(.store-quote-preview) .site-panel-shell { display:block; }
    body:has(.store-quote-preview) .site-sidebar,
    body:has(.store-quote-preview) .site-skip-link,
    body:has(.store-quote-preview) #sitecritter-app-main > .container,
    .store-quote-preview nav,
    .store-quote-preview > a,
    .store-quote-preview__screen-only { display:none !important; }
    body:has(.store-quote-preview) #sitecritter-app-main { padding:0 !important; margin:0; min-width:0; }
    .store-quote-preview { max-width:none; padding:0; font-size:11pt; line-height:1.45; }
    .store-quote-preview, .store-quote-preview * { color:#000 !important; background:transparent !important; box-shadow:none !important; text-shadow:none !important; }
    .store-quote-preview__layout { display:block; }
    .store-quote-preview .store-quote-preview__panel { padding:12pt; margin:12pt 0; border:1px solid #000; border-radius:0; break-inside:avoid; }
    .store-quote-preview h1, .store-quote-preview h2, .store-quote-preview h3, .store-quote-preview dt { break-after:avoid; }
    .store-quote-preview dd, .store-quote-preview p { orphans:3; widows:3; }
}
</style>

<script src="/assets/store-quote-reference.js?v=1" defer></script>

<?php
// These routes pass a data bag; only the declared fields enter the view.
if (isset($workspaceFields)) {
    $quantityInvalid = $workspaceFields['quantityInvalid'] ?? null;
    $recovery = $workspaceFields['recovery'] ?? null;
    $source = $workspaceFields['source'] ?? null;
    $notice = $workspaceFields['notice'] ?? null;
    $sourcePath = $workspaceFields['sourcePath'] ?? null;
    $productListReturnPath = $workspaceFields['productListReturnPath'] ?? null;
    $hasSelectedVariant = $workspaceFields['hasSelectedVariant'] ?? null;
    $variantPickerPath = $workspaceFields['variantPickerPath'] ?? null;
    $fromOlderChoices = $workspaceFields['fromOlderChoices'] ?? null;
    $quotesPath = $workspaceFields['quotesPath'] ?? null;
    $prefilledQuantity = $workspaceFields['prefilledQuantity'] ?? null;
    $submittedQuantity = $workspaceFields['submittedQuantity'] ?? null;
    $quotePath = $workspaceFields['quotePath'] ?? null;
    $key = $workspaceFields['key'] ?? null;
    $productRevision = $workspaceFields['productRevision'] ?? null;
    $variantRevision = $workspaceFields['variantRevision'] ?? null;
    $quantity = $workspaceFields['quantity'] ?? null;
    $service = $workspaceFields['service'] ?? null;
    $website = $workspaceFields['website'] ?? null;
    $productsPath = $workspaceFields['productsPath'] ?? null;
    $estimatesPath = $workspaceFields['estimatesPath'] ?? null;
    $settingsPath = $workspaceFields['settingsPath'] ?? null;
    $storeNavProductsUrl = $workspaceFields['storeNavProductsUrl'] ?? null;
    $storeNavEstimatesUrl = $workspaceFields['storeNavEstimatesUrl'] ?? null;
    $storeNavQuotesUrl = $workspaceFields['storeNavQuotesUrl'] ?? null;
    $storeSettingsPath = $workspaceFields['storeSettingsPath'] ?? null;
    $storeBackToWebsiteTools = $workspaceFields['storeBackToWebsiteTools'] ?? null;
    $storePageDescription = $workspaceFields['storePageDescription'] ?? null;
    $storeNavigationContext = $workspaceFields['storeNavigationContext'] ?? null;
    $storeHideTabsForPrint = $workspaceFields['storeHideTabsForPrint'] ?? null;
    $workspaceSection = $workspaceFields['workspaceSection'] ?? null;
    $workspaceBuilderEditor = $workspaceFields['workspaceBuilderEditor'] ?? null;
    $workspaceArticleIndex = $workspaceFields['workspaceArticleIndex'] ?? null;
    $workspaceForumEditor = $workspaceFields['workspaceForumEditor'] ?? null;
    $workspaceProductsIndex = $workspaceFields['workspaceProductsIndex'] ?? null;
    $workspaceOfferIndex = $workspaceFields['workspaceOfferIndex'] ?? null;
    $workspaceHasSiteRecord = $workspaceFields['workspaceHasSiteRecord'] ?? null;
    $message = $workspaceFields['message'] ?? null;
    $canEdit = $workspaceFields['canEdit'] ?? null;
}
?>
<?php $showQuantityError = !empty($quantityInvalid) && !$recovery && $source !== null; ?>
<div class="site-workspace" data-workspace-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>">
    <?php
    $storePageTitle = 'Prepare checkout quote';
    $storePageAction = null;
    $storeNavigationSection = 'quotes';
    $storePageHeadingId = 'store-quote-heading';
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= e($sourcePath) ?>">Back to source draft</a>
        <?php if (isset($productListReturnPath)): ?><a class="site-link" href="<?= e($productListReturnPath) ?>">Back to product results</a><?php endif; ?>
        <?php if ($hasSelectedVariant || ($source !== null && $source['has_variants'] && $source['product_available'])): ?>
            <a class="site-link" href="<?= e($variantPickerPath) ?>"><?= !empty($fromOlderChoices) ? 'Back to these variant choices' : 'Choose variant' ?></a>
        <?php endif; ?>
        <a class="site-link" href="<?= e($quotesPath) ?>">Checkout drafts</a>
    </div>
    <?php if ($notice !== '' && !$showQuantityError): ?><p class="alert alert-warning" role="alert" id="store-quote-notice"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($source !== null): ?>
        <h2 class="h4"><?= e($source['product_name']) ?><?php if ($source['variant_name'] !== null): ?> · <?= e($source['variant_name']) ?><?php endif; ?></h2>
        <p><?= e($source['price']) ?> USD per unit · SKU <?= e($source['sku']) ?></p>
    <?php endif; ?>
    <?php if (!empty($prefilledQuantity)): ?><p>Quantity was prefilled. Review the current item price and availability before saving a new estimate. The original saved quote has not changed.</p><?php endif; ?>
    <?php if ($recovery): ?>
        <?php if (($submittedQuantity ?? null) !== null): ?><p>Entered quantity <?= e($submittedQuantity) ?></p><?php endif; ?>
    <?php elseif ($source !== null): ?>
        <form class="card card-body p-4" method="post" action="<?= e($quotePath) ?>"
              data-quote-estimate data-quote-unit-price="<?= e($source['price']) ?>"
              data-quote-max-quantity="<?= \App\Services\StoreProducts::MAX_STOCK_QUANTITY ?>" data-quote-max-minor="<?= PHP_INT_MAX ?>"
              data-quote-recorded-stock="<?= $source['stock_quantity'] === null ? '' : e((string) $source['stock_quantity']) ?>"
              aria-labelledby="store-quote-heading"<?= $notice !== '' && !$showQuantityError ? ' aria-describedby="store-quote-notice"' : '' ?>>
            <?= csrf_input() ?>
            <input type="hidden" name="operation_key" value="<?= e($key) ?>">
            <input type="hidden" name="product_revision" value="<?= e((string) $productRevision) ?>">
            <?php if ($variantRevision !== null): ?><input type="hidden" name="variant_revision" value="<?= e((string) $variantRevision) ?>"><?php endif; ?>
            <label class="form-label fw-semibold" for="store-quote-quantity">Quantity</label>
            <input class="form-control<?= $showQuantityError ? ' is-invalid' : '' ?>" style="min-height:48px;max-width:18rem"
                id="store-quote-quantity" name="quantity" value="<?= e($quantity) ?>" inputmode="numeric" maxlength="10"
                aria-describedby="store-quote-count-help<?= $showQuantityError ? ' store-quote-quantity-error' : '' ?>"<?= $showQuantityError ? ' aria-invalid="true"' : '' ?> required>
            <?php if ($showQuantityError): ?><p class="invalid-feedback d-block" role="alert" id="store-quote-quantity-error"><?= e($notice) ?></p><?php endif; ?>
            <p class="form-text" id="store-quote-count-help"><?= $source['stock_quantity'] === null
                ? 'Enter the estimated number of units.'
                : 'Enter a whole number within the recorded stock of ' . e((string) $source['stock_quantity']) . ' units.' ?></p>
            <p class="fw-semibold" data-quote-subtotal role="status" aria-atomic="true" hidden></p>
            <p class="small">This is an item estimate. Taxes, delivery and a final checkout total are not calculated here. Saving does not reserve stock or take payment.</p>
            <p>Save a private estimate of this item’s price and quantity.</p>
            <div><button class="btn btn-primary" type="submit" style="min-height:48px">Save quote</button></div>
        </form>
    <?php endif; ?>
</div>

<?php if (!$recovery && $source !== null): ?><script src="/assets/store-quote-estimate.js?v=1" defer></script><?php endif; ?>

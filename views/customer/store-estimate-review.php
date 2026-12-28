<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-review' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $current, $entry, $estimate] = $scope('authUser', 'canEdit', 'current', 'entry', 'estimate');
    [$currentSubtotalMinor, $savedQuantityExceedsStock] = $scope('currentSubtotalMinor', 'savedQuantityExceedsStock');
    [$estimateCopyView, $estimateHeading, $estimatePath, $estimatesPath, $formKey] = $scope('estimateCopyView', 'estimateHeading', 'estimatePath', 'estimatesPath', 'formKey');
    [$hasMessage, $isolatedSiteNavigationSection, $line, $message, $notice] = $scope('hasMessage', 'isolatedSiteNavigationSection', 'line', 'message', 'notice');
    [$paused, $productsPath, $quotesPath, $service, $settingsPath] = $scope('paused', 'productsPath', 'quotesPath', 'service', 'settingsPath');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $source, $storeBackToWebsiteTools, $storeHideTabsForPrint] = $scope('siteNavigationLinks', 'siteNavigationSection', 'source', 'storeBackToWebsiteTools', 'storeHideTabsForPrint');
    [$storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction] = $scope('storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction');
    [$storePageDescription, $storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel] = $scope('storePageDescription', 'storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel');
    [$storeTabSection, $storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles] = $scope('storeTabSection', 'storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles');
    [$storeWorkspaceTabs, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('storeWorkspaceTabs', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $estimateHeading = 'Review current item terms'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <a class="site-link mb-3" href="<?= e($estimatePath) ?>">Back to working estimate</a>
    <p>Accepting current terms updates this working line only. Previous fixed copies keep their original item details and amounts.</p>
    <div class="estimate-comparison">
        <section class="card card-body" aria-labelledby="estimate-recorded-heading"><h2 class="h4" id="estimate-recorded-heading">Saved working terms</h2>
            <p><?= e($line['product_name']) ?><?= $line['variant_name'] === null ? '' : ' · ' . e($line['variant_name']) ?></p>
            <dl><dt>Recorded SKU</dt><dd><?= e($line['sku']) ?></dd><dt>Saved unit price</dt><dd><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['unit_price_minor'])) ?> USD</dd><dt>Saved quantity</dt><dd><?= e((string) $line['quantity']) ?></dd></dl>
        </section>
        <section class="card card-body" aria-labelledby="estimate-current-heading"><h2 class="h4" id="estimate-current-heading">Current catalog terms</h2>
            <?php if ($current === null): ?><p>The original item is no longer available in this website’s current catalog. Keep the recorded line for reference, or remove it before saving a new fixed copy.</p><?php else: ?>
                <?php $source = $current['source']; ?><p><?= e($source['product_name']) ?><?= $source['variant_name'] === null ? '' : ' · ' . e($source['variant_name']) ?></p>
                <dl><dt>Current SKU</dt><dd><?= e($source['sku']) ?></dd><dt>Current unit price</dt><dd><?= e($source['price']) ?> USD</dd><?php if ($source['stock_quantity'] !== null): ?><dt>Recorded stock</dt><dd><?= e((string) $source['stock_quantity']) ?></dd><?php endif; ?></dl>
                <?php if ($current['eligibility'] !== ''): ?><p class="alert alert-warning" role="alert"><?= e($current['eligibility']) ?> Remove this line and choose a current product or option if needed.</p><?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
    <?php if (($currentSubtotalMinor ?? null) !== null): ?>
        <?php
        $savedSubtotal = \App\Services\StoreEstimateMath::minor($line['subtotal_minor']);
        $difference = $currentSubtotalMinor - $savedSubtotal;
        ?>
        <section class="card card-body mt-3" aria-labelledby="estimate-review-impact">
            <h2 class="h4" id="estimate-review-impact">Compare item totals for the saved quantity</h2>
            <p>For <?= (int)$line['quantity'] ?> <?= (int)$line['quantity'] === 1 ? 'unit' : 'units' ?> already saved. This comparison does not use new entries below.</p>
            <dl class="mb-2">
                <dt>Saved item total</dt><dd><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($savedSubtotal)) ?> USD</dd>
                <dt>Item total at the current price</dt><dd><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($currentSubtotalMinor)) ?> USD</dd>
            </dl>
            <p class="mb-0"><?= $difference === 0 ? 'No change at the saved quantity.' : e(\App\Services\StoreCheckoutDrafts::formatAmount(abs($difference))) . ' USD ' . ($difference > 0 ? 'more' : 'less') . ' at the saved quantity.' ?></p>
        </section>
    <?php elseif (!empty($savedQuantityExceedsStock)): ?>
        <p class="alert alert-warning mt-3" role="alert">The saved quantity exceeds recorded stock. Enter a lower quantity before accepting the current terms.</p>
    <?php endif; ?>
    <?php if ($current !== null && $current['eligibility'] === ''): ?>
        <form method="post" class="card card-body mt-3" action="<?= e($estimatePath . '/items/' . (int) $line['id'] . '/review') ?>"<?= $notice !== '' ? ' aria-describedby="estimate-notice"' : '' ?>>
            <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
            <input type="hidden" name="product_revision" value="<?= e((string) $current['source']['product_revision']) ?>">
            <?php if ($current['source']['variant_revision'] !== null): ?><input type="hidden" name="variant_revision" value="<?= e((string) $current['source']['variant_revision']) ?>"><?php endif; ?>
            <label class="form-label fw-semibold" for="estimate-review-quantity">Quantity with current terms</label>
            <input class="form-control estimate-input estimate-quantity" id="estimate-review-quantity" name="quantity" inputmode="numeric" maxlength="10" required value="<?= e($entry['quantity'] ?? (string) $line['quantity']) ?>">
            <p>Choose this only after reviewing the current item and unit price above. It does not reserve stock or confirm future availability.</p>
            <div><button class="btn btn-primary estimate-action" type="submit">Accept current terms for this item</button></div>
        </form>
    <?php endif; ?>
    <a class="site-link mt-3" href="<?= e($estimatePath . '/items/' . (int) $line['id'] . '/remove') ?>">Remove this item instead</a>
</div>

<style>
/* Compare complete terms at the available workspace width, not the viewport. */
.store-estimates:has(> .estimate-comparison) { container: estimate-terms / inline-size; }
@container estimate-terms (max-width: 15rem) {
    .store-estimates > .estimate-comparison { grid-template-columns: minmax(0, 1fr); }
}
</style>

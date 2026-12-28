<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-product-list' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $cursor, $draft] = $scope('authUser', 'before', 'canEdit', 'cursor', 'draft');
    [$estimatesPath, $hasMessage, $hasProductFilters, $isolatedSiteNavigationSection, $keepAvailability] = $scope('estimatesPath', 'hasMessage', 'hasProductFilters', 'isolatedSiteNavigationSection', 'keepAvailability');
    [$keepSearch, $keepStock, $message, $nextBefore, $productAvailability] = $scope('keepSearch', 'keepStock', 'message', 'nextBefore', 'productAvailability');
    [$productAvailabilityInvalid, $productId, $productListUrl, $productOptionStock, $productOptionStockInvalid] = $scope('productAvailabilityInvalid', 'productId', 'productListUrl', 'productOptionStock', 'productOptionStockInvalid');
    [$productSearch, $productSearchInvalid, $products, $productsPath, $query] = $scope('productSearch', 'productSearchInvalid', 'products', 'productsPath', 'query');
    [$quoteProductListQuery, $quoteProductListSuffix, $quotesPath, $service, $settingsPath] = $scope('quoteProductListQuery', 'quoteProductListSuffix', 'quotesPath', 'service', 'settingsPath');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl] = $scope('siteNavigationLinks', 'siteNavigationSection', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl');
    [$storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription] = $scope('storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription');
    [$storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection] = $scope('storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection');
    [$storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs] = $scope('storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs');
    [$value, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('value', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$productSearch = $productSearch ?? '';
$productAvailability = $productAvailability ?? '';
$productOptionStock = $productOptionStock ?? '';
$hasProductFilters = $productSearch !== '' || $productAvailability !== '' || $productOptionStock !== '';
$productFiltersInvalid = !empty($productSearchInvalid) || !empty($productAvailabilityInvalid) || !empty($productOptionStockInvalid);
$activeFilterCount = (int) ($productSearch !== '' || !empty($productSearchInvalid))
    + (int) ($productAvailability !== '' || !empty($productAvailabilityInvalid))
    + (int) ($productOptionStock !== '' || !empty($productOptionStockInvalid));
$productListUrl = static function (?int $cursor = null, bool $keepSearch = true, bool $keepAvailability = true, ?int $productId = null, bool $keepStock = true) use ($productsPath, $productSearch, $productAvailability, $productOptionStock): string {
    $query = !$keepSearch || $productSearch === '' ? [] : ['q' => $productSearch];
    if ($keepAvailability && $productAvailability !== '') { $query['availability'] = $productAvailability; }
    if ($keepStock && $productOptionStock !== '') { $query['option_stock'] = $productOptionStock; }
    if ($cursor !== null) { $query['before'] = $cursor; }
    return $productsPath . ($productId === null ? '' : '/' . $productId) . ($query === [] ? '' : '?' . http_build_query($query));
};
?>
<link rel="stylesheet" href="/assets/store-draft-list.css?v=1">
<div class="site-workspace">
    <?php
    $storePageTitle = 'Products';
    $storePageDescription = 'Manage private product drafts here. Public catalog updates go through a separate review.';
    $storeBackToWebsiteTools = true;
    $storePageAction = ['href' => $productsPath . '/new', 'label' => 'Add product'];
    $storeNavigationSection = 'products';
    $storeNavProductsUrl = $productListUrl($before);
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <h2 class="h4 mb-0">Product drafts</h2>
        <a class="btn btn-outline-secondary" href="/services/<?= (int) $service['id'] ?>/store/publication">Public catalog</a>
    </div>
    <form action="<?= e($productsPath) ?>" method="get" role="search" aria-label="Search product drafts" id="product-draft-filters" tabindex="-1" class="site-filter-toolbar mb-4">
        <div class="site-filter-field">
            <label for="product-draft-search" class="form-label fw-semibold">Find a product draft by name or SKU</label>
            <input type="search" id="product-draft-search" class="form-control" style="max-width:100%;min-height:44px" name="q" maxlength="80" value="<?= e($productSearch) ?>"<?= !empty($productSearchInvalid) ? ' aria-invalid="true" aria-describedby="product-draft-search-error"' : '' ?>>
        </div>
        <div class="site-filter-field">
            <label for="product-draft-availability" class="form-label mb-1">Product availability setting</label>
            <select id="product-draft-availability" name="availability" class="form-select" style="min-height:44px" aria-describedby="product-draft-availability-hint<?= !empty($productAvailabilityInvalid) ? ' product-draft-availability-error' : '' ?>"<?= !empty($productAvailabilityInvalid) ? ' aria-invalid="true"' : '' ?>>
                <option value="">Any setting</option>
                <option value="available"<?= $productAvailability === 'available' ? ' selected' : '' ?>>Available</option>
                <option value="unavailable"<?= $productAvailability === 'unavailable' ? ' selected' : '' ?>>Unavailable</option>
            </select>
        </div>
        <div class="site-filter-field">
            <label for="product-option-stock" class="form-label mb-1">Stock in product options</label>
            <select id="product-option-stock" name="option_stock" class="form-select" style="min-height:44px" aria-describedby="product-option-stock-hint<?= !empty($productOptionStockInvalid) ? ' product-option-stock-error' : '' ?>"<?= !empty($productOptionStockInvalid) ? ' aria-invalid="true"' : '' ?>>
                <option value="">Any stock level</option>
                <option value="out"<?= $productOptionStock === 'out' ? ' selected' : '' ?>>Has a sold-out option</option>
                <option value="low"<?= $productOptionStock === 'low' ? ' selected' : '' ?>>Has a low-stock option</option>
            </select>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Search</button>
            <?php if ($productSearch !== '' || !empty($productSearchInvalid)): ?><a class="site-link" href="<?= e($productListUrl(keepSearch: false)) ?>">Clear search</a><?php endif; ?>
            <?php if ($productAvailability !== '' || !empty($productAvailabilityInvalid)): ?><a class="site-link" href="<?= e($productListUrl(keepAvailability: false)) ?>">Clear availability filter</a><?php endif; ?>
        </div>
        <?php if ($productOptionStock !== '' || !empty($productOptionStockInvalid)): ?>
            <a class="site-link" href="<?= e($productListUrl(keepStock: false)) ?>">Clear option stock filter</a>
        <?php endif; ?>
        <?php if ($activeFilterCount > 1): ?>
            <a class="site-link" href="<?= e($productsPath) ?>#product-draft-filters">Clear all product filters</a>
        <?php endif; ?>
        <p id="product-option-stock-hint" class="small w-100 mt-2 mb-0">Checks saved, available options only. Low stock uses your Store settings. Drafts without options have no recorded stock here.</p>
        <?php if (!empty($productOptionStockInvalid)): ?><p class="w-100 mt-2 mb-0" role="alert" id="product-option-stock-error">Choose Any stock level, Has a sold-out option, or Has a low-stock option.</p><?php endif; ?>
        <p id="product-draft-availability-hint" class="small w-100 mt-2 mb-0">This is the saved product setting. It doesn’t indicate stock, publication or checkout readiness.</p>
        <?php if (!empty($productAvailabilityInvalid)): ?><p class="w-100 mt-2 mb-0" role="alert" id="product-draft-availability-error">Choose Any setting, Available or Unavailable.</p><?php endif; ?>
        <?php if (!empty($productSearchInvalid)): ?><p class="w-100 mt-2 mb-0" role="alert" id="product-draft-search-error">Enter up to 80 characters on one line.</p><?php endif; ?>
    </form>
    <?php if (empty($productSearchInvalid) && empty($productAvailabilityInvalid) && empty($productOptionStockInvalid)): ?>
        <section class="card card-body mb-4" aria-label="Product catalog worksheet">
            <h2 class="h5">Review your saved catalog</h2>
            <p class="mb-2"><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productsPath . '/sheet-preview') ?>">Check a draft product sheet</a>. Preview a separate CSV template without saving products.</p>
            <p class="mb-2">Download up to 5,000 matching product drafts across all pages. This private CSV records saved names, SKUs, prices and availability settings; it does not publish or change anything.</p>
            <a class="site-link" href="<?= e($productsPath . '/catalog.csv' . ($hasProductFilters ? '?' . http_build_query(array_filter(['q'=>$productSearch, 'availability'=>$productAvailability, 'option_stock'=>$productOptionStock], static fn (string $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986) : '')) ?>">Download matching product drafts (CSV)</a>
        </section>
    <?php endif; ?>
    <?php if ($products !== [] && ($before !== null || $nextBefore !== null)): ?>
        <nav aria-label="Product page shortcuts">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($productListUrl()) ?>">Return to newest drafts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productListUrl((int) $nextBefore)) ?>">Browse older drafts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php if ($productFiltersInvalid): ?>
        <section class="card card-body mb-3" aria-labelledby="product-filter-correction">
            <h3 class="h5" id="product-filter-correction">Correct the product filters</h3>
            <p class="mb-0">No product drafts are shown until the filters are valid. Correct the marked fields and search again, or clear the filters.</p>
        </section>
    <?php elseif ($products === []): ?>
        <div class="card site-empty-state" role="region" aria-labelledby="product-draft-empty-heading">
            <div class="card-body p-4">
                <h3 class="h5" id="product-draft-empty-heading"><?= $hasProductFilters ? ($before === null ? 'No matching drafts' : 'No older matching drafts') : ($before === null ? 'No product drafts yet' : 'No product drafts on this page') ?></h3>
                <?php if ($hasProductFilters && $before === null): ?>
                    <p class="mb-2">No saved drafts match this view. Change the search or one of the filters to see more results.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if ($productSearch !== ''): ?><a class="btn btn-outline-primary" href="<?= e($productListUrl(keepSearch: false)) ?>"><?= $productOptionStock !== '' ? 'Remove the name or SKU search' : ($productAvailability === '' ? 'Show all product drafts' : 'Browse this availability without searching') ?></a><?php endif; ?>
                        <?php if ($productAvailability !== ''): ?><a class="btn btn-outline-secondary" href="<?= e($productListUrl(keepAvailability: false)) ?>"><?= $productSearch === '' ? 'Show every availability setting' : 'Search across every availability setting' ?></a><?php endif; ?>
                        <?php if ($productOptionStock !== ''): ?><a class="btn btn-outline-secondary" href="<?= e($productListUrl(keepStock: false)) ?>">Show any option stock level</a><?php endif; ?>
                    </div>
                <?php elseif ($before === null): ?>
                    <p>Add your first product and save it as a draft. You can preview it privately. Saving a draft doesn’t publish it.</p>
                <?php else: ?>
                    <p>There aren’t any older drafts here. Return to the newest drafts to keep working.</p>
                    <a class="site-link" href="<?= e($productListUrl()) ?>">Newest drafts</a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <ul class="store-draft-list list-unstyled vstack gap-3">
            <?php
            $quoteProductListQuery = array_filter(['product_q'=>$productSearch, 'product_availability'=>$productAvailability,
                'product_option_stock'=>$productOptionStock ?? '', 'product_before'=>$before], static fn ($value): bool => $value !== null && $value !== '');
            $quoteProductListSuffix = $quoteProductListQuery === [] ? '' : '?' . http_build_query($quoteProductListQuery, '', '&', PHP_QUERY_RFC3986);
            ?>
            <?php foreach ($products as $draft): ?>
                <li class="card">
                    <div class="card-body store-draft-row">
                        <div class="store-draft-row__photo" aria-hidden="true">
                            <?php if ((int) ($draft['image_asset_id'] ?? 0) > 0): ?>
                                <img src="<?= e('/services/' . (int) $service['id'] . '/media/' . (int) $draft['image_asset_id'] . '/image') ?>" alt="" width="88" height="88" loading="lazy" decoding="async">
                            <?php endif; ?>
                        </div>
                        <div class="store-draft-row__details">
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productListUrl($before, productId: (int) $draft['id'])) ?>"><?= e($draft['name']) ?></a>
                            <div class="small text-muted">SKU <?= e($draft['sku']) ?></div>
                            <div class="small">Availability setting: <?= (int) $draft['available'] === 1 ? 'Available' : 'Unavailable' ?></div>
                        </div>
                        <div class="store-draft-row__actions d-flex flex-wrap align-items-center gap-3">
                            <span class="fw-semibold"><?= e($draft['price_usd']) ?> USD</span>
                            <?php if ($productOptionStock !== ''): ?>
                                <a class="site-link" href="<?= e($productsPath . '/' . (int) $draft['id'] . '/variants?stock=' . $productOptionStock) ?>" aria-label="<?= e('Review matching options for ' . $draft['name']) ?>">Review matching options</a>
                            <?php endif; ?>
                            <?php if ($storeWorkspaceOwner && (int) $draft['available'] === 1): ?>
                                <a class="site-link" href="<?= e($productsPath . '/' . (int) $draft['id'] . '/quote' . $quoteProductListSuffix) ?>" aria-label="<?= e('Prepare quote for ' . $draft['name']) ?>">Prepare quote</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($products !== [] && ($nextBefore !== null || $before !== null)): ?>
        <nav aria-label="Product draft pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($productListUrl()) ?>">Newest drafts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productListUrl((int) $nextBefore)) ?>">Older drafts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

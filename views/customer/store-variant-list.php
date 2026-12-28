<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-variant-list' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $available, $before, $canEdit, $cursor] = $scope('authUser', 'available', 'before', 'canEdit', 'cursor');
    [$draft, $estimatesPath, $hasMessage, $isolatedSiteNavigationSection, $label] = $scope('draft', 'estimatesPath', 'hasMessage', 'isolatedSiteNavigationSection', 'label');
    [$lowStockThreshold, $message, $nextBefore, $product, $productPath] = $scope('lowStockThreshold', 'message', 'nextBefore', 'product', 'productPath');
    [$productsPath, $quantity, $query, $quotesPath, $service] = $scope('productsPath', 'quantity', 'query', 'quotesPath', 'service');
    [$settingsPath, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $stockFilter, $stockFilterInvalid] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'stockFilter', 'stockFilterInvalid');
    [$storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl] = $scope('storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl');
    [$storeNavigationSection, $storePageAction, $storePageDescription, $storePageHeadingId, $storePageTitle] = $scope('storeNavigationSection', 'storePageAction', 'storePageDescription', 'storePageHeadingId', 'storePageTitle');
    [$storeSettingsPath, $storeTabLabel, $storeTabSection, $storeTabUrl, $storeWorkspaceBase] = $scope('storeSettingsPath', 'storeTabLabel', 'storeTabSection', 'storeTabUrl', 'storeWorkspaceBase');
    [$storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs, $variantId, $variantListUrl] = $scope('storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs', 'variantId', 'variantListUrl');
    [$variantSearch, $variantSearchInvalid, $variants, $variantsPath, $website] = $scope('variantSearch', 'variantSearchInvalid', 'variants', 'variantsPath', 'website');
    [$worksheetQuery, $worksheetUrl, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('worksheetQuery', 'worksheetUrl', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$stockFilter = $stockFilter ?? '';
$stockFilterInvalid = $stockFilterInvalid ?? false;
$variantSearch = $variantSearch ?? '';
$variantSearchInvalid = $variantSearchInvalid ?? false;
$variantFiltersInvalid = $stockFilterInvalid || $variantSearchInvalid;
$variantListSuffix = static function (?int $cursor = null) use ($stockFilter, $variantSearch): string {
    $query = $stockFilter === '' ? [] : ['stock' => $stockFilter];
    if ($variantSearch !== '') { $query['q'] = $variantSearch; }
    if ($cursor !== null) { $query['before'] = $cursor; }
    return $query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
};
$variantListUrl = static fn (?int $cursor = null, ?int $variantId = null): string =>
    $variantsPath . ($variantId === null ? '' : '/' . $variantId) . $variantListSuffix($cursor);
$worksheetQuery = [];
if ($stockFilter !== '') { $worksheetQuery['stock'] = $stockFilter; }
if ($variantSearch !== '') { $worksheetQuery['q'] = $variantSearch; }
$worksheetUrl = $variantsPath . '/stock-count' . ($worksheetQuery === [] ? '' : '?' . http_build_query($worksheetQuery, '', '&', PHP_QUERY_RFC3986));
?>
<div class="site-workspace">
    <?php
    $storePageTitle = 'Variants and stock';
    $storePageDescription = 'Manage saved options and on-hand quantities, or review retained stock records.';
    $storePageAction = ['href' => $variantsPath . '/new' . ($variantFiltersInvalid ? '' : $variantListSuffix($before)), 'label' => 'Add variant'];
    $storeNavigationSection = 'products';
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= e($productPath) ?>">Back to product draft</a>
    </div>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div>
            <h2 class="h4 mb-1"><?= e($product['name']) ?></h2>
            <div class="text-muted small"><?= e($product['price_usd']) ?> USD per variant</div>
        </div>
    </div>

    <form method="get" action="<?= e($variantsPath) ?>" class="site-filter-toolbar mb-4" role="search" aria-label="Find variants">
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="variant-search">Find a variant by name or SKU</label>
            <input class="form-control" style="min-height:48px" type="search" id="variant-search" name="q" maxlength="80"
                value="<?= e($variantSearch) ?>"<?= $variantSearchInvalid ? ' aria-invalid="true" aria-describedby="variant-search-error"' : '' ?>>
        </div>
        <div class="site-filter-field">
            <label class="form-label fw-semibold" for="variant-stock-filter">Show variants by stock status</label>
            <select id="variant-stock-filter" name="stock" class="form-select" style="min-height:44px"<?= $stockFilterInvalid ? ' aria-invalid="true" aria-describedby="variant-stock-error"' : '' ?>>
                <option value="">All variants</option>
                <option value="out"<?= $stockFilter === 'out' ? ' selected' : '' ?>>Out of stock</option>
                <option value="low"<?= $stockFilter === 'low' ? ' selected' : '' ?>>Low stock</option>
                <option value="unavailable"<?= $stockFilter === 'unavailable' ? ' selected' : '' ?>>Unavailable</option>
            </select>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button class="btn btn-outline-primary" type="submit" style="min-height:44px">Filter</button>
            <?php if ($stockFilter !== '' || $stockFilterInvalid || $variantSearch !== '' || $variantSearchInvalid): ?><a class="site-link" href="<?= e($variantsPath) ?>">Clear filters</a><?php endif; ?>
        </div>
        <?php if (!$variantFiltersInvalid): ?><p class="small text-muted w-100 mt-2 mb-0">Low stock means available variants with 1 through <?= (int) $lowStockThreshold ?> units (none when the threshold is zero); out of stock means zero units. These are saved draft settings, not checkout readiness.</p><?php endif; ?>
        <?php if ($stockFilterInvalid): ?><p class="w-100" role="alert" id="variant-stock-error">Choose All variants, Out of stock, Low stock or Unavailable.</p><?php endif; ?>
        <?php if ($variantSearchInvalid): ?><p class="w-100" role="alert" id="variant-search-error">Enter a single search of 80 characters or fewer, without line breaks.</p><?php endif; ?>
    </form>

    <section class="mb-4" aria-label="Stock count worksheet">
        <h2 class="h5">Count stock away from the screen</h2>
        <p class="mb-2">Download a CSV with every variant matching these filters, including older pages (up to 5,000). Fill in counted units and notes in your spreadsheet or on paper. Your saved stock stays unchanged.</p>
        <?php if (!$stockFilterInvalid && !$variantSearchInvalid): ?>
            <a class="site-link" href="<?= e($worksheetUrl) ?>">Download stock count worksheet (CSV)</a>
            <p class="mt-2 mb-0"><a class="site-link" style="display:inline-flex;align-items:center;min-height:44px" href="<?= e($productPath . '/stock-count' . ($worksheetQuery === [] ? '' : '?' . http_build_query($worksheetQuery, '', '&', PHP_QUERY_RFC3986))) ?>">Enter and review stock counts</a></p>
        <?php else: ?><p class="mb-0">Correct the filters before downloading a worksheet.</p><?php endif; ?>
    </section>

    <?php if ($variantFiltersInvalid): ?>
        <section class="card card-body mb-3" aria-labelledby="variant-filter-correction">
            <h3 class="h5" id="variant-filter-correction">Correct the variant filters</h3>
            <p class="mb-0">No variants are shown until the filters are valid. Correct the marked fields and filter again, or clear the filters.</p>
        </section>
    <?php elseif ($variants === []): ?>
        <div class="card site-empty-state">
            <div class="card-body p-4">
                <h3 class="h5"><?= $stockFilter !== '' || $variantSearch !== '' ? ($before === null ? 'No matching variants' : 'No older matching variants') : ($before === null ? 'No variants yet' : 'No older variants') ?></h3>
                <?php if ($stockFilter !== '' || $variantSearch !== ''): ?><p class="mb-0">Try another name, SKU or stock status, or clear the filters.</p><?php elseif ($before === null): ?><p class="mb-0">Add an option such as a color or size, then enter its own SKU and stock quantity.</p><?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($variants as $draft): ?>
                <?php
                $quantity = (int) $draft['stock_quantity'];
                $available = (int) $draft['available'] === 1;
                $label = match (true) {
                    !$available => 'Unavailable',
                    $quantity === 0 => 'Out of stock',
                    $quantity <= $lowStockThreshold => 'Low stock',
                    default => 'Available',
                };
                ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($variantListUrl($before, (int) $draft['id'])) ?>"><?= e($draft['name']) ?></a>
                            <div class="small text-muted">SKU <?= e($draft['sku']) ?></div>
                        </div>
                        <div>
                            <div class="fw-semibold"><?= e($label) ?></div>
                            <div class="small text-muted">Stock on hand <?= e((string) $quantity) ?></div>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if (!$variantFiltersInvalid && ($nextBefore !== null || $before !== null)): ?>
        <nav aria-label="Variant pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($variantListUrl()) ?>">Newest variants</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($variantListUrl((int) $nextBefore)) ?>">Older variants</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

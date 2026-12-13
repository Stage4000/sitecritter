<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-variant-editor' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $estimatesPath, $hasMessage, $isolatedSiteNavigationSection] = $scope('authUser', 'canEdit', 'estimatesPath', 'hasMessage', 'isolatedSiteNavigationSection');
    [$message, $notice, $product, $productPath, $productsPath] = $scope('message', 'notice', 'product', 'productPath', 'productsPath');
    [$quotesPath, $recovery, $revision, $service, $settingsPath] = $scope('quotesPath', 'recovery', 'revision', 'service', 'settingsPath');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $stockHistoryQuery, $stockHistorySuffix, $storeBackToWebsiteTools] = $scope('siteNavigationLinks', 'siteNavigationSection', 'stockHistoryQuery', 'stockHistorySuffix', 'storeBackToWebsiteTools');
    [$storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection] = $scope('storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection');
    [$storePageAction, $storePageDescription, $storePageHeadingId, $storePageTitle, $storeSettingsPath] = $scope('storePageAction', 'storePageDescription', 'storePageHeadingId', 'storePageTitle', 'storeSettingsPath');
    [$storeTabLabel, $storeTabSection, $storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner] = $scope('storeTabLabel', 'storeTabSection', 'storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner');
    [$storeWorkspaceRoles, $storeWorkspaceTabs, $values, $variant, $variantListLabel] = $scope('storeWorkspaceRoles', 'storeWorkspaceTabs', 'values', 'variant', 'variantListLabel');
    [$variantListSuffix, $variantPath, $variantsPath, $website, $workspaceArticleIndex] = $scope('variantListSuffix', 'variantPath', 'variantsPath', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
$variantPath = $variantsPath . '/' . ($variant['id'] ?? 'new');
$variantListSuffix = $variantListSuffix ?? '';
parse_str(ltrim($variantListSuffix, '?'), $stockHistoryQuery);
if (isset($stockHistoryQuery['before'])) { $stockHistoryQuery['list_before'] = $stockHistoryQuery['before']; unset($stockHistoryQuery['before']); }
$stockHistorySuffix = $stockHistoryQuery === [] ? '' : '?' . http_build_query($stockHistoryQuery, '', '&', PHP_QUERY_RFC3986);
?>
<div class="site-workspace" data-store-draft data-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-save-paused="<?= $recovery ? 'true' : 'false' ?>">
    <?php
    $storePageTitle = $variant === null ? 'Add variant' : 'Edit variant draft';
    $storePageAction = null;
    $storeNavigationSection = 'products';
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <p>Product <strong><?= e($product['name']) ?></strong></p>
    <?php if ($variant === null && $storeWorkspaceOwner): ?><p><a class="site-link" href="<?= e($productPath . '/variant-batches/new') ?>" target="_blank" rel="noopener">Add several variants (new tab)</a> Keep any single-variant edits here while you prepare a reviewed batch.</p><?php endif; ?>
    <?php if ($variant !== null): ?><p><a class="site-link" href="<?= e($variantPath . '/stock-history' . $stockHistorySuffix) ?>" target="_blank" rel="noopener noreferrer">View saved stock history (new tab)</a></p><?php endif; ?>
    <?php if ($notice !== ''): ?>
        <p class="alert alert-warning" role="alert"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($recovery): ?>
        <a class="site-link mb-3" target="_blank" rel="noopener" href="<?= e($variant === null ? $variantsPath : $variantPath . $variantListSuffix) ?>"><?= $variant === null ? 'Check your variants (new tab)' : 'Open saved variant draft (new tab)' ?></a>
        <div class="card card-body p-4">
    <?php else: ?>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a class="site-link" href="<?= e($variantsPath . $variantListSuffix) ?>"><?= e($variantListLabel ?? ($variantListSuffix === '' ? 'Back to variants and stock' : 'Back to older variants')) ?></a>
            <?php if ($storeWorkspaceOwner && $variant !== null && (int) $product['available'] === 1 && (int) $variant['available'] === 1 && (int) $variant['stock_quantity'] > 0): ?>
                <a class="site-link" href="<?= e($variantPath) ?>/quote">Prepare quote</a>
            <?php endif; ?>
        </div>
        <form class="card card-body p-4" method="post" action="<?= e($variantPath . $variantListSuffix) ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="revision" value="<?= e((string) $revision) ?>">
    <?php endif; ?>
        <label class="form-label fw-semibold" for="store-variant-name">Variant name</label>
        <input class="form-control mb-3" style="min-height:48px" id="store-variant-name" name="name" value="<?= e((string) $values['name']) ?>" maxlength="150" placeholder="Blue / Medium" required>

        <label class="form-label fw-semibold" for="store-variant-sku">SKU</label>
        <input class="form-control" style="min-height:48px" id="store-variant-sku" name="sku" value="<?= e((string) $values['sku']) ?>" maxlength="64" aria-describedby="store-variant-sku-help" required>
        <p class="form-text mb-3" id="store-variant-sku-help">Use a code that this website’s other products and variants do not use.</p>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label fw-semibold" for="store-variant-stock">Stock on hand</label>
                <input class="form-control" style="min-height:48px" id="store-variant-stock" name="stock_quantity" value="<?= e((string) $values['stock_quantity']) ?>" inputmode="numeric" maxlength="10" aria-describedby="store-variant-stock-help" required>
                <div class="form-text" id="store-variant-stock-help">Enter the number of units you have.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold" for="store-variant-available">Availability</label>
                <select class="form-select" style="min-height:48px" id="store-variant-available" name="available" aria-describedby="store-variant-availability-help">
                    <option value="0" <?= (string) $values['available'] === '0' ? 'selected' : '' ?>>Unavailable</option>
                    <option value="1" <?= (string) $values['available'] === '1' ? 'selected' : '' ?>>Available</option>
                </select>
                <div class="form-text" id="store-variant-availability-help">An available variant with zero units shows as out of stock.</div>
            </div>
        </div>
        <?php if ($recovery): ?>
            <p class="mb-0">Keep this tab open while you review the saved details.</p>
        </div>
        <?php else: ?>
            <div><button class="btn btn-primary" type="submit" style="min-height:48px">Save variant draft</button></div>
        </form>
        <?php endif; ?>
    <?php require __DIR__ . '/partials/store-draft-guard.php'; ?>
</div>

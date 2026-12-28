<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-variant-batch-review' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $basePath, $canEdit, $estimatesPath, $fingerprint] = $scope('authUser', 'basePath', 'canEdit', 'estimatesPath', 'fingerprint');
    [$hasMessage, $index, $isolatedSiteNavigationSection, $message, $operationKey] = $scope('hasMessage', 'index', 'isolatedSiteNavigationSection', 'message', 'operationKey');
    [$product, $productsPath, $quotesPath, $row, $rows] = $scope('product', 'productsPath', 'quotesPath', 'row', 'rows');
    [$service, $settingsPath, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('service', 'settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $sourceRevision] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'sourceRevision');
    [$storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl] = $scope('storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl');
    [$storeNavigationSection, $storePageAction, $storePageDescription, $storePageHeadingId, $storePageTitle] = $scope('storeNavigationSection', 'storePageAction', 'storePageDescription', 'storePageHeadingId', 'storePageTitle');
    [$storeSettingsPath, $storeTabLabel, $storeTabSection, $storeTabUrl, $storeWorkspaceBase] = $scope('storeSettingsPath', 'storeTabLabel', 'storeTabSection', 'storeTabUrl', 'storeWorkspaceBase');
    [$storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs, $website, $workspaceArticleIndex] = $scope('storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><div class="site-workspace store-variant-batch">
    <?php $storePageTitle='Review new variants';$storePageDescription='Check all names and SKUs for '.$product['name'].'.';$storePageAction=null;require __DIR__.'/partials/store-workspace.php'; ?>
    <link rel="stylesheet" href="/assets/store-variant-batch.css">
    <section class="card card-body mb-3" aria-labelledby="variant-batch-reviewed-heading">
        <h2 class="h5 mb-3" id="variant-batch-reviewed-heading">Reviewed product and initial state</h2>
        <dl class="row g-3 mb-0">
            <div class="col-12 col-sm-6">
                <dt>Product #<?= (int) $product['id'] ?></dt>
                <dd class="mb-0 text-break"><?= e($product['name']) ?></dd>
                <dd class="small text-muted mb-0 text-break">SKU <?= e($product['sku']) ?></dd>
            </div>
            <div class="col-12 col-sm-6">
                <dt>Product version</dt>
                <dd class="mb-0"><?= e($sourceRevision) ?></dd>
            </div>
            <div class="col-12 col-sm-6">
                <dt>Inherited price at review</dt>
                <?php
                try {
                    $reviewPrice = \App\Services\UsdAmount::decimal($product['price_usd']);
                } catch (\RuntimeException) {
                    $reviewPrice = null;
                }
                ?>
                <dd class="fw-semibold mb-0"><?= $reviewPrice === null ? 'Price unavailable' : e($reviewPrice) . ' USD per unit' ?></dd>
                <dd class="small text-muted mb-0">Variants follow the product price; later product price changes apply.</dd>
            </div>
            <div class="col-12 col-sm-6">
                <dt>Initial state for each variant</dt>
                <dd class="mb-0"><strong>Unavailable</strong> · 0 units in stock</dd>
            </div>
        </dl>
    </section>
    <p><strong><?= count($rows) ?> new variants</strong> will be added at zero stock and unavailable. No existing option, stock count, quote or public catalog copy changes.</p>
    <ol class="list-group list-group-numbered mb-4"><?php foreach($rows as $row): ?><li class="list-group-item text-break"><strong><?= e($row['name']) ?></strong> · <?= e($row['sku']) ?></li><?php endforeach; ?></ol>
    <form method="post" action="<?= e($basePath.'/new') ?>" class="card card-body gap-3">
        <?= csrf_input() ?><input type="hidden" name="product_revision" value="<?= e($sourceRevision) ?>"><input type="hidden" name="operation_key" value="<?= e($operationKey) ?>"><input type="hidden" name="fingerprint" value="<?= e($fingerprint) ?>">
        <?php foreach($rows as $index=>$row): ?><input type="hidden" name="rows[<?= $index ?>][name]" value="<?= e($row['name']) ?>"><input type="hidden" name="rows[<?= $index ?>][sku]" value="<?= e($row['sku']) ?>"><?php endforeach; ?>
        <label class="d-flex align-items-center gap-2"><input type="checkbox" name="confirm" value="1" required> I reviewed every row and want to add these unavailable variants.</label>
        <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" name="action" value="create">Add these variants</button><button class="btn btn-outline-secondary" name="action" value="edit" formnovalidate>Edit rows</button></div>
    </form>
</div>

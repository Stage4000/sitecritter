<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-variant-batch-receipt' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $basePath, $canEdit, $estimatesPath, $hasMessage] = $scope('authUser', 'basePath', 'canEdit', 'estimatesPath', 'hasMessage');
    [$isolatedSiteNavigationSection, $message, $product, $productsPath, $quotesPath] = $scope('isolatedSiteNavigationSection', 'message', 'product', 'productsPath', 'quotesPath');
    [$receipt, $receiptId, $row, $service, $settingsPath, $siteNavCurrentAttribute] = $scope('receipt', 'receiptId', 'row', 'service', 'settingsPath', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl] = $scope('siteNavigationSection', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl');
    [$storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription, $storePageHeadingId] = $scope('storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription', 'storePageHeadingId');
    [$storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection, $storeTabUrl] = $scope('storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection', 'storeTabUrl');
    [$storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs, $variantsPath] = $scope('storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs', 'variantsPath');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><div class="site-workspace store-variant-batch">
    <?php $storePageTitle='Saved variant batch';$storePageDescription='The original creation record for product #'.$receipt['productId'].'.';$storePageAction=null;require __DIR__.'/partials/store-workspace.php'; ?>
    <link rel="stylesheet" href="/assets/store-variant-batch.css">
    <p role="status"><?= count($receipt['rows']) ?> variants were added at <?= e($receipt['createdAt']) ?> UTC, unavailable with zero stock.</p>
    <section class="card card-body mb-3" aria-labelledby="variant-batch-receipt-heading">
        <h2 class="h5 mb-3" id="variant-batch-receipt-heading">Receipt details</h2>
        <dl class="row g-3 mb-0">
            <div class="col-12 col-sm-6">
                <dt>Batch receipt #<?= (int) $receiptId ?></dt>
                <dd class="mb-0">Product #<?= (int) $receipt['productId'] ?></dd>
            </div>
            <div class="col-12 col-sm-6">
                <dt>Reviewed product version</dt>
                <dd class="mb-0"><?= e($receipt['sourceRevision']) ?></dd>
            </div>
            <div class="col-12">
                <dt>Current product name</dt>
                <dd class="mb-0 text-break"><?= e($product['name']) ?></dd>
                <dd class="small text-muted mb-0">This receipt is not a saved price record. Variants follow the current product price.</dd>
            </div>
        </dl>
    </section>
    <p>This receipt keeps the original names and codes. Later edits to those options are shown in their saved editors. No payment, order or publication was created.</p>
    <ol class="list-group list-group-numbered mb-4"><?php foreach($receipt['rows'] as $row): ?><li class="list-group-item text-break"><strong><?= e($row['name']) ?></strong> · <?= e($row['sku']) ?><br><a class="site-link" href="<?= e($variantsPath.'/'.$row['id']) ?>">Open saved variant <?= e($row['name']) ?></a></li><?php endforeach; ?></ol>
    <div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="<?= e($variantsPath) ?>">View variants and stock</a><a class="site-link" href="<?= e($basePath.'/new') ?>">Add another batch or find recent receipts</a></div>
</div>

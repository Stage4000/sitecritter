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
    <p><strong><?= count($rows) ?> new variants</strong> will be added at zero stock and unavailable. Their price follows this product. No existing option, stock count, quote or public catalog copy changes.</p>
    <ol class="list-group list-group-numbered mb-4"><?php foreach($rows as $row): ?><li class="list-group-item text-break"><strong><?= e($row['name']) ?></strong> · <?= e($row['sku']) ?></li><?php endforeach; ?></ol>
    <form method="post" action="<?= e($basePath.'/new') ?>" class="card card-body gap-3">
        <?= csrf_input() ?><input type="hidden" name="product_revision" value="<?= e($sourceRevision) ?>"><input type="hidden" name="operation_key" value="<?= e($operationKey) ?>"><input type="hidden" name="fingerprint" value="<?= e($fingerprint) ?>">
        <?php foreach($rows as $index=>$row): ?><input type="hidden" name="rows[<?= $index ?>][name]" value="<?= e($row['name']) ?>"><input type="hidden" name="rows[<?= $index ?>][sku]" value="<?= e($row['sku']) ?>"><?php endforeach; ?>
        <label class="d-flex align-items-center gap-2"><input type="checkbox" name="confirm" value="1" required> I reviewed every row and want to add these unavailable variants.</label>
        <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" name="action" value="create">Add these variants</button><button class="btn btn-outline-secondary" name="action" value="edit" formnovalidate>Edit rows</button></div>
    </form>
</div>

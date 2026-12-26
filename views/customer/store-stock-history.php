<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-stock-history' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $cursor, $entry, $estimatesPath] = $scope('authUser', 'canEdit', 'cursor', 'entry', 'estimatesPath');
    [$hasMessage, $history, $historyBefore, $historyNextBefore, $historyPath] = $scope('hasMessage', 'history', 'historyBefore', 'historyNextBefore', 'historyPath');
    [$historyQuery, $historyUrl, $isolatedSiteNavigationSection, $message, $product] = $scope('historyQuery', 'historyUrl', 'isolatedSiteNavigationSection', 'message', 'product');
    [$productsPath, $query, $quotesPath, $service, $settingsPath] = $scope('productsPath', 'query', 'quotesPath', 'service', 'settingsPath');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $stockHistoryDownload, $storeBackToWebsiteTools, $storeHideTabsForPrint] = $scope('siteNavigationLinks', 'siteNavigationSection', 'stockHistoryDownload', 'storeBackToWebsiteTools', 'storeHideTabsForPrint');
    [$storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction] = $scope('storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction');
    [$storePageDescription, $storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel] = $scope('storePageDescription', 'storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel');
    [$storeTabSection, $storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles] = $scope('storeTabSection', 'storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles');
    [$storeWorkspaceTabs, $variant, $variantListSuffix, $variantPath, $variantsPath] = $scope('storeWorkspaceTabs', 'variant', 'variantListSuffix', 'variantPath', 'variantsPath');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$historyUrl = static function (?int $cursor = null) use ($historyPath, $historyQuery): string {
    $query = $historyQuery;
    if ($cursor !== null) $query['before'] = $cursor;
    return $historyPath . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
};
?>
<div class="site-workspace stock-history-workspace">
    <?php
    $storePageTitle = 'Saved stock history';
    $storePageAction = null;
    $storeNavigationSection = 'products';
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= e($variantPath . $variantListSuffix) ?>">Back to saved variant</a>
        <a class="site-link" href="<?= e($variantsPath . $variantListSuffix) ?>">Back to variants and stock</a>
        <?php if ($historyBefore !== null): ?><a class="site-link" href="<?= e($historyUrl()) ?>">Newest stock records</a><?php endif; ?>
    </div>
    <h2 class="h4"><?= e($variant['name']) ?></h2>
    <p><?= e($product['name']) ?> · SKU <?= e($variant['sku']) ?></p>
    <p><strong>Currently saved stock on hand: <?= e((string) $variant['stock_quantity']) ?></strong></p>
    <p>Review earlier saved counts before editing the current variant. This page does not change or reserve stock. Some older saves may not have a history record.</p>
    <?php if (($stockHistoryDownload ?? null) !== null): ?>
        <p><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($historyPath . '?' . http_build_query($stockHistoryDownload, '', '&', PHP_QUERY_RFC3986)) ?>">Download these stock records</a></p>
        <p class="small">The file keeps the records shown here and leaves out editor names. It lists the stock count at the time of download.</p>
    <?php endif; ?>
    <?php if ($history === []): ?>
        <div class="card card-body p-4 site-empty-state"><h3 class="h5">No <?= $historyBefore === null ? '' : 'older ' ?>stock records to show</h3><p class="mb-0">The current saved count remains available in the variant editor.</p></div>
    <?php else: ?>
        <ol class="list-unstyled vstack gap-3" aria-label="Saved stock records">
            <?php foreach ($history as $entry): ?>
                <li class="card card-body p-4">
                    <h3 class="h5"><?= e($entry['title']) ?></h3>
                    <p class="small mb-2"><?= e($entry['recordedAt']) ?> · <?= e($entry['actor']) ?></p>
                    <?php if ($entry['hasDetails']): ?>
                        <dl class="row mb-0">
                            <dt class="col-sm-6">Previous stock on hand</dt><dd class="col-sm-6"><?= $entry['previous'] === null ? 'Not recorded yet' : e($entry['previous']) ?></dd>
                            <dt class="col-sm-6">Saved stock on hand</dt><dd class="col-sm-6"><?= e($entry['current']) ?></dd>
                            <?php if ($entry['change'] !== null): ?><dt class="col-sm-6">Quantity change</dt><dd class="col-sm-6"><?= e((str_starts_with($entry['change'], '-') || $entry['change'] === '0' ? '' : '+') . $entry['change']) ?></dd><?php endif; ?>
                            <dt class="col-sm-6">Saved variant version</dt><dd class="col-sm-6"><?= e($entry['revision']) ?></dd>
                        </dl>
                    <?php else: ?><p class="mb-0">The quantity details for this older record could not be verified. Compare the currently saved variant before making a change.</p><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if ($historyNextBefore !== null): ?><nav aria-label="Stock history pages"><a class="site-link" href="<?= e($historyUrl((int) $historyNextBefore)) ?>">Older stock records</a></nav><?php endif; ?>
</div>

<style>
/* Keep the recorded count and its labels together at larger text sizes. */
.stock-history-workspace { container: stock-history / inline-size; }
@container stock-history (max-width: 15rem) {
    .stock-history-workspace .card dl.row > :is(dt, dd) { width: 100%; }
}
@container stock-history (max-width: 8rem) {
    .stock-history-workspace .card.card-body.p-4 { padding-inline: 8px !important; }
}
</style>

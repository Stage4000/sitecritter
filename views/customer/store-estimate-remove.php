<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-remove' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $entry, $estimate, $estimateCopyView] = $scope('authUser', 'canEdit', 'entry', 'estimate', 'estimateCopyView');
    [$estimateHeading, $estimatePath, $estimatesPath, $formKey, $hasMessage] = $scope('estimateHeading', 'estimatePath', 'estimatesPath', 'formKey', 'hasMessage');
    [$isolatedSiteNavigationSection, $line, $message, $notice, $paused] = $scope('isolatedSiteNavigationSection', 'line', 'message', 'notice', 'paused');
    [$productsPath, $quotesPath, $service, $settingsPath, $siteNavCurrentAttribute] = $scope('productsPath', 'quotesPath', 'service', 'settingsPath', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl] = $scope('siteNavigationSection', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl');
    [$storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription, $storePageHeadingId] = $scope('storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription', 'storePageHeadingId');
    [$storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection, $storeTabUrl] = $scope('storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection', 'storeTabUrl');
    [$storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs, $website] = $scope('storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs', 'website');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php $estimateHeading = 'Remove an estimate item'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <p>Remove this line from the working estimate only. Existing fixed copies and catalog stock will not change.</p>
    <section class="card card-body mb-3"><h2 class="h4"><?= e($line['product_name']) ?><?= $line['variant_name'] === null ? '' : ' · ' . e($line['variant_name']) ?></h2>
        <p>Quantity <?= e((string) $line['quantity']) ?> · Recorded SKU <?= e($line['sku']) ?></p>
        <p class="mb-0">Saved line subtotal <?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['subtotal_minor'])) ?> USD</p>
    </section>
    <form method="post" action="<?= e($estimatePath . '/items/' . (int) $line['id'] . '/remove') ?>">
        <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
        <div class="d-flex flex-wrap gap-3"><button class="btn btn-outline-danger estimate-action" type="submit">Remove item from working estimate</button><a class="site-link" href="<?= e($estimatePath) ?>">Keep item</a></div>
    </form>
</div>

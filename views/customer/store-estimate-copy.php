<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-copy' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $estimateCopyView, $estimateHeading, $estimatePath] = $scope('authUser', 'canEdit', 'estimateCopyView', 'estimateHeading', 'estimatePath');
    [$estimatesPath, $hasMessage, $isolatedSiteNavigationSection, $line, $lines, $listSuffix] = $scope('estimatesPath', 'hasMessage', 'isolatedSiteNavigationSection', 'line', 'lines', 'listSuffix');
    [$message, $notice, $paused, $productsPath, $quotesPath] = $scope('message', 'notice', 'paused', 'productsPath', 'quotesPath');
    [$savedEstimate, $service, $settingsPath, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('savedEstimate', 'service', 'settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl] = $scope('storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl');
    [$storeNavigationSection, $storePageAction, $storePageDescription, $storePageHeadingId, $storePageTitle] = $scope('storeNavigationSection', 'storePageAction', 'storePageDescription', 'storePageHeadingId', 'storePageTitle');
    [$storeSettingsPath, $storeTabLabel, $storeTabSection, $storeTabUrl, $storeWorkspaceBase] = $scope('storeSettingsPath', 'storeTabLabel', 'storeTabSection', 'storeTabUrl', 'storeWorkspaceBase');
    [$storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs, $totalMinor, $website] = $scope('storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs', 'totalMinor', 'website');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php $estimateHeading = 'Fixed estimate copy ' . $savedEstimate['id']; $estimateCopyView = true; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <nav aria-label="Saved estimate actions"><a class="site-link" href="<?= e($estimatePath . ($listSuffix ?? '')) ?>">Back to working estimate</a><a class="site-link" href="<?= e($estimatesPath . ($listSuffix ?? '')) ?>"><?= ($listSuffix ?? '') !== '' ? 'Back to estimate results' : 'All multi-item estimates' ?></a><a class="site-link" href="<?= e($estimatePath . '/copies/' . (int) $savedEstimate['id'] . '/reuse') ?>">Use this copy for a new estimate</a></nav>
    <p><a class="site-link d-inline-flex align-items-center" style="min-height:44px"
        href="<?= e($estimatePath . '/copies/' . (int) $savedEstimate['id'] . '?download=text') ?>">Download fixed estimate (.txt)</a>
        <span class="d-block small">Includes saved items and amounts, not the private name, notes or SKUs.</span>
    </p>
    <h2 class="h4"><?= e($savedEstimate['title']) ?></h2>
    <p>Fixed copy from working version <?= e((string) $savedEstimate['draft_revision']) ?>. Saved <?= e($savedEstimate['created_at']) ?> (recorded time).</p>
    <p>This copy keeps the recorded item terms below. Later working-estimate edits, current prices and stock do not change it.</p>
    <?php if ($savedEstimate['notes'] !== ''): ?><section class="mb-3" aria-label="Saved private notes"><h3 class="h5">Private notes</h3><p class="estimate-notes"><?= e($savedEstimate['notes']) ?></p></section><?php endif; ?>
    <ol class="list-unstyled estimate-list"><?php foreach ($lines as $line): ?><li class="card card-body estimate-line">
        <h3 class="h5"><?= e($line['product_name']) ?><?= $line['variant_name'] === null ? '' : ' · ' . e($line['variant_name']) ?></h3>
        <dl><dt>Recorded SKU</dt><dd><?= e($line['sku']) ?></dd><dt>Quantity</dt><dd><?= e((string) $line['quantity']) ?></dd><dt>Saved unit price</dt><dd><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['unit_price_minor'])) ?> USD</dd><dt>Saved line subtotal</dt><dd><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['subtotal_minor'])) ?> USD</dd></dl>
    </li><?php endforeach; ?></ol>
    <section class="estimate-total" aria-label="Saved item total"><h2 class="h4">Fixed item total</h2><p class="h3"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($totalMinor)) ?> USD</p><p class="mb-0">Tax, delivery and a final checkout total are not included. This is not an order or a payment receipt.</p></section>
</div>

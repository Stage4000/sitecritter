<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-reuse' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $entry, $estimate, $estimateCopyView] = $scope('authUser', 'canEdit', 'entry', 'estimate', 'estimateCopyView');
    [$estimateHeading, $estimatePath, $estimatesPath, $formKey, $hasMessage] = $scope('estimateHeading', 'estimatePath', 'estimatesPath', 'formKey', 'hasMessage');
    [$isolatedSiteNavigationSection, $lines, $message, $notice, $paused] = $scope('isolatedSiteNavigationSection', 'lines', 'message', 'notice', 'paused');
    [$productsPath, $quotesPath, $savedEstimate, $service, $settingsPath] = $scope('productsPath', 'quotesPath', 'savedEstimate', 'service', 'settingsPath');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl] = $scope('siteNavigationLinks', 'siteNavigationSection', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl');
    [$storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription] = $scope('storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription');
    [$storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection] = $scope('storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection');
    [$storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs] = $scope('storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs');
    [$totalMinor, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('totalMinor', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $estimateHeading = 'Use a fixed copy for a new estimate'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <a class="site-link mb-3" href="<?= e($estimatePath . '/copies/' . (int) $savedEstimate['id']) ?>">Back to fixed copy</a>
    <section class="card card-body mb-3" aria-labelledby="estimate-reuse-heading">
        <h2 class="h4" id="estimate-reuse-heading"><?= e($savedEstimate['title']) ?></h2>
        <p>Fixed copy <?= e((string) $savedEstimate['id']) ?> has <?= e((string) count($lines)) ?> item lines and a recorded item total of <?= e(\App\Services\StoreCheckoutDrafts::formatAmount($totalMinor)) ?> USD.</p>
        <p class="mb-0">This creates a separate working estimate with those recorded terms. The original copy and working estimate stay unchanged. Current prices are not adopted automatically; review changed or unavailable items before saving a new fixed copy.</p>
    </section>
    <section class="card card-body mb-3" aria-labelledby="estimate-reuse-items-heading">
        <h2 class="h5" id="estimate-reuse-items-heading">Recorded items from this fixed copy</h2>
        <p>These are the exact saved item terms that will be carried into the new working estimate, not current catalog terms.</p>
        <details<?= count($lines) <= 5 ? ' open' : '' ?>>
            <summary class="fw-semibold py-2" style="min-height:44px;cursor:pointer">Review <?= count($lines) ?> recorded item <?= count($lines) === 1 ? 'line' : 'lines' ?></summary>
            <ol class="list-unstyled estimate-list mt-2 mb-0">
                <?php foreach ($lines as $line): ?><li class="border rounded p-3 estimate-line">
                    <h3 class="h6"><?= e($line['product_name']) ?><?= $line['variant_name'] === null ? '' : ' · ' . e($line['variant_name']) ?></h3>
                    <dl class="mb-0">
                        <dt>Recorded SKU</dt><dd><?= e($line['sku']) ?></dd>
                        <dt>Quantity</dt><dd><?= e((string) $line['quantity']) ?></dd>
                        <dt>Saved unit price</dt><dd><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['unit_price_minor'])) ?> USD</dd>
                        <dt>Saved line subtotal</dt><dd class="mb-0"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['subtotal_minor'])) ?> USD</dd>
                    </dl>
                </li><?php endforeach; ?>
            </ol>
        </details>
    </section>
    <form class="card card-body" method="post" action="<?= e($estimatePath . '/copies/' . (int) $savedEstimate['id'] . '/reuse') ?>"<?= $notice !== '' ? ' aria-describedby="estimate-notice"' : '' ?>>
        <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
        <label class="form-label fw-semibold" for="estimate-reuse-title">New estimate name</label>
        <input class="form-control estimate-input mb-3" id="estimate-reuse-title" name="title" maxlength="150" required value="<?= e($entry['title'] ?? mb_substr('Copy of ' . $savedEstimate['title'], 0, 150, 'UTF-8')) ?>">
        <label class="form-label fw-semibold" for="estimate-reuse-notes">Private notes for the new estimate</label>
        <textarea class="form-control mb-3" id="estimate-reuse-notes" name="notes" rows="3" maxlength="2000"><?= e($entry['notes'] ?? $savedEstimate['notes']) ?></textarea>
        <div><button class="btn btn-primary estimate-action" type="submit">Create separate working estimate</button></div>
    </form>
</div>

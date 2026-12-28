<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-settings' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $currentSettingsSnapshot, $estimatesPath, $hasMessage] = $scope('authUser', 'canEdit', 'currentSettingsSnapshot', 'estimatesPath', 'hasMessage');
    [$isolatedSiteNavigationSection, $message, $notice, $productsPath, $quotesPath] = $scope('isolatedSiteNavigationSection', 'message', 'notice', 'productsPath', 'quotesPath');
    [$recovery, $revision, $service, $settingsPath, $settingsSnapshot] = $scope('recovery', 'revision', 'service', 'settingsPath', 'settingsSnapshot');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl] = $scope('siteNavigationLinks', 'siteNavigationSection', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl');
    [$storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription] = $scope('storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription');
    [$storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection] = $scope('storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection');
    [$storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs] = $scope('storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs');
    [$threshold, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('threshold', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><div class="site-workspace site-store-settings" data-store-settings data-store-draft data-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-save-paused="<?= $recovery ? 'true' : 'false' ?>">
    <style>
    .site-store-settings { container: store-settings / inline-size; }
    @container store-settings (max-width: 9.5rem) {
        .site-store-settings > .card { padding-inline: .5rem !important; }
        .site-store-settings [data-stock-preview] { padding-inline: .375rem !important; }
    }
    </style>
    <?php
    $storePageTitle = 'Store settings';
    $storePageDescription = 'Set the low-stock warning used in your private Store workspace.';
    $storePageAction = null;
    $storeNavigationSection = 'settings';
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <p class="mb-4">Choose when your store panel labels a variant as low stock. Saving this setting does not change stock, prices or checkout.</p>
    <div class="alert alert-warning" data-store-settings-feedback <?= $notice === '' ? 'hidden' : '' ?>>
        <p class="mb-0" id="store-settings-error" role="alert"><?= e($notice) ?></p>
        <p class="mt-2 mb-0" data-store-settings-current <?= $currentSettingsSnapshot === null ? 'hidden' : '' ?>><?= $currentSettingsSnapshot !== null ? e('Currently saved threshold: ' . $currentSettingsSnapshot['values']['low_stock_threshold'] . '. Your entry remains below.') : '' ?></p>
        <p class="mt-2 mb-0" data-store-settings-recovery <?= !$recovery ? 'hidden' : '' ?>>Keep this copy open while you compare <a target="_blank" rel="noopener noreferrer" href="<?= e($settingsPath) ?>">fresh settings (new tab)</a>. If already correct, no further save is needed. Otherwise apply only the remaining change in the fresh copy.</p>
    </div>
    <?php if ($recovery): ?>
        <a class="site-link mb-3" target="_blank" rel="noopener noreferrer" href="<?= e($settingsPath) ?>">Open saved settings (new tab)</a>
        <div class="card card-body p-4">
    <?php else: ?>
        <a class="site-link mb-3" href="<?= e($productsPath) ?>">Back to products</a>
        <form class="card card-body p-4" data-store-settings-form method="post" action="<?= e($settingsPath) ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="revision" value="<?= e((string) $revision) ?>">
            <input type="hidden" name="settings_identity" value="<?= e($settingsSnapshot['identity']) ?>">
    <?php endif; ?>
        <p class="mb-3"><strong>Price currency</strong> USD</p>
        <label class="form-label fw-semibold" for="store-low-stock-threshold">Low-stock threshold</label>
        <input class="form-control" style="min-height:48px;max-width:18rem" id="store-low-stock-threshold" name="low_stock_threshold" value="<?= e($threshold) ?>" inputmode="numeric" maxlength="10" pattern="[0-9]{1,10}" aria-describedby="store-low-stock-help store-settings-error" required>
        <p class="form-text" id="store-low-stock-help">Available variants at or below this count show Low stock in your store panel. Set to 0 to turn the label off.</p>
        <?php
        $previewThreshold = preg_match('/^[0-9]{1,10}$/D', (string) $threshold) === 1
            && (int) $threshold <= 2147483647 ? (int) $threshold : null;
        ?>
        <section class="border rounded-3 px-3 py-3 my-3" aria-labelledby="store-stock-preview-heading" data-stock-preview>
            <h2 class="h6 fw-semibold mb-1" id="store-stock-preview-heading">Preview stock labels</h2>
            <p class="small text-muted mb-2">Illustrative quantities, not actual products. Each example assumes the variant is marked available.</p>
            <p class="small mb-3" data-stock-preview-note><?= $recovery ? 'Examples reflect the retained entry only. Compare fresh settings before saving.' : 'These examples refresh after saving and reloading this page.' ?></p>
            <p class="small mb-2" role="status" data-stock-preview-status><?= $previewThreshold === null
                ? 'Enter a whole number from 0 to 2147483647 to see example labels.'
                : ($previewThreshold === 0 ? 'Low-stock labels are off.' : e('Low-stock labels apply to 1 through ' . $previewThreshold . ' units.')) ?></p>
            <dl class="mb-0" data-stock-preview-examples <?= $previewThreshold === null ? 'hidden' : '' ?>>
                <?php foreach ([0, 3, 10] as $exampleQuantity): ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 py-2 border-top" data-stock-preview-quantity="<?= $exampleQuantity ?>">
                        <dt class="small fw-normal">Stock on hand: <?= $exampleQuantity ?></dt>
                        <dd class="fw-semibold small mb-0" data-stock-preview-label><?= $exampleQuantity === 0 ? 'Out of stock' : ($previewThreshold !== null && $exampleQuantity <= $previewThreshold ? 'Low stock' : 'Available') ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>
        <?php if ($recovery): ?>
            <p class="mb-0">Keep this tab open while you review the saved setting.</p>
        </div>
        <?php else: ?>
            <div><button class="btn btn-primary" style="min-height:48px" type="submit">Save settings</button></div>
        </form>
        <?php endif; ?>
    <?php if (!$recovery): ?>
        <?php require __DIR__ . '/partials/store-stock-guide.php'; ?>
    <?php endif; ?>
    <script type="application/json" data-store-settings-snapshot><?= json_encode($settingsSnapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="/assets/store-settings-save.js?v=3" defer></script>
    <?php require __DIR__ . '/partials/store-draft-guard.php'; ?>
</div>

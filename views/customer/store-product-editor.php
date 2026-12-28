<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-product-editor' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canChooseProductPhoto, $canEdit, $estimatesPath, $hasMessage] = $scope('authUser', 'canChooseProductPhoto', 'canEdit', 'estimatesPath', 'hasMessage');
    [$isolatedSiteNavigationSection, $mediaUrl, $message, $notice, $photo] = $scope('isolatedSiteNavigationSection', 'mediaUrl', 'message', 'notice', 'photo');
    [$photoAvailable, $photoId, $photoSelectionPending, $product, $productDraftIdentity] = $scope('photoAvailable', 'photoId', 'photoSelectionPending', 'product', 'productDraftIdentity');
    [$productListLabel, $productListSuffix, $productPath, $productPhoto, $productsPath] = $scope('productListLabel', 'productListSuffix', 'productPath', 'productPhoto', 'productsPath');
    [$quotesPath, $recovery, $revision, $service, $settingsPath] = $scope('quotesPath', 'recovery', 'revision', 'service', 'settingsPath');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $storeBackToWebsiteTools, $storeHideTabsForPrint, $storeNavEstimatesUrl] = $scope('siteNavigationLinks', 'siteNavigationSection', 'storeBackToWebsiteTools', 'storeHideTabsForPrint', 'storeNavEstimatesUrl');
    [$storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection, $storePageAction, $storePageDescription] = $scope('storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection', 'storePageAction', 'storePageDescription');
    [$storePageHeadingId, $storePageTitle, $storeSettingsPath, $storeTabLabel, $storeTabSection] = $scope('storePageHeadingId', 'storePageTitle', 'storeSettingsPath', 'storeTabLabel', 'storeTabSection');
    [$storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner, $storeWorkspaceRoles, $storeWorkspaceTabs] = $scope('storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner', 'storeWorkspaceRoles', 'storeWorkspaceTabs');
    [$values, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('values', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $productPath = $productsPath . '/' . ($product['id'] ?? 'new'); ?>
<div class="site-workspace" data-store-draft data-unsaved="<?= $notice !== '' || !empty($photoSelectionPending) ? 'true' : 'false' ?>" data-save-paused="<?= $recovery ? 'true' : 'false' ?>">
    <?php
    $storePageTitle = $product === null ? 'Add product' : 'Edit product draft';
    $storePageDescription = 'Saving a private draft leaves your public catalog unchanged.';
    $storePageAction = null;
    $storeNavigationSection = 'products';
    $storeNavProductsUrl = $productsPath . ($productListSuffix ?? '');
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <link rel="stylesheet" href="/assets/store-product-card.css?v=1">
    <div class="product-workspace">
        <a class="product-return" href="<?= e($productsPath . ($productListSuffix ?? '')) ?>"><?= e($productListLabel ?? 'Back to products') ?></a>
        <?php if ($notice !== ''): ?>
            <p class="alert alert-warning" data-product-native-notice role="alert"><?= e($notice) ?></p>
        <?php endif; ?>
        <?php if (!empty($photoSelectionPending)): ?><p class="alert alert-info" data-product-native-notice role="status">Photo selected. Save the product draft to keep this change.</p><?php endif; ?>
        <?php if ($recovery): ?>
            <div class="mb-3">
                <a class="site-link" target="_blank" rel="noopener" href="<?= e($product === null ? $productsPath : $productPath) ?>"><?= $product === null ? 'Check your products (new tab)' : 'Open saved product draft (new tab)' ?></a>
            </div>
            <div class="card card-body p-4">
        <?php else: ?>
            <form class="product-layout" method="post" action="<?= e($productPath . ($productListSuffix ?? '')) ?>" data-store-product-form data-inline-product="<?= $product !== null && !empty($productDraftIdentity) ? 'true' : 'false' ?>" data-service-id="<?= e((string) $service['id']) ?>" data-product-id="<?= e((string) ($product['id'] ?? '')) ?>">
                <?= csrf_input() ?>
                <input type="hidden" name="revision" value="<?= e((string) $revision) ?>">
                <?php if ($product !== null): ?><input type="hidden" name="draft_identity" value="<?= e($productDraftIdentity ?? '') ?>"><?php endif; ?>
                <?php require __DIR__ . '/partials/store-product-card.php'; ?>
                <div class="card card-body product-fields">
        <?php endif; ?>
                <label class="form-label fw-semibold" for="store-product-name">Product name</label>
                <input class="form-control mb-3" style="min-height:48px" id="store-product-name" name="name" value="<?= e((string) $values['name']) ?>" maxlength="150" required>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="store-product-sku">SKU</label>
                        <input class="form-control" style="min-height:48px" id="store-product-sku" name="sku" value="<?= e((string) $values['sku']) ?>" maxlength="64" aria-describedby="store-product-sku-help" required>
                        <div class="form-text" id="store-product-sku-help">Give this product a unique code, such as MUG-01.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="store-product-price">Price in USD</label>
                        <input class="form-control" style="min-height:48px" id="store-product-price" name="price" value="<?= e((string) $values['price']) ?>" inputmode="decimal" maxlength="11" aria-describedby="store-product-price-help" required>
                        <div class="form-text" id="store-product-price-help">Enter an amount such as 19.99.</div>
                    </div>
                </div>

                <label class="form-label fw-semibold" for="store-product-description">Description (optional)</label>
                <textarea class="form-control mb-3" id="store-product-description" name="description" rows="5" maxlength="4000"><?= e((string) $values['description']) ?></textarea>

                <?php require __DIR__ . '/partials/store-product-photo.php'; ?>

                <label class="form-label fw-semibold" for="store-product-available">Availability shown in preview</label>
                <select class="form-select mb-4" style="min-height:48px" id="store-product-available" name="available">
                    <option value="0" <?= (string) $values['available'] === '0' ? 'selected' : '' ?>>Unavailable</option>
                    <option value="1" <?= (string) $values['available'] === '1' ? 'selected' : '' ?>>Available</option>
                </select>
                <?php if (!$recovery): ?>
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <button class="btn btn-primary" type="submit" style="min-height:48px">Save draft</button>
                        <button class="btn btn-outline-primary" type="button" data-review-product hidden>Review edits</button>
                        <?php if ($product !== null): ?>
                            <a class="site-link" target="_blank" rel="noopener" href="<?= e($productPath) ?>/preview">Preview saved product (new tab)</a>
                        <?php endif; ?>
                    </div>
                    <?php if ($product !== null): ?>
                        <div class="alert site-notice mt-3" data-product-feedback tabindex="-1" hidden><p data-product-message></p><a class="site-link" data-product-recovery href="<?= e($productPath . ($productListSuffix ?? '')) ?>" target="_blank" rel="noopener noreferrer" hidden>Open saved product draft (new tab) to compare</a></div>
                        <p class="mt-3 mb-0" data-product-loaded-guidance hidden>The saved product preview and quotes use your last save. <a href="<?= e($productPath . ($productListSuffix ?? '')) ?>" target="_blank" rel="noopener noreferrer">Open a fresh saved product (new tab)</a> to refresh the editor. Stock is managed separately.</p>
                    <?php endif; ?>
                </div>
            </form>
            <?php else: ?>
                <p class="mb-0">Keep this tab open while you review the saved details.</p>
            </div>
            <?php endif; ?>
        <?php if ($product !== null && !$recovery): ?><script src="/assets/store-product-save.js?v=product-inline-3" defer></script><?php endif; ?>
        <?php require __DIR__ . '/partials/store-draft-guard.php'; ?>
        <nav class="product-saved-tools" aria-label="Saved product and quote tools">
            <?php if ($product !== null && !$recovery): ?>
                <a class="site-link" href="<?= e($productPath) ?>/variants">Manage variants and stock</a>
                <?php if ($storeWorkspaceOwner): ?><a class="site-link" data-product-quote href="<?= e($productPath) ?>/quote"<?= (int) $product['available'] === 1 ? '' : ' hidden' ?>>Prepare quote</a><?php endif; ?>
            <?php endif; ?>
            <a class="site-link" target="_blank" rel="noopener" href="<?= e('/services/' . (int) $service['id'] . '/store/quotes') ?>">Preview saved quotes (new tab)</a>
            <p>Saved quotes open in a new tab so your unsaved edits stay here.</p>
        </nav>
    </div>
</div>
<style>[data-product-quote][hidden],[data-store-product-form] [hidden]{display:none!important}</style>
<script src="/assets/media-picker.js" defer></script>
<script src="/assets/store-product-media.js?v=2" defer></script>
<?php if (!$recovery): ?><script src="/assets/store-product-card.js?v=1" defer></script><?php endif; ?>

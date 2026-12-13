<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-product-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $enabled, $label] = $scope('authUser', 'before', 'canEdit', 'enabled', 'label');
    [$lowStockThreshold, $message, $nextBefore, $option, $previewAccent] = $scope('lowStockThreshold', 'message', 'nextBefore', 'option', 'previewAccent');
    [$product, $productPath, $productPhoto, $productsPath, $quantity] = $scope('product', 'productPath', 'productPhoto', 'productsPath', 'quantity');
    [$quoteable, $service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup] = $scope('quoteable', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup');
    [$siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath] = $scope('siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath');
    [$siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks] = $scope('siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks');
    [$siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $variants] = $scope('siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'variants');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $productPath = $productsPath . '/' . (int) $product['id']; ?>
<div class="site-workspace store-product-preview" style="--accent:<?= e($previewAccent) ?>">
    <p class="text-body-secondary mb-1"><?= e($website['name']) ?></p>
    <h1>Product draft preview</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>This shows saved product details and options in your private control panel. Unsaved edits are not included.</p>
    <p>Checkout is not enabled. Previewing does not reserve stock, take payment or create an order.</p>
    <article class="store-product-preview__card card card-body p-4 mb-4" aria-labelledby="store-preview-name">
        <p class="text-body-secondary small mb-1">SKU <?= e($product['sku']) ?></p>
        <h2 id="store-preview-name"><?= e($product['name']) ?></h2>
        <?php if (($product['image_asset_id'] ?? null) !== null): ?>
            <?php if (!empty($productPhoto['available'])): ?>
                <img src="<?= e('/services/' . (int) $service['id'] . '/media/' . (int) $product['image_asset_id'] . '/image') ?>" alt="<?= e((string) $product['image_alt_text']) ?>" width="640" height="360" style="max-width:100%;width:auto;height:auto;max-height:360px;object-fit:contain" class="my-3">
            <?php else: ?><p>Saved photo unavailable. Open the product draft to choose another image.</p><?php endif; ?>
        <?php endif; ?>
        <p class="fw-semibold fs-4 mb-2"><?= e($product['price_usd']) ?> USD per unit</p>
        <p>Product availability: <?= (int) $product['available'] === 1 ? 'Available' : 'Unavailable' ?></p>
        <?php if ($product['description'] !== ''): ?>
            <p class="store-product-preview__description mb-0"><?= e($product['description']) ?></p>
        <?php endif; ?>
    </article>
    <section aria-labelledby="store-preview-options">
        <h2 class="h4" id="store-preview-options">Saved options and stock</h2>
        <p>Options inherit the product's USD price. Stock is recorded on hand and can change before a quote is saved.</p>
        <?php if ((int) $product['available'] !== 1): ?><p>This product is unavailable for private quotes, including its options.</p><?php endif; ?>
        <?php if ($variants === []): ?>
            <div class="card card-body mb-3">
                <h3 class="h5"><?= $before === null ? 'No saved options yet' : 'No older options' ?></h3>
                <?php if ($before === null): ?><p class="mb-0">Add a variant, such as a size or color, in Manage variants and stock.</p><?php endif; ?>
            </div>
        <?php else: ?>
            <ul class="store-product-preview__options list-unstyled d-grid gap-3">
                <?php foreach ($variants as $option): ?>
                    <?php
                    $quantity = (int) $option['stock_quantity'];
                    $enabled = (int) $option['available'] === 1;
                    $label = match (true) {
                        !$enabled => 'Unavailable',
                        $quantity === 0 => 'Out of stock',
                        $quantity <= $lowStockThreshold => 'Low stock',
                        default => 'Available',
                    };
                    $quoteable = (int) $product['available'] === 1 && $enabled && $quantity > 0;
                    ?>
                    <li class="store-product-preview__card card card-body">
                        <h3 class="h5"><?= e($option['name']) ?></h3>
                        <p class="text-body-secondary small">SKU <?= e($option['sku']) ?></p>
                        <p class="mb-1"><?= e($label) ?> · Stock on hand <?= $quantity ?></p>
                        <?php if ($quoteable): ?>
                            <a class="site-link align-self-start" href="<?= e($productPath) ?>/variants/<?= (int) $option['id'] ?>/quote">Prepare private quote for <?= e($option['name']) ?></a>
                        <?php else: ?><p class="mb-0">Unavailable for a private quote.</p><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($before !== null || $nextBefore !== null): ?>
            <nav class="d-flex flex-wrap gap-2 my-3" aria-label="Preview option pages">
                <?php if ($before !== null): ?><a class="site-link" href="<?= e($productPath) ?>/preview">Newest options</a><?php endif; ?>
                <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productPath) ?>/preview?before=<?= (int) $nextBefore ?>">Older options</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
    <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Product preview actions">
        <a class="site-link" href="<?= e($productPath) ?>">Back to product draft</a>
        <a class="site-link" href="<?= e($productPath) ?>/variants">Manage variants and stock</a>
    </nav>
</div>

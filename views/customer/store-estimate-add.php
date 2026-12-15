<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/store-estimate-add' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$addSuffix, $authUser, $before, $canEdit, $choice] = $scope('addSuffix', 'authUser', 'before', 'canEdit', 'choice');
    [$choices, $current, $entry, $estimate, $estimateCopyView] = $scope('choices', 'current', 'entry', 'estimate', 'estimateCopyView');
    [$estimateHeading, $estimatePath, $estimatesPath, $extra, $formKey] = $scope('estimateHeading', 'estimatePath', 'estimatesPath', 'extra', 'formKey');
    [$hasMessage, $isolatedSiteNavigationSection, $message, $nextBefore, $notice] = $scope('hasMessage', 'isolatedSiteNavigationSection', 'message', 'nextBefore', 'notice');
    [$paused, $pickerBefore, $pickerMode, $pickerQuery, $pickerSearch] = $scope('paused', 'pickerBefore', 'pickerMode', 'pickerQuery', 'pickerSearch');
    [$pickerUrl, $product, $products, $productsPath, $query] = $scope('pickerUrl', 'product', 'products', 'productsPath', 'query');
    [$quotesPath, $returnQuery, $selectedProduct, $selectedVariant, $service] = $scope('quotesPath', 'returnQuery', 'selectedProduct', 'selectedVariant', 'service');
    [$settingsPath, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('settingsPath', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $source, $storeBackToWebsiteTools] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'source', 'storeBackToWebsiteTools');
    [$storeHideTabsForPrint, $storeNavEstimatesUrl, $storeNavProductsUrl, $storeNavQuotesUrl, $storeNavigationSection] = $scope('storeHideTabsForPrint', 'storeNavEstimatesUrl', 'storeNavProductsUrl', 'storeNavQuotesUrl', 'storeNavigationSection');
    [$storePageAction, $storePageDescription, $storePageHeadingId, $storePageTitle, $storeSettingsPath] = $scope('storePageAction', 'storePageDescription', 'storePageHeadingId', 'storePageTitle', 'storeSettingsPath');
    [$storeTabLabel, $storeTabSection, $storeTabUrl, $storeWorkspaceBase, $storeWorkspaceOwner] = $scope('storeTabLabel', 'storeTabSection', 'storeTabUrl', 'storeWorkspaceBase', 'storeWorkspaceOwner');
    [$storeWorkspaceRoles, $storeWorkspaceTabs, $variants, $website, $workspaceArticleIndex] = $scope('storeWorkspaceRoles', 'storeWorkspaceTabs', 'variants', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php $estimateHeading = 'Add an estimate item'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <a class="site-link mb-3" href="<?= e($estimatePath) ?>">Back to working estimate</a>
    <p>Adding an item records its current terms in this working estimate. Review changed terms before saving a fixed copy.</p>
    <?php if ($pickerMode !== 'form'): ?>
        <?php $pickerQuery = $selectedProduct === null ? [] : ['product' => $selectedProduct]; $pickerUrl = static fn(array $extra = []): string => $estimatePath . '/items/new' . (($pickerQuery + $extra) === [] ? '' : '?' . http_build_query($pickerQuery + $extra, '', '&', PHP_QUERY_RFC3986)); ?>
        <h2 class="h4"><?= $pickerMode === 'products' ? 'Choose a saved product' : 'Choose an available option' ?></h2>
        <?php if ($pickerMode === 'variants'): ?><p><?= e($product['name']) ?> · <?= e($product['price_usd']) ?> USD per unit</p><a class="site-link mb-3" href="<?= e($estimatePath) ?>/items/new">Choose a different product</a><?php endif; ?>
        <form method="get" action="<?= e($estimatePath) ?>/items/new" role="search" class="card card-body mb-3" aria-label="Estimate item choices">
            <?php if ($selectedProduct !== null): ?><input type="hidden" name="product" value="<?= e((string) $selectedProduct) ?>"><?php endif; ?>
            <label class="form-label fw-semibold" for="estimate-item-search">Find an item by name or SKU</label>
            <input class="form-control estimate-input mb-3" id="estimate-item-search" type="search" name="q" maxlength="80" value="<?= e($pickerSearch) ?>">
            <div class="d-flex gap-2 flex-wrap"><button class="btn btn-primary estimate-action" type="submit">Search items</button><?php if ($pickerSearch !== ''): ?><a class="site-link" href="<?= e($pickerUrl()) ?>">Clear item search</a><?php endif; ?></div>
        </form>
        <?php $choices = $pickerMode === 'products' ? $products : $variants; ?>
        <?php if ($choices === []): ?><p class="card card-body">No matching choices on this page. Change the search or return to current products to check availability and option stock.</p><a class="site-link" target="_blank" rel="noopener" href="<?= e($productsPath) ?>">Review products (new tab)</a><?php else: ?>
            <ul class="list-unstyled estimate-list"><?php foreach ($choices as $choice): ?><li class="card card-body">
                <?php $query = $pickerMode === 'products' ? ['product' => (int) $choice['id']] : ['variant' => (int) $choice['id']] + ($pickerSearch === '' ? [] : ['q' => $pickerSearch]) + ($before === null ? [] : ['before' => (int) $before]); ?>
                <a class="estimate-title" href="<?= e($pickerUrl($query)) ?>"><?= e($choice['name']) ?></a>
                <p class="mb-0">SKU <?= e($choice['sku']) ?><?= $pickerMode === 'products' ? ' · ' . e($choice['price_usd']) . ' USD per unit' : ' · Recorded stock ' . e((string) $choice['stock_quantity']) ?></p>
            </li><?php endforeach; ?></ul>
        <?php endif; ?>
        <?php if ($before !== null || $nextBefore !== null): ?><nav aria-label="Estimate item choice pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($pickerUrl($pickerSearch === '' ? [] : ['q' => $pickerSearch])) ?>">Newest choices</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($pickerUrl(['before' => (int) $nextBefore] + ($pickerSearch === '' ? [] : ['q' => $pickerSearch]))) ?>">Older choices</a><?php endif; ?>
        </nav><?php endif; ?>
    <?php else: ?>
        <?php $source = $current['source']; $returnQuery = ['product' => $selectedProduct] + ($pickerSearch === '' ? [] : ['q' => $pickerSearch]) + ($pickerBefore === null ? [] : ['before' => $pickerBefore]); $addSuffix = ($selectedVariant === null || ($pickerSearch === '' && $pickerBefore === null)) ? '' : '?' . http_build_query(array_diff_key($returnQuery, ['product' => true]), '', '&', PHP_QUERY_RFC3986); ?>
        <?php if ($selectedVariant !== null): ?><a class="site-link mb-3" href="<?= e($estimatePath . '/items/new?' . http_build_query($returnQuery, '', '&', PHP_QUERY_RFC3986)) ?>">Back to these option choices</a><?php endif; ?>
        <h2 class="h4"><?= e($source['product_name']) ?><?= $source['variant_name'] === null ? '' : ' · ' . e($source['variant_name']) ?></h2>
        <p><?= e($source['price']) ?> USD per unit · SKU <?= e($source['sku']) ?></p>
        <?php if ($current['eligibility'] !== ''): ?><p class="alert alert-warning" role="alert"><?= e($current['eligibility']) ?> Choose a current item before adding it.</p><a class="site-link" href="<?= e($estimatePath) ?>/items/new">Choose another item</a><?php else: ?>
            <form method="post" action="<?= e($estimatePath . '/items/new' . $addSuffix) ?>" class="card card-body"<?= $notice !== '' ? ' aria-describedby="estimate-notice"' : '' ?>>
                <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
                <input type="hidden" name="product_id" value="<?= e((string) $selectedProduct) ?>">
                <input type="hidden" name="product_revision" value="<?= e((string) $source['product_revision']) ?>">
                <?php if ($selectedVariant !== null): ?><input type="hidden" name="variant_id" value="<?= e((string) $selectedVariant) ?>"><input type="hidden" name="variant_revision" value="<?= e((string) $source['variant_revision']) ?>"><?php endif; ?>
                <label class="form-label fw-semibold" for="estimate-add-quantity">Quantity</label>
                <input class="form-control estimate-input estimate-quantity" id="estimate-add-quantity" name="quantity" inputmode="numeric" maxlength="10" required value="<?= e($entry['quantity'] ?? '1') ?>" aria-describedby="estimate-add-help">
                <p id="estimate-add-help" class="form-text"><?= $source['stock_quantity'] === null ? 'Enter a positive whole number. This product has no recorded stock count.' : 'Enter a whole number within the recorded stock of ' . e((string) $source['stock_quantity']) . ' units.' ?></p>
                <div><button class="btn btn-primary estimate-action" type="submit">Add item to estimate</button></div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

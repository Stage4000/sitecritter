<?php
$productSearch = $productSearch ?? '';
$productAvailability = $productAvailability ?? '';
$productListUrl = static function (?int $cursor = null, bool $keepSearch = true, bool $keepAvailability = true, ?int $productId = null) use ($productsPath, $productSearch, $productAvailability): string {
    $query = !$keepSearch || $productSearch === '' ? [] : ['q' => $productSearch];
    if ($keepAvailability && $productAvailability !== '') { $query['availability'] = $productAvailability; }
    if ($cursor !== null) { $query['before'] = $cursor; }
    return $productsPath . ($productId === null ? '' : '/' . $productId) . ($query === [] ? '' : '?' . http_build_query($query));
};
?>
<div class="site-workspace">
    <?php
    $storePageTitle = 'Products';
    $storePageDescription = 'Manage saved products and options, then prepare private quotes or estimates.';
    $storePageAction = ['href' => $productsPath . '/new', 'label' => 'Add product'];
    $storeNavigationSection = 'products';
    $storeNavProductsUrl = $productListUrl($before);
    require __DIR__ . '/partials/store-workspace.php';
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <h2 class="h4 mb-0">Product drafts</h2>
        <a class="btn btn-outline-secondary" href="/services/<?= (int) $service['id'] ?>/store/publication">Public catalog</a>
    </div>
    <form action="<?= e($productsPath) ?>" method="get" role="search" aria-label="Search product drafts" class="site-filter-toolbar mb-4">
        <div class="site-filter-field">
            <label for="product-draft-search" class="form-label fw-semibold">Find a product draft by name or SKU</label>
            <input type="search" id="product-draft-search" class="form-control" style="max-width:100%;min-height:44px" name="q" maxlength="80" value="<?= e($productSearch) ?>">
        </div>
        <div class="site-filter-field">
            <label for="product-draft-availability" class="form-label mb-1">Product availability setting</label>
            <select id="product-draft-availability" name="availability" class="form-select" style="min-height:44px" aria-describedby="product-draft-availability-hint">
                <option value="">Any setting</option>
                <option value="available"<?= $productAvailability === 'available' ? ' selected' : '' ?>>Available</option>
                <option value="unavailable"<?= $productAvailability === 'unavailable' ? ' selected' : '' ?>>Unavailable</option>
            </select>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Search</button>
            <?php if ($productSearch !== '' || !empty($productSearchInvalid)): ?><a class="site-link" href="<?= e($productListUrl(keepSearch: false)) ?>">Clear search</a><?php endif; ?>
            <?php if ($productAvailability !== '' || !empty($productAvailabilityInvalid)): ?><a class="site-link" href="<?= e($productListUrl(keepAvailability: false)) ?>">Clear availability filter</a><?php endif; ?>
        </div>
        <p id="product-draft-availability-hint" class="small w-100 mt-2 mb-0">This is the saved product setting. It doesn’t indicate stock, publication or checkout readiness.</p>
        <?php if (!empty($productAvailabilityInvalid)): ?><p class="w-100 mt-2 mb-0" role="alert">Choose Any setting, Available or Unavailable.</p><?php endif; ?>
        <?php if (!empty($productSearchInvalid)): ?><p class="w-100 mt-2 mb-0" role="alert">Enter up to 80 characters on one line.</p><?php endif; ?>
    </form>
    <?php if ($products !== [] && ($before !== null || $nextBefore !== null)): ?>
        <nav aria-label="Product page shortcuts">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($productListUrl()) ?>">Return to newest drafts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productListUrl((int) $nextBefore)) ?>">Browse older drafts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php if ($products === []): ?>
        <div class="card site-empty-state">
            <div class="card-body p-4">
                <h3 class="h5"><?= ($productSearch !== '' || $productAvailability !== '') ? ($before === null ? 'No matching drafts' : 'No older matching drafts') : ($before === null ? 'No product drafts yet' : 'No product drafts on this page') ?></h3>
                <?php if (($productSearch !== '' || $productAvailability !== '') && $before === null): ?>
                    <p class="mb-0">Try a different name or SKU, or clear a filter to see more drafts.</p>
                <?php elseif ($before === null): ?>
                    <p>Add your first product and save it as a draft. You can preview it privately. Saving a draft doesn’t publish it.</p>
                <?php else: ?>
                    <p>There aren’t any older drafts here. Return to the newest drafts to keep working.</p>
                    <a class="site-link" href="<?= e($productListUrl()) ?>">Newest drafts</a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($products as $draft): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productListUrl($before, productId: (int) $draft['id'])) ?>"><?= e($draft['name']) ?></a>
                            <div class="small text-muted">SKU <?= e($draft['sku']) ?></div>
                            <div class="small">Availability setting: <?= (int) $draft['available'] === 1 ? 'Available' : 'Unavailable' ?></div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <span class="fw-semibold"><?= e($draft['price_usd']) ?> USD</span>
                            <?php if ($storeWorkspaceOwner && (int) $draft['available'] === 1): ?>
                                <a class="site-link" href="<?= e($productsPath . '/' . (int) $draft['id'] . '/quote') ?>" aria-label="<?= e('Prepare quote for ' . $draft['name']) ?>">Prepare quote</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($products !== [] && ($nextBefore !== null || $before !== null)): ?>
        <nav aria-label="Product draft pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($productListUrl()) ?>">Newest drafts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productListUrl((int) $nextBefore)) ?>">Older drafts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

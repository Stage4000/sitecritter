<?php
if (($template ?? null) === 'customer/builder-public-store-link' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$approvedCatalog, $storePublicationPath] = $scope('approvedCatalog', 'storePublicationPath');
}
?>
<section class="site-workspace store-destinations" aria-labelledby="builder-store-link-heading">
    <link rel="stylesheet" href="/assets/store-destinations.css">
    <header>
        <p class="store-destinations-kicker">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 10v10h16V10M3 10l2-6h14l2 6a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0Z"/>
                <path d="M10 20v-5h4v5"/>
            </svg>
            Store · Website links
        </p>
        <h1 id="builder-store-link-heading">Link to your published Store catalog</h1>
        <?php if ($approvedCatalog !== null): ?>
            <p>Copy a visitor address into a button or text link in your open Builder tab. Save and publish your website separately when you’re ready.</p>
            <p class="text-muted small" id="builder-approved-store-help">Only published details are included. Draft products and later private edits stay private.</p>
        <?php else: ?>
            <p>No published catalog link is available for this website. Review your Store publication. A private preview, a withdrawn catalog or a paused website doesn't have a shareable link here.</p>
        <?php endif; ?>
        <a class="btn btn-outline-secondary" href="<?= e($storePublicationPath) ?>">Manage Store publication</a>
    </header>
    <?php if ($approvedCatalog !== null): ?>
        <?php
        $storeUrl = $approvedCatalog['url'];
        $storeProducts = $approvedCatalog['products'];
        $storeDestinations = [
            ['address', 'Published catalog address', 'Browse the full collection and open individual products.', $storeUrl, 'visitor catalog'],
            ['list', 'Shopping list address', 'Visitors can choose quantities and estimate a total. This does not place an order.', $storeUrl . '/list', 'shopping list'],
        ];
        ?>
        <div class="store-destinations-grid">
            <?php foreach ($storeDestinations as [$suffix, $title, $explanation, $address, $target]): ?>
                <div class="card card-body" data-destination>
                    <h2 class="h5" id="store-heading-<?= e($suffix) ?>"><label for="builder-approved-store-<?= e($suffix) ?>"><?= e($title) ?></label></h2>
                    <p class="text-muted"><?= e($explanation) ?></p>
                    <input class="form-control" id="builder-approved-store-<?= e($suffix) ?>" type="text" inputmode="url" readonly value="<?= e($address) ?>" aria-describedby="builder-approved-store-help">
                    <div class="store-destinations-actions">
                        <button type="button" class="btn btn-primary" aria-label="Copy <?= e($target) ?> address" hidden>Copy</button>
                        <a class="site-link" href="<?= e($address) ?>" target="_blank" rel="noopener noreferrer">Open <?= e($target) ?> (new tab)</a>
                    </div>
                    <p role="status" class="small"></p>
                </div>
            <?php endforeach; ?>
        </div>
        <section class="card card-body store-products" aria-labelledby="store-products-heading">
            <h2 class="h5" id="store-products-heading">Published product links</h2>
            <p class="text-muted">Open a product to get its direct address. Check links again if you remove a product from the catalog.</p>
            <div data-product-filter hidden>
                <label class="form-label fw-semibold" for="store-product-filter">Find a published product</label>
                <div class="store-destinations-actions">
                    <input class="form-control" type="search" id="store-product-filter" aria-controls="store-products" autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary">Clear search</button>
                </div>
                <p class="text-muted small" role="status"></p>
            </div>
            <ul class="list-unstyled mb-0" id="store-products" role="list">
                <?php foreach ($storeProducts as $product): ?>
                    <?php
                    $id = $product['id'];
                    $productUrl = $storeUrl . '/products/' . $id;
                    $productLabel = $product['name'] . ' #' . $id;
                    ?>
                    <li>
                        <details data-destination>
                            <summary>
                                <?php if ($product['photo'] !== null): ?>
                                    <img width="60" height="60" loading="lazy" src="<?= e($product['photo']) ?>" referrerpolicy="no-referrer" alt="">
                                <?php endif; ?>
                                <span><strong><bdi><?= e($product['name']) ?></bdi></strong>
                                    <small class="text-muted">$<?= e($product['price']) ?> USD · #<?= e($id) ?></small></span>
                            </summary>
                            <label class="form-label fw-semibold" for="store-product-<?= e($id) ?>">Product address<span class="visually-hidden"> for <?= e($productLabel) ?></span></label>
                            <input class="form-control" type="text" inputmode="url" id="store-product-<?= e($id) ?>" readonly value="<?= e($productUrl) ?>">
                            <div class="store-destinations-actions">
                                <button type="button" class="btn btn-primary" aria-label="Copy address for <?= e($productLabel) ?>" hidden>Copy</button>
                                <a class="site-link" href="<?= e($productUrl) ?>" target="_blank" rel="noopener noreferrer">Open product (new tab)<span class="visually-hidden"> · <?= e($productLabel) ?></span></a>
                            </div>
                            <p role="status" class="small"></p>
                        </details>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <script defer src="/assets/store-destinations.js"></script>
    <?php endif; ?>
    <p class="text-muted small">Opening this page doesn't change your Store or Builder draft.</p>
</section>

<div class="site-workspace">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Product draft preview</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>This preview is visible in your control panel.</p>
    <article class="card">
        <div class="card-body p-4">
            <p class="text-muted small mb-1">SKU <?= e($product['sku']) ?></p>
            <h2><?= e($product['name']) ?></h2>
            <p class="fw-semibold fs-4 mb-2"><?= e($product['price_usd']) ?> USD</p>
            <p><?= (int) $product['available'] === 1 ? 'Available' : 'Unavailable' ?></p>
            <?php if ($product['description'] !== ''): ?>
                <p class="mb-0" style="white-space:pre-wrap"><?= e($product['description']) ?></p>
            <?php endif; ?>
        </div>
    </article>
    <a class="site-link mt-3" href="<?= e($productsPath) ?>/<?= e((string) $product['id']) ?>">Back to product draft</a>
</div>

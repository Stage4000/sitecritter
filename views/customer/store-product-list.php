<div class="site-workspace">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Products</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <h2 class="h4 mb-0">Product drafts</h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a class="site-link" href="<?= e($storeSettingsPath) ?>">Store settings</a>
            <a class="site-link" href="/services/<?= e((string) $service['id']) ?>/store/quotes">Checkout drafts</a>
            <a class="btn btn-primary text-white text-decoration-none d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productsPath) ?>/new">Add product</a>
        </div>
    </div>
    <?php if ($products === []): ?>
        <div class="card">
            <div class="card-body p-4">
                <h3 class="h5">No product drafts<?= $before === null ? ' yet' : ' on this page' ?></h3>
                <?php if ($before === null): ?><p class="mb-0">Add a product to prepare its details and preview how it reads.</p><?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($products as $draft): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productsPath) ?>/<?= e((string) $draft['id']) ?>"><?= e($draft['name']) ?></a>
                            <div class="small text-muted">SKU <?= e($draft['sku']) ?></div>
                        </div>
                        <span class="fw-semibold"><?= e($draft['price_usd']) ?> USD</span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($nextBefore !== null || $before !== null): ?>
        <nav aria-label="Product draft pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($productsPath) ?>">Newest drafts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($productsPath) ?>?before=<?= e((string) $nextBefore) ?>">Older drafts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

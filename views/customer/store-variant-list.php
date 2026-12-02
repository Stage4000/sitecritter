<?php $variantListSuffix = $before === null ? '' : '?before=' . (string) $before; ?>
<div class="site-workspace">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Variants and stock</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= e($productPath) ?>">Back to product draft</a>
        <a class="site-link" href="<?= e($storeSettingsPath) ?>">Store settings</a>
    </div>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div>
            <h2 class="h4 mb-1"><?= e($product['name']) ?></h2>
            <div class="text-muted small"><?= e($product['price_usd']) ?> USD per variant</div>
        </div>
        <a class="btn btn-primary text-decoration-none d-inline-flex align-items-center" style="min-height:44px" href="<?= e($variantsPath) ?>/new">Add variant</a>
    </div>

    <?php if ($variants === []): ?>
        <div class="card">
            <div class="card-body p-4">
                <h3 class="h5"><?= $before === null ? 'No variants yet' : 'No older variants' ?></h3>
                <?php if ($before === null): ?><p class="mb-0">Add an option such as a color or size, then enter its own SKU and stock quantity.</p><?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($variants as $draft): ?>
                <?php
                $quantity = (int) $draft['stock_quantity'];
                $available = (int) $draft['available'] === 1;
                $label = match (true) {
                    !$available => 'Unavailable',
                    $quantity === 0 => 'Out of stock',
                    $quantity <= $lowStockThreshold => 'Low stock',
                    default => 'Available',
                };
                ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($variantsPath . '/' . (string) $draft['id'] . $variantListSuffix) ?>"><?= e($draft['name']) ?></a>
                            <div class="small text-muted">SKU <?= e($draft['sku']) ?></div>
                        </div>
                        <div>
                            <div class="fw-semibold"><?= e($label) ?></div>
                            <div class="small text-muted">Stock on hand <?= e((string) $quantity) ?></div>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($nextBefore !== null || $before !== null): ?>
        <nav aria-label="Variant pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($variantsPath) ?>">Newest variants</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($variantsPath) ?>?before=<?= e((string) $nextBefore) ?>">Older variants</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

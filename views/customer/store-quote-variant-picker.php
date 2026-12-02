<?php $quotePrefillQuery = isset($quotePrefillQuantity) ? ['quantity' => $quotePrefillQuantity] : []; ?>
<div class="site-workspace">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Choose a variant for your quote</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="site-link" href="<?= e($productPath) ?>">Back to product draft</a>
        <a class="site-link" href="<?= e($quotesPath) ?>">Checkout drafts</a>
    </div>
    <h2 class="h4 mb-1"><?= e($product['name']) ?></h2>
    <p class="text-muted"><?= e($product['price_usd']) ?> USD per unit</p>
    <?php if ($variants === []): ?>
        <div class="card card-body p-4">
            <p class="fw-semibold mb-2"><?= $before === null ? 'No variants are available to quote' : 'No older variants are available to quote' ?></p>
            <?php if ($before === null): ?>
                <p class="mb-3">A variant must be available and have recorded stock to appear here.</p>
                <div><a class="site-link" href="<?= e($productPath) ?>/variants">Manage variants and stock</a></div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php $choiceParameters = ($before === null ? [] : ['choices_before' => (int) $before]) + $quotePrefillQuery; $choiceQuery = $choiceParameters === [] ? '' : '?' . http_build_query($choiceParameters, '', '&', PHP_QUERY_RFC3986); ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($variants as $variant): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productPath) ?>/variants/<?= e((string) $variant['id']) ?>/quote<?= e($choiceQuery) ?>"><?= e($variant['name']) ?></a>
                            <div class="small text-muted">SKU <?= e($variant['sku']) ?></div>
                        </div>
                        <span>Stock on hand <?= e((string) $variant['stock_quantity']) ?></span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($nextBefore !== null || $before !== null): ?>
        <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Variant choices">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($variantPickerPath) ?>">Newest choices</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($variantPickerPath . (str_contains($variantPickerPath, '?') ? '&' : '?') . 'before=' . (int) $nextBefore) ?>">Older choices</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

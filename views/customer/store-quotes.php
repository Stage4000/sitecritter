<div class="site-workspace store-quotes-preview" style="overflow-wrap:anywhere">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Checkout drafts</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Private saved estimates only — not published. Opening a quote previews its recorded item, quantity and price; checkout is not enabled.</p>
    <a class="site-link mb-3" href="<?= e($productsPath) ?>">Back to products</a>
    <?php if ($drafts === []): ?>
        <h2 class="h4"><?= $before === null ? 'No saved quotes yet' : 'No older quotes' ?></h2>
        <?php if ($before === null): ?><p>Open a saved product or variant to prepare a private price estimate.</p><?php endif; ?>
    <?php else: ?>
        <ul class="list-unstyled vstack gap-3">
            <?php foreach ($drafts as $item): ?>
                <li class="card">
                    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <a class="fw-semibold d-inline-flex align-items-center" style="min-height:44px" href="<?= e($quotesPath) ?>/<?= e((string) $item['id']) ?>">Quote <?= e((string) $item['id']) ?></a>
                            <p class="mb-0"><?= e($item['product_name']) ?><?php if ($item['variant_name'] !== null): ?> · <?= e($item['variant_name']) ?><?php endif; ?></p>
                        </div>
                        <p class="mb-0 fw-semibold"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($item['subtotal_minor'])) ?> <?= e($item['currency']) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($nextBefore !== null || $before !== null): ?>
        <nav aria-label="Quote pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($quotesPath) ?>">Newest quotes</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($quotesPath) ?>?before=<?= e((string) $nextBefore) ?>">Older quotes</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

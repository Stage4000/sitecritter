<div class="site-workspace">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Checkout quote <?= e((string) $draft['id']) ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <a class="site-link mb-3" href="<?= e($quotesPath) ?>">Back to checkout drafts</a>
    <p>Private estimate saved at the recorded price. Price and stock can change.</p>
    <article class="card card-body p-4">
        <h2 class="h4"><?= e($draft['product_name']) ?></h2>
        <?php if ($draft['variant_name'] !== null): ?><p><?= e($draft['variant_name']) ?></p><?php endif; ?>
        <dl class="row mb-0">
            <dt class="col-sm-5">SKU</dt><dd class="col-sm-7"><?= e($draft['sku']) ?></dd>
            <dt class="col-sm-5">Quantity</dt><dd class="col-sm-7"><?= e((string) $draft['quantity']) ?></dd>
            <dt class="col-sm-5">Estimated unit price</dt><dd class="col-sm-7"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($draft['unit_price_minor'])) ?> <?= e($draft['currency']) ?></dd>
            <dt class="col-sm-5">Estimated subtotal</dt><dd class="col-sm-7 fw-semibold"><?= e(\App\Services\StoreCheckoutDrafts::formatAmount($draft['subtotal_minor'])) ?> <?= e($draft['currency']) ?></dd>
        </dl>
    </article>
</div>

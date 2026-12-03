<?php $estimateHeading = 'Remove an estimate item'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <p>Remove this line from the working estimate only. Existing fixed copies and catalog stock will not change.</p>
    <section class="card card-body mb-3"><h2 class="h4"><?= e($line['product_name']) ?><?= $line['variant_name'] === null ? '' : ' · ' . e($line['variant_name']) ?></h2>
        <p>Quantity <?= e((string) $line['quantity']) ?> · Recorded SKU <?= e($line['sku']) ?></p>
        <p class="mb-0">Saved line subtotal <?= e(\App\Services\StoreCheckoutDrafts::formatAmount($line['subtotal_minor'])) ?> USD</p>
    </section>
    <form method="post" action="<?= e($estimatePath . '/items/' . (int) $line['id'] . '/remove') ?>">
        <?php require __DIR__ . '/partials/store-estimate-fields.php'; ?>
        <div class="d-flex flex-wrap gap-3"><button class="btn btn-outline-danger estimate-action" type="submit">Remove item from working estimate</button><a class="site-link" href="<?= e($estimatePath) ?>">Keep item</a></div>
    </form>
</div>

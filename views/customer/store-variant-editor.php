<?php $variantPath = $variantsPath . '/' . ($variant['id'] ?? 'new'); ?>
<div class="site-workspace">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1><?= $variant === null ? 'Add variant' : 'Edit variant draft' ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Product <strong><?= e($product['name']) ?></strong></p>
    <?php if ($notice !== ''): ?>
        <p class="alert alert-warning" role="alert"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($recovery): ?>
        <a class="site-link mb-3" target="_blank" rel="noopener" href="<?= e($variant === null ? $variantsPath : $variantPath) ?>"><?= $variant === null ? 'Check your variants (new tab)' : 'Open saved variant draft (new tab)' ?></a>
        <div class="card card-body p-4">
    <?php else: ?>
        <a class="site-link mb-3" href="<?= e($variantsPath) ?>">Back to variants and stock</a>
        <form class="card card-body p-4" method="post" action="<?= e($variantPath) ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="revision" value="<?= e((string) $revision) ?>">
    <?php endif; ?>
        <label class="form-label fw-semibold" for="store-variant-name">Variant name</label>
        <input class="form-control mb-3" style="min-height:48px" id="store-variant-name" name="name" value="<?= e((string) $values['name']) ?>" maxlength="150" placeholder="Blue / Medium" required>

        <label class="form-label fw-semibold" for="store-variant-sku">SKU</label>
        <input class="form-control" style="min-height:48px" id="store-variant-sku" name="sku" value="<?= e((string) $values['sku']) ?>" maxlength="64" aria-describedby="store-variant-sku-help" required>
        <p class="form-text mb-3" id="store-variant-sku-help">Use a code that this website’s other products and variants do not use.</p>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label fw-semibold" for="store-variant-stock">Stock on hand</label>
                <input class="form-control" style="min-height:48px" id="store-variant-stock" name="stock_quantity" value="<?= e((string) $values['stock_quantity']) ?>" inputmode="numeric" maxlength="10" aria-describedby="store-variant-stock-help" required>
                <div class="form-text" id="store-variant-stock-help">Enter the number of units you have.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold" for="store-variant-available">Availability</label>
                <select class="form-select" style="min-height:48px" id="store-variant-available" name="available" aria-describedby="store-variant-availability-help">
                    <option value="0" <?= (string) $values['available'] === '0' ? 'selected' : '' ?>>Unavailable</option>
                    <option value="1" <?= (string) $values['available'] === '1' ? 'selected' : '' ?>>Available</option>
                </select>
                <div class="form-text" id="store-variant-availability-help">An available variant with zero units shows as out of stock.</div>
            </div>
        </div>
        <?php if ($recovery): ?>
            <p class="mb-0">Keep this tab open while you review the saved details.</p>
        </div>
        <?php else: ?>
            <div><button class="btn btn-primary" type="submit" style="min-height:48px">Save variant draft</button></div>
        </form>
        <?php endif; ?>
</div>

<div class="site-workspace" data-store-draft data-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-save-paused="<?= $recovery ? 'true' : 'false' ?>">
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1>Store settings</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <?php if ($notice !== ''): ?>
        <p class="alert alert-warning" role="alert"><?= e($notice) ?></p>
    <?php endif; ?>
    <?php if ($recovery): ?>
        <a class="site-link mb-3" target="_blank" rel="noopener" href="<?= e($settingsPath) ?>">Open saved settings (new tab)</a>
        <div class="card card-body p-4">
    <?php else: ?>
        <a class="site-link mb-3" href="<?= e($productsPath) ?>">Back to products</a>
        <form class="card card-body p-4" method="post" action="<?= e($settingsPath) ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="revision" value="<?= e((string) $revision) ?>">
    <?php endif; ?>
        <p class="mb-3"><strong>Price currency</strong> USD</p>
        <label class="form-label fw-semibold" for="store-low-stock-threshold">Low-stock threshold</label>
        <input class="form-control" style="min-height:48px;max-width:18rem" id="store-low-stock-threshold" name="low_stock_threshold" value="<?= e($threshold) ?>" inputmode="numeric" maxlength="10" aria-describedby="store-low-stock-help" required>
        <p class="form-text" id="store-low-stock-help">Available variants at or below this count show Low stock in your store panel. Set to 0 to turn the label off.</p>
        <?php if ($recovery): ?>
            <p class="mb-0">Keep this tab open while you review the saved setting.</p>
        </div>
        <?php else: ?>
            <div><button class="btn btn-primary" style="min-height:48px" type="submit">Save settings</button></div>
        </form>
        <?php endif; ?>
    <?php if (!$recovery): ?>
        <?php require __DIR__ . '/partials/store-stock-guide.php'; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/partials/store-draft-guard.php'; ?>
</div>

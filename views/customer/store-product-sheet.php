<div class="container py-4 site-workspace">
    <header class="site-module-header mb-3">
        <div>
            <p class="site-module-eyebrow">Store · <?= e($site['name']) ?></p>
            <h1>Check a draft product sheet</h1>
            <p class="site-module-description">Review product names, stock keeping codes (SKUs), and USD prices for this Store. This check does not add, edit, or publish products.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($productsPath) ?>">Back to products</a>
    </header>
    <section class="card card-body mb-3" aria-labelledby="draft-sheet-template">
        <h2 class="h5" id="draft-sheet-template">Use this template</h2>
        <pre class="text-wrap mb-2" style="overflow-wrap:anywhere;"><code>name,sku,price_usd,description
Blue mug,MUG-BLUE,12.50,Handmade mug
"Tray, small",TRAY-S,0.00,Sample tray</code></pre>
        <p class="mb-0">Paste UTF-8 text with this header and up to 50 products. Start SKUs with a letter or number. Use a dot for cents. Quote a cell that contains commas, or a description that spans multiple lines. The downloaded product worksheet is a separate report, not this template.</p>
    </section>
    <form method="post" action="<?= e($productsPath . '/sheet-preview') ?>" class="card card-body mb-3">
        <?= csrf_input() ?>
        <label class="form-label" for="draft-sheet-text">Product sheet (CSV text)</label>
        <textarea class="form-control mb-2" rows="7" name="sheet" id="draft-sheet-text" aria-describedby="draft-sheet-help" required><?= e($sheetText) ?></textarea>
        <p class="form-text" id="draft-sheet-help">You can fix and check the same text again. It is not saved by this preview.</p>
        <div><button class="btn btn-primary" style="min-height:44px" type="submit">Check product sheet</button></div>
    </form>
    <?php if ($previewing): ?>
        <section class="card card-body" aria-labelledby="draft-sheet-results">
            <h2 class="h5" id="draft-sheet-results">Private check results</h2>
            <?php if ($notice !== ''): ?>
                <p class="mb-0" role="alert"><?= e($notice) ?> Nothing was saved.</p>
            <?php else: ?>
                <p role="status"><?= $hasIssues ? 'Review the rows that need attention.' : 'The rows passed this check.' ?> No products were saved or published.</p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($rows as $row): ?>
                        <li class="border-top pt-2 mt-2 text-break">
                            <h3 class="h6">Line <?= (int) $row['line'] ?><?= $row['name'] === '' ? '' : ': ' . e($row['name']) ?></h3>
                            <?php if ($row['name'] !== ''): ?><p class="mb-1">SKU <?= e($row['sku']) ?> · <?= e($row['price']) ?> USD</p><?php endif; ?>
                            <?php if ($row['description'] !== ''): ?><p class="mb-1" style="white-space:pre-line"><?= e($row['description']) ?></p><?php endif; ?>
                            <?php if ($row['issue'] !== null): ?><p class="mb-1"><strong>Needs attention:</strong> <?= e($row['issue']) ?></p><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

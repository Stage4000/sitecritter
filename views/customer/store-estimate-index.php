<?php $estimateHeading = 'Multi-item estimates'; require __DIR__ . '/partials/store-estimate-start.php'; ?>
    <nav aria-label="Store estimate navigation"><a class="site-link" href="<?= e($productsPath) ?>">Products</a><a class="site-link" href="<?= e($quotesPath) ?>">Single-item checkout drafts</a></nav>
    <section class="card card-body mb-4" aria-labelledby="estimate-guide">
        <h2 id="estimate-guide" class="h4">Build an estimate in three steps</h2>
        <ol><li>Name your working estimate.</li><li>Add products or options, then review quantities.</li><li>Save a fixed copy when the item terms are ready.</li></ol>
        <p>A working estimate can change. Fixed copies keep their saved details, even when the catalog changes later.</p>
        <div><a class="btn btn-primary estimate-action" href="<?= e($estimatesPath) ?>/new">Start an estimate</a></div>
    </section>
    <?php if ($estimates === []): ?>
        <h2 class="h4"><?= $before === null ? 'No working estimates yet' : 'No older working estimates' ?></h2>
        <p>Start an estimate to collect more than one item without creating an order.</p>
    <?php else: ?>
        <h2 class="h4">Saved working estimates</h2>
        <ul class="list-unstyled estimate-list">
            <?php foreach ($estimates as $draft): ?><li class="card card-body">
                <a class="estimate-title" href="<?= e($estimatesPath . '/' . (int) $draft['id']) ?>"><?= e($draft['title']) ?></a>
                <p class="mb-0">Estimate <?= e((string) $draft['id']) ?> · Working version <?= e((string) $draft['revision']) ?></p>
                <p class="small mb-0">Updated <?= e($draft['updated_at']) ?> (recorded time)</p>
            </li><?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($before !== null || $nextBefore !== null): ?><nav aria-label="Working estimate pages">
        <?php if ($before !== null): ?><a class="site-link" href="<?= e($estimatesPath) ?>">Newest estimates</a><?php endif; ?>
        <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($estimatesPath . '?before=' . (int) $nextBefore) ?>">Older estimates</a><?php endif; ?>
    </nav><?php endif; ?>
</div>

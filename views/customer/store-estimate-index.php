<?php
$estimateHeading = 'Multi-item estimates';
$storePageDescription = 'Collect more than one product or option, then keep a fixed copy of the agreed item terms.';
$storePageAction = ['href' => $estimatesPath . '/new', 'label' => 'Start an estimate'];
$storeNavEstimatesUrl = $estimatesPath . ($before === null ? '' : '?before=' . (int) $before);
require __DIR__ . '/partials/store-estimate-start.php';
?>
    <details class="site-module-guide mb-4">
        <summary>How estimates work</summary>
        <h2 id="estimate-guide" class="h4 mt-3">Build an estimate in three steps</h2>
        <ol><li>Name your working estimate.</li><li>Add products or options, then review quantities.</li><li>Save a fixed copy when the item terms are ready.</li></ol>
        <p>A working estimate can change. Fixed copies keep their saved details, even when the catalog changes later.</p>
    </details>
    <?php if ($estimates === []): ?>
        <section class="site-empty-state card card-body">
            <h2 class="h4"><?= $before === null ? 'No working estimates yet' : 'No older working estimates' ?></h2>
            <p class="mb-0">Start an estimate to collect more than one item without creating an order.</p>
        </section>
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

<?php
$estimateHeading = 'Multi-item estimates';
$storePageDescription = 'Collect more than one product or option, then keep a fixed copy of the agreed item terms.';
$storePageAction = ['href' => $estimatesPath . '/new', 'label' => 'Start an estimate'];
$storeNavEstimatesUrl = $estimatesPath . $listSuffix;
$newestPath = $estimatesPath . ($listSearch === '' ? '' : '?q=' . rawurlencode($listSearch));
$olderPath = $nextBefore === null ? null : $newestPath . ($listSearch === '' ? '?' : '&') . 'before=' . (int) $nextBefore;
require __DIR__ . '/partials/store-estimate-start.php';
?>
    <details class="site-module-guide mb-4">
        <summary>How estimates work</summary>
        <h2 id="estimate-guide" class="h4 mt-3">Build an estimate in three steps</h2>
        <ol><li>Name your working estimate.</li><li>Add products or options, then review quantities.</li><li>Save a fixed copy when the item terms are ready.</li></ol>
        <p>A working estimate can change. Fixed copies keep their saved details, even when the catalog changes later.</p>
    </details>
    <form method="get" action="<?= e($estimatesPath) ?>" role="search" aria-label="Working estimates" class="card card-body mb-4">
        <label class="form-label fw-semibold" for="estimate-search">Find by estimate name or reference</label>
        <input class="form-control estimate-input" type="search" id="estimate-search" aria-describedby="estimate-search-help" name="q" maxlength="80" value="<?= e($listSearch) ?>">
        <p id="estimate-search-help" class="form-text mb-3">Enter a reference like #123 to find one specific estimate.</p>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-primary estimate-action" type="submit">Search estimates</button>
            <?php if ($listSearch !== ''): ?><a class="site-link" href="<?= e($estimatesPath) ?>">Clear search</a><?php endif; ?>
        </div>
    </form>
    <?php if ($estimates === []): ?>
        <section class="site-empty-state card card-body">
            <h2 class="h4"><?= e($listSearch !== '' ? ($before === null ? 'No matching estimates' : 'No older matching estimates')
                : ($before === null ? 'No working estimates yet' : 'No older working estimates')) ?></h2>
            <p class="mb-0"><?= $listSearch === '' ? 'Start an estimate to collect more than one item without creating an order.'
                : 'Check the reference, try a shorter name, or clear your search.' ?></p>
        </section>
    <?php else: ?>
        <h2 class="h4">Saved working estimates</h2>
        <ul class="list-unstyled estimate-list">
            <?php foreach ($estimates as $draft): ?><li class="card card-body">
                <a class="estimate-title" href="<?= e($estimatesPath . '/' . (int) $draft['id'] . $listSuffix) ?>"><?= e($draft['title']) ?></a>
                <p class="mb-0">Estimate #<?= e((string) $draft['id']) ?> · Working version <?= e((string) $draft['revision']) ?></p>
                <p class="small mb-0">Updated <?= e($draft['updated_at']) ?> (recorded time)</p>
            </li><?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if ($before !== null || $nextBefore !== null): ?><nav aria-label="Working estimate pages">
        <?php if ($before !== null): ?><a class="site-link" href="<?= e($newestPath) ?>">Newest estimates</a><?php endif; ?>
        <?php if ($olderPath !== null): ?><a class="site-link" href="<?= e($olderPath) ?>">Older estimates</a><?php endif; ?>
    </nav><?php endif; ?>
</div>

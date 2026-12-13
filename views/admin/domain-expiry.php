<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/domain-expiry' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$expiryFilter, $filter, $filterLabels, $label, $lastPage] = $scope('expiryFilter', 'filter', 'filterLabels', 'label', 'lastPage');
    [$option, $page, $params, $queueUrl, $record] = $scope('option', 'page', 'params', 'queueUrl', 'record');
    [$records, $reviewLabel, $reviewTone, $total, $unavailable] = $scope('records', 'reviewLabel', 'reviewTone', 'total', 'unavailable');
    [$view] = $scope('view');
}
?><?php
$filter = \App\Services\DomainExpiryQueue::filter($expiryFilter ?? null);
$queueUrl = static function (string $view, int $page = 1): string {
    $params = ($view !== 'due' ? ['view' => $view] : []) + ($page > 1 ? ['page' => $page] : []);
    return '/admin/domains/expiring' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
};
$filterLabels = ['due' => 'Due or passed on record', 'missing' => 'No saved expiry date',
    'update-failed' => 'Registrar update failed'];
?>
<div class="container py-4 site-admin site-expiry-review">
    <header class="site-module-header mb-4">
        <div>
            <p class="site-module-eyebrow">Domains and HTTPS</p>
            <h1>Domain registration expiry review</h1>
            <p class="site-module-description">Review saved registration dates that have passed, are due in the next 30 days, or are missing, and records whose last registrar update failed. These are not live registrar results or website certificate dates.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin">Back to admin dashboard</a>
    </header>
    <div class="card expiry-review-overview mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="expiry-review-count" aria-label="<?= !empty($unavailable) ? 'Saved domain count unavailable' : (int) $total . ' saved domains in this view' ?>"><?= !empty($unavailable) ? '—' : (int) $total ?></div>
            <div>
                <p class="expiry-review-kicker mb-1"><?= e($filterLabels[$filter]) ?></p>
                <p class="mb-0"><?= !empty($unavailable)
                    ? 'Saved registration dates could not be loaded. Try again before treating this queue as clear.'
                    : 'Review the linked service and saved registrar history before relying on a registration date.' ?></p>
            </div>
        </div>
    </div>
    <nav class="d-flex flex-wrap gap-2 mb-3 expiry-review-filters" aria-label="Domain expiry filters">
        <?php foreach ($filterLabels as $option => $label): ?>
            <a class="btn <?= $filter === $option ? 'btn-primary' : 'btn-outline-secondary' ?> d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e($queueUrl($option)) ?>"<?= $filter === $option ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <section aria-label="Domain registrations to review" class="domain-review-results">
        <?php if (!empty($unavailable)): ?>
            <p class="alert alert-warning mb-0" role="alert">Saved domain dates could not be loaded. Try this page again before treating the queue as clear.</p>
        <?php else: ?>
            <?php if ($filter === 'update-failed'): ?>
                <p class="text-muted">A failed update can leave an older expiry date on record, even outside the 30-day window.</p>
            <?php endif; ?>
            <p class="text-muted"><?= (int) $total ?> saved domain registration<?= $total === 1 ? '' : 's' ?> to review</p>
            <?php if ($records === []): ?>
                <div class="card domain-review-empty"><div class="card-body">
                <p class="fw-semibold mb-1"><?= e(match ($filter) {
                    'missing' => 'No registered domain records are missing a usable expiry date.',
                    'update-failed' => 'No failed registrar updates are saved.',
                    default => 'No matching saved registration dates were found.',
                }) ?></p>
                <p class="text-muted mb-0">Choose another filter to review the remaining saved records.</p>
                </div></div>
            <?php else: ?>
                <div class="vstack gap-3">
                    <?php foreach ($records as $record): ?>
                        <?php
                        $reviewTone = $record['past'] || $record['refreshFailed'] ? 'critical'
                            : ($record['date'] === null ? 'unknown' : 'upcoming');
                        $reviewLabel = $record['past'] ? 'Saved date passed'
                            : ($record['refreshFailed'] ? 'Update failed'
                            : ($record['date'] === null ? 'Date missing' : 'Due on record'));
                        ?>
                        <article class="card expiry-review-record" data-tone="<?= e($reviewTone) ?>">
                            <div class="card-body">
                                <div class="expiry-review-record-head mb-2">
                                    <h2 class="h5 text-break"><?= e($record['name']) ?></h2>
                                    <span class="expiry-review-status"><?= e($reviewLabel) ?></span>
                                </div>
                                <?php if ($record['date'] === null): ?>
                                    <p class="mb-2">No usable expiry date is saved. Review the registration record for its saved status.</p>
                                <?php else: ?>
                                    <p class="mb-2"><?= $record['past'] ? 'Saved date has passed:' : 'Saved expiry date:' ?>
                                        <time datetime="<?= e($record['date']) ?>"><?= e($record['date']) ?></time>
                                    </p>
                                <?php endif; ?>
                                <?php if ($record['refreshFailed']): ?>
                                    <p class="mb-2"><?= $record['date'] === null ? 'The last registrar update did not confirm an expiry date.' : 'The last registrar update could not confirm this date.' ?></p>
                                <?php endif; ?>
                                <a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/admin/services/<?= (int) $record['serviceId'] ?>#domain-<?= (int) $record['id'] ?>">Review domain record #<?= (int) $record['id'] ?></a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($lastPage > 1): ?>
                <nav class="d-flex flex-wrap gap-3 align-items-center mt-3" aria-label="Domain registration pages">
                    <?php if ($page > 1): ?><a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($queueUrl($filter, $page - 1)) ?>">Previous page</a><?php endif; ?>
                    <span>Page <?= (int) $page ?> of <?= (int) $lastPage ?></span>
                    <?php if ($page < $lastPage): ?><a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($queueUrl($filter, $page + 1)) ?>">Next page</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/partials/expiry-review-style.php'; ?>

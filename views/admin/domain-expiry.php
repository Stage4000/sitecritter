<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/domain-expiry' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$expiryFilter, $filter, $filterLabels, $label, $lastPage] = $scope('expiryFilter', 'filter', 'filterLabels', 'label', 'lastPage');
    [$option, $page, $params, $queueUrl, $record] = $scope('option', 'page', 'params', 'queueUrl', 'record');
    [$records, $reviewLabel, $reviewTone, $total, $unavailable] = $scope('records', 'reviewLabel', 'reviewTone', 'total', 'unavailable');
    [$view, $deadlines, $reviewDay] = $scope('view', 'deadlines', 'reviewDay');
}
?><?php
$filter = \App\Services\DomainExpiryQueue::filter($expiryFilter ?? null);
$queueUrl = static function (string $view, int $page = 1): string {
    $params = ($view !== 'due' ? ['view' => $view] : []) + ($page > 1 ? ['page' => $page] : []);
    return '/admin/domains/expiring' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
};
$filterLabels = ['due' => 'Due or passed on record', 'missing' => 'No saved expiry date',
    'update-failed' => 'Registrar update failed'];
$windows = ['passed' => 'Before today', 'today' => 'Today', 'next-7-days' => 'Next 7 days', 'days-8-30' => 'Days 8 to 30'];
?>
<div class="container py-4 site-admin site-expiry-review domain-expiry-queue">
    <header class="site-module-header mb-4">
        <div>
            <p class="site-module-eyebrow">Domains and HTTPS</p>
            <h1>Domain registration expiry review</h1>
            <p class="site-module-description">Check saved registration dates and registrar history before acting. These are not live registrar results or website certificate dates.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin">Back to admin dashboard</a>
    </header>
    <nav class="d-flex flex-wrap gap-2 mb-3 expiry-review-filters" aria-label="Domain expiry filters">
        <?php foreach ($filterLabels as $option => $label): ?>
            <a class="btn <?= $filter === $option ? 'btn-primary' : 'btn-outline-secondary' ?> d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e($queueUrl($option)) ?>"<?= $filter === $option ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (empty($unavailable) && !empty($deadlines)): ?>
        <nav class="domain-deadlines mb-4" aria-label="Saved dates by time remaining">
            <p class="text-muted mb-2">Calendar days from <time datetime="<?= e($reviewDay) ?>"><?= e($reviewDay) ?></time> UTC. The next seven days start tomorrow.</p>
            <div>
                <?php foreach ($windows as $option => $label): ?>
                    <a href="<?= e($queueUrl($option)) ?>"<?= $filter === $option ? ' aria-current="page"' : '' ?>>
                        <span><?= e($label) ?></span>
                        <strong><?= (int) $deadlines[$option] ?></strong>
                    </a>
                <?php endforeach; ?>
            </div>
        </nav>
    <?php endif; ?>
    <section aria-label="Domain registrations to review" class="domain-review-results">
        <?php if (!empty($unavailable)): ?>
            <p class="alert alert-warning mb-0" role="alert">Saved domain dates could not be loaded. Try this page again before treating the queue as clear.</p>
        <?php else: ?>
            <div class="card expiry-review-overview mb-3">
                <div class="card-body d-flex flex-wrap align-items-center gap-3">
                    <div class="expiry-review-count" aria-label="<?= (int) $total ?> saved domains in this view"><?= (int) $total ?></div>
                    <div>
                        <p class="expiry-review-kicker mb-1"><?= e($filterLabels[$filter] ?? $windows[$filter]) ?></p>
                        <p class="mb-0 text-muted"><?= $filter === 'update-failed'
                            ? 'A failed update can leave an older expiry date on record, even outside the 30-day window.'
                            : 'Review each saved registration against the service’s registrar history.' ?></p>
                    </div>
                </div>
            </div>
            <?php if ($records === []): ?>
                <div class="card domain-review-empty"><div class="card-body">
                <p class="fw-semibold mb-1"><?= e(match ($filter) {
                    'passed' => 'No saved dates have passed.',
                    'today' => 'No saved expiry dates fall today.',
                    'next-7-days' => 'No saved expiry dates fall in the next seven days.',
                    'days-8-30' => 'No saved expiry dates fall in days 8 to 30.',
                    'missing' => 'No registered domain records are missing a usable expiry date.',
                    'update-failed' => 'No failed registrar updates are saved.',
                    default => 'No matching saved registration dates were found.',
                }) ?></p>
                <p class="text-muted mb-0">Choose another filter to review the remaining saved records.</p>
                </div></div>
            <?php else: ?>
                <div class="vstack gap-2">
                    <?php foreach ($records as $record): ?>
                        <?php
                        $days = $record['daysUntil'] ?? null;
                        $reviewTone = $record['past'] || $record['refreshFailed'] || $days === 0 ? 'critical'
                            : ($record['date'] === null ? 'unknown' : 'upcoming');
                        $reviewLabel = match (true) {
                            $record['past'] => 'Saved date passed',
                            $record['refreshFailed'] => 'Update failed',
                            $record['date'] === null => 'Date missing',
                            $days === 0 => 'Due today',
                            $days === 1 => 'Due tomorrow',
                            $days !== null => 'Due in ' . $days . ' days',
                            default => 'Due on record',
                        };
                        ?>
                        <article class="card expiry-review-record" data-tone="<?= e($reviewTone) ?>">
                            <div class="card-body domain-expiry-row">
                                <div>
                                    <h2 class="h5 text-break mb-1"><?= e($record['name']) ?></h2>
                                    <?php if ($record['date'] === null): ?>
                                        <p class="mb-0">No usable expiry date is saved. Review the registration record for its saved status.</p>
                                    <?php else: ?>
                                        <p class="mb-0"><?= $record['past'] ? 'Saved date has passed:' : 'Saved expiry date:' ?>
                                            <time datetime="<?= e($record['date']) ?>"><?= e($record['date']) ?></time>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($record['refreshFailed']): ?>
                                        <p class="mb-0"><?= $record['date'] === null ? 'The last registrar update did not confirm an expiry date.' : 'The last registrar update could not confirm this date.' ?></p>
                                    <?php endif; ?>
                                </div>
                                <span class="expiry-review-status"><?= e($reviewLabel) ?></span>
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

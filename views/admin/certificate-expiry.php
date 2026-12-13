<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/certificate-expiry' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$certificateFilter, $certificateQueueUrl, $filter, $filterLabels, $label] = $scope('certificateFilter', 'certificateQueueUrl', 'filter', 'filterLabels', 'label');
    [$lastPage, $option, $page, $record, $records] = $scope('lastPage', 'option', 'page', 'record', 'records');
    [$reviewLabel, $reviewTone, $total, $view] = $scope('reviewLabel', 'reviewTone', 'total', 'view');
}
?><?php
$filter = $certificateFilter ?? 'all';
$certificateQueueUrl = static fn (string $view, int $page = 1): string => '/admin/certificates/expiring'
    . (($view === 'all' && $page === 1) ? '' : '?' . http_build_query(
        ($view === 'all' ? [] : ['view'=>$view]) + ($page === 1 ? [] : ['page'=>$page]), '', '&', PHP_QUERY_RFC3986));
$filterLabels = ['all'=>'All to review','next-10-days'=>'Expiring within 10 days','expired'=>'Expired on record',
    'renewal-failed'=>'Latest renewal failed','incomplete-dates'=>'Incomplete dates'];
?>
<div class="container py-4 site-admin site-expiry-review">
    <header class="site-module-header mb-4">
        <div>
            <p class="site-module-eyebrow">Domains and HTTPS</p>
            <h1>Certificate expiry review</h1>
            <p class="site-module-description">Review saved certificates that have expired, expire in the next 30 days, or have incomplete dates. These records do not tell you which certificate a public site serves.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin">Back to admin dashboard</a>
    </header>
    <div class="card expiry-review-overview mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="expiry-review-count" aria-label="<?= (int) $total ?> saved certificates in this view"><?= (int) $total ?></div>
            <div>
                <p class="expiry-review-kicker mb-1"><?= e($filterLabels[$filter] ?? $filterLabels['all']) ?></p>
                <p class="mb-0">Saved records needing a closer look. Open the service for the current certificate and website status before taking action.</p>
            </div>
        </div>
    </div>
    <nav class="d-flex flex-wrap gap-2 mb-3 expiry-review-filters" aria-label="Certificate review filters">
        <?php foreach ($filterLabels as $option=>$label): ?>
            <a class="btn <?= $filter === $option ? 'btn-primary' : 'btn-outline-secondary' ?> d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e($certificateQueueUrl($option)) ?>"<?= $filter === $option ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <section aria-label="Certificates to review" class="certificate-review-results">
        <?php if ($filter === 'next-10-days'): ?>
            <p class="text-muted">Shows certificates not yet expired on record. This is a review window, not a renewal schedule.</p>
        <?php elseif ($filter === 'incomplete-dates'): ?>
            <p class="text-muted">These certificate records have missing or conflicting dates. Their expiry is unverified; they are not counted as expiring or expired.</p>
        <?php endif; ?>
        <p class="text-muted"><?= e((string) $total) ?> saved certificate<?= $total === 1 ? '' : 's' ?> to review</p>
        <?php if ($records === []): ?>
            <div class="card certificate-review-empty"><div class="card-body">
                <p class="fw-semibold mb-1">No saved certificates match this view.</p>
                <p class="text-muted mb-0">Choose another filter to review the remaining saved records.</p>
            </div></div>
        <?php else: ?>
            <div class="vstack gap-3">
                <?php foreach ($records as $record): ?>
                    <?php
                    $reviewTone = !empty($record['expired']) || ($record['renewalFailedAt'] ?? null) !== null ? 'critical'
                        : (($record['expiresAt'] ?? null) === null ? 'unknown' : 'upcoming');
                    $reviewLabel = !empty($record['expired']) ? 'Expired on record'
                        : (($record['renewalFailedAt'] ?? null) !== null ? 'Renewal failed'
                        : (($record['expiresAt'] ?? null) === null ? 'Dates need review' : 'Expiring on record'));
                    ?>
                    <article class="card expiry-review-record" data-tone="<?= e($reviewTone) ?>">
                        <div class="card-body">
                            <div class="expiry-review-record-head mb-2">
                                <h2 class="h5 text-break"><?= e($record['domain']) ?></h2>
                                <span class="expiry-review-status"><?= e($reviewLabel) ?></span>
                            </div>
                            <p class="mb-2">
                                <?php if (($record['expiresAt'] ?? null) === null): ?>
                                    <strong>Expiry unverified.</strong>
                                <?php else: ?>
                                    <?= $record['expired'] ? 'Expired on record:' : 'Recorded expiry:' ?>
                                    <time datetime="<?= e(str_replace(' ', 'T', $record['expiresAt']) . 'Z') ?>"><?= e($record['expiresAt']) ?> UTC</time>
                                <?php endif; ?>
                                <span class="text-muted"> · Certificate #<?= (int) $record['id'] ?></span>
                            </p>
                            <?php if (!empty($record['deliveryHeld'])): ?>
                                <p class="mb-2"><strong>Website delivery is on hold.</strong> Review the service hold and saved expiry before relying on renewal.</p>
                            <?php endif; ?>
                            <?php if (($record['renewalFailedAt'] ?? null) !== null && ($record['renewalJobId'] ?? null) !== null): ?>
                                <p class="mb-2"><strong>Latest renewal attempt failed.</strong>
                                    <time datetime="<?= e(str_replace(' ', 'T', $record['renewalFailedAt']) . 'Z') ?>"><?= e($record['renewalFailedAt']) ?> UTC</time>.
                                    <a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/jobs/<?= (int) $record['renewalJobId'] ?>">Review renewal job #<?= (int) $record['renewalJobId'] ?></a>
                                </p>
                            <?php endif; ?>
                            <?php if (($record['pendingRenewalStatus'] ?? null) !== null && ($record['pendingRenewalJobId'] ?? null) !== null): ?>
                                <p class="mb-2"><strong><?= !empty($record['deliveryHeld']) ? 'Renewal job recorded; outcome not confirmed.'
                                    : ($record['pendingRenewalStatus'] === 'running' ? 'Renewal marked running.' : 'Renewal waiting in queue.') ?></strong>
                                    <a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/jobs/<?= (int) $record['pendingRenewalJobId'] ?>">Review pending renewal job #<?= (int) $record['pendingRenewalJobId'] ?></a>
                                </p>
                            <?php endif; ?>
                            <a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/admin/services/<?= (int) $record['serviceId'] ?>#certificate-<?= (int) $record['id'] ?>">Review service #<?= (int) $record['serviceId'] ?></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($lastPage > 1): ?>
            <nav class="d-flex flex-wrap gap-3 align-items-center mt-3" aria-label="Certificate pages">
                <?php if ($page > 1): ?><a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($certificateQueueUrl($filter, $page - 1)) ?>">Previous page</a><?php endif; ?>
                <span>Page <?= (int) $page ?> of <?= (int) $lastPage ?></span>
                <?php if ($page < $lastPage): ?><a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($certificateQueueUrl($filter, $page + 1)) ?>">Next page</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/partials/expiry-review-style.php'; ?>

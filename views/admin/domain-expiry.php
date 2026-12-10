<?php
$filter = \App\Services\DomainExpiryQueue::filter($expiryFilter ?? null);
$queueUrl = static function (string $view, int $page = 1): string {
    $params = ($view !== 'due' ? ['view' => $view] : []) + ($page > 1 ? ['page' => $page] : []);
    return '/admin/domains/expiring' . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
};
?>
<div class="container py-4 site-admin">
    <header class="site-module-header mb-4">
        <div>
            <p class="site-module-eyebrow">Domains and HTTPS</p>
            <h1>Domain registration expiry review</h1>
            <p class="site-module-description">Review saved registration dates that have passed, are due in the next 30 days, or are missing, and records whose last registrar update failed. These are not live registrar results or website certificate dates.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin">Back to admin dashboard</a>
    </header>
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Domain expiry filters">
        <?php foreach (['due' => 'Due or passed on record', 'missing' => 'No saved expiry date', 'update-failed' => 'Registrar update failed'] as $option => $label): ?>
            <a class="btn <?= $filter === $option ? 'btn-primary' : 'btn-outline-secondary' ?> d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e($queueUrl($option)) ?>"<?= $filter === $option ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <section aria-label="Domain registrations to review">
        <?php if (!empty($unavailable)): ?>
            <p class="alert alert-warning mb-0" role="alert">Saved domain dates could not be loaded. Try this page again before treating the queue as clear.</p>
        <?php else: ?>
            <?php if ($filter === 'update-failed'): ?>
                <p class="text-muted">A failed update can leave an older expiry date on record, even outside the 30-day window.</p>
            <?php endif; ?>
            <p class="text-muted"><?= (int) $total ?> saved domain registration<?= $total === 1 ? '' : 's' ?> to review</p>
            <?php if ($records === []): ?>
                <p><?= e(match ($filter) {
                    'missing' => 'No registered domain records are missing a usable expiry date.',
                    'update-failed' => 'No failed registrar updates are saved.',
                    default => 'No matching saved registration dates were found.',
                }) ?></p>
            <?php else: ?>
                <div class="vstack gap-3">
                    <?php foreach ($records as $record): ?>
                        <article class="card">
                            <div class="card-body">
                                <h2 class="h6 text-break"><?= e($record['name']) ?></h2>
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

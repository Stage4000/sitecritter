<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/failed-mailboxes' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$before, $invalidCursor, $nextBefore, $record, $rows] = $scope('before', 'invalidCursor', 'nextBefore', 'record', 'rows');
    [$search, $invalidSearch] = $scope('search', 'invalidSearch');
}
$search ??= '';
$invalidSearch ??= false;
$invalidPage = $invalidCursor || $invalidSearch;
$searchQuery = $search !== '' ? ['q'=>$search] : [];
$newestPath = '/admin/mail/failed-mailboxes' . ($searchQuery === [] ? '' : '?' . http_build_query($searchQuery, '', '&', PHP_QUERY_RFC3986));
$olderPath = $nextBefore === null ? null : '/admin/mail/failed-mailboxes?' . http_build_query($searchQuery + ['before'=>$nextBefore], '', '&', PHP_QUERY_RFC3986);
?><div class="container py-4 site-admin site-exception-queue">
    <header class="site-module-header mb-4">
        <div>
            <p class="site-module-eyebrow">Email operations</p>
            <h1 id="failed-mailboxes-title">Failed mailboxes</h1>
            <p class="site-module-description">Open the affected mailbox to investigate. This queue shows saved failures; it does not test delivery or retry setup.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin#admin-platform-details-title">Back to platform details</a>
    </header>
    <form action="/admin/mail/failed-mailboxes" method="get" role="search" aria-label="Failed mailboxes" class="card card-body mb-4">
        <label for="failed-mailbox-search" class="form-label fw-semibold">Mailbox address, customer or service</label>
        <div class="d-flex flex-wrap align-items-end gap-2">
            <input class="form-control" style="min-width:0;min-height:44px;flex:1 1 18rem" type="search" id="failed-mailbox-search" name="q" maxlength="254"
                   value="<?= e($search) ?>" placeholder="name@example.com" aria-describedby="failed-mailbox-search-help<?= $invalidSearch ? ' failed-mailbox-search-error' : '' ?>"<?= $invalidSearch ? ' aria-invalid="true"' : '' ?>>
            <button type="submit" class="btn btn-primary" style="min-height:44px">Search</button>
            <?php if ($search !== '' || $invalidPage): ?><a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin/mail/failed-mailboxes">Clear search</a><?php endif; ?>
        </div>
        <p class="small text-muted mb-0 mt-2" id="failed-mailbox-search-help">Searches all saved failures, not just this page. No setup is retried.</p>
        <?php if ($invalidSearch): ?><p class="mt-2 mb-0" id="failed-mailbox-search-error" role="alert">That mailbox search could not be run. Enter up to 254 characters on one line.</p><?php endif; ?>
    </form>
    <div class="card exception-overview mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="exception-count" aria-label="<?= $invalidPage ? 'Mailbox count unavailable' : count($rows) . ' failed mailbox records on this page' ?>"><?= $invalidPage ? '—' : count($rows) ?></div>
            <div>
                <p class="exception-kicker mb-1"><?= $invalidPage ? 'Search or page reference needs review' : ($search !== '' ? 'Matching saved failures on this page' : 'Saved failures on this page') ?></p>
                <p class="mb-0">The service link opens the exact mailbox record. Review its saved status before retrying any setup.</p>
            </div>
        </div>
    </div>
    <section class="card table-card" aria-labelledby="failed-mailboxes-title">
        <div class="card-body">
            <?php if ($invalidCursor): ?>
                <p class="alert alert-warning" role="alert">This page reference is invalid. <a href="<?= e($newestPath) ?>">Start at the newest mailbox records</a>.</p>
            <?php elseif ($invalidSearch): ?>
                <p class="text-muted mb-0">No results were loaded. Correct the search and try again.</p>
            <?php elseif ($rows === []): ?>
                <p class="fw-semibold mb-1"><?= $search !== '' ? ($before === null ? 'No saved failures match this search.' : 'No older saved failures match this search.') : ($before === null ? 'No failed mailboxes are currently recorded.' : 'No older failed mailboxes are currently recorded.') ?></p>
                <p class="text-muted mb-0">This reflects saved mailbox status, not a live delivery test.</p>
            <?php else: ?>
                <div class="table-responsive" tabindex="0" role="region" aria-label="Failed mailbox records">
                    <table class="table align-middle">
                        <thead><tr><th scope="col">Mailbox</th><th scope="col">Customer and service</th><th scope="col">Recorded update</th></tr></thead>
                        <tbody>
                            <?php foreach ($rows as $record): ?>
                                <tr>
                                    <th scope="row"><a class="d-inline-flex align-items-center text-break" style="min-height:44px" href="/admin/services/<?= $record['serviceId'] ?>#staff-mailbox-<?= $record['id'] ?>"><?= e($record['address']) ?></a><span class="exception-status d-block">Saved failure</span></th>
                                    <td><span class="d-block text-break"><?= e($record['customer']) ?></span><span class="text-muted text-break"><?= e($record['service']) ?></span></td>
                                    <td><?= e($record['updated']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if (!$invalidPage && ($before !== null || $nextBefore !== null)): ?>
                <nav aria-label="Failed mailbox pages" class="d-flex flex-wrap gap-2">
                    <?php if ($before !== null): ?><a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($newestPath) ?>">Newest mailbox records</a><?php endif; ?>
                    <?php if ($nextBefore !== null): ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($olderPath) ?>">Older mailbox records</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require __DIR__ . '/partials/staff-exception-queue-style.php'; ?>

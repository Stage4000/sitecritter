<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/failed-mailboxes' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$before, $invalidCursor, $nextBefore, $record, $rows] = $scope('before', 'invalidCursor', 'nextBefore', 'record', 'rows');
}
?><div class="container py-4 site-admin site-exception-queue">
    <header class="site-module-header mb-4">
        <div>
            <p class="site-module-eyebrow">Email operations</p>
            <h1 id="failed-mailboxes-title">Failed mailboxes</h1>
            <p class="site-module-description">Open the affected mailbox to investigate. This queue shows saved failures; it does not test delivery or retry setup.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin#admin-platform-details-title">Back to platform details</a>
    </header>
    <div class="card exception-overview mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="exception-count" aria-label="<?= $invalidCursor ? 'Mailbox count unavailable' : count($rows) . ' failed mailbox records on this page' ?>"><?= $invalidCursor ? '—' : count($rows) ?></div>
            <div>
                <p class="exception-kicker mb-1"><?= $invalidCursor ? 'Page reference needs review' : 'Saved failures on this page' ?></p>
                <p class="mb-0">The service link opens the exact mailbox record. Review its saved status before retrying any setup.</p>
            </div>
        </div>
    </div>
    <section class="card table-card" aria-labelledby="failed-mailboxes-title">
        <div class="card-body">
            <?php if ($invalidCursor): ?>
                <p class="alert alert-warning" role="alert">This page reference is invalid. <a href="/admin/mail/failed-mailboxes">Start at the newest mailbox records</a>.</p>
            <?php elseif ($rows === []): ?>
                <p class="fw-semibold mb-1"><?= $before === null ? 'No failed mailboxes are currently recorded.' : 'No older failed mailboxes are currently recorded.' ?></p>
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
            <?php if (!$invalidCursor && ($before !== null || $nextBefore !== null)): ?>
                <nav aria-label="Failed mailbox pages" class="d-flex flex-wrap gap-2">
                    <?php if ($before !== null): ?><a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin/mail/failed-mailboxes">Newest mailbox records</a><?php endif; ?>
                    <?php if ($nextBefore !== null): ?><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/admin/mail/failed-mailboxes?before=<?= $nextBefore ?>">Older mailbox records</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require __DIR__ . '/partials/staff-exception-queue-style.php'; ?>

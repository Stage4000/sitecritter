<div class="container py-4 site-admin">
    <section class="card table-card" aria-labelledby="failed-mailboxes-title">
        <div class="card-body">
            <a class="d-inline-flex align-items-center" style="min-height:44px" href="/admin#admin-platform-details-title">Back to platform details</a>
            <h1 id="failed-mailboxes-title" class="h4 mt-2">Failed mailboxes</h1>
            <p class="text-muted">Open the affected mailbox to investigate. This queue shows saved failures; it does not test delivery or retry setup.</p>
            <?php if ($invalidCursor): ?>
                <p role="alert">This page reference is invalid. <a href="/admin/mail/failed-mailboxes">Start at the newest mailbox records</a>.</p>
            <?php elseif ($rows === []): ?>
                <p><?= $before === null ? 'No failed mailboxes are currently recorded.' : 'No older failed mailboxes are currently recorded.' ?></p>
            <?php else: ?>
                <div class="table-responsive" tabindex="0" role="region" aria-label="Failed mailbox records">
                    <table class="table align-middle">
                        <thead><tr><th scope="col">Mailbox</th><th scope="col">Customer and service</th><th scope="col">Recorded update</th></tr></thead>
                        <tbody>
                            <?php foreach ($rows as $record): ?>
                                <tr>
                                    <th scope="row"><a class="d-inline-flex align-items-center text-break" style="min-height:44px" href="/admin/services/<?= $record['serviceId'] ?>#staff-mailbox-<?= $record['id'] ?>"><?= e($record['address']) ?></a></th>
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

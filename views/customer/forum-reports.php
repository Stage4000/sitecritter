<?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$queuePath = $forumPath . '/reports';
$filterPath = $queuePath . '?state=' . ($resolved ? 'resolved' : 'open');
$detailQuery = ['queue_state' => $resolved ? 'resolved' : 'open'];
if ($before !== null) {
    $detailQuery['queue_before'] = (int) $before;
}
$detailSuffix = '?' . http_build_query($detailQuery);
?>
<div class="site-workspace forum-workspace">
    <?php
    $forumWorkspaceTitle = 'Owner reports';
    $forumWorkspaceDescription = 'Review issues awaiting a decision, or revisit resolved reports.';
    $forumWorkspaceSection = 'reports';
    $forumBackToWebsiteTools = true;
    $forumReportsUrl = $filterPath . ($before === null ? '' : '&before=' . (int) $before);
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <details class="site-module-help">
        <summary>What happens when I resolve a report?</summary>
        <p>Resolving moves the saved report to the Resolved queue and records your decision. It does not lock the thread or change what visitors can see. Reopen the report if it needs another review.</p>
    </details>

    <nav class="site-module-tabs forum-report-filters" aria-label="Report status">
        <a class="site-link" href="<?= e($queuePath) ?>"<?= !$resolved ? ' aria-current="page"' : '' ?>>Open reports</a>
        <a class="site-link" href="<?= e($queuePath) ?>?state=resolved"<?= $resolved ? ' aria-current="page"' : '' ?>>Resolved reports</a>
    </nav>

    <?php if ($reports === []): ?>
        <section class="site-empty-state" aria-labelledby="report-queue-empty">
            <h2 class="h5" id="report-queue-empty"><?= $before !== null ? 'No older reports' : ($resolved ? 'No resolved reports' : 'No open reports') ?></h2>
            <?php if ($before !== null): ?>
                <p>There are no more reports in this group. You can return to the newest ones without changing the filter.</p>
                <div><a class="site-link" href="<?= e($filterPath) ?>">Newest reports</a></div>
            <?php elseif ($resolved): ?>
                <p>Reports appear here after a decision is saved.</p>
                <div><a class="site-link" href="<?= e($queuePath) ?>">View open reports</a></div>
            <?php else: ?>
                <p>Nothing is waiting for review. To flag an issue, open a thread and choose Report thread.</p>
                <div><a class="site-link" href="<?= e($forumPath) ?>/threads">Browse threads</a></div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <ul class="list-unstyled d-grid gap-3">
            <?php foreach ($reports as $item): ?>
                <li class="card card-body d-grid gap-2">
                    <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2">
                        <h2 class="h5 mb-0"><?= e($item['thread_title']) ?></h2>
                        <span class="badge <?= $resolved ? 'text-bg-secondary' : 'text-bg-primary' ?>"><?= $resolved ? 'Resolved' : 'Open' ?></span>
                    </div>
                    <p class="forum-description mb-0"><?= e($item['reason']) ?></p>
                    <div><a class="site-link" href="<?= e($queuePath . '/' . (int) $item['id'] . $detailSuffix) ?>" aria-label="Review report for <?= e($item['thread_title']) ?>">Review report</a></div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <nav aria-label="Report pages and forum links">
        <?php if ($before !== null && $reports !== []): ?><a class="site-link" href="<?= e($filterPath) ?>">Newest reports</a><?php endif; ?>
        <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($filterPath . '&before=' . (int) $nextBefore) ?>">Older reports</a><?php endif; ?>
    </nav>
</div>

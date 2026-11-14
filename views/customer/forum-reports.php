<?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$queuePath = $forumPath . '/reports';
$filterPath = $queuePath . '?state=' . ($resolved ? 'resolved' : 'open');
?>
<div class="site-workspace forum-workspace">
    <p class="text-body-secondary mb-1"><?= e($website['name']) ?></p>
    <h1>Owner reports</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Review reports saved by the owners of this website.</p>

    <nav aria-label="Report status">
        <a class="site-link" href="<?= e($queuePath) ?>"<?= !$resolved ? ' aria-current="page"' : '' ?>>Open reports</a>
        <a class="site-link" href="<?= e($queuePath) ?>?state=resolved"<?= $resolved ? ' aria-current="page"' : '' ?>>Resolved reports</a>
    </nav>

    <?php if ($reports === []): ?>
        <div class="card card-body bg-body-tertiary">
            <h2 class="h5"><?= $before !== null ? 'No older reports' : ($resolved ? 'No resolved reports' : 'No open reports') ?></h2>
            <?php if (!$resolved && $before === null): ?><p class="mb-0">Open a thread and choose Report thread to record an issue.</p><?php endif; ?>
        </div>
    <?php else: ?>
        <ul class="list-unstyled d-grid gap-3">
            <?php foreach ($reports as $item): ?>
                <li class="card card-body d-grid gap-2">
                    <h2 class="h5 mb-0"><?= e($item['thread_title']) ?></h2>
                    <p class="forum-description mb-0"><?= e($item['reason']) ?></p>
                    <div><a class="site-link" href="<?= e($queuePath) ?>/<?= (int) $item['id'] ?>" aria-label="Review report for <?= e($item['thread_title']) ?>">Review report</a></div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <nav aria-label="Report pages and forum links">
        <?php if ($before !== null): ?><a class="site-link" href="<?= e($filterPath) ?>">Newest reports</a><?php endif; ?>
        <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($filterPath . '&before=' . (int) $nextBefore) ?>">Older reports</a><?php endif; ?>
        <a class="site-link" href="<?= e($forumPath) ?>/threads">All threads</a>
        <a class="site-link" href="<?= e($forumPath) ?>">Forum categories</a>
    </nav>
</div>

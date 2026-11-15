<?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$listPath = $forumPath . '/threads' . ($category === null ? '' : '?category=' . (int) $category['id']);
?>
<div class="site-workspace forum-workspace">
    <p class="text-body-secondary mb-1"><?= e($website['name']) ?></p>
    <h1><?= $category === null ? 'All threads' : e($category['name']) ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <p class="mb-0"><?php if ($category !== null && $category['archived']): ?>This category is archived. Existing threads can still be read.<?php else: ?>Threads in this workspace are private.<?php endif; ?></p>
        <div class="d-flex flex-wrap gap-2">
            <a class="site-link" href="<?= e($forumPath) ?>">Categories</a>
            <?php if ($category !== null): ?>
                <a class="site-link" href="<?= e($forumPath) ?>/threads">All threads</a>
                <?php if (!$category['archived']): ?><a class="site-link" href="<?= e($forumPath) ?>/categories/<?= (int) $category['id'] ?>/threads/new">Start a thread</a><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($threads === []): ?>
        <section class="card card-body bg-body-tertiary">
            <h2 class="h5"><?= $before === null ? 'No threads yet' : 'No older threads' ?></h2>
            <?php if ($before === null && $category === null): ?><p class="mb-0">Open an active category to start a discussion.</p><?php endif; ?>
        </section>
    <?php else: ?>
        <ul class="list-unstyled d-grid gap-3">
            <?php foreach ($threads as $entry): ?>
                <li class="card card-body">
                    <h2 class="h5"><a class="site-link" href="<?= e($forumPath) ?>/threads/<?= (int) $entry['id'] ?>"><?= e($entry['title']) ?></a></h2>
                    <p class="mb-0"><?= e($entry['category']['name']) ?><?php if ($entry['category']['archived']): ?> <span class="badge text-bg-secondary">Archived category</span><?php endif; ?><?php if ($entry['locked']): ?> <span class="badge text-bg-secondary">Locked</span><?php endif; ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav aria-label="Thread pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($listPath) ?>">Newest threads</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($listPath . ($category === null ? '?' : '&') . 'before=' . (int) $nextBefore) ?>">Older threads</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

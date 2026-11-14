<?php $forumPath = '/services/' . (int) $service['id'] . '/forum'; ?>
<div class="site-workspace forum-workspace">
    <p class="text-body-secondary mb-1"><?= e($website['name']) ?></p>
    <h1>Forum</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h4 mb-1">Categories</h2>
            <p class="mb-0">Organize discussion topics. Categories saved here are private.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="site-link" href="<?= e($forumPath) ?>/threads">All threads</a>
            <a class="site-link" href="<?= e($forumPath) ?>/reports">Owner reports</a>
            <a class="site-link" href="<?= e($forumPath) ?>/categories/new">Add category</a>
        </div>
    </div>

    <?php if ($categories === []): ?>
        <div class="card card-body bg-body-tertiary">
            <?php if ($before === null): ?>
                <h3 class="h5">No categories yet</h3>
                <p class="mb-0">Start with a topic people may want to discuss, such as Introductions or General questions.</p>
            <?php else: ?>
                <h3 class="h5 mb-0">No older categories</h3>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <ul class="list-unstyled d-grid gap-3">
            <?php foreach ($categories as $entry): ?>
                <li class="card card-body d-flex flex-column gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h3 class="h5 mb-0"><?= e($entry['name']) ?></h3>
                        <?php if ($entry['archived']): ?><span class="badge text-bg-secondary">Archived</span><?php endif; ?>
                    </div>
                    <?php if ($entry['description'] !== ''): ?>
                        <p class="forum-description mb-0"><?= e($entry['description']) ?></p>
                    <?php endif; ?>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="site-link" href="<?= e($forumPath) ?>/threads?category=<?= (int) $entry['id'] ?>" aria-label="View threads in <?= e($entry['name']) ?>">View threads</a>
                        <a class="site-link" href="<?= e($forumPath) ?>/categories/<?= (int) $entry['id'] ?>" aria-label="Edit category: <?= e($entry['name']) ?>">Edit category</a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav aria-label="Category pages">
            <?php if ($before !== null): ?><a class="site-link" href="<?= e($forumPath) ?>">Newest categories</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($forumPath) ?>?before=<?= (int) $nextBefore ?>">Older categories</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>

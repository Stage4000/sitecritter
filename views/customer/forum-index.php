<?php $forumPath = '/services/' . (int) $service['id'] . '/forum'; ?>
<div class="site-workspace forum-workspace"<?= isset($forumAccent) ? ' style="--accent:' . e($forumAccent) . '"' : '' ?>>
    <p class="text-body-secondary mb-1"><?= e($website['name']) ?></p>
    <h1>Forum</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h2 class="h4 mb-1">Categories</h2>
            <p class="mb-0">Organize discussion topics. Categories saved here are private.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="site-link" href="<?= e($forumPath) ?>/appearance-preview">Preview appearance</a>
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
        <ul class="forum-categories">
            <?php foreach ($categories as $entry): ?>
                <?= (new \App\Services\ForumCategoryRenderer())->render((int) $service['id'], $entry) ?>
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

<?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$categoryPath = $forumPath . '/categories/' . ($category === null ? 'new' : (int) $category['id']);
?>
<div class="site-workspace forum-workspace">
    <p class="text-body-secondary mb-1"><?= e($website['name']) ?></p>
    <h1><?= $category === null ? 'Add category' : 'Edit category' ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>

    <?php if ($notice !== ''): ?>
        <div class="alert alert-warning" role="alert">
            <p class="mb-0"><?= e($notice) ?></p>
            <?php if ($reloadRequired): ?>
                <a class="site-link mt-2" href="<?= e($categoryPath) ?>" target="_blank" rel="noopener">Open a fresh copy in a new tab</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($category !== null && $category['archived']): ?>
        <p><strong>Archived.</strong> You can still edit or restore this category.</p>
    <?php endif; ?>

    <form method="post" action="<?= e($categoryPath) ?>" class="card card-body d-grid gap-3 mb-4">
        <?= csrf_input() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($category !== null): ?><input type="hidden" name="revision" value="<?= e($revision) ?>"><?php endif; ?>
        <div>
            <label class="form-label fw-semibold" for="forum-category-name">Category name</label>
            <input class="form-control" type="text" id="forum-category-name" name="name" required maxlength="80" value="<?= e($values['name']) ?>">
        </div>
        <div>
            <label class="form-label fw-semibold" for="forum-category-description">Description (optional)</label>
            <textarea class="form-control" id="forum-category-description" name="description" rows="4" maxlength="400" aria-describedby="forum-category-description-help"><?= e($values['description']) ?></textarea>
            <div class="form-text" id="forum-category-description-help">Explain what belongs in this category. Use up to 400 characters.</div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button class="btn btn-primary" type="submit"<?= $reloadRequired ? ' disabled' : '' ?>>Save category</button>
            <a class="site-link" href="<?= e($forumPath) ?>">Back to categories</a>
        </div>
    </form>

    <?php if ($category !== null && $notice === ''): ?>
        <section class="card card-body" aria-labelledby="forum-category-status">
            <h2 class="h5" id="forum-category-status">Category status</h2>
            <?php if ($category['archived']): ?>
                <p>Restore this category to include it in your active topics.</p>
            <?php else: ?>
                <p>Archive this category when it is no longer needed. Its name and description stay saved.</p>
            <?php endif; ?>
            <form method="post" action="<?= e($categoryPath) ?>">
                <?= csrf_input() ?>
                <input type="hidden" name="revision" value="<?= (int) $category['revision'] ?>">
                <input type="hidden" name="action" value="<?= $category['archived'] ? 'restore' : 'archive' ?>">
                <button class="btn btn-outline-secondary" type="submit"><?= $category['archived'] ? 'Restore category' : 'Archive category' ?></button>
            </form>
        </section>
    <?php endif; ?>
</div>

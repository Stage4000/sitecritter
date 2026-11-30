<?php
$servicePath = '/services/' . (int) $service['id'];
$layoutPath = $servicePath . '/builder/blog-layout';
$previewArticle = $articles[0] ?? null;
?>
<section class="site-workspace" data-workspace-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>">
    <p class="text-secondary mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Blog layout</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p>Choose how saved articles look in private previews.</p>

    <?php if ($notice !== ''): ?>
        <div class="alert alert-warning" role="alert">
            <p class="mb-2"><?= e($notice) ?></p>
            <?php if ($savePaused): ?><a href="<?= e($layoutPath) ?>">Open saved layout</a><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!$savePaused): ?>
        <form method="post" action="<?= e($layoutPath) ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="revision" value="<?= e((string) $blogLayout['revision']) ?>">
    <?php endif; ?>
        <fieldset class="mb-3"<?= $savePaused ? ' disabled' : '' ?>>
            <legend class="h5 mb-3">Article style</legend>
            <label class="d-flex gap-3 align-items-start border rounded p-3 mb-2">
                <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="layout" value="reading"<?= $blogLayout['layout'] === 'reading' ? ' checked' : '' ?>>
                <span><strong class="d-block">Reading</strong>Keep the headline, photo and story in a single column.</span>
            </label>
            <label class="d-flex gap-3 align-items-start border rounded p-3 mb-3">
                <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="layout" value="feature"<?= $blogLayout['layout'] === 'feature' ? ' checked' : '' ?>>
                <span><strong class="d-block">Photo feature</strong>Place the photo beside the headline on wider screens.</span>
            </label>
            <label class="d-flex gap-3 align-items-center py-2">
                <input class="form-check-input m-0 flex-shrink-0" type="checkbox" name="show_details" value="1"<?= $blogLayout['showDetails'] ? ' checked' : '' ?>>
                Show author and topic
            </label>
        </fieldset>
    <?php if (!$savePaused): ?>
            <button class="btn btn-primary" type="submit" style="min-height:44px">Save layout</button>
        </form>
    <?php endif; ?>

    <div class="border-top mt-4 pt-3">
        <h2 class="h5">Preview with saved articles</h2>
        <a class="site-link" href="<?= e($layoutPath . '/preview') ?>">Preview article list</a>
        <?php if ($previewArticle !== null): ?>
            <p>The preview uses your saved layout and the latest saved version of this draft.</p>
            <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $previewArticle['id'] . '/preview') ?>">Preview <?= e((string) $previewArticle['title']) ?></a>
            <?php if ($previewArticle['category'] !== ''): ?>
                <a class="site-link" href="<?= e($layoutPath . '/preview?topic=' . rawurlencode($previewArticle['category'])) ?>">Preview topic archive</a>
            <?php endif; ?>
        <?php else: ?>
            <p>Save an article draft to see how this layout looks with your content.</p>
            <a class="site-link" href="<?= e($servicePath . '/articles/new') ?>">Write an article</a>
        <?php endif; ?>
    </div>
</section>

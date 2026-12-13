<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'support/draft' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$editor, $field, $name, $pageId, $serviceId] = $scope('editor', 'field', 'name', 'pageId', 'serviceId');
}
?><section class="container py-4">
    <h1 class="h3"><?= e($editor['title']) ?> – Builder draft</h1>
    <p>Edit the existing page text only. This does not publish the site or change its address, homepage, forms, access, or other settings.</p>
    <?php if ($editor['fields'] === []): ?>
        <p>This page has no supported text fields.</p>
    <?php else: ?>
        <form method="post" action="/support/services/<?= e((string) $serviceId) ?>/pages/<?= e((string) $pageId) ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="revision_id" value="<?= e((string) $editor['revision']) ?>">
            <?php foreach ($editor['fields'] as $name => $field): ?>
                <div class="mb-3">
                    <label class="form-label" for="support-<?= e($name) ?>"><?= e($field['label']) ?></label>
                    <textarea class="form-control" id="support-<?= e($name) ?>" name="text[<?= e($name) ?>]" maxlength="<?= e((string) $field['limit']) ?>" rows="<?= $field['limit'] > 600 ? '4' : '2' ?>"><?= e($field['value']) ?></textarea>
                </div>
            <?php endforeach; ?>
            <button type="submit" class="btn btn-primary">Save draft</button>
        </form>
    <?php endif; ?>
    <a class="btn btn-outline-secondary mt-3" href="/support/services/<?= e((string) $serviceId) ?>">Back to site management</a>
</section>

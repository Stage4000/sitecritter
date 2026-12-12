<?php
// These routes pass a data bag; only the declared fields enter the view.
if (isset($workspaceFields)) {
    $notice = $workspaceFields['notice'] ?? null;
    $serviceId = $workspaceFields['serviceId'] ?? null;
    $destination = $workspaceFields['destination'] ?? null;
}
?>
<div class="site-workspace">
    <h1>Open an article source</h1>
    <p role="alert"><?= e($notice) ?> Nothing was saved or published.</p>
    <p><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $serviceId ?>/articles">Back to saved drafts</a></p>
    <?php require __DIR__ . '/partials/article-source-import-form.php'; ?>
</div>

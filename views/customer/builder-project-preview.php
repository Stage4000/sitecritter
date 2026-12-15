<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-project-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$previewError, $report, $saveBlocked, $saveReceipt, $serviceId] = $scope('previewError', 'report', 'saveBlocked', 'saveReceipt', 'serviceId');
    [$target, $title, $checkOnly, $fileMatch, $maxUpload, $saveConflict] = $scope('target', 'title', 'checkOnly', 'fileMatch', 'maxUpload', 'saveConflict');
}
$title = 'Preview a SiteCritter project';
$builderUrl = '/services/' . (int) $serviceId . '/builder';
require __DIR__ . '/partials/builder-project-style.php';
?>
<div class="container site-workspace project-check">
    <a class="project-back" href="<?= e($builderUrl) ?>">
        <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="m9 4-6 6 6 6M3 10h14"/>
        </svg>
        Back to Builder
    </a>
    <?php if (isset($saveConflict)): ?>
        <section class="project-pane" aria-labelledby="project-retry">
            <h1 class="h3" id="project-retry">Check the project again</h1>
            <p role="alert"><?= e($saveConflict) ?></p>
            <a class="btn btn-primary" href="<?= e($builderUrl) ?>/project-preview">Return to project check</a>
        </section>
    <?php else: ?>
    <header class="project-heading">
        <div>
            <p class="project-label">Builder · Project transfer</p>
            <h1><?= e($title) ?></h1>
            <p class="mb-0">Destination <strong><?= e($target['name']) ?></strong></p>
        </div>
        <img src="/assets/scenes/sitecritter-media-scene-v1-640.webp" alt="" width="640" height="427" decoding="async">
    </header>

    <?php if ($previewError !== null): ?>
        <p class="alert alert-danger" role="alert"><?= e($previewError) ?></p>
    <?php endif; ?>
    <?php if (!$target['available']): ?>
        <section class="project-pane" aria-labelledby="project-occupied">
            <h2 class="h5" id="project-occupied">Start with an empty website</h2>
            <p>This website is not an empty, unpublished Builder target. Its existing content remains untouched.</p>
            <p>Choose a fresh site with no saved pages or business records. Open Builder and select “Preview a SiteCritter project”.</p>
            <a class="btn btn-primary" href="/dashboard#websites">Choose another website</a>
        </section>
    <?php else: ?>
        <?php if ($report !== null): ?>
            <div class="project-grid">
                <section class="project-pane" aria-labelledby="project-check-title">
                    <p class="project-label">Review</p>
                    <h2 class="h4" id="project-check-title">Project checked</h2>
                    <p role="status">Nothing was imported or published.</p>
                    <dl class="project-totals">
                        <div><dt>Editable pages</dt><dd><?= (int) $report['pages'] ?></dd></div>
                        <div><dt>Image files</dt><dd><?= (int) $report['images'] ?></dd></div>
                    </dl>
                    <h3 class="h6">Omissions reported by the package</h3>
                    <dl class="project-omissions">
                        <div><dt>Protected pages</dt><dd><?= (int) $report['protected'] ?></dd></div>
                        <div><dt>Unavailable images</dt><dd><?= (int) $report['unavailable'] ?></dd></div>
                        <div><dt>Unresolved links</dt><dd><?= (int) $report['links'] ?></dd></div>
                    </dl>
                    <?php if ($report['links'] || $report['unavailable']): ?>
                        <p class="project-note">Check the original site for missing images or links before you publish.</p>
                    <?php endif; ?>
                </section>
                <?php if ($saveReceipt !== null): ?>
                    <form class="project-pane project-upload" method="post" action="<?= e($builderUrl) ?>/project-draft"
                          enctype="multipart/form-data" data-project-match="<?= e($fileMatch) ?>">
                        <?= csrf_input() ?><input name="receipt" type="hidden" value="<?= e($saveReceipt) ?>">
                        <p class="project-label">Confirm</p>
                        <h2 class="h4">Save checked drafts</h2>
                        <p>Choose the same file again within five minutes. Checking another file for this website replaces this confirmation.</p>
                        <label class="form-label" for="builder-project-save-file">Confirm the same project file</label>
                        <input class="form-control" type="file" name="project" id="builder-project-save-file"
                               aria-describedby="project-save-feedback" accept=".sitecritter,application/zip" required>
                        <p class="project-feedback" id="project-save-feedback" role="status" aria-atomic="true"></p>
                        <button type="submit" class="btn btn-primary">Save project draft</button>
                        <p class="project-note">Only drafts are saved. Your settings stay the same. You decide when to publish.</p>
                    </form>
                <?php elseif ($saveBlocked !== null): ?>
                    <section class="project-pane" aria-labelledby="project-blocked">
                        <p class="project-label">Next step</p>
                        <h2 class="h4" id="project-blocked">Keep the original file</h2>
                        <p class="alert alert-warning" role="status"><strong>Not eligible to save.</strong> <?= e($saveBlocked) ?></p>
                        <a class="project-link" href="<?= e($builderUrl) ?>">Open this website in Builder</a>
                    </section>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="project-grid">
            <form class="project-pane project-upload" method="post" action="<?= e($builderUrl) ?>/project-preview" enctype="multipart/form-data">
                <?= csrf_input() ?><input type="hidden" name="target" value="<?= e($target['fingerprint']) ?>">
                <p class="project-label">File check</p>
                <h2 class="h4"><?= $report !== null ? 'Check another file' : 'Choose your project' ?></h2>
                <?php if ($checkOnly): ?>
                    <p><strong>Preview only.</strong> You can review this package. Saving project drafts is unavailable on this site.</p>
                <?php elseif ($saveReceipt !== null): ?>
                    <p>Checking a new file cancels the current confirmation, even if the new file fails its checks.</p>
                <?php else: ?>
                    <p>Check what will transfer before you save. This step won’t create pages, change your settings or publish your site.</p>
                <?php endif; ?>
                <label class="form-label" for="builder-project-preview-file">SiteCritter project file</label>
                <input type="file" class="form-control" name="project" id="builder-project-preview-file" accept=".sitecritter,application/zip"
                       required aria-describedby="builder-project-preview-help project-file-feedback">
                <p class="project-feedback" id="project-file-feedback" role="status" aria-atomic="true"></p>
                <p class="project-limit" id="builder-project-preview-help">Up to 16 MiB of contents, 32 pages and 64 images.</p>
                <button type="submit" class="btn btn-primary">Check project</button>
            </form>
            <section class="project-pane project-formats" aria-labelledby="builder-project-file-types">
                <h2 class="h5" id="builder-project-file-types">Choose the right import</h2>
                <ul>
                    <li><strong>Editable .sitecritter package</strong><br>Use this check for an editable project exported from SiteCritter.</li>
                    <li><strong>HTML ZIP:</strong> If it contains index.html or index.htm at its root or inside one common export folder,
                        look for <a href="<?= e($builderUrl) ?>#builder-tools">Site import in Builder’s site tools</a> on a site that supports HTML imports.</li>
                    <li><strong>Site.pro Backup/Restore archive:</strong> This is not an HTML export.
                        Request an HTML export or ask SiteCritter support about migration.</li>
                </ul>
            </section>
        </div>
        <details class="project-pane project-limits">
            <summary>What can I save after a check?</summary>
            <p>A package can pass the file check and still be too large to save. Draft Save supports a homepage and one additional page,
                up to two distinct images, and 4 MiB of page and image content. It does not copy site settings.</p>
            <p>Before saving, SiteCritter verifies that the generated website fits the separate 6 MiB release limit. This check does not publish anything.</p>
        </details>
        <?php require __DIR__ . '/partials/builder-project-match.php'; ?>
    <?php endif; ?>
    <?php endif; ?>
</div>

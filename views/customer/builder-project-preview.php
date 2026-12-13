<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-project-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$previewError, $report, $saveBlocked, $saveReceipt, $serviceId] = $scope('previewError', 'report', 'saveBlocked', 'saveReceipt', 'serviceId');
    [$target, $title] = $scope('target', 'title');
}
?><?php $title = 'Preview a SiteCritter project'; ?>
<div class="container py-4 site-workspace">
    <p><a href="/services/<?= (int) $serviceId ?>/builder">Back to Builder</a></p>
    <h1 class="h3">Preview a SiteCritter project</h1>
    <p>Target: <strong><?= e($target['name']) ?></strong></p>
    <p>Check an editable .sitecritter package for a fresh Builder website. This step does not save drafts, change settings, or publish anything.</p>
    <section aria-labelledby="builder-project-file-types" class="mb-3 text-break">
        <h2 class="h6" id="builder-project-file-types">Choose the right import</h2>
        <ul class="mb-0">
            <li><strong>Editable .sitecritter package:</strong> check it on this page.</li>
            <li><strong>HTML ZIP:</strong> if it contains index.html or index.htm at its root or inside one common export folder,
                use Site import in the Builder's site tools instead.</li>
            <li><strong>Site.pro Backup/Restore archive:</strong> this is not an HTML export.
                Use an HTML export if you have one, or ask SiteCritter support about migration.</li>
        </ul>
    </section>
    <?php if ($previewError !== null): ?><p class="alert alert-danger" role="alert"><?= e($previewError) ?></p><?php endif; ?>
    <?php if ($report !== null): ?>
        <section class="card mb-3" aria-labelledby="project-check-title">
            <div class="card-body">
                <h2 class="h5" id="project-check-title">Project checked</h2>
                <p role="status">Nothing was imported or published.</p>
                <dl>
                    <dt>Editable pages</dt><dd><?= (int) $report['pages'] ?></dd>
                    <dt>Image files</dt><dd><?= (int) $report['images'] ?></dd>
                </dl>
                <h3 class="h6">Omissions reported by the package</h3>
                <dl class="mb-0">
                    <dt>Protected pages</dt><dd><?= (int) $report['protected'] ?></dd>
                    <dt>Unavailable images</dt><dd><?= (int) $report['unavailable'] ?></dd>
                    <dt>Unresolved links</dt><dd><?= (int) $report['links'] ?></dd>
                </dl>
            </div>
        </section>
        <?php if ($saveBlocked !== null): ?>
            <p class="alert alert-warning" role="status"><strong>Not eligible to save.</strong> <?= e($saveBlocked) ?></p>
        <?php endif; ?>
        <?php if ($saveReceipt !== null): ?>
            <form method="post" action="/services/<?= (int)$serviceId ?>/builder/project-draft" enctype="multipart/form-data" class="border rounded p-3 mb-4">
                <?= csrf_input() ?><input name="receipt" type="hidden" value="<?= e($saveReceipt) ?>">
                <h2 class="h5">Save checked drafts</h2>
                <p>Choose the same file again within five minutes. Checking another file for this website replaces this confirmation. Draft Save supports a homepage and one additional page, up to two distinct images, and 4 MiB of page and image members. It does not copy site settings.</p>
                <p>Save verifies the actual generated release against its separate 6 MiB limit before recording the draft. This check does not publish anything.</p>
                <label class="form-label" for="builder-project-save-file">Confirm the same project file</label>
                <input class="form-control mb-3" type="file" name="project" id="builder-project-save-file" accept=".sitecritter,application/zip" required>
                <button type="submit" class="btn btn-primary" style="min-height:44px">Save project draft</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($target['available']): ?>
    <form method="post" action="/services/<?= (int) $serviceId ?>/builder/project-preview" enctype="multipart/form-data">
        <?= csrf_input() ?><input type="hidden" name="target" value="<?= e($target['fingerprint']) ?>">
        <div class="mb-3">
            <label class="form-label" for="builder-project-preview-file">SiteCritter project file</label>
            <input type="file" class="form-control" name="project" id="builder-project-preview-file" accept=".sitecritter,application/zip" required aria-describedby="builder-project-preview-help">
            <div class="form-text" id="builder-project-preview-help">Physical archive validation checks up to 16 MiB of project contents, 32 pages and 64 images. Passing that check does not mean a package fits the separate draft or release limits.</div>
        </div>
        <button type="submit" class="btn btn-primary" style="min-height:44px">Check project</button>
    </form>
    <?php else: ?>
        <p>This website is not an empty, unpublished Builder target. Its existing content remains untouched.</p>
    <?php endif; ?>
</div>

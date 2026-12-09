<?php $title = 'Preview a SiteCritter project'; ?>
<div class="container py-4 site-workspace">
    <p><a href="/services/<?= (int) $serviceId ?>/builder">Back to Builder</a></p>
    <h1 class="h3">Preview a SiteCritter project</h1>
    <p>Target: <strong><?= e($target['name']) ?></strong></p>
    <p>Check an editable .sitecritter package for a fresh Builder website. This step does not save drafts, change settings, or publish anything.</p>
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
    <?php endif; ?>
    <?php if ($target['available']): ?>
    <form method="post" action="/services/<?= (int) $serviceId ?>/builder/project-preview" enctype="multipart/form-data">
        <?= csrf_input() ?><input type="hidden" name="target" value="<?= e($target['fingerprint']) ?>">
        <div class="mb-3">
            <label class="form-label" for="builder-project-preview-file">SiteCritter project file</label>
            <input type="file" class="form-control" name="project" id="builder-project-preview-file" accept=".sitecritter,application/zip" required aria-describedby="builder-project-preview-help">
            <div class="form-text" id="builder-project-preview-help">Use a .sitecritter package with up to 16 MiB of project content. A published HTML export is not a SiteCritter project.</div>
        </div>
        <button type="submit" class="btn btn-primary" style="min-height:44px">Check project</button>
    </form>
    <?php else: ?>
        <p>This website is not an empty, unpublished Builder target. Its existing content remains untouched.</p>
    <?php endif; ?>
</div>

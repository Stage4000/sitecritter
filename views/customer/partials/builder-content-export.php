<?php declare(strict_types=1); ?>
<section class="card table-card my-3" id="builder-content-download" aria-labelledby="builder-content-download-title">
    <div class="card-body">
        <h2 class="h5" id="builder-content-download-title">Keep a copy of your saved content</h2>
        <p>Download saved page content, block styles and site settings as JSON. Unsaved edits are not included.</p>
        <p>This is not a website backup. Images and other files, published HTML, databases, submissions and revision history are not included. Access rules are not included. Keep this private download secure; it can contain content from restricted pages.</p>
        <p>This file cannot currently be restored or imported as a complete website. Up to 100 pages and 6 MiB can be downloaded.</p>
        <?php if (empty($builder_content_export_allowed)): ?>
            <p class="mb-0">The customer must sign in directly to download saved content.</p>
        <?php else: ?>
            <a class="btn btn-outline-primary" style="min-height:44px;display:inline-flex;align-items:center;white-space:normal" href="/services/<?= (int) $service['id'] ?>/builder/content-export">Download saved content (JSON)</a>
        <?php endif; ?>
        <?php if (!empty($builder_project_export_allowed)): ?>
            <form class="border-top mt-3 pt-3" method="post" action="/services/<?= (int) $service['id'] ?>/builder/project-download">
                <?= csrf_input() ?>
                <h3 class="h6">Copy drafts to a fresh SiteCritter Builder</h3>
                <p>The editable .sitecritter package includes supported drafts and their images. It omits protected pages and is not published HTML or a full backup.</p>
                <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Download SiteCritter project</button>
            </form>
        <?php endif; ?>
    </div>
</section>

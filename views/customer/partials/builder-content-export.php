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
            <?php if (!empty($website['checked_release_binding']) && ($website['publish_status'] ?? null) === 'published'): ?>
                <hr>
                <h3 class="h6">Keep a copy of your published pages</h3>
                <p>Download the selected release as HTML and bundled assets for a static web host. This is not an editable Builder backup or import file. This ZIP does not include drafts, databases, customer records, redirect settings, or interactive services. A release with forms, embeds or unbundled resources cannot be downloaded as a static website.</p>
                <a class="btn btn-outline-primary" style="min-height:44px;display:inline-flex;align-items:center;white-space:normal" href="/services/<?= (int) $service['id'] ?>/builder/published-zip">Download published website (ZIP)</a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

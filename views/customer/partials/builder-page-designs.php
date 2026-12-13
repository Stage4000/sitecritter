<?php
$designs = \App\Services\BuilderPageDesigns::directory();
$createPath = '/services/' . (int) $service['id'] . '/builder/pages/create';
?>
<details class="page-designs mb-4"<?= !$website['pages'] ? ' open' : '' ?>>
    <summary id="builder-designs">
        <span>One-page designs</span>
        <span class="design-count"><?= count($designs) ?> designs</span>
    </summary>
    <div class="design-body">
        <p>Preview a complete page with your site name. Edit the sample text, pictures and contact form before saving a new draft.</p>
        <div class="design-shelf">
            <?php foreach ($designs as $designKey => $design): ?>
                <?php $designPath = $createPath . '?design=' . rawurlencode($designKey); ?>
                <article data-page-design="<?= e($designKey) ?>">
                    <a class="design-preview" href="<?= e($designPath) ?>&amp;design_preview=1" target="_blank" rel="noopener"
                       aria-label="Preview <?= e($design['title']) ?> (new tab)">
                        <span class="design-still" aria-hidden="true" style="--still: url('/assets/builder-demos/start-<?= e($designKey) ?>.webp')"></span>
                        <span class="design-preview-label">
                            <svg width="17" height="17" fill="none" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                <path d="M1 10q9-14 18 0-9 14-18 0Z"/><circle cx="10" cy="10" r="3"/>
                            </svg>
                            Preview
                        </span>
                    </a>
                    <div class="design-content">
                        <span><?= e($design['label']) ?></span>
                        <h3><?= e($design['title']) ?></h3>
                        <p><?= e($design['description']) ?></p>
                        <a class="btn btn-outline-primary" data-use-design href="<?= e($designPath) ?>#builder-page-identity"
                           aria-label="Use design <?= e($design['title']) ?>">Use design</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</details>
<script>
    for (const link of document.querySelectorAll('[data-show-designs]')) {
        link.addEventListener('click', () => {
            document.querySelector('.page-designs').open = true;
        });
    }
</script>

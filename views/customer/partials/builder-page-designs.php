<?php
$designs = \App\Services\BuilderPageDesigns::directory(includeSections: true);
$sectionLabels = \App\Services\BuilderPageDesigns::SECTION_LABELS;
$createPath = '/services/' . (int) $service['id'] . '/builder/pages/create';
?>
<?php if ($directSiteVisit && !empty($website['pages'])): ?>
    <link rel="stylesheet" href="/assets/builder-inside-pages.css?v=1">
    <?php $insideDrawer = false; require __DIR__ . '/builder-inside-pages.php'; ?>
<?php endif; ?>
<details class="page-designs mb-4"<?= !$website['pages'] ? ' open' : '' ?>>
    <summary id="builder-designs">
        <span>One-page designs</span>
        <span class="design-count"><?= count($designs) ?> designs</span>
    </summary>
    <div class="design-body">
        <p>See your site name in each design. Every section is editable.</p>
        <div class="design-search" hidden>
            <label>
                <span class="visually-hidden">Search designs</span>
                <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                <input class="form-control" type="search" placeholder="Industry or goal" maxlength="120" autocomplete="off" aria-controls="builder-design-results">
            </label>
            <select class="form-select" aria-label="Includes section" aria-controls="builder-design-results">
                <option value="">Any section</option>
                <?php foreach ($sectionLabels as $type => $label): ?>
                    <option value="<?= e($type) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" data-clear-designs disabled>Clear filters</button>
        </div>
        <div class="design-picker" hidden>
            <div role="group" aria-label="Show designs">
                <button type="button" data-show="all" aria-pressed="true">All designs</button>
                <button type="button" data-show="photo" aria-pressed="false">Photography</button>
                <button type="button" data-show="illustration" aria-pressed="false">Illustrations</button>
                <button type="button" data-show="picks" aria-pressed="false" disabled>Shortlist <span>0</span></button>
            </div>
            <p role="status" class="small mb-0" aria-atomic="true"></p>
        </div>
        <div class="design-pair" hidden>
            <div class="design-pair-art" aria-hidden="true"><span></span><span></span></div>
            <div class="design-pair-info">
                <strong>Compare two designs</strong>
                <span>Check layouts on desktop and phone before you start.</span>
            </div>
            <button type="button" data-compare-designs aria-haspopup="dialog">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="8" height="16" rx="2"/><rect x="14" y="4" width="8" height="16" rx="2"/></svg>
                Compare designs
            </button>
        </div>
        <?php require __DIR__ . '/builder-design-fit.php'; ?>
        <div class="design-no-match" hidden>
            <strong>No designs match these filters.</strong>
            <p>Try a different section or search term. Your shortlist stays here.</p>
            <button type="button" data-show-all-designs>Show all designs</button>
        </div>
        <div class="design-shelf" id="builder-design-results">
            <?php foreach ($designs as $designKey => $design): ?>
                <?php $designPath = $createPath . '?design=' . rawurlencode($designKey); ?>
                <article data-page-design="<?= e($designKey) ?>" data-art="<?= e($design['art']) ?>"
                         data-terms="<?= e(\App\Services\BuilderPageDesigns::SEARCH_TERMS[$designKey] ?? '') ?>"
                         data-sections="<?= e(implode(' ', $design['sections'] ?? [])) ?>">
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
                        <div class="design-heading">
                            <span><?= e($design['label']) ?></span>
                            <button type="button" data-pick hidden aria-pressed="false" aria-label="Shortlist <?= e($design['title']) ?>" title="Shortlist this design">
                                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17l-6-4-6 4Z"/>
                                </svg>
                            </button>
                        </div>
                        <h3><?= e($design['title']) ?></h3>
                        <p><?= e($design['description']) ?></p>
                        <div class="design-actions">
                            <a class="btn btn-outline-primary" data-use-design href="<?= e($designPath) ?>#design"
                               aria-label="Use design <?= e($design['title']) ?>">Use design</a>
                            <button type="button" class="btn btn-primary" data-mix-design="card" hidden
                                    aria-label="Customize <?= e($design['title']) ?>" aria-haspopup="dialog">Customize</button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</details>
<?php require dirname(__DIR__, 2) . '/public/partials/design-layout.php'; ?>
<template id="builder-design-tools">
    <?php
        $compareDesigns = $designs;
        $compareInBuilder = true;
        require dirname(__DIR__, 2) . '/public/partials/design-comparison.php';
    ?>
    <script type="module" src="/assets/builder-design-picker.js?v=section-alignment-office-residency-composed-20261230"></script>
</template>
<script>
(() => {
    const gallery = document.querySelector('.page-designs');
    const tools = document.getElementById('builder-design-tools');
    for (const link of document.querySelectorAll('[data-show-designs]')) {
        link.addEventListener('click', () => { gallery.open = true; });
    }
    // On existing sites the gallery starts collapsed. Leave the comparison
    // markup, local assets and preview artwork idle until it first opens.
    function activate() {
        if (!gallery.open) return;
        gallery.removeEventListener('toggle', activate);
        tools.replaceWith(document.importNode(tools.content, true));
    }
    gallery.addEventListener('toggle', activate);
    activate();
})();
</script>

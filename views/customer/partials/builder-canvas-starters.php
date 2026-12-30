<?php
// The chooser only links to a single unsaved page. Whole-site replacement
// stays in the separate, reviewed workflow on the Builder overview.
$canvasDesigns = \App\Services\BuilderPageDesigns::directory(true);
$canvasSections = \App\Services\BuilderPageDesigns::SECTION_LABELS;
$canvasPageSets = array_filter((array) ($website['available_templates'] ?? []),
    static fn ($set) => !empty($set['page_options']));
$canvasNewPage = '/services/' . (int) $service['id'] . '/builder/pages/create';
?>
<template data-starter-dialog>
    <dialog class="canvas-starters" aria-labelledby="starter-heading">
        <header>
            <button type="button" class="studio-button" data-starter-back aria-label="Back to page designs" hidden>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
            </button>
            <div class="starter-identity">
                <h2 id="starter-heading">Choose a page design</h2>
                <select class="starter-select" data-starter-related aria-label="Preview another page in this design" hidden></select>
            </div>
            <button type="button" class="studio-button" data-starter-close aria-label="Close page designs">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <div class="starter-browse">
            <div class="starter-find">
                <label class="studio-field">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                    <input aria-label="Find a page design" type="search" placeholder="Search by business or page" maxlength="120" autocomplete="off">
                </label>
                <?php if ($canvasPageSets !== []): ?>
                    <div role="group" aria-label="Filter page designs">
                        <button type="button" data-filter="" aria-pressed="true">All</button>
                        <button type="button" data-filter="design" aria-pressed="false">One-page designs</button>
                        <button type="button" data-filter="set" aria-pressed="false">Page sets</button>
                    </div>
                <?php endif; ?>
            </div>
            <div class="starter-results-pane">
                <div class="starter-matches">
                    <select class="starter-select" data-starter-feature aria-label="Find one-page designs by section">
                        <option value="">Find by section</option>
                        <optgroup label="One-page designs with">
                            <?php foreach ($canvasSections as $canvasRole => $canvasLabel): ?>
                                <option value="<?= e($canvasRole) ?>"><?= e($canvasLabel) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                    <span role="status" data-starter-count></span>
                    <button class="studio-button" type="button" data-starter-clear hidden>Clear filters</button>
                </div>
                <div class="starter-covers">
                    <?php foreach ($canvasDesigns as $key => $design): ?>
                        <article data-kind="design">
                            <button type="button" data-starter-page="<?= e($canvasNewPage) ?>?design=<?= e($key) ?>"
                                    data-starter-sections="<?= e(implode(' ', $design['sections'] ?? [])) ?>"
                                    aria-label="Preview <?= e($design['title']) ?>">
                                <img alt="" loading="lazy" width="800" height="500" src="/assets/builder-demos/start-<?= e($key) ?>.webp">
                                <span class="starter-caption">
                                    <span><?= e($design['label']) ?></span>
                                    <strong><?= e($design['title']) ?></strong>
                                    <span><?= e($design['description']) ?></span>
                                </span>
                            </button>
                        </article>
                    <?php endforeach; ?>
                    <?php foreach ($canvasPageSets as $starter): ?>
                        <article data-kind="set">
                            <?php require __DIR__ . '/builder-starter-art.php'; ?>
                            <div class="starter-caption">
                                <span><?= e($starter['category']) ?></span>
                                <strong><?= e($starter['name']) ?></strong>
                                <div class="starter-options">
                                    <?php foreach ($starter['page_options'] as $option): ?>
                                        <button type="button" class="studio-button"
                                                data-starter-page="<?= e($canvasNewPage) ?>?template_page_id=<?= (int) $option['page_id'] ?>"
                                                data-starter-slug="<?= e($option['page_slug']) ?>"
                                                aria-label="Preview <?= e($option['page_title']) ?> from <?= e($starter['name']) ?>"><?= e($option['page_title']) ?></button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="starter-inspect" hidden>
            <div class="starter-controls">
                <div role="group" data-starter-paging aria-label="Browse matching pages">
                    <button class="studio-button" type="button" aria-label="Previous design" data-starter-step="-1">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 4-6 6 6 6"/></svg>
                    </button>
                    <span data-starter-position></span>
                    <button class="studio-button" type="button" aria-label="Next design" data-starter-step="1">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 4 6 6-6 6"/></svg>
                    </button>
                </div>
                <select class="starter-select" data-outline-jump aria-label="Jump to a block in the preview" hidden></select>
                <div role="group" aria-label="Design preview width">
                    <button type="button" class="studio-button" data-starter-width="fit" aria-pressed="true">Fit</button>
                    <button type="button" class="studio-button" data-starter-width="1200" aria-pressed="false" aria-label="Desktop" title="Desktop">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M12 17v4m-4 0h8"/></svg>
                    </button>
                    <button type="button" class="studio-button" data-starter-width="390" aria-pressed="false" aria-label="Phone" title="Phone">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 18h4"/></svg>
                    </button>
                </div>
            </div>
            <div class="visual-preview" data-starter-preview></div>
            <nav class="starter-outline" aria-label="Page outline" hidden>
                <h3>Page outline <span></span></h3>
                <ol></ol>
            </nav>
            <div class="starter-wait">
                <span role="status"></span>
                <button class="studio-button" type="button" hidden>Try again</button>
            </div>
        </div>
        <footer>
            <span id="starter-action-note" role="status"></span>
            <a class="studio-button" href="<?= e($canvasNewPage) ?>#design" rel="noopener" data-starter-blank>Start blank</a>
            <button type="button" class="studio-button" data-mix-design="canvas" aria-haspopup="dialog">Customize</button>
            <a class="studio-button studio-primary" rel="noopener" data-starter-use hidden>Use this design</a>
        </footer>
    </dialog>
</template>
<?php require dirname(__DIR__, 2) . '/public/partials/design-layout.php'; ?>

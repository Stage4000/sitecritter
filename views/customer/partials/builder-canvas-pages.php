<?php
use App\View\BuilderPageOutline;
use App\View\BuilderPageVersion;

$canvasPagesPath = '/services/' . (int) $service['id'] . '/builder/pages/';
$canvasCurrentId = (int) ($page['id'] ?? 0);
$canvasCurrentRevision = BuilderPageVersion::revision($page['current_revision_id'] ?? null);
?>
<section id="visual-pages" aria-labelledby="visual-pages-heading" hidden>
    <div class="visual-layer-head">
        <h3 id="visual-pages-heading">Site pages</h3>
        <button type="button" data-close-pages aria-label="Close pages" title="Close pages">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 6l12 12M6 18 18 6"/></svg>
        </button>
    </div>
    <div class="visual-new-actions">
        <button type="button" class="studio-button studio-primary" data-page-gallery aria-haspopup="dialog">
            <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <rect x="2" y="2" width="16" height="16" rx="3"/><path d="M2 8h16M9 8v10"/>
            </svg>
            New from design
        </button>
        <a class="studio-button" href="<?= e($canvasPagesPath) ?>create#design" rel="noopener" data-page-create>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
            Blank page
        </a>
        <?php if ($sectionLibraryAllowed): ?>
            <button type="button" data-site-header class="studio-button" aria-haspopup="dialog">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
                    <rect x="2" y="3" width="16" height="14" rx="2"/><path d="M2 9h16M6 6h2m4 0h2"/>
                </svg>
                Header &amp; menu
            </button>
            <button type="button" data-site-footer class="studio-button" aria-haspopup="dialog">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
                    <rect x="2" y="3" width="16" height="14" rx="2"/><path d="M2 11h16M6 14h2m4 0h2"/>
                </svg>
                Site footer
            </button>
            <button type="button" data-site-styles class="studio-button" aria-haspopup="dialog">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6">
                    <circle cx="7" cy="7" r="5"/><circle cx="13" cy="7" r="5"/><circle cx="10" cy="13" r="5"/>
                </svg>
                Site styles
            </button>
            <?php if ($canvasHasHistory): ?>
                <button type="button" data-history-open class="studio-button" aria-haspopup="dialog">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 4v6h6M3 10a9 9 0 1 1 1 7M12 7v5l3 2"/>
                    </svg>
                    Page history
                </button>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($sectionLibraryAllowed && !empty($website['pages'])): ?>
            <?php $insideDrawer = true; require __DIR__ . '/builder-inside-pages.php'; ?>
        <?php endif; ?>
    </div>
    <p id="visual-pages-note" role="status" hidden></p>
    <label class="studio-field">
        <span class="visually-hidden">Find a page</span>
        <input type="search" data-page-filter placeholder="Name, address or block type" maxlength="255" autocomplete="off">
    </label>
    <div class="page-match-count">
        <p data-page-count role="status"></p>
        <button type="button" data-page-clear hidden>Clear</button>
    </div>
    <p data-page-error role="alert" hidden>Preview couldn’t open. Try again or use the page name to edit.</p>
    <ul class="visual-page-list">
        <li>
            <button type="button" data-current-page aria-current="page" title="Edit page settings">
                <strong></strong><small></small><span>Editing</span>
            </button>
            <?php
            if ($sectionLibraryAllowed && $canvasCurrentId > 0 && $canvasCurrentRevision !== null
                && (int) ($website['id'] ?? 0) > 0 && (int) ($page['website_id'] ?? 0) === (int) $website['id']
                && BuilderPageOutline::fromPage($page)->canCopy()) {
                $copyPageId = $canvasCurrentId;
                $copyPageRevision = $canvasCurrentRevision;
                $copyPageLabel = 'Copy the last saved version of this page';
                require __DIR__ . '/builder-page-copy-link.php';
            }
            ?>
        </li>
        <?php foreach (($website['pages'] ?? []) as $canvasLink): ?>
            <?php
            $canvasLinkId = (int) ($canvasLink['id'] ?? 0);
            if ($canvasLinkId < 1 || $canvasLinkId === $canvasCurrentId) {
                continue;
            }
            $canvasOutline = BuilderPageOutline::fromPage($canvasLink);
            $canvasRevision = BuilderPageVersion::revision($canvasLink['current_revision_id'] ?? null);
            $canvasTypes = array_values(array_unique($canvasOutline->sections));
            $canvasLabels = array_map(static fn (string $key): string => BuilderPageOutline::SECTIONS[$key], $canvasTypes);
            $canvasSummary = match (true) {
                $canvasOutline->members => 'Members only',
                !$canvasOutline->readable => 'Outline unavailable',
                $canvasTypes === [] => 'No visible blocks',
                default => implode(' · ', $canvasLabels),
            };
            $canvasCanPreview = $canvasRevision !== null && $canvasOutline->canPreview()
                && (int) ($website['id'] ?? 0) > 0 && (int) ($canvasLink['website_id'] ?? 0) === (int) $website['id'];
            ?>
            <li data-page-types="<?= e(implode(' ', $canvasTypes)) ?>">
                <a href="<?= e($canvasPagesPath) . $canvasLinkId ?>#design" rel="noopener">
                    <strong><?= e((string) $canvasLink['title']) ?></strong>
                    <small><?= e((string) $canvasLink['slug']) ?></small>
                    <?php if (!empty($canvasLink['is_homepage'])): ?><span>Home</span><?php endif; ?>
                    <em><?= e($canvasSummary) ?></em>
                </a>
                <?php if ($canvasCanPreview && $canvasTypes !== []): ?>
                    <button type="button" data-peek-page="<?= $canvasLinkId ?>" data-revision="<?= $canvasRevision ?>"
                            data-positions="<?= e(implode(',', $canvasOutline->positions)) ?>"
                            aria-label="Preview saved page <?= e((string) $canvasLink['title']) ?>" aria-haspopup="dialog" title="Preview saved page">
                        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M2 12c3-5 6-7 10-7s7 2 10 7c-3 5-6 7-10 7s-7-2-10-7Z"/><circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                <?php endif; ?>
                <?php
                if ($sectionLibraryAllowed && $canvasCanPreview && $canvasOutline->canCopy()) {
                    $copyPageId = $canvasLinkId;
                    $copyPageRevision = $canvasRevision;
                    $copyPageLabel = 'Copy saved draft at ' . $canvasLink['slug'];
                    require __DIR__ . '/builder-page-copy-link.php';
                }
                ?>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<template data-page-peek>
    <dialog class="page-peek" aria-labelledby="peek-title">
        <header>
            <button type="button" class="studio-button" data-peek-close aria-label="Back to site pages" title="Back to site pages" autofocus>
                <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M19 12H5m7-7-7 7 7 7"/>
                </svg>
            </button>
            <div class="peek-name">
                <small>Saved draft · <bdi data-peek-path></bdi></small>
                <h2 id="peek-title" aria-live="polite"></h2>
            </div>
            <div class="peek-steps" role="group" aria-label="Matching saved pages">
                <button type="button" data-peek-prev aria-label="Previous saved page" title="Previous saved page">
                    <svg width="16" height="16" viewBox="0 0 16 16" stroke="currentColor" stroke-width="1.8" fill="none" aria-hidden="true"><path d="M10 3 5 8l5 5"/></svg>
                </button>
                <span data-peek-count></span>
                <button type="button" data-peek-next aria-label="Next saved page" title="Next saved page">
                    <svg width="16" height="16" viewBox="0 0 16 16" stroke="currentColor" stroke-width="1.8" fill="none" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
                </button>
            </div>
            <div role="group" aria-label="Saved draft width" class="peek-width">
                <?php foreach ([1200 => 'Desktop', 768 => 'Tablet', 390 => 'Phone'] as $size => $device): ?>
                    <button type="button" data-peek-size="<?= $size ?>" title="<?= $size ?> px"><?= e($device) ?></button>
                <?php endforeach; ?>
            </div>
        </header>
        <div class="peek-stage" tabindex="0" role="region" aria-label="Read-only saved page">
            <div class="peek-sheet"></div>
            <div class="peek-message">
                <p role="status"></p>
                <button type="button" data-peek-retry class="studio-button" hidden>Try again</button>
            </div>
        </div>
        <footer>
            <div class="peek-help">
                <strong data-peek-instructions hidden>Choose a block on the page or from the list.</strong>
                <span id="peek-hint">Preview only. Links and forms are off.</span>
            </div>
            <select data-peek-block aria-label="Choose a block to edit" hidden></select>
            <a class="studio-button studio-primary" data-peek-edit rel="noopener" aria-describedby="peek-hint" hidden>Edit page</a>
        </footer>
    </dialog>
</template>

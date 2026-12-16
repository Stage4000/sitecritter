<?php
$canvasPagesPath = '/services/' . (int) $service['id'] . '/builder/pages/';
$canvasCurrentId = (int) ($page['id'] ?? 0);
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
    </div>
    <p id="visual-pages-note" role="status" hidden></p>
    <label class="studio-field">
        <span class="visually-hidden">Find a page</span>
        <input type="search" data-page-filter placeholder="Search by name or address" maxlength="255" autocomplete="off">
    </label>
    <p data-page-count role="status"></p>
    <ul class="visual-page-list">
        <li>
            <button type="button" data-current-page aria-current="page" title="Edit page settings">
                <strong></strong><small></small><span>Editing</span>
            </button>
        </li>
        <?php foreach (($website['pages'] ?? []) as $canvasLink): ?>
            <?php
            $canvasLinkId = (int) ($canvasLink['id'] ?? 0);
            if ($canvasLinkId < 1 || $canvasLinkId === $canvasCurrentId) {
                continue;
            }
            ?>
            <li>
                <a href="<?= e($canvasPagesPath) . $canvasLinkId ?>#design" rel="noopener">
                    <strong><?= e((string) $canvasLink['title']) ?></strong>
                    <small><?= e((string) $canvasLink['slug']) ?></small>
                    <?php if (!empty($canvasLink['is_homepage'])): ?><span>Home</span><?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

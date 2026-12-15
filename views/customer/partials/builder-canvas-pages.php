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
    <a class="studio-button" href="<?= e($canvasPagesPath) ?>create#design" rel="noopener" data-page-create>
        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
        New page
    </a>
    <p id="visual-pages-note" role="status" hidden></p>
</section>

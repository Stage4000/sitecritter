<?php
/** @var int $copyPageId */
/** @var int $copyPageRevision */
/** @var string $copyPageLabel */
?>
<a data-copy-saved-page="<?= $copyPageId ?>" rel="noopener"
   href="<?= e($canvasPagesPath) ?>create?copy_page_id=<?= $copyPageId ?>&amp;copy_revision=<?= $copyPageRevision ?>#builder-copy"
   title="<?= e($copyPageLabel) ?>" aria-label="<?= e($copyPageLabel) ?>">
    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M5 16H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v1"/>
        <rect x="8" y="8" width="13" height="14" rx="2"/><path d="M11.5 15h6m-3-3v6"/>
    </svg>
    Copy
</a>

<dialog class="website-preview" data-page-review aria-labelledby="page-review-heading" aria-describedby="review-disclaimer">
    <header class="review-toolbar">
        <button type="button" data-review-back class="studio-button" aria-label="Back to editor" title="Back to editor">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m6 6-6-6 6-6"/></svg>
            <span>Back</span>
        </button>
        <h2 id="page-review-heading">Page preview<span data-review-title aria-hidden="true"></span></h2>
        <div role="group" aria-label="Preview width" class="wpv-devices">
            <?php foreach ([
                'fit' => ['Fit', 'M8 4H4v4m12-4h4v4M4 16v4h4m8 0h4v-4M4 12h16m-3-3 3 3-3 3M7 9l-3 3 3 3'],
                '1200' => ['Desktop', 'M3 4h18v13H3zM12 17v3m-4 0h8'],
                '768' => ['Tablet', 'M5 3h14v18H5zM11 18h2'],
                '390' => ['Phone', 'M7 3h10v18H7zM11 18h2'],
            ] as $size => [$name, $icon]): ?>
                <button type="button" data-website-size="<?= e((string) $size) ?>" data-review-size="<?= e((string) $size) ?>" aria-label="<?= e($name) ?>"
                        title="<?= e($name) ?><?= $size === 'fit' ? '' : ' · ' . (int) $size . ' px' ?>">
                    <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($icon) ?>"/></svg>
                    <span><?= e($name) ?></span>
                </button>
            <?php endforeach; ?>
            <?php require __DIR__ . '/builder-preview-switch.php'; ?>
        </div>
        <span data-review-width data-website-width aria-live="polite"></span>
    </header>
    <div class="review-stage wpv-stage">
        <div class="wpv-surfaces">
            <?php require __DIR__ . '/builder-preview-comparison.php'; ?>
            <div class="visual-preview wpv-viewport" aria-busy="true"></div>
            <div class="wpv-phone" aria-busy="true" hidden></div>
        </div>
        <div data-review-note hidden>
            <p data-review-state role="status"></p>
            <button type="button" class="studio-button" data-review-retry hidden>Try again</button>
        </div>
    </div>
    <footer class="visual-review-next">
        <div class="review-hint">
            <p id="review-disclaimer">Preview only. Links and forms are off.</p>
            <p data-website-note role="status"></p>
        </div>
        <div data-single-sections></div>
        <button type="button" data-website-pick aria-label="Edit a block" hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h18v6H3zM3 14h7v6H3zM13 20l1-3 6-6 2 2-6 6z"/></svg>
            Edit a block
        </button>
        <div class="wpv-pick" role="group" aria-label="Choose a block to edit" hidden>
            <button type="button" data-website-cancel-pick aria-label="Cancel block selection" title="Cancel block selection">
                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5 3 11l6 6m-6-6h11a6 6 0 0 1 6 6v2"/></svg>
                <span>Cancel</span>
            </button>
            <select data-website-block aria-label="Block to edit" aria-describedby="review-disclaimer"></select>
            <button type="button" data-website-resume aria-label="Edit block" hidden>Edit<span> block</span></button>
        </div>
        <button type="button" data-review-next aria-haspopup="dialog" hidden>
            <span>Review to publish</span>
            <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
        </button>
    </footer>
</dialog>

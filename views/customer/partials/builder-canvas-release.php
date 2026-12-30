<?php
    $domainMissing = ($website['checked_domain_missing'] ?? false) === true;
    $addressUnavailable = !$domainMissing && ($website['checked_preview_unavailable'] ?? false) === true;
?>
<dialog data-release-panel aria-labelledby="visual-release-heading">
    <header>
        <h2 id="visual-release-heading">Before you publish</h2>
        <button type="button" data-release-close aria-label="Back to editor" title="Back to editor" autofocus>
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
        </button>
    </header>
    <div class="visual-release-page">
        <div>
            <span data-release-state role="status" tabindex="-1"></span>
            <strong data-release-title></strong>
            <bdi data-release-path></bdi>
        </div>
        <img src="/assets/scenes/sitecritter-release-scene-v1-640.webp" width="640" height="427" alt="" loading="lazy">
    </div>
    <div class="visual-release-summary">
        <div>
            <strong data-release-blocks></strong>
            <span data-release-menu></span>
            <span data-sample-title hidden>Check the starter page title in Page settings.</span>
        </div>
        <button type="button" data-release-setup>Page settings</button>
    </div>
    <button type="button" class="visual-site-tour" data-release-long-text="<?= \App\Services\BuilderQualityPolicy::MAX_BLOCK_TOKEN_BYTES ?>" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M3 12h14a3 3 0 1 1 0 6h-6m3-3-3 3 3 3M3 18h3"/></svg>
        <span><strong></strong><small>Very long words can block publishing. Split or shorten the highlighted text.</small></span>
        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
    </button>
    <details data-release-omitted hidden>
        <summary></summary>
        <div></div>
    </details>
    <button type="button" data-sample-open="release" aria-haspopup="dialog" hidden>
        <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V4h13v4m-7-4v15H6m6-4 7-7 3 3-7 7-4 1z"/></svg>
        <span><strong>Personalize text</strong><small></small></span>
        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m9 5 7 7-7 7"/></svg>
    </button>
    <button type="button" data-release-links aria-haspopup="dialog" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a4.8 4.8 0 0 0 7 .2l3.3-3.3a4.7 4.7 0 0 0-6.6-6.6L11.8 5M14 11a4.8 4.8 0 0 0-7-.2l-3.3 3.3a4.7 4.7 0 0 0 6.6 6.6l1.9-1.9"/></svg>
        <span><strong>Review button links</strong><small></small></span>
        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
    </button>
    <button type="button" data-release-images aria-haspopup="dialog" hidden>
        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m4 18 4-4 3 3 5-6 5 5"/></svg>
        <span><strong>Review page images</strong><small></small></span>
        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
    </button>
    <p data-release-note id="visual-release-note" role="status"></p>
    <?php if ($sectionLibraryAllowed && !$addressUnavailable && !$domainMissing): ?>
        <button type="button" class="visual-site-tour" data-release-website aria-haspopup="dialog" hidden>
            <svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round">
                <path d="M21 12V4H3v16h9M3 9h18M13 13l8 3-3 1.5L16.5 21z"/><circle cx="6.5" cy="6.5" r=".5"/>
            </svg>
            <span><strong>Preview website</strong><small>Try the menu and links across saved pages</small></span>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m9 5 7 7-7 7"/></svg>
        </button>
        <?php require __DIR__ . '/builder-website-preview.php'; ?>
    <?php endif; ?>
    <footer>
        <button type="button" class="studio-button" data-release-preview>Preview page</button>
        <button type="button" class="studio-button studio-primary" data-release-action aria-describedby="visual-release-note"></button>
        <a class="studio-button studio-primary" data-release-review aria-describedby="visual-release-note"
           <?= $addressUnavailable ? 'data-check-address' : ($domainMissing ? 'data-check-domain' : '') ?> hidden>
            <?= $addressUnavailable || $domainMissing ? 'Check publishing' : 'Review website' ?>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
        </a>
    </footer>
</dialog>
<?php require __DIR__ . '/builder-canvas-button-links.php'; ?>
<?php require __DIR__ . '/builder-canvas-image-review.php'; ?>

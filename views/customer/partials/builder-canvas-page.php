<?php
// Moving an existing homepage requires the two-page confirmation in Builder.
$canvasHome = 'available';
foreach (($website['pages'] ?? []) as $canvasPage) {
    if (($canvasPage['slug'] ?? null) !== '/' && empty($canvasPage['is_homepage'])) {
        continue;
    }
    if ((int) ($canvasPage['id'] ?? 0) !== (int) ($page['id'] ?? 0)) {
        $canvasHome = 'other';
        break;
    }
    if (($canvasPage['slug'] ?? null) === '/' && !empty($canvasPage['is_homepage'])) {
        $canvasHome = 'current';
    }
}
?>
<section data-visual-page data-home="<?= e($canvasHome) ?>" aria-labelledby="visual-page-heading" hidden>
    <div class="visual-page-head">
        <button type="button" data-page-back aria-label="Back to block settings" title="Back to block settings">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m15 6-6 6 6 6"/></svg>
        </button>
        <h3 id="visual-page-heading">Page settings</h3>
    </div>
    <div class="visual-page-body">
        <div class="visual-page-group">
            <label class="studio-field">
                <span class="studio-label">Page title</span>
                <input type="text" data-page-field="title" required autocomplete="off">
            </label>
            <label class="studio-field">
                <span class="studio-label">Page address</span>
                <input type="text" data-page-field="slug" placeholder="/about" required autocomplete="off"
                       autocapitalize="none" spellcheck="false" aria-describedby="visual-address-help">
            </label>
            <p id="visual-address-help"></p>
            <?php if ($mode === 'create'): ?>
                <button type="button" data-address-suggestion hidden></button>
            <?php endif; ?>
            <label class="visual-page-switch">
                Set as homepage
                <input type="checkbox" data-page-field="is_homepage" aria-describedby="visual-address-help">
            </label>
            <label class="visual-page-switch">
                Show in site menu
                <input type="checkbox" data-page-field="hide_from_navigation" aria-describedby="visual-menu-help">
            </label>
            <p id="visual-menu-help" hidden></p>
        </div>
        <div class="visual-page-accent">
            <div class="visual-accent-head">
                <label for="visual-page-color">Accent color</label>
                <button type="button" data-accent-reset>
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4v6h6M3 10a9 9 0 1 1 2 8"/></svg>
                    Reset
                </button>
            </div>
            <div class="visual-accent-options" role="radiogroup" aria-label="Accent presets">
                <?php foreach ([
                    'Crimson' => '#b42339', 'Tangerine' => '#f68a42', 'Saffron' => '#f3bf47',
                    'Evergreen' => '#15705c', 'Cobalt' => '#2456d3', 'Violet' => '#7443ba',
                ] as $accentName => $accentValue): ?>
                    <button type="button" role="radio" aria-checked="false" tabindex="-1"
                            data-accent-choice="<?= e($accentValue) ?>" aria-label="<?= e($accentName) ?>"
                            title="<?= e($accentName . ' ' . strtoupper($accentValue)) ?>">
                        <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="visual-accent-controls">
                <div class="visual-accent-custom">
                    <input type="color" data-page-field="accent_color" id="visual-page-color" title="Pick a custom color">
                    <input type="text" data-page-hex aria-label="Hex color" aria-describedby="visual-color-help"
                           autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="#2456D3">
                </div>
                <div class="visual-accent-sample">
                    <span aria-hidden="true">Aa</span>
                    <span role="status" aria-label="Text contrast" data-accent-contrast>
                        <strong data-accent-ink></strong>
                        <span data-accent-ratio></span>
                    </span>
                </div>
            </div>
            <p id="visual-color-help" role="status"></p>
        </div>
        <details class="visual-page-search">
            <summary>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                Search listing
            </summary>
            <div class="visual-page-group">
                <label class="studio-field">
                    <span class="studio-label">Search title</span>
                    <input type="text" data-page-field="seo_title" autocomplete="off" aria-describedby="visual-search-help">
                </label>
                <p id="visual-search-help">Leave blank to use the page title.</p>
                <label class="studio-field">
                    <span class="studio-label">Search description</span>
                    <textarea data-page-field="seo_description" rows="3" autocomplete="off"
                              placeholder="<?= e(trim((string) ($website['theme']['default_seo_description'] ?? ''))) ?>"></textarea>
                </label>
                <label class="visual-page-switch">
                    Ask search engines to skip this page
                    <input type="checkbox" data-page-field="exclude_from_search" aria-describedby="visual-listing-help">
                </label>
                <p id="visual-listing-help">Search preferences apply after publishing. They don’t make the page private.</p>
                <figure class="visual-page-result" hidden>
                    <figcaption>Example listing</figcaption>
                    <span class="visual-result-site">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg>
                        <span><?= e((string) ($website['name'] ?? '')) ?> <bdi data-page-result-path></bdi></span>
                    </span>
                    <strong data-page-result-title></strong>
                    <span data-page-result-description></span>
                </figure>
            </div>
        </details>
        <button type="button" data-page-advanced>
            Open full page editor
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
        </button>
    </div>
</section>

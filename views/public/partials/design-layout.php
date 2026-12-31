<?php
// The picker receives built-in labels and layout IDs only. The actual blocks
// are resolved again by the server for every preview and new page.
$layoutDirectory = \App\Services\BuilderPageDesigns::directory();
$layoutTitles = array_map(static fn (array $item): string => $item['title'], $layoutDirectory);
$layoutIndustries = array_map(static fn (array $item): string => $item['label'], $layoutDirectory);
$layoutChoices = array_map(static fn (array $item): array => [
    'heading' => $item['heading'],
    'layout' => $item['style']['layout'],
], \App\Services\BuilderPageDesigns::choices());
?>
<style>
    .page-designs .design-actions { display: flex; gap: .4rem; flex-wrap: wrap; width: 100%; margin-top: auto; }
    .page-designs .design-actions > :is(a,button) {
        flex: 1 1 auto; width: auto; min-width: 0; min-height: 44px; padding-inline: .625rem;
        display: inline-flex; align-items: center; justify-content: center; overflow-wrap: anywhere;
    }
    .page-designs [data-mix-design][hidden], .kept-design [hidden],
    .gallery-controls:has([data-gallery-keep]:disabled) [data-mix-design],
    .builder-quick-preview footer:not(:has([data-edit-preview][href*="?design="]:not([hidden]))) [data-mix-design],
    .canvas-starters footer:not(:has([data-starter-use][href*="?design="]:not([hidden]))) [data-mix-design] {
        display: none !important;
    }
    .canvas-starters footer [data-mix-design] { margin-inline-start: auto; }
    [data-mix-design][aria-busy=true] { cursor: progress; }
    .layout-load-error { flex-basis: 100%; color: inherit; font-size: .875rem; }

    /* These starter previews are rendered separately from the shared catalog.
       Keep explicit IDs so dragging sections does not change their pictures. */
    dialog.design-layout [data-swatch^="office-hours."] {
        background-image: url('/assets/builder-demos/start-office-hours-sections.webp?v=1');
        background-size: 500% 100%;
    }
    dialog.design-layout [data-swatch^="residency."] {
        background-image: url('/assets/builder-demos/start-residency-sections.webp?v=1');
        background-size: 500% 100%;
    }
    dialog.design-layout :is([data-swatch="office-hours.hero"], [data-swatch="residency.hero"]) { background-position: 0% 0; }
    dialog.design-layout :is([data-swatch="office-hours.cards"], [data-swatch="residency.content"]) { background-position: 25% 0; }
    dialog.design-layout :is([data-swatch="office-hours.content"], [data-swatch="residency.process"]) { background-position: 50% 0; }
    dialog.design-layout :is([data-swatch="office-hours.features"], [data-swatch="residency.faq"]) { background-position: 75% 0; }
    dialog.design-layout :is([data-swatch="office-hours.form"], [data-swatch="residency.form"]) { background-position: 100% 0; }
</style>
<template data-layout-tools>
    <dialog class="design-layout" aria-labelledby="layout-name">
        <header class="layout-top">
            <div class="layout-heading">
                <button type="button" data-close aria-label="Back" title="Back" autofocus>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m11 5-7 7 7 7M4 12h16"/></svg>
                </button>
                <div><small>Customize design</small><h2 id="layout-name"></h2></div>
            </div>
            <div class="layout-width" role="group" aria-label="Preview size">
                <button type="button" data-size="fit" aria-pressed="true">Fit</button>
                <button type="button" data-size="1200" aria-label="Desktop preview" title="Desktop" aria-pressed="false">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M12 17v4m-5 0h10"/></svg>
                </button>
                <button type="button" data-size="768" aria-label="Tablet preview" title="Tablet" aria-pressed="false">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 18h2"/></svg>
                </button>
                <button type="button" data-size="390" aria-label="Phone preview" title="Phone" aria-pressed="false">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
                </button>
            </div>
            <div class="layout-changes">
                <button type="button" data-undo aria-label="Undo change" title="Undo" disabled>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4v7h7M4 11a8 8 0 1 1 1 7"/></svg>
                </button>
                <button type="button" data-redo aria-label="Redo change" title="Redo" disabled>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 4v7h-7m7 0a8 8 0 1 0-1 7"/></svg>
                </button>
                <button type="button" data-design-review-link aria-haspopup="dialog" aria-label="Share layout" title="Share layout" disabled>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true">
                        <path d="M9 15l6-6M10 6l2-2a5.66 5.66 0 0 1 8 8l-2 2M14 18l-2 2a5.66 5.66 0 0 1-8-8l2-2"/>
                    </svg>
                    <span>Share</span>
                </button>
                <button type="button" data-expand aria-pressed="false" aria-label="Expand preview" title="Expand preview">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5m6 0h5v5m0 6v5h-5m-6 0H4v-5"/></svg>
                </button>
            </div>
        </header>
        <div class="layout-preview-area">
            <div data-screen></div>
            <div class="layout-message">
                <span role="status"></span>
                <button type="button" data-retry hidden>Retry preview</button>
            </div>
        </div>
        <div class="layout-panel">
            <?php require __DIR__ . '/design-layout-styles.php'; ?>
            <div id="layout-sections" class="layout-inspector">
                <div class="layout-label">
                    <h3><span data-section-label>Page sections</span> <span data-total></span></h3>
                    <button type="button" data-switch hidden>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        Switch design
                    </button>
                    <button type="button" data-reset disabled>Reset</button>
                </div>
                <div class="layout-scroll">
                    <ol aria-label="Sections in page order"></ol>
                    <button type="button" data-add>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        Add section
                    </button>
                    <p data-help>The opening button links to the form at the end. You can swap either section.</p>
                </div>
            </div>
            <div class="layout-browser" hidden>
                <div class="layout-label">
                    <button type="button" data-cancel aria-label="Back to page sections">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m11 5-7 7 7 7M4 12h16"/></svg>
                    </button>
                    <h3></h3>
                    <div class="layout-cycle" role="group" aria-label="Preview matching sections" hidden>
                        <button type="button" data-step="-1" aria-label="Preview previous section" title="Preview previous section">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>
                        </button>
                        <button type="button" data-step="1" aria-label="Preview next section" title="Preview next section">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                        </button>
                    </div>
                </div>
                <div class="layout-filters">
                    <select aria-label="Insert section after" data-insert-after hidden></select>
                    <select aria-label="Filter by section type" data-kind-filter></select>
                </div>
                <div class="layout-search" hidden>
                    <input type="search" placeholder="Business or section" aria-label="Search designs by business or section"
                           maxlength="100" autocomplete="off" aria-controls="layout-options">
                    <span role="status" aria-atomic="true"></span>
                </div>
                <div class="layout-options" id="layout-options" role="group" aria-label="Section options"></div>
            </div>
            <footer>
                <p data-note></p>
                <div class="layout-commit">
                    <a class="layout-primary" data-edit rel="noopener" hidden>Start editing</a>
                    <button type="button" class="layout-primary" data-keep hidden>Keep &amp; see plans</button>
                </div>
                <button type="button" class="layout-primary" data-end-comparison hidden>Back to my style</button>
                <div class="layout-apply" hidden>
                    <button type="button" data-discard>Cancel</button>
                    <button type="button" class="layout-primary" data-apply disabled>Use section</button>
                </div>
            </footer>
        </div>
        <div class="layout-feedback" role="status" aria-atomic="true"></div>
    </dialog>
</template>
<script<?= isset($reviewNonce) ? ' nonce="' . e($reviewNonce) . '"' : '' ?>>
(() => {
    const template = document.currentScript.previousElementSibling;
    if (!window.HTMLDialogElement?.prototype.showModal || !window.ResizeObserver) return;
    const titles = <?= json_encode($layoutTitles, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const industries = <?= json_encode($layoutIndustries, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const searchTerms = <?= json_encode(\App\Services\BuilderPageDesigns::SEARCH_TERMS, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const choices = <?= json_encode($layoutChoices, JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    const accents = <?= json_encode(array_map(static fn (array $item): string => $item['accent'], $layoutDirectory), JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?>;
    let style;
    let loading = false;
    function stylesheet() {
        return style ??= new Promise((resolve, reject) => {
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = '/assets/design-layout.css?v=7';
            link.onload = resolve;
            link.onerror = () => { link.remove(); style = null; reject(new Error('Style unavailable')); };
            document.head.append(link);
        });
    }
    // The kept-design card manages its own controls as the selected plan changes.
    for (const button of document.querySelectorAll('[data-mix-design]')) {
        if (!button.closest('[data-design-memory], .order-design-start, .review-main')) button.hidden = false;
    }
    document.addEventListener('click', async event => {
        const opener = event.target.closest('[data-mix-design]');
        if (!opener || loading) return;
        const host = opener.closest('dialog');
        const link = host?.querySelector('[data-starter-use], [data-edit-preview]') ?? opener.parentElement.querySelector('[data-use-design], [data-use-kept]');
        const sample = host?.querySelector('[data-gallery-frame] iframe');
        const source = () => link?.href || sample?.src || opener.dataset.preview;
        const url = new URL(source() || '/', location.origin);
        const key = link ? url.searchParams.get('design') : url.pathname.split('/')[2];
        if (url.origin !== location.origin || !Object.hasOwn(titles, key)) return;
        loading = true;
        opener.setAttribute('aria-busy', 'true');
        opener.parentElement.querySelector('.layout-load-error')?.remove();
        try {
            const [tools] = await Promise.all([import('/assets/design-layout.js?v=photo-graph-73-current-20261231'), stylesheet()]);
            if (opener.isConnected && opener.getClientRects().length && source() === url.href) {
                tools.openLayout({template, opener, link, url, key, titles, industries, searchTerms, choices, accents, limit: <?= \App\Services\BuilderBlockStack::MAX_BLOCKS ?>});
            }
        } catch {
            const error = document.createElement('span');
            error.className = 'layout-load-error';
            error.setAttribute('role', 'alert');
            error.textContent = 'The layout editor couldn’t load. Try again or continue without editing.';
            if (opener.matches('.order-design-start')) opener.append(error);
            else opener.after(error);
        } finally {
            loading = false;
            opener.removeAttribute('aria-busy');
        }
    });
})();
</script>
<?php require __DIR__ . '/design-link.php'; ?>

<link rel="stylesheet" href="/assets/saved-page-preview.css?v=review-room-1">
<dialog class="directory-dialog" aria-labelledby="directory-preview-title" aria-describedby="directory-preview-note">
    <div class="directory-preview-bar">
        <div>
            <h2 id="directory-preview-title"></h2>
            <p id="directory-preview-note"><span class="saved-kind">Saved <?= $previewHomepage ? 'homepage' : 'page' ?> · </span>Read-only preview<span data-section-hint hidden></span></p>
        </div>
        <div class="directory-device" role="group" aria-label="Preview width">
            <button type="button" data-width="1200" aria-pressed="true" title="Desktop">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8m-4-4v4"/></svg>
                <span>Desktop</span>
            </button>
            <button type="button" data-width="768" aria-pressed="false" title="Tablet">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 18h2"/></svg>
                <span>Tablet</span>
            </button>
            <button type="button" data-width="390" aria-pressed="false" title="Phone">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
                <span>Phone</span>
            </button>
        </div>
        <div class="directory-review-actions">
            <button type="button" data-room aria-label="Hide preview tools" title="Hide preview tools" aria-expanded="true" hidden>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" aria-hidden="true">
                    <path d="M4 9V4h5m6 0h5v5m0 6v5h-5m-6 0H4v-5"/>
                    <path d="M9 4v5H4m16 0h-5V4m0 16v-5h5M4 15h5v5"/>
                </svg>
            </button>
            <button type="button" class="btn btn-outline-secondary" data-close autofocus aria-label="Close" title="Close">
                <span>Close</span>
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <path d="m6 6 12 12M6 18 18 6"/>
                </svg>
            </button>
        </div>
    </div>
    <p role="status"></p>
    <div class="directory-lens" hidden>
        <label>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="3" width="18" height="7" rx="1"/><rect x="3" y="14" width="18" height="7" rx="1"/>
            </svg>
            <select aria-label="Jump to a section in the saved preview"></select>
        </label>
        <label data-review-photos hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m4 18 5-4 3 2 4-5 5 6"/>
            </svg>
            <select aria-label="Choose a photo in this section"></select>
        </label>
        <a data-section-edit hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 5 4 4M4 16 17 3a2 2 0 0 1 3 0l1 1a2 2 0 0 1 0 3L8 20l-5 1z"/>
            </svg>
            <span>Edit section</span>
        </a>
        <span data-preview-width></span>
        <div role="group" aria-label="Preview zoom">
            <button type="button" data-zoom="out" aria-label="Zoom out">
                <svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 10h12"/></svg>
            </button>
            <button type="button" data-zoom="actual" title="Show at actual size"></button>
            <button type="button" data-zoom="in" aria-label="Zoom in">
                <svg width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 10h12M10 4v12"/></svg>
            </button>
            <button type="button" data-zoom="fit" aria-label="Fit to width" title="Fit to width">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4v16M21 4v16M6 12h12m-9-3-3 3 3 3m6-6 3 3-3 3"/></svg>
                <span>Fit</span>
            </button>
        </div>
        <button type="button" class="section-find-toggle" aria-label="Find on saved page" title="Find on saved page" aria-expanded="false" aria-controls="section-find" hidden>
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
            </svg>
        </button>
    </div>
    <div id="section-find" hidden>
        <input type="search" placeholder="Find words in sections" aria-label="Find words in sections" maxlength="100" autocomplete="off" spellcheck="false">
        <span aria-live="polite" aria-atomic="true"></span>
        <button type="button" aria-label="Previous matching section" data-step="-1">
            <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 13 5-6 5 6"/></svg>
        </button>
        <button type="button" aria-label="Next matching section" data-step="1">
            <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 7 5 6 5-6"/></svg>
        </button>
    </div>
    <div class="directory-stage" role="region" aria-label="Scroll saved <?= $previewHomepage ? 'homepage' : 'page' ?>" tabindex="0"><div></div></div>
    <footer>
        <a target="_blank" rel="noopener noreferrer">Open in new tab</a>
        <a class="btn btn-primary">Edit <?= $previewHomepage ? 'homepage' : 'page' ?></a>
    </footer>
</dialog>

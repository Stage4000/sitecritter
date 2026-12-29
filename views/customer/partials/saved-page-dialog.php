<link rel="stylesheet" href="/assets/saved-page-preview.css?v=review-section-1">
<dialog class="directory-dialog" aria-labelledby="directory-preview-title" aria-describedby="directory-preview-note">
    <div class="directory-preview-bar">
        <div>
            <h2 id="directory-preview-title"></h2>
            <p id="directory-preview-note">Saved <?= $previewHomepage ? 'homepage' : 'page' ?> · Read-only preview<span data-section-hint hidden> · Select a section to edit it in Builder</span></p>
        </div>
        <div class="directory-device" role="group" aria-label="Preview width">
            <button type="button" data-width="1200" aria-pressed="true">Desktop</button>
            <button type="button" data-width="768" aria-pressed="false">Tablet</button>
            <button type="button" data-width="390" aria-pressed="false">Phone</button>
        </div>
        <button type="button" class="btn btn-outline-secondary" data-close autofocus>Close</button>
    </div>
    <p role="status"></p>
    <div class="directory-lens" hidden>
        <label>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="3" width="18" height="7" rx="1"/><rect x="3" y="14" width="18" height="7" rx="1"/>
            </svg>
            <select aria-label="Jump to a section in the saved preview"></select>
        </label>
        <a data-section-edit hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 5 4 4M4 16 17 3a2 2 0 0 1 3 0l1 1a2 2 0 0 1 0 3L8 20l-5 1z"/>
            </svg>
            Edit section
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
            <button type="button" data-zoom="fit" aria-label="Fit to width">Fit</button>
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

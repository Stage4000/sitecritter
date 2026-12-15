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
        </div>
        <button type="button" data-release-setup>Page settings</button>
    </div>
    <details data-release-omitted hidden>
        <summary></summary>
        <div></div>
    </details>
    <p data-release-note id="visual-release-note"></p>
    <footer>
        <button type="button" class="studio-button" data-release-preview>Preview page</button>
        <button type="button" class="studio-button studio-primary" data-release-action aria-describedby="visual-release-note"></button>
        <a class="studio-button studio-primary" data-release-review aria-describedby="visual-release-note" hidden>
            Review website
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
        </a>
    </footer>
</dialog>

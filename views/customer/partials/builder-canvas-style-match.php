<template data-style-match>
    <dialog class="visual-organize style-match" aria-labelledby="match-title" aria-describedby="match-help" data-view="blocks">
        <header class="organize-head">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="m12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5"/></svg>
            <h2 id="match-title">Match styles</h2>
            <span data-organize-page></span>
            <button type="button" data-organize-view class="studio-button" aria-expanded="false" aria-controls="organize-preview">Preview</button>
            <button type="button" data-match-close aria-label="Cancel matching styles" title="Cancel">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <div class="organize-work">
            <section class="organize-sidebar" aria-label="Style settings and blocks">
                <div class="match-properties" role="group" aria-labelledby="match-from">
                    <div id="match-from">
                        <span>Copy settings from</span>
                        <strong data-match-source></strong>
                    </div>
                    <label>
                        <input type="checkbox" data-match-property="tone" checked>
                        Background
                        <span data-match-tone></span>
                    </label>
                    <label>
                        <input type="checkbox" data-match-property="spacing" checked>
                        Spacing
                        <span data-match-spacing></span>
                    </label>
                    <label>
                        <input type="checkbox" data-match-property="animation" checked>
                        Animation
                        <span data-match-animation></span>
                    </label>
                </div>
                <div class="organize-summary">
                    <strong>Apply to</strong>
                    <label><input type="checkbox" data-match-all disabled>All visible blocks</label>
                </div>
                <ol data-match-list aria-label="Other blocks on this page"></ol>
                <p id="match-help">Choose blocks in the list or preview. Each keeps its own layout, text and images.</p>
            </section>
            <?php require __DIR__ . '/builder-canvas-order-preview.php'; ?>
        </div>
        <footer class="organize-footer">
            <div role="status" aria-atomic="true"><strong data-match-count></strong><p data-match-note></p></div>
            <button type="button" data-match-retry class="studio-button" hidden>Retry preview</button>
            <button type="button" data-match-original class="studio-button" aria-pressed="false" disabled>Show original</button>
            <button type="button" data-match-apply class="studio-button studio-primary" disabled>Apply styles</button>
        </footer>
    </dialog>
</template>

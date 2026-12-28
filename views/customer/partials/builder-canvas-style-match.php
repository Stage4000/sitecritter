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
                <div class="match-properties">
                    <div class="match-mode" role="group" aria-label="How to style blocks">
                        <button type="button" data-match-mode="copy" aria-pressed="true">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6">
                                <rect x="3" y="3" width="10" height="10" rx="2"/><path d="M8 15v1q0 1 1 1h7q1 0 1-1V9q0-1-1-1h-1"/>
                            </svg>
                            Copy styles
                        </button>
                        <button type="button" data-match-mode="alternate" aria-pressed="false" disabled>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M2 3h16v4H2zm0 10h16v4H2z"/><path d="M2 8h16v4H2z" opacity=".28"/>
                            </svg>
                            Alternate
                        </button>
                    </div>
                    <div data-match-copy role="group" aria-labelledby="match-from">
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
                    <div data-match-pattern role="group" aria-label="Alternate backgrounds" hidden>
                        <div class="match-pair-title">
                            <strong>Alternate backgrounds</strong>
                            <button type="button" data-match-reverse aria-pressed="false" aria-label="Reverse color order" title="Reverse color order">
                                <svg aria-hidden="true" width="19" height="19" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 17V3L2 7m4-4 4 4m4-4v14l4-4m-4 4-4-4"/>
                                </svg>
                            </button>
                        </div>
                        <div class="match-pairs">
                            <?php foreach (['light tint', 'light dark', 'tint dark'] as $pair): ?>
                                <button type="button" data-match-pair="<?= e($pair) ?>" aria-pressed="<?= $pair === 'light tint' ? 'true' : 'false' ?>">
                                    <span class="match-chip" aria-hidden="true"><i></i><i></i><i></i></span>
                                    <span data-pair-start></span><span data-pair-end></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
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

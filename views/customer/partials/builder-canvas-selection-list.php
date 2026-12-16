<template data-block-selection>
    <button type="button" class="studio-button" data-select-many title="Select multiple blocks" aria-label="Select multiple blocks" aria-haspopup="dialog">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
            <rect x="7" y="3" width="14" height="14" rx="3"/><path d="M3 8v10a3 3 0 0 0 3 3h10M10.5 10l2.4 2.5L17.5 8"/>
        </svg>
        <span>Select<span> multiple</span></span>
    </button>
    <dialog class="block-selection" aria-labelledby="selection-title" data-view="browse">
        <header class="selection-bar">
            <div class="selection-heading">
                <button type="button" data-selection-back aria-label="Back to Add block" title="Back to Add block">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                        <path d="M20 12H4m7-7-7 7 7 7"/>
                    </svg>
                </button>
                <h2 id="selection-title">Select blocks</h2>
            </div>
            <div role="group" aria-label="Selection views" class="selection-views">
                <button type="button" data-selection-view="browse" aria-pressed="true">
                    <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path d="M2 2h6v6H2zM12 2h6v6h-6zM2 12h6v6H2zM12 12h6v6h-6z"/>
                    </svg>
                    Browse
                </button>
                <button type="button" data-selection-view="preview" aria-pressed="false" disabled>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>
                    </svg>
                    Preview
                </button>
                <button type="button" data-selection-view="order" aria-pressed="false" aria-keyshortcuts="Control+Enter Meta+Enter">Review <span data-selection-count>0</span></button>
            </div>
            <p class="selection-context" data-selection-page></p>
        </header>
        <div class="selection-browser"></div>
        <section class="selection-canvas" aria-label="Page with selected blocks" hidden>
            <div class="selection-size">
                <span data-selection-width></span>
                <div role="group" aria-label="Preview width">
                    <button type="button" data-selection-size="fit" aria-pressed="true">Fit</button>
                    <button type="button" data-selection-size="1200" aria-pressed="false">Desktop</button>
                    <button type="button" data-selection-size="768" aria-pressed="false">Tablet</button>
                    <button type="button" data-selection-size="390" aria-pressed="false">Phone</button>
                </div>
            </div>
            <div class="visual-preview" data-selection-preview aria-busy="false"></div>
            <p class="selection-missing" role="status" hidden>This block needs content to appear in the preview.</p>
            <div class="selection-notice" hidden>
                <p role="status" data-selection-message></p>
                <button type="button" class="studio-button" data-selection-retry hidden>Try again</button>
            </div>
        </section>
        <aside class="selection-panel" aria-label="Block order">
            <header>
                <h3>Your selection</h3>
                <span data-selection-limit></span>
                <p class="selection-shortcuts" hidden>Press Ctrl+Enter or ⌘+Enter to jump here. Use Alt+↑ or Alt+↓ to move a block.</p>
            </header>
            <div class="selection-empty">
                <svg width="178" height="119" viewBox="0 0 178 119" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="18" y="20" width="130" height="75" rx="16" fill="var(--canvas-glow)" stroke="none" transform="rotate(-10 83 57)"/>
                    <g stroke="var(--studio-accent)">
                        <path d="M16 42v9m-4-4.5h8m125-30v12m-6-6h12M32 89l2 2 3-3M132 88h11m-5.5-5.5v11"/>
                        <circle cx="158" cy="62" r="3"/>
                    </g>
                    <rect x="42" y="11" width="86" height="43" rx="6" fill="var(--studio-surface)"/>
                    <path d="M53 25h27m-27 6h18m-18 10h11"/>
                    <rect x="91" y="20" width="27" height="25" rx="3" fill="var(--canvas-glow)"/>
                    <path d="m91 40 10-10 7 7 4-4 6 6"/>
                    <rect x="42" y="62" width="86" height="43" rx="6" fill="var(--studio-surface)"/>
                    <rect x="51" y="71" width="18" height="12" rx="2" fill="var(--canvas-glow)"/>
                    <rect x="76" y="71" width="18" height="12" rx="2" fill="var(--canvas-glow)"/>
                    <rect x="101" y="71" width="18" height="12" rx="2" fill="var(--canvas-glow)"/>
                    <path d="M51 90h15m10 0h15m10 0h15M51 95h10m15 0h10m15 0h10"/>
                    <circle cx="129" cy="57" r="14" fill="var(--studio-accent)" stroke="none"/>
                    <path d="m122 57 5 5 9-10" stroke="var(--studio-active)" stroke-width="2.6"/>
                </svg>
                <h4>Choose your first block</h4>
                <p>Mix blocks from any category, put them in order and preview them on your page.</p>
                <button type="button" data-selection-browse class="studio-button">Browse blocks</button>
            </div>
            <ol class="selection-list" aria-label="Selected blocks" aria-keyshortcuts="Control+Enter Meta+Enter" hidden></ol>
            <footer>
                <label for="selection-position">Where to add the blocks</label>
                <select id="selection-position"></select>
                <p data-selection-help id="selection-help">Your draft stays as it is until you add the blocks.</p>
                <button type="button" class="studio-button studio-primary" data-selection-add aria-describedby="selection-help" disabled>Add blocks</button>
            </footer>
        </aside>
        <p data-selection-status class="visually-hidden" role="status"></p>
        <dialog data-selection-discard aria-labelledby="discard-title">
            <h3 id="discard-title">Discard your selection?</h3>
            <p>The blocks you picked will be cleared. Your page will stay as it is.</p>
            <div>
                <button class="studio-button" type="button" data-selection-keep autofocus>Keep selecting</button>
                <button class="studio-button studio-primary" type="button" data-selection-leave>Discard selection</button>
            </div>
        </dialog>
    </dialog>
</template>

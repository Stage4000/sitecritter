<template data-place-template>
    <button type="button" class="place-grip" aria-label="Place on page" aria-haspopup="dialog" aria-keyshortcuts="P"
            title="Drag onto the page or choose a position (P)">
        <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true" fill="currentColor">
            <circle cx="6" cy="3" r="1.7"/><circle cx="12" cy="3" r="1.7"/>
            <circle cx="6" cy="9" r="1.7"/><circle cx="12" cy="9" r="1.7"/>
            <circle cx="6" cy="15" r="1.7"/><circle cx="12" cy="15" r="1.7"/>
        </svg>
    </button>
    <dialog class="canvas-place" aria-labelledby="place-title place-name" aria-describedby="place-help">
        <header class="place-header">
            <button type="button" data-place-back class="studio-button" title="Back to blocks (Esc)" aria-label="Back to blocks">
                <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
                <span>Blocks</span>
            </button>
            <h2 id="place-title">Place block</h2>
            <span class="place-page"></span>
            <div class="place-devices" role="group" aria-label="Page view">
                <button type="button" aria-label="Overview" title="Overview" data-place-size="1200" aria-pressed="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M12 17v4m-5 0h10"/></svg>
                    <span>Overview</span>
                </button>
                <button type="button" aria-label="Phone" title="Phone" data-place-size="390" aria-pressed="false">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M10 18h4"/></svg>
                    <span>Phone</span>
                </button>
            </div>
        </header>
        <div class="place-stage">
            <div class="place-scroll" aria-hidden="true" tabindex="-1">
                <div class="place-paper"></div>
            </div>
            <p role="status" data-place-note>Preparing page…</p>
        </div>
        <div class="place-settings">
            <div class="place-sample">
                <div class="place-art" aria-hidden="true"></div>
                <div>
                    <small data-place-context></small>
                    <h3 id="place-name"></h3>
                </div>
            </div>
            <div class="place-order">
                <h3>Page order <span data-place-count></span></h3>
                <p id="place-help">Choose a spot on the page or move the new block with ↑ and ↓.</p>
                <ol aria-label="Page order"></ol>
            </div>
            <div class="place-actions">
                <label for="place-position">Position</label>
                <select id="place-position" aria-label="Position" aria-describedby="place-help" autofocus></select>
                <button class="studio-button" type="button" data-place-try aria-label="Preview here" title="Preview here" aria-haspopup="dialog" hidden>
                    <svg width="19" height="19" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" aria-hidden="true">
                        <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
                    </svg>
                    <span>Preview here</span>
                </button>
                <button class="studio-button studio-primary" type="button" data-place-add aria-describedby="place-name" aria-keyshortcuts="Control+Enter Meta+Enter" disabled>
                    <svg width="17" height="17" viewBox="0 0 18 18" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><path d="M9 2v14M2 9h14"/></svg>
                    Add here
                </button>
            </div>
        </div>
        <div class="place-drag" aria-hidden="true" hidden>
            <div class="place-art"></div>
            <span></span>
        </div>
    </dialog>
</template>

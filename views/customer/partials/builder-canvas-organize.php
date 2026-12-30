<template data-organizer>
    <dialog class="visual-organize" aria-labelledby="organize-title" aria-describedby="organize-help" data-view="blocks">
        <header class="organize-head">
            <svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="m12 2 10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5"/></svg>
            <h2 id="organize-title">Organize blocks</h2>
            <span data-organize-page></span>
            <button type="button" data-organize-view class="studio-button" aria-expanded="false" aria-controls="organize-preview">Preview</button>
            <button type="button" data-organize-close title="Cancel" aria-label="Cancel organizing">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <p class="visually-hidden" id="organize-help">Choose blocks in page order. Use Shift to select a range. Move a checked group or a single unchecked block with Alt and an arrow, Home or End. Changes stay here until you apply them.</p>
        <div class="organize-work">
            <section class="organize-sidebar" aria-label="Blocks in page order">
                <div class="organize-summary">
                    <label><input type="checkbox" data-organize-all aria-label="Select all blocks"><span data-organize-count role="status"></span></label>
                    <button type="button" data-organize-clear disabled>Clear</button>
                    <span data-organize-placement aria-hidden="true" hidden></span>
                </div>
                <template data-organize-handle>
                    <div data-organize-grip aria-hidden="true" title="Drag to move. Use Alt + ↑ or ↓ on a checkbox.">
                        <svg width="20" height="22" viewBox="0 0 20 22" fill="currentColor">
                            <circle cx="7" cy="5" r="1.6"/><circle cx="13" cy="5" r="1.6"/>
                            <circle cx="7" cy="11" r="1.6"/><circle cx="13" cy="11" r="1.6"/>
                            <circle cx="7" cy="17" r="1.6"/><circle cx="13" cy="17" r="1.6"/>
                        </svg>
                    </div>
                </template>
                <ol data-organize-list></ol>
                <span class="visually-hidden" data-organize-announcement role="status"></span>
                <div class="organize-actions">
                    <div class="organize-position">
                        <select data-organize-target aria-label="Move selected blocks to"></select>
                        <button type="button" class="studio-button" data-organize-move disabled>Move</button>
                    </div>
                    <div class="organize-tools">
                        <button type="button" class="studio-button" data-organize-copy disabled>
                            <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 5V4a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h1"/></svg>
                            Duplicate
                        </button>
                        <button type="button" class="studio-button" data-organize-visibility disabled>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path data-organize-slash d="M3 3l18 18"/></svg>
                            <span>Draft only</span>
                        </button>
                        <button type="button" class="studio-button" data-organize-remove aria-haspopup="dialog" disabled>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" fill="none"><path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14m-8 4v6m4-6v6"/></svg>
                            Remove…
                        </button>
                    </div>
                    <p data-organize-guidance id="organize-guidance" aria-live="polite"></p>
                </div>
            </section>
            <?php require __DIR__ . '/builder-canvas-order-preview.php'; ?>
        </div>
        <footer class="organize-footer">
            <div role="status"><strong data-organize-summary></strong><p data-organize-note></p></div>
            <button type="button" data-organize-retry class="studio-button" hidden>Retry preview</button>
            <button type="button" data-organize-undo class="studio-button" title="Undo (Ctrl or ⌘ + Z)" aria-label="Undo" disabled>
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m8 4-5 5 5 5M3 9h12a6 6 0 1 1 0 12h-5"/></svg>
                <span>Undo</span>
            </button>
            <button type="button" data-organize-redo class="studio-button" title="Redo (Ctrl or ⌘ + Shift + Z)" aria-label="Redo" disabled>
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="m16 4 5 5-5 5M21 9H9a6 6 0 1 0 0 12h5"/></svg>
                <span>Redo</span>
            </button>
            <button type="button" data-organize-apply class="studio-button studio-primary" disabled>Apply changes</button>
        </footer>
        <dialog class="organize-removal" data-organize-review aria-labelledby="organize-review-title" aria-describedby="organize-review-intro">
            <h2 id="organize-review-title" tabindex="-1" autofocus>Review removal</h2>
            <p id="organize-review-intro">Uncheck anything you want to keep. Forms and sections with their own links stay on the page.</p>
            <div data-organize-choices role="group" aria-label="Blocks to remove"></div>
            <div class="organize-removal-result" role="status" aria-atomic="true">
                <strong data-organize-tally></strong>
                <p data-organize-warning></p>
            </div>
            <p class="organize-removal-help">You can undo this change. Photos stay in Media. Visitors won’t see changes until you publish.</p>
            <div class="organize-removal-buttons">
                <button type="button" class="studio-button" data-organize-back>Cancel</button>
                <button type="button" class="studio-button studio-primary" data-organize-confirm disabled>Remove</button>
            </div>
        </dialog>
    </dialog>
</template>

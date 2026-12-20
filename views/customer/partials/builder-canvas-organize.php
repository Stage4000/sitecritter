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
        <p class="visually-hidden" id="organize-help">Choose blocks in page order. Use Shift to select a range. Changes stay here until you apply them.</p>
        <div class="organize-work">
            <section class="organize-sidebar" aria-label="Blocks in page order">
                <div class="organize-summary">
                    <label><input type="checkbox" data-organize-all aria-label="Select all blocks"><span data-organize-count role="status"></span></label>
                    <button type="button" data-organize-clear disabled>Clear</button>
                </div>
                <ol data-organize-list></ol>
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
                    </div>
                    <p data-organize-guidance id="organize-guidance" aria-live="polite"></p>
                </div>
            </section>
            <section class="organize-stage" id="organize-preview" aria-label="Page preview">
                <div class="organize-devices">
                    <strong>Preview</strong>
                    <span data-organize-width></span>
                    <div role="group" aria-label="Preview size">
                        <button type="button" data-organize-size="fit" aria-pressed="true">Fit</button>
                        <button type="button" data-organize-size="1200" aria-pressed="false" title="Desktop" aria-label="Desktop">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M12 17v4m-5 0h10"/></svg>
                        </button>
                        <button type="button" data-organize-size="390" aria-pressed="false" title="Phone" aria-label="Phone">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
                        </button>
                    </div>
                </div>
                <div class="organize-paper">
                    <div data-organize-frame></div>
                    <p data-organize-empty hidden></p>
                    <p data-organize-loading hidden>Updating preview…</p>
                </div>
                <p data-organize-context></p>
            </section>
        </div>
        <footer class="organize-footer">
            <div role="status"><strong data-organize-summary></strong><p data-organize-note></p></div>
            <button type="button" data-organize-retry class="studio-button" hidden>Retry preview</button>
            <button type="button" data-organize-undo class="studio-button" disabled>
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m8 4-5 5 5 5M3 9h12a6 6 0 1 1 0 12h-5"/></svg>
                Undo
            </button>
            <button type="button" data-organize-apply class="studio-button studio-primary" disabled>Apply changes</button>
        </footer>
    </dialog>
</template>

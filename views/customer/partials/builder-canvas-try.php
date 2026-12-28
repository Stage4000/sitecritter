<template data-try-dialog>
    <dialog class="block-try" aria-labelledby="try-title" aria-describedby="try-help">
        <header class="try-header">
            <button type="button" class="studio-button" data-try-close aria-label="Back to Add block" title="Back to Add block">
                <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12H4m7-7-7 7 7 7"/></svg>
            </button>
            <h2 id="try-title">Try on page</h2>
            <span data-try-page></span>
            <button type="button" class="studio-button" data-try-browse aria-expanded="false" aria-controls="try-choices">Browse</button>
            <button type="button" class="studio-button studio-primary" data-try-add aria-describedby="try-name" disabled>Add block</button>
        </header>
        <section class="try-stage" aria-label="Page preview">
            <div class="try-tools">
                <div role="group" aria-label="Preview width">
                    <button type="button" data-try-size="fit" aria-pressed="true">Fit</button>
                    <button type="button" data-try-size="1200" title="Desktop" aria-label="Desktop" aria-pressed="false">
                        <svg width="19" height="19" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M12 17v4m-4 0h8"/></svg>
                    </button>
                    <button type="button" data-try-size="768" title="Tablet" aria-label="Tablet" aria-pressed="false">
                        <svg width="19" height="19" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 18h2"/></svg>
                    </button>
                    <button type="button" data-try-size="390" title="Phone" aria-label="Phone" aria-pressed="false">
                        <svg width="19" height="19" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
                    </button>
                </div>
                <span data-try-width></span>
                <button type="button" data-try-locate title="Locate this block" aria-label="Locate this block" disabled>
                    <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v5m10 5h-5m-5 10v-5M2 12h5"/></svg>
                </button>
                <button type="button" data-try-pin aria-pressed="false" disabled>
                    <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round" aria-hidden="true"><path d="M3 5h6v14H3zM15 5h6v14h-6zM12 2v20"/></svg>
                    <span>Compare</span>
                </button>
            </div>
            <div class="try-work">
                <div class="try-tabs" role="group" aria-label="Choose which block to add"></div>
                <div class="try-pages"></div>
            </div>
            <div class="try-step">
                <button type="button" data-try-prev title="Previous block" aria-label="Previous block">
                    <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>
                </button>
                <div role="status"><strong data-try-name id="try-name"></strong><span data-try-caption></span></div>
                <button type="button" data-try-text aria-expanded="false" aria-controls="try-words" title="Edit preview text">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7V4h16v3M12 5v15m-4 0h8"/></svg>
                    <span>Edit text</span>
                </button>
                <button type="button" data-try-next title="Next block" aria-label="Next block">
                    <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                </button>
            </div>
        </section>
        <section id="try-choices" aria-label="Choose a block">
            <div class="try-search">
                <div role="group" aria-label="Show designs">
                    <button type="button" data-try-scope="results" aria-pressed="true">Your results</button>
                    <button type="button" data-try-scope="all" aria-pressed="false">All designs</button>
                </div>
                <label class="studio-field">
                    <span class="visually-hidden">Search designs</span>
                    <input type="search" data-try-search placeholder="Search designs" maxlength="120" autocomplete="off">
                </label>
                <p id="try-help">Try a block with your latest edits. Choose Add block when you’re ready.</p>
            </div>
            <div data-try-list role="group" aria-label="Compatible designs"></div>
            <div class="try-pager">
                <button type="button" data-try-earlier aria-label="Previous designs" title="Previous designs">
                    <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>
                </button>
                <span data-try-count role="status"></span>
                <button type="button" data-try-later aria-label="Next designs" title="Next designs">
                    <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" fill="none" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                </button>
            </div>
        </section>
        <section id="try-words" data-try-words hidden aria-labelledby="try-text-heading">
            <div class="try-text-top">
                <div>
                    <span data-try-kind></span>
                    <h3 id="try-text-heading">Preview text</h3>
                </div>
                <button type="button" class="studio-button" data-try-done>Done</button>
            </div>
            <div class="try-text-body">
                <p>Compare layouts with your own words. Edits follow this block type until you leave the preview.</p>
                <div data-try-fields></div>
            </div>
            <div class="try-text-actions">
                <span data-try-summary role="status"></span>
                <button type="button" data-try-reset>Restore samples</button>
            </div>
            <template data-try-field>
                <div class="studio-field">
                    <div class="try-text-label">
                        <label></label>
                        <button type="button">Restore</button>
                    </div>
                    <small data-try-length></small>
                    <small aria-live="polite"></small>
                </div>
            </template>
        </section>
        <footer class="try-footer">
            <label class="studio-field"><span>Position</span><select data-try-position></select></label>
            <label class="studio-field" hidden>
                <span>Button link</span>
                <select data-try-link aria-describedby="try-hint"></select>
            </label>
            <span data-try-hint id="try-hint" role="status"></span>
        </footer>
        <template data-try-pane>
            <div class="try-paper">
                <div data-try-frame class="visual-preview" aria-busy="false"></div>
                <div class="try-overlay">
                    <p role="status"></p>
                    <button type="button" data-try-retry class="studio-button" hidden>Retry preview</button>
                </div>
            </div>
        </template>
    </dialog>
</template>

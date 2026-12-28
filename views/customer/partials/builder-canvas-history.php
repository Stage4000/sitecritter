<link rel="stylesheet" href="/assets/builder-canvas-history-text.css?v=1">
<template data-page-history>
    <dialog class="site-design-editor page-history" aria-labelledby="page-history-heading" data-identity="<?= e($siteDesignIdentity) ?>">
        <div class="site-design-bar">
            <button type="button" data-design-close aria-label="Back to editor" title="Back to editor" autofocus>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
            </button>
            <h2 id="page-history-heading">Page history</h2>
            <span class="history-page-title"></span>
            <div role="group" aria-label="History preview size" class="site-design-sizes">
                <button type="button" data-history-size="fit" aria-pressed="true" aria-label="Fit" title="Fit">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9V4h5m8 0h5v5m0 6v5h-5M8 20H3v-5M4 12h16M7 9l-3 3 3 3m10-6 3 3-3 3"/></svg>
                    <span>Fit</span>
                </button>
                <button type="button" data-history-size="1200" aria-pressed="false" aria-label="Desktop" title="Desktop">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M12 18v3m-4 0h8"/></svg>
                    <span>Desktop</span>
                </button>
                <button type="button" data-history-size="390" aria-pressed="false" aria-label="Phone" title="Phone">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
                    <span>Phone</span>
                </button>
            </div>
        </div>
        <div class="site-design-canvas">
            <div class="site-design-caption">
                <span data-history-width></span>
                <button type="button" data-history-expand title="Expand preview" aria-label="Expand preview" aria-pressed="false">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M4 9V4h5M4 15v5h5m6 0h5v-5m0-6V4h-5"/>
                    </svg>
                </button>
                <div class="history-placement" hidden>
                    <strong>Placement preview</strong>
                    <button type="button" data-history-return>Back to version</button>
                </div>
                <div class="site-design-switch" role="group" aria-label="Compare blocks" data-history-block-switch>
                    <button type="button" data-history-view="saved" aria-label="Saved" data-short="Saved" aria-pressed="true" disabled><span>Saved</span></button>
                    <button type="button" data-history-view="editor" aria-label="In editor" data-short="Editor" aria-pressed="false" disabled><span>In editor</span></button>
                </div>
                <div class="site-design-switch" role="group" aria-label="Compare text" data-history-text-switch hidden>
                    <button type="button" data-text-view="editor" aria-pressed="true">In editor</button>
                    <button type="button" data-text-view="proposed" aria-pressed="false" disabled>With edits</button>
                </div>
            </div>
            <div class="visual-preview" data-history-preview aria-label="Block preview" aria-busy="true"></div>
            <div class="site-design-loading">
                <span role="status" data-history-message>Loading saved versions…</span>
                <button class="studio-button" type="button" data-history-retry hidden>Try again</button>
                <a data-history-fresh target="_blank" rel="noopener noreferrer" hidden>Open latest draft in a new tab</a>
            </div>
        </div>
        <aside class="site-design-controls" aria-label="Saved page blocks">
            <div class="history-picker">
                <div class="history-picker-head">
                    <label for="history-version">Saved version</label>
                    <div>
                        <button type="button" data-history-older title="Older version" aria-label="Older version" disabled>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m14 5-7 7 7 7"/></svg>
                        </button>
                        <button type="button" data-history-newer title="Newer version" aria-label="Newer version" disabled>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m10 5 7 7-7 7"/></svg>
                        </button>
                    </div>
                </div>
                <select id="history-version" disabled></select>
                <span data-history-date></span>
                <div class="history-comparison">
                    <p data-history-summary role="status"></p>
                    <div class="history-filters">
                        <label hidden><input type="checkbox" data-history-filter> Hide matches</label>
                        <label hidden><input type="checkbox" data-history-several> Select several</label>
                    </div>
                </div>
            </div>
            <div class="history-blocks">
                <div class="history-block-head">
                    <h3 data-history-count>Blocks</h3>
                    <div class="history-pick-actions" hidden>
                        <button type="button" data-history-differences>Select differences</button>
                        <button type="button" data-history-clear>Clear</button>
                    </div>
                    <span id="history-text-origin" hidden></span>
                    <button type="button" data-history-text aria-describedby="history-text-origin" hidden>
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 7V4h13v3m-6.5-3v16M6 20h7M19 11l-3 3 3 3M16 14h4a2 2 0 0 1 2 2v2a2 2 0 0 1-2 2h-3"/>
                        </svg>
                        Recover text
                    </button>
                    <button type="button" data-history-all disabled>Use all blocks</button>
                </div>
                <div data-history-list role="group" aria-label="Blocks in this version"></div>
                <p data-history-none hidden>This version has no blocks. Choose another version to recover content.</p>
            </div>
            <div class="history-recovery">
                <div data-history-options>
                    <label for="history-position">Where to put the block</label>
                    <p data-history-selection role="status" hidden></p>
                    <select id="history-position" disabled></select>
                    <p data-history-help id="history-help"></p>
                    <div class="history-actions">
                        <button type="button" data-history-try aria-label="Preview placement" title="Preview placement" disabled>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path d="M2 12s4-8 10-8 10 8 10 8-4 8-10 8S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                            Preview
                        </button>
                        <button type="button" class="studio-primary" data-history-apply aria-describedby="history-help" disabled>Insert block</button>
                    </div>
                </div>
                <div data-history-confirm hidden>
                    <h3 id="history-question"></h3>
                    <p id="history-impact"></p>
                    <div>
                        <button type="button" data-history-cancel>Cancel</button>
                        <button type="button" class="studio-primary" data-history-replace aria-describedby="history-question history-impact">Replace</button>
                    </div>
                </div>
                <p data-history-outcome role="status"></p>
            </div>
            <section class="history-text" aria-labelledby="history-text-heading" hidden>
                <div class="history-text-head">
                    <button type="button" data-text-back aria-label="Back to saved blocks">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>
                        Blocks
                    </button>
                    <h3 id="history-text-heading">Recover text</h3>
                    <span data-text-source></span>
                </div>
                <div class="history-text-body">
                    <label for="history-text-target">Block in the editor</label>
                    <select id="history-text-target"></select>
                    <span data-text-label hidden>Block in the editor</span>
                    <strong data-text-fixed hidden></strong>
                    <p data-text-guide></p>
                    <div data-text-fields role="group" aria-label="Choose saved text"></div>
                </div>
                <div class="history-text-foot">
                    <p data-text-status role="status"></p>
                    <div>
                        <button type="button" data-text-reset disabled>Clear</button>
                        <button type="button" class="studio-primary" data-text-apply disabled>Apply text</button>
                    </div>
                </div>
            </section>
        </aside>
    </dialog>
</template>

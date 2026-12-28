<link rel="stylesheet" href="/assets/builder-layout-comparison.css?v=1">
<template data-layout-dialog>
    <dialog class="visual-layouts" aria-labelledby="visual-layouts-title" aria-describedby="visual-layouts-help">
        <header class="layout-toolbar">
            <button type="button" data-layout-cancel class="studio-button" aria-label="Cancel layout change" title="Cancel layout change">
                <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m6 6-6-6 6-6"/></svg>
                <span>Cancel</span>
            </button>
            <h2 id="visual-layouts-title">Choose a layout<span data-layout-block></span></h2>
            <button type="button" class="studio-button" data-layout-compare aria-pressed="false" aria-label="Compare layouts"
                    title="Keep this layout and compare another" disabled hidden>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M3 5h6v14H3zM15 5h6v14h-6zM12 2v20"/></svg>
                <span>Compare</span>
            </button>
            <button type="button" class="studio-button studio-primary" data-layout-apply aria-describedby="layout-selection" disabled>Use layout</button>
        </header>
        <div class="layout-workspace">
            <section class="layout-stage" aria-label="Layout preview">
                <div class="layout-controls">
                    <div role="group" aria-label="Preview width">
                        <button type="button" data-layout-width="1200" aria-label="Desktop" title="Desktop · 1200 px">
                            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h18v13H3zM12 17v3m-4 0h8"/></svg>
                        </button>
                        <button type="button" data-layout-width="768" aria-label="Tablet" title="Tablet · 768 px">
                            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18H5zM11 18h2"/></svg>
                        </button>
                        <button type="button" data-layout-width="390" aria-label="Phone" title="Phone · 390 px">
                            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 3h10v18H7zM11 18h2"/></svg>
                        </button>
                    </div>
                    <strong data-layout-name></strong>
                    <button type="button" data-layout-original aria-label="Original" title="Original" aria-pressed="false" disabled>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 2v20M9 5H3v14h6m6-14h6v14h-6"/></svg>
                        <span>Original</span>
                    </button>
                    <button type="button" data-layout-expand aria-label="Expand preview" title="Expand preview" aria-expanded="false" hidden>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 9V4h5m6 0h5v5m0 6v5h-5m-6 0H4v-5"/>
                            <path d="M9 4v5H4m16 0h-5V4M4 15h5v5m6 0v-5h5"/>
                        </svg>
                    </button>
                </div>
                <div class="layout-sides" role="group" aria-label="Choose a layout to use" hidden>
                    <button type="button" data-layout-side="A" aria-pressed="false">
                        <b>A</b>
                        <span></span>
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="m15 3 6 6-3 1-5 5-1 5-8-8 5-1 5-5 1-3ZM8 16l-5 5"/></svg>
                    </button>
                    <button type="button" data-layout-side="B" aria-pressed="false">
                        <b>B</b>
                        <span></span>
                    </button>
                </div>
                <div class="layout-boards">
                    <div class="layout-frame">
                        <div class="visual-preview" aria-busy="true"></div>
                        <div data-layout-notice>
                            <p role="status"></p>
                            <button type="button" data-layout-retry class="studio-button" hidden>Try again</button>
                        </div>
                    </div>
                </div>
                <span id="layout-selection" class="visually-hidden" role="status"></span>
            </section>
            <section class="layout-picker" aria-label="Compatible layouts">
                <div class="layout-search">
                    <p id="visual-layouts-help">Preview a different layout with your text, images and links.</p>
                    <div class="layout-query">
                        <label class="studio-field">
                            <span class="visually-hidden">Search layouts</span>
                            <input type="search" data-layout-search placeholder="Search" maxlength="120" autocomplete="off" autofocus>
                        </label>
                        <button type="button" class="studio-button" data-layout-reveal hidden>
                            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8">
                                <circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v4m0 12v4M2 12h4m12 0h4"/>
                            </svg>
                        </button>
                    </div>
                </div>
                <div data-layout-results role="group" aria-label="Layouts"></div>
                <div class="layout-pager">
                    <button type="button" data-layout-prev aria-label="Previous layouts" title="Previous layouts">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m15 5-7 7 7 7"/></svg>
                    </button>
                    <span data-layout-count role="status"></span>
                    <button type="button" data-layout-next aria-label="Next layouts" title="Next layouts">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </div>
            </section>
        </div>
    </dialog>
</template>

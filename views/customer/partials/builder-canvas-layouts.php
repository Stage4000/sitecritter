<template data-layout-dialog>
    <dialog class="visual-layouts" aria-labelledby="visual-layouts-title" aria-describedby="visual-layouts-help">
        <header class="layout-toolbar">
            <button type="button" data-layout-cancel class="studio-button" aria-label="Cancel layout change" title="Cancel layout change">
                <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m6 6-6-6 6-6"/></svg>
                <span>Cancel</span>
            </button>
            <h2 id="visual-layouts-title">Choose a layout<span data-layout-block></span></h2>
            <button type="button" class="studio-button studio-primary" data-layout-apply disabled>Use layout</button>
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
                    <button type="button" data-layout-original aria-pressed="false" disabled>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M12 2v20M9 5H3v14h6m6-14h6v14h-6"/></svg>
                        Original
                    </button>
                </div>
                <div class="layout-frame">
                    <div class="visual-preview" aria-busy="true"></div>
                    <div data-layout-notice>
                        <p role="status"></p>
                        <button type="button" data-layout-retry class="studio-button" hidden>Try again</button>
                    </div>
                </div>
            </section>
            <section class="layout-picker" aria-label="Compatible layouts">
                <div class="layout-search">
                    <p id="visual-layouts-help">Preview a different layout with your text, images and links.</p>
                    <label class="studio-field">
                        <span class="visually-hidden">Search layouts</span>
                        <input type="search" data-layout-search placeholder="Search layouts" maxlength="120" autocomplete="off" autofocus>
                    </label>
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

<template data-button-review>
    <dialog class="button-review" aria-labelledby="button-review-title">
        <header>
            <button type="button" class="studio-button" data-links-close aria-label="Cancel link review" title="Cancel link review" autofocus>
                <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M20 12H4M11 5l-7 7 7 7"/></svg>
            </button>
            <h2 id="button-review-title">Button links</h2>
            <span data-links-title></span>
            <button type="button" data-links-view class="studio-button" aria-controls="button-review-preview" aria-expanded="false">Preview</button>
            <button type="button" class="studio-button studio-primary" data-links-apply disabled>Apply</button>
        </header>
        <section class="links-stage" id="button-review-preview" aria-label="Check on page">
            <div class="links-tools">
                <div role="group" aria-label="Preview width">
                    <button type="button" data-links-size="fit" aria-pressed="true">Fit</button>
                    <button type="button" data-links-size="1200" aria-pressed="false" aria-label="Desktop" title="Desktop">
                        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M12 17v4m-5 0h10"/></svg>
                    </button>
                    <button type="button" data-links-size="768" aria-pressed="false" aria-label="Tablet" title="Tablet">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="4" y="2" width="16" height="20" rx="2"/><path d="M11 19h2"/></svg>
                    </button>
                    <button type="button" data-links-size="390" aria-pressed="false" aria-label="Phone" title="Phone">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 19h2"/></svg>
                    </button>
                </div>
                <span data-links-width></span>
                <button type="button" data-links-locate aria-label="Locate button" title="Locate button">
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="2"/><path d="M12 1v5m0 12v5M1 12h5m12 0h5"/></svg>
                </button>
                <button type="button" data-links-target aria-label="Show target" title="Show target" hidden>
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                        <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.7"/>
                    </svg>
                    <span>Show target</span>
                </button>
            </div>
            <div class="links-paper">
                <div class="visual-preview" data-links-frame aria-busy="false"></div>
                <div data-links-overlay>
                    <span data-links-message role="status"></span>
                    <button type="button" class="studio-button" data-links-retry hidden>Retry preview</button>
                </div>
            </div>
            <div class="links-navigation">
                <button type="button" data-links-prev aria-label="Previous button" title="Previous button">
                    <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 5-7 7 7 7"/></svg>
                </button>
                <div><strong data-links-label></strong><bdi data-links-url></bdi></div>
                <button type="button" data-links-next aria-label="Next button" title="Next button">
                    <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
                </button>
            </div>
        </section>
        <section class="links-inspector" aria-label="Review destinations">
            <div class="links-search">
                <div role="group" aria-label="Filter buttons">
                    <button type="button" data-links-filter="all" aria-pressed="true">All <span></span></button>
                    <button type="button" data-links-filter="check" aria-pressed="false">To check <span></span></button>
                    <button type="button" data-links-filter="changes" aria-pressed="false">Changed <span></span></button>
                </div>
                <label class="studio-field">
                    <span class="visually-hidden">Search button links</span>
                    <input data-links-search type="search" autocomplete="off" maxlength="150" placeholder="Search buttons or addresses">
                </label>
            </div>
            <div class="links-choices" data-links-list role="group" aria-label="Page buttons"></div>
            <div data-links-edit>
                <span data-links-source></span>
                <label class="studio-field" data-links-wording hidden>
                    <span class="studio-label">Button text <small data-links-count aria-hidden="true"></small></span>
                    <input type="text" data-links-text autocomplete="off" dir="auto" aria-describedby="button-label-note">
                </label>
                <p id="button-label-note" data-links-note hidden></p>
                <div class="links-original">
                    <span>Original</span>
                    <strong data-links-selected dir="auto"></strong>
                    <bdi data-links-original></bdi>
                </div>
                <label class="studio-field">
                    <span class="studio-label">Destination</span>
                    <select data-links-destination aria-describedby="button-link-description"></select>
                </label>
                <p id="button-link-description" data-links-description></p>
                <button type="button" data-links-same class="studio-button" aria-description="Change the destination only. Keep each button’s own text." hidden></button>
                <button type="button" data-links-content>Open in Content</button>
            </div>
        </section>
        <footer>
            <span data-links-notice role="status"></span>
            <button type="button" data-links-fix hidden>Fix text</button>
            <button type="button" data-links-undo hidden>Undo change</button>
            <button type="button" data-links-reload hidden>Retry preview</button>
        </footer>
    </dialog>
</template>

<template data-image-review>
    <dialog class="image-review" aria-labelledby="image-review-heading">
        <header class="image-review-head">
            <div>
                <h2 id="image-review-heading">Page images</h2>
                <bdi data-images-title></bdi>
            </div>
            <button type="button" data-images-close aria-label="Close image review" title="Close image review" autofocus>
                <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <div class="image-review-body">
            <section class="image-browser" aria-label="Images in page order">
                <div class="image-options">
                    <label>
                        <svg width="19" height="19" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                        <input type="search" data-images-search aria-label="Search page images" placeholder="Search page images" autocomplete="off" disabled>
                    </label>
                    <select data-images-filter aria-label="Filter page images" disabled>
                        <option value="all">All images</option>
                        <option value="empty">Empty alt text</option>
                        <option value="reused">Used again</option>
                        <option value="changed">Edited here</option>
                    </select>
                </div>
                <p data-images-count role="status"></p>
                <div data-images-list role="group" aria-label="Choose an image"></div>
                <button type="button" data-images-clear class="studio-button" hidden>Clear filters</button>
            </section>
            <section data-images-detail aria-label="Image settings" hidden>
                <button type="button" data-images-back>
                    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m14 5-7 7 7 7"/></svg>
                    Back to images
                </button>
                <div class="image-stepper">
                    <span data-images-index></span>
                    <button type="button" data-images-prev aria-label="Previous image" title="Previous image">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 5-7 7 7 7"/></svg>
                    </button>
                    <button type="button" data-images-next aria-label="Next image" title="Next image">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </div>
                <div data-images-photo></div>
                <div class="image-location">
                    <span data-images-source></span>
                    <h3 data-images-name></h3>
                    <p data-images-caption></p>
                </div>
                <label for="image-review-text">Image description <span>(alt text)</span></label>
                <textarea id="image-review-text" data-images-text rows="3" aria-describedby="image-review-help image-review-error" placeholder="Describe the useful details"></textarea>
                <div class="image-readout"><span data-images-status></span><span data-images-length></span></div>
                <p id="image-review-error" data-images-error role="alert"></p>
                <details data-images-before hidden>
                    <summary>Original description</summary>
                    <p></p>
                </details>
                <p id="image-review-help">Describe what matters here. Leave decorative images empty so screen readers skip them.</p>
                <div class="image-operations">
                    <button type="button" data-images-reset>Reset text</button>
                    <button type="button" data-images-decorative>Mark decorative</button>
                    <button type="button" data-images-copy aria-describedby="image-copy-help"></button>
                    <p id="image-copy-help" data-images-copy-help>Only other uses of this photo with the same original text will change. Separate edits stay as they are.</p>
                    <button type="button" data-images-content>Open in Content</button>
                </div>
            </section>
        </div>
        <footer class="image-review-foot">
            <p data-images-notice role="status"></p>
            <button type="button" class="studio-button" data-images-fix hidden>Check text</button>
            <button type="button" class="studio-button" data-images-retry hidden>Try again</button>
            <button type="button" class="studio-button" data-images-undo hidden>Undo copy</button>
            <button type="button" class="studio-button studio-primary" data-images-apply disabled>Apply</button>
        </footer>
        <div data-images-frame hidden></div>
    </dialog>
</template>

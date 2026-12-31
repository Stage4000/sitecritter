<template data-image-review>
    <dialog class="image-review" aria-labelledby="image-review-heading">
        <template data-dialog-stylesheet="/assets/builder-canvas-framing.css?v=1"></template>
        <template data-dialog-stylesheet="/assets/builder-canvas-web-photo.css?v=1"></template>
        <template data-dialog-stylesheet="/assets/builder-canvas-photo-reuse.css?v=photo-contact-checked-20261231"></template>
        <header class="image-review-head">
            <button type="button" data-images-back aria-label="Back to images">
                <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m14 5-7 7 7 7"/></svg>
                <span>Back to images</span>
            </button>
            <div class="image-review-title">
                <h2 id="image-review-heading">Page images</h2>
                <bdi data-images-title></bdi>
            </div>
            <div class="image-review-actions">
                <button type="button" data-images-batch class="studio-button" disabled>
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="6" y="3" width="15" height="14" rx="2"/><path d="M2 7v12a2 2 0 0 0 2 2h13M6 14l5-5 4 4 2-2 4 4"/>
                    </svg>
                    Replace several
                </button>
                <button type="button" data-images-view class="studio-button" disabled>
                    <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                        <path d="M2 12q10-16 20 0-10 16-20 0Z"/><circle cx="12" cy="12" r="3"/>
                    </svg>
                    Preview page
                </button>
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
                        <option value="starter">Starter images</option>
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
                <div class="image-stepper">
                    <span data-images-index></span>
                    <button type="button" data-images-prev aria-label="Previous image" title="Previous image">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 5-7 7 7 7"/></svg>
                    </button>
                    <button type="button" data-images-next aria-label="Next image" title="Next image">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </div>
                <div class="image-focus">
                    <div data-images-photo></div>
                    <button type="button" data-images-replace>
                        <svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">
                            <path d="M3 7h17m-5-5 5 5-5 5M21 17H4m5-5-5 5 5 5"/>
                        </svg>
                        Replace photo
                    </button>
                </div>
                <button type="button" data-images-web class="studio-button" aria-haspopup="dialog" hidden>
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round">
                        <path d="m3 3 6 6M3 9h6V3m12 18-6-6m6 0h-6v6M3 15v6h6m6-18h6v6"/>
                    </svg>
                    Make a smaller copy
                </button>
                <div class="photo-adjustments" hidden>
                    <p data-images-note></p>
                    <button type="button" data-images-restore>Restore photo</button>
                    <button type="button" data-images-reuse aria-haspopup="dialog" hidden>Replace other uses</button>
                </div>
                <div data-images-focus></div>
                <button type="button" data-images-framing class="studio-button" aria-haspopup="dialog" hidden>
                    <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round">
                        <path d="M11 16H2V4h17v3M6 20h5M9 16v4"/><rect x="14" y="9" width="8" height="12" rx="1.5"/><path d="M17.5 18h1"/>
                    </svg>
                    Compare crops
                </button>
                <div class="image-location">
                    <span data-images-source></span>
                    <h3 data-images-name></h3>
                    <p data-images-section></p>
                </div>
                <div data-images-gallery hidden>
                    <label for="image-review-caption">Gallery caption <span>(visible on the page)</span></label>
                    <input id="image-review-caption" type="text" data-images-caption maxlength="180"
                        aria-describedby="image-caption-error" placeholder="Optional text below the photo">
                    <p id="image-caption-error" data-images-caption-error role="alert"></p>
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
        <dialog data-images-leave role="alertdialog" aria-labelledby="image-leave-heading" aria-describedby="image-leave-help">
            <h3 id="image-leave-heading" data-images-leave-title></h3>
            <p id="image-leave-help">Your draft won’t change. Uploads stay in Media.</p>
            <button type="button" class="studio-button studio-primary" data-images-keep autofocus>Keep editing</button>
            <button type="button" class="studio-button" data-images-discard>Discard changes</button>
        </dialog>
        <div data-images-frame hidden></div>
        <template data-images-reuse-dialog>
            <dialog class="photo-reuse" aria-labelledby="reuse-title" aria-describedby="reuse-help">
                <header>
                    <h3 id="reuse-title">Replace other uses</h3>
                    <button type="button" data-reuse-close aria-label="Close without replacing photos" autofocus>
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 5 14 14M19 5 5 19"/></svg>
                    </button>
                </header>
                <div class="reuse-body">
                    <div class="reuse-pair">
                        <figure><div data-reuse-before></div><figcaption>Before</figcaption></figure>
                        <figure><div data-reuse-after></div><figcaption>After</figcaption></figure>
                    </div>
                    <p id="reuse-help">Selected photos start with the new file’s description. Crops reset and captions clear.</p>
                    <div class="reuse-heading">
                        <strong>On this page</strong>
                        <button type="button" data-reuse-all>Select all</button>
                    </div>
                    <div role="group" aria-label="Photos to replace" data-reuse-list></div>
                </div>
                <footer>
                    <p role="status" data-reuse-status></p>
                    <button type="button" class="studio-button" data-reuse-cancel>Cancel</button>
                    <button type="button" class="studio-button studio-primary" data-reuse-confirm disabled>Replace</button>
                </footer>
            </dialog>
        </template>
        <template data-images-web-dialog>
            <dialog class="web-photo" aria-labelledby="web-photo-title">
                <header>
                    <div>
                        <h2 id="web-photo-title">Make a smaller copy</h2>
                        <bdi data-web-name></bdi>
                    </div>
                    <button type="button" data-web-close aria-label="Close without changing the draft" title="Close" autofocus>
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                </header>
                <div class="web-photo-body">
                    <section aria-label="Photo comparison">
                        <div class="web-photo-stage">
                            <img alt="" data-web-preview hidden>
                            <span data-web-label aria-hidden="true"></span>
                        </div>
                        <div class="web-photo-switch" role="group" aria-label="Compare image quality">
                            <button type="button" data-web-original aria-pressed="true" disabled>
                                Original <small data-web-before></small>
                            </button>
                            <button type="button" data-web-copy aria-pressed="false" disabled>
                                JPG copy <small data-web-after></small>
                            </button>
                        </div>
                    </section>
                    <section aria-label="Copy settings">
                        <label>Longest side
                            <select data-web-size>
                                <option value="2400">Up to 2,400 px</option>
                                <option value="1600" selected>Up to 1,600 px</option>
                                <option value="1200">Up to 1,200 px</option>
                                <option value="800">Up to 800 px</option>
                            </select>
                        </label>
                        <p data-web-saving></p>
                        <p>Each use keeps its crop, caption and description.</p>
                        <label data-web-multiple hidden>
                            <input type="checkbox" data-web-all>
                            <span></span>
                        </label>
                        <p>Replace every use, even on other pages, to reduce release size.</p>
                    </section>
                </div>
                <footer>
                    <p role="status" data-web-status></p>
                    <button type="button" class="studio-button" data-web-retry hidden>Try again</button>
                    <button type="button" class="studio-button studio-primary" data-web-save disabled>Upload &amp; use copy</button>
                </footer>
            </dialog>
        </template>
        <template data-images-matching>
            <dialog class="photo-match" aria-labelledby="photo-match-heading">
                <header class="photo-review-bar">
                    <div>
                        <h2 id="photo-match-heading">Match photos to the page</h2>
                        <p>Choose where each photo goes. Pick a spot in use to swap.</p>
                    </div>
                    <button type="button" class="studio-button" data-match-cancel>Cancel</button>
                </header>
                <div class="photo-match-list" data-match-list></div>
                <template data-match-row>
                    <div class="photo-pair">
                        <div class="pair-from">
                            <span class="pair-thumbnail" data-match-from></span>
                            <label>
                                <span data-match-heading>Replace</span>
                                <select data-match-slot></select>
                            </label>
                        </div>
                        <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8">
                            <path d="M3 12h18m-7-7 7 7-7 7"/>
                        </svg>
                        <div class="pair-to">
                            <span class="pair-thumbnail" data-match-to></span>
                            <div><span>With</span><bdi data-match-name></bdi></div>
                        </div>
                    </div>
                </template>
                <footer class="photo-review-bar">
                    <p data-match-notice role="status"></p>
                    <button type="button" class="studio-button studio-primary" data-match-accept>Review changes</button>
                </footer>
            </dialog>
        </template>
        <?php require __DIR__ . '/builder-canvas-framing.php'; ?>
        <template data-images-preview>
            <dialog class="photo-preview" aria-labelledby="photo-preview-heading">
                <header class="photo-review-bar">
                    <button type="button" class="studio-button" data-photo-back autofocus>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" aria-hidden="true">
                            <path d="M20 12H4m7-7-7 7 7 7"/>
                        </svg>
                        Images
                    </button>
                    <h2 id="photo-preview-heading">Page preview</h2>
                    <div class="photo-preview-mode" role="group" aria-label="Preview width">
                        <button type="button" data-photo-size="1200" aria-pressed="true">Desktop</button>
                        <button type="button" data-photo-size="390" aria-pressed="false">Phone</button>
                    </div>
                    <button type="button" class="studio-button" data-photo-compare>Show original</button>
                </header>
                <div class="photo-preview-body">
                    <div data-photo-paper></div>
                    <div data-photo-state>
                        <p data-photo-message role="status">Preparing preview…</p>
                        <button type="button" data-photo-retry class="studio-button" hidden>Try again</button>
                    </div>
                </div>
                <footer class="photo-review-bar">
                    <button type="button" class="studio-button" data-photo-prev aria-label="Previous placement">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg>
                    </button>
                    <div class="preview-placement" role="status"><span data-photo-source></span><bdi data-photo-name></bdi></div>
                    <button type="button" class="studio-button" data-photo-next aria-label="Next placement">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                    </button>
                </footer>
            </dialog>
        </template>
    </dialog>
</template>

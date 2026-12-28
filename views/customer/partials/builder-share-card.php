<button type="button" data-share-open class="share-launch" aria-haspopup="dialog" hidden>
    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
        <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.5 10.5 7-4m-7 7 7 4"/>
    </svg>
    Link preview
    <small data-share-state></small>
    <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 5 7 7-7 7"/></svg>
</button>
<template data-share-template>
    <dialog class="share-editor" aria-labelledby="share-editor-name">
        <header>
            <button type="button" data-share-close class="studio-button" aria-label="Cancel link preview" title="Cancel link preview" autofocus>
                <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12H4m7-7-7 7 7 7"/></svg>
            </button>
            <h2 id="share-editor-name">Link preview</h2>
            <span data-share-page></span>
            <button type="button" data-share-jump class="studio-button">Preview</button>
            <button type="button" data-share-apply class="studio-button studio-primary" disabled>Apply</button>
        </header>
        <div class="share-body">
            <section class="share-stage" aria-label="Example preview">
                <div class="share-switch" role="group" aria-label="Preview layout">
                    <button type="button" data-share-layout="wide" aria-pressed="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="3" y="3" width="18" height="18" rx="3"/><path d="M3 14h18M7 17.5h7"/>
                        </svg>
                        Large
                    </button>
                    <button type="button" data-share-layout="compact" aria-pressed="false">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="2" y="5" width="20" height="14" rx="3"/><path d="M10 5v14m3-9h6m-6 4h4"/>
                        </svg>
                        Compact
                    </button>
                    <button type="button" data-share-layout="search" aria-pressed="false">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                        </svg>
                        Search
                    </button>
                    <button type="button" data-share-layout="compare" aria-pressed="false">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="2" y="4" width="20" height="16" rx="3"/><path d="M12 4v16m0-8h10"/>
                        </svg>
                        Compare
                    </button>
                </div>
                <div class="share-example">
                    <div class="share-list" data-share-list>
                        <div class="share-sample">
                            <h3 hidden></h3>
                            <article class="share-card" data-share-card="wide">
                                <canvas data-share-cover width="1200" height="630" hidden aria-hidden="true"></canvas>
                                <div class="share-copy">
                                    <div class="share-origin">
                                        <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7">
                                            <circle cx="12" cy="12" r="10"/><ellipse cx="12" cy="12" rx="4" ry="10"/><path d="M2 12h20"/>
                                        </svg>
                                        <span><?= e((string) ($website['name'] ?? '')) ?></span>
                                        <bdi data-share-path></bdi>
                                    </div>
                                    <strong data-share-heading></strong>
                                    <p data-share-excerpt></p>
                                </div>
                            </article>
                            <button type="button" data-share-shortened hidden></button>
                        </div>
                    </div>
                    <p data-share-hint></p>
                </div>
            </section>
            <section class="share-fields" aria-label="Sharing settings">
                <div class="share-field">
                    <h3>When shared</h3>
                    <div class="share-switch" role="group" aria-label="Link card">
                        <button type="button" data-share-mode="off">Off</button>
                        <button type="button" data-share-mode="text">Text only</button>
                        <button type="button" data-share-mode="photo">With photo</button>
                    </div>
                    <p data-share-help></p>
                </div>
                <div class="share-field" data-share-images hidden>
                    <h3>Page photos</h3>
                    <div class="share-grid" role="group" aria-label="Choose a page photo" data-share-choices></div>
                    <p data-share-photo-label></p>
                </div>
                <div class="share-field">
                    <h3>Search listing</h3>
                    <p>The link card uses the same title and description.</p>
                    <label class="studio-field">
                        <span class="studio-label">Search title <span aria-hidden="true" data-share-title-count></span></span>
                        <input type="text" data-share-title maxlength="255" autocomplete="off">
                    </label>
                    <label class="studio-field">
                        <span class="studio-label">Description <span aria-hidden="true" data-share-description-count></span></span>
                        <textarea rows="4" data-share-description></textarea>
                    </label>
                    <button type="button" data-share-intro hidden>Use opening text</button>
                </div>
            </section>
        </div>
        <footer>
            <span role="status" data-share-status></span>
            <button type="button" data-share-reset disabled>Reset</button>
        </footer>
    </dialog>
</template>

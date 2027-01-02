<template data-media-dialog>
    <dialog class="visual-media" aria-labelledby="media-heading">
        <template data-dialog-stylesheet="/assets/media-photo-queue.css?v=4"></template>
        <template data-dialog-stylesheet="/assets/builder-canvas-inspect.css"></template>
        <template data-media-inspection>
            <button class="inspect-open" type="button" aria-haspopup="dialog">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                    <circle cx="10" cy="10" r="6.5"/><path d="m15 15 6 6M7 10h6m-3-3v6"/>
                </svg>
            </button>
            <dialog class="inspect-window" aria-labelledby="inspect-title">
                <div class="inspect-top">
                    <div class="inspect-heading" aria-live="polite" aria-atomic="true">
                        <span data-inspect-index></span>
                        <h3 id="inspect-title" dir="auto"></h3>
                    </div>
                    <button type="button" class="studio-button inspect-close" aria-label="Close image preview" autofocus>
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M6 18 18 6"/></svg>
                    </button>
                </div>
                <div class="inspect-stage">
                    <div class="inspect-scroller" role="region" aria-label="Full image"></div>
                    <p class="inspect-notice" role="status"></p>
                </div>
                <div class="inspect-info">
                    <span data-inspect-size></span>
                    <p data-inspect-description dir="auto"></p>
                </div>
                <div class="inspect-actions">
                    <div class="inspect-arrows" role="group" aria-label="Browse these results">
                        <button type="button" class="studio-button" data-inspect-prev aria-label="Previous image">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" fill="none"><path d="m15 5-7 7 7 7"/></svg>
                        </button>
                        <button type="button" class="studio-button" data-inspect-next aria-label="Next image">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" fill="none"><path d="m9 5 7 7-7 7"/></svg>
                        </button>
                    </div>
                    <button type="button" class="studio-button inspect-zoom" disabled>Actual size</button>
                    <button type="button" class="studio-button studio-primary inspect-select" disabled>Select image</button>
                </div>
            </dialog>
        </template>
        <template data-gallery-queue>
            <?php require __DIR__ . '/media-photo-queue.php'; ?>
        </template>
        <header>
            <h2 id="media-heading">Choose an image</h2>
            <button type="button" class="studio-button" data-media-close aria-label="Close image library">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <div class="media-sources" role="group" aria-label="Image source">
            <button type="button" class="studio-button" data-source="site">Site images</button>
            <button type="button" class="studio-button" data-source="art">Illustrations</button>
            <button type="button" class="studio-button" data-source="upload" aria-label="Upload" title="Upload">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3m-5 5 5-5 5 5M4 14v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5"/></svg>
                <span>Upload</span>
            </button>
        </div>
        <template data-illustrations>
            <?php foreach (\App\Services\BuilderLibraryMedia::illustrations() as $illustration): ?>
                <option value="<?= e($illustration['path']) ?>" label="<?= e($illustration['title']) ?>"><?= e($illustration['alt']) ?></option>
            <?php endforeach; ?>
        </template>
        <div class="media-content">
            <div class="media-browser">
                <div class="media-search">
                    <label class="studio-field">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                        <input type="search" aria-label="Find images" placeholder="Search by name or description" autocomplete="off" maxlength="120">
                    </label>
                    <div class="media-turn" hidden>
                        <button type="button" class="studio-button" data-media-prev aria-label="Previous results">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m15 5-7 7 7 7"/></svg>
                        </button>
                        <button type="button" class="studio-button" data-media-next aria-label="Next results">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m9 5 7 7-7 7"/></svg>
                        </button>
                    </div>
                </div>
                <div class="media-results">
                    <p role="status" data-media-count></p>
                    <div class="media-grid" role="group" aria-label="Image choices"></div>
                    <div class="media-empty" hidden>
                        <strong></strong>
                        <button type="button" class="studio-button"></button>
                    </div>
                </div>
            </div>
            <section class="media-upload" aria-label="Upload to site" hidden>
                <label class="media-drop">
                    <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" aria-label="Choose a file">
                    <svg aria-hidden="true" width="48" height="48" viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m11 10 23-4a4 4 0 0 1 4 3l3 20M7 18a4 4 0 0 1 4-4h22a4 4 0 0 1 4 4v19a4 4 0 0 1-4 4H11a4 4 0 0 1-4-4z"/>
                        <path d="m8 36 9-9 6 6 7-9 7 8"/><circle cx="15" cy="22" r="2.5"/>
                    </svg>
                    <strong>Choose a file or drop it here</strong>
                    <span>JPG, PNG, GIF or WebP up to 2 MB</span>
                </label>
                <label class="studio-field">
                    <span class="studio-label">Library description (optional)</span>
                    <input type="text" maxlength="255" autocomplete="off" placeholder="Describe what the image shows">
                </label>
                <p>Website images are public files. Uploading saves this image to Media. You’ll choose when to add it to the page.</p>
            </section>
            <aside class="media-selection" aria-label="Image selection">
                <div class="media-preview">
                    <img alt="" hidden>
                    <svg aria-hidden="true" width="92" height="68" viewBox="0 0 92 68" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round">
                        <g transform="rotate(-12 43 34)"><rect x="12" y="10" width="54" height="39" rx="5" fill="var(--canvas-glow)"/></g>
                        <g transform="rotate(6 50 34)"><rect x="20" y="14" width="58" height="42" rx="5" fill="var(--studio-surface)"/>
                            <path d="M21 48 36 32l8 8 12-15 21 23" fill="var(--canvas-glow)"/><circle cx="32" cy="25" r="4"/></g>
                    </svg>
                </div>
                <strong data-media-name></strong>
                <span data-media-size></span>
                <label class="studio-field" data-media-description hidden>
                    <span class="studio-label">Description on this page</span>
                    <textarea rows="4" maxlength="255" autocomplete="off" placeholder="Describe this image"></textarea>
                </label>
                <p data-media-help></p>
                <div class="media-order" role="group" aria-label="Selection order" hidden></div>
            </aside>
        </div>
        <footer>
            <span data-media-message role="status"></span>
            <button type="button" class="studio-button" data-media-cancel>Cancel</button>
            <button type="button" class="studio-button studio-primary" data-media-apply disabled>Use image</button>
        </footer>
    </dialog>
</template>

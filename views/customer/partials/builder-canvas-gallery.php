<link rel="stylesheet" href="/assets/builder-canvas-gallery.css?v=1">
<template data-gallery-editor>
    <dialog class="visual-organize gallery-edit" aria-labelledby="gallery-edit-title" data-view="blocks">
        <header class="organize-head">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                <rect x="3" y="4" width="18" height="16" rx="2"/><path d="m3 16 5-5 5 5 3-3 5 5"/><circle cx="16" cy="9" r="1.5"/>
            </svg>
            <h2 id="gallery-edit-title">Arrange photos</h2>
            <span data-organize-page></span>
            <button type="button" data-organize-view class="studio-button" aria-expanded="false" aria-controls="organize-preview">Preview</button>
            <button type="button" data-gallery-close aria-label="Close gallery editor" title="Close">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <div class="organize-work">
            <section class="organize-sidebar" aria-label="Gallery order and text">
                <div class="organize-summary">
                    <strong data-gallery-count></strong>
                    <button type="button" data-gallery-compact aria-pressed="false" title="Sort in a compact list">
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 5h4M10 5h11M3 12h4M10 12h11M3 19h4M10 19h11"/></svg>
                        Compact
                    </button>
                    <button type="button" data-gallery-undo disabled>Undo move</button>
                </div>
                <ol data-gallery-list aria-label="Photos in draft order"></ol>
                <template data-gallery-row>
                    <li>
                        <button type="button" data-gallery-select aria-pressed="false" aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown Alt+Home Alt+End">
                            <i data-grip aria-hidden="true" title="Drag to move"></i>
                            <b data-gallery-number></b>
                            <small data-gallery-label></small>
                        </button>
                        <label class="gallery-position">Move to<select data-gallery-position></select></label>
                        <div class="gallery-move">
                            <button type="button" data-gallery-earlier title="Move earlier">
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20V4m-7 7 7-7 7 7"/></svg>
                            </button>
                            <button type="button" data-gallery-later title="Move later">
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 4v16m-7-7 7 7 7-7"/></svg>
                            </button>
                        </div>
                        <div class="gallery-copy">
                            <label>Caption<input type="text" data-gallery-caption placeholder="Optional text below this photo"></label>
                            <label>Accessibility
                                <select data-gallery-mode>
                                    <option value="inherit">Use default description</option>
                                    <option value="custom">Write alt text</option>
                                    <option value="decorative">Decorative image</option>
                                </select>
                            </label>
                            <label hidden>Alt text<input type="text" data-gallery-alt placeholder="Describe what matters"></label>
                            <p data-gallery-hint></p>
                            <p data-gallery-error hidden></p>
                        </div>
                    </li>
                </template>
            </section>
            <?php require __DIR__ . '/builder-canvas-order-preview.php'; ?>
        </div>
        <footer class="organize-footer">
            <div role="status" aria-atomic="true"><strong data-gallery-summary></strong><p data-gallery-note></p></div>
            <button type="button" class="studio-button" data-gallery-retry hidden>Retry preview</button>
            <button type="button" class="studio-button" data-gallery-cancel>Cancel</button>
            <button type="button" class="studio-button studio-primary" data-gallery-apply disabled>Apply changes</button>
        </footer>
        <dialog data-gallery-leave aria-labelledby="gallery-leave-title" aria-describedby="gallery-leave-help">
            <h3 id="gallery-leave-title">Discard gallery changes?</h3>
            <p id="gallery-leave-help">Your page will keep the order and text it had when you opened this editor.</p>
            <button type="button" class="studio-button studio-primary" data-gallery-keep>Keep editing</button>
            <button type="button" class="studio-button" data-gallery-discard>Discard changes</button>
        </dialog>
    </dialog>
</template>

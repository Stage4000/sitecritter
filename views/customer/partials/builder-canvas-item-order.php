<template data-item-order>
    <dialog class="visual-organize item-order" aria-labelledby="item-order-title" aria-describedby="item-order-help" data-view="blocks">
        <header class="organize-head">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="M4 6h10M4 12h7M4 18h4M18 4v16m-3-3 3 3 3-3"/></svg>
            <h2 id="item-order-title"></h2>
            <span data-organize-page></span>
            <button type="button" data-organize-view class="studio-button" aria-expanded="false" aria-controls="organize-preview">Preview</button>
            <button type="button" data-order-close title="Cancel" aria-label="Cancel arranging">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="1.8"><path d="M6 6l12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <div class="organize-work">
            <section class="organize-sidebar" aria-label="Item order">
                <div class="organize-summary">
                    <strong data-order-count></strong>
                    <button type="button" data-order-reset disabled>Reset order</button>
                </div>
                <ol data-order-list aria-label="Items in draft order"></ol>
                <div class="organize-actions">
                    <div class="item-moves" role="group" aria-label="Move selected item">
                        <button type="button" data-order-move="Home" aria-label="Move to first" aria-keyshortcuts="Alt+Home">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M5 4h14M12 20V8m-5 5 5-5 5 5"/></svg>First
                        </button>
                        <button type="button" data-order-move="ArrowUp" aria-label="Move up" aria-keyshortcuts="Alt+ArrowUp">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M12 20V4m-6 6 6-6 6 6"/></svg>Up
                        </button>
                        <button type="button" data-order-move="ArrowDown" aria-label="Move down" aria-keyshortcuts="Alt+ArrowDown">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M12 4v16m-6-6 6 6 6-6"/></svg>Down
                        </button>
                        <button type="button" data-order-move="End" aria-label="Move to last" aria-keyshortcuts="Alt+End">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M5 20h14M12 4v12m-5-5 5 5 5-5"/></svg>Last
                        </button>
                    </div>
                    <p id="item-order-help">Drag a grip or select an item and use the move buttons. Alt + ↑ or ↓ moves the selected item.</p>
                </div>
            </section>
            <?php require __DIR__ . '/builder-canvas-order-preview.php'; ?>
        </div>
        <footer class="organize-footer">
            <div role="status" aria-atomic="true"><strong data-order-summary></strong><p data-order-note></p></div>
            <button type="button" data-order-retry class="studio-button" hidden>Retry preview</button>
            <button type="button" data-order-undo class="studio-button" disabled>
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m8 4-5 5 5 5M3 9h12a6 6 0 1 1 0 12h-5"/></svg>
                Undo
            </button>
            <button type="button" data-order-apply class="studio-button studio-primary" disabled>Apply order</button>
        </footer>
    </dialog>
</template>
<?php require __DIR__ . '/builder-canvas-list.php'; ?>
<?php require __DIR__ . '/builder-canvas-gallery.php'; ?>

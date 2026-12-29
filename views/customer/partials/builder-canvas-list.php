<template data-item-list-template>
    <dialog class="visual-organize item-list-editor" aria-labelledby="edit-list-title" data-view="blocks">
        <header class="organize-head">
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M3 14h18M10 9v11"/>
            </svg>
            <h2 id="edit-list-title"></h2>
            <span data-organize-page></span>
            <button type="button" data-organize-view class="studio-button" aria-expanded="false" aria-controls="organize-preview">Preview</button>
            <button type="button" data-list-close title="Cancel" aria-label="Cancel list editing">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l10 10M5 15L15 5"/></svg>
            </button>
        </header>
        <div class="organize-work">
            <section class="organize-sidebar" aria-label="List content">
                <div class="organize-summary">
                    <strong data-list-count></strong>
                    <button type="button" data-list-undo hidden></button>
                    <button type="button" data-list-paste aria-expanded="false" aria-controls="edit-list-paste">Paste rows</button>
                </div>
                <div id="edit-list-paste" hidden>
                    <label for="edit-list-source" data-list-format></label>
                    <p id="edit-list-guide">Copy two columns without headers, or separate each pair with a vertical bar ( | ). Use one line per row.</p>
                    <textarea id="edit-list-source" rows="4" spellcheck="false" aria-describedby="edit-list-guide edit-list-problem"></textarea>
                    <label for="edit-list-mode">Start at</label>
                    <select id="edit-list-mode" aria-describedby="edit-list-effect">
                        <option value="append">End of list</option>
                        <option value="update">Row 1</option>
                    </select>
                    <p id="edit-list-effect" data-list-effect role="status"></p>
                    <p role="alert" id="edit-list-problem"></p>
                </div>
                <div data-list-edit>
                    <p data-list-help></p>
                    <div data-list-rows></div>
                    <button type="button" data-list-add></button>
                </div>
            </section>
            <?php require __DIR__ . '/builder-canvas-order-preview.php'; ?>
        </div>
        <footer class="organize-footer">
            <div role="status" aria-atomic="true"><strong data-list-summary></strong><p data-list-note></p></div>
            <button type="button" data-list-back class="studio-button" hidden>Cancel paste</button>
            <button type="button" data-list-insert class="studio-button studio-primary" hidden>Review rows</button>
            <button type="button" data-list-retry class="studio-button" hidden>Retry preview</button>
            <button type="button" data-list-reset class="studio-button" disabled>Reset list</button>
            <button type="button" data-list-apply class="studio-button studio-primary" disabled>Apply changes</button>
        </footer>
        <dialog data-list-leave aria-labelledby="edit-list-discard-title" aria-describedby="edit-list-discard-note">
            <h3 id="edit-list-discard-title"></h3>
            <p id="edit-list-discard-note"></p>
            <button type="button" class="studio-button studio-primary" data-list-keep>Keep editing</button>
            <button type="button" class="studio-button" data-list-discard></button>
        </dialog>
    </dialog>
</template>

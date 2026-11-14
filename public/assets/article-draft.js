(() => {
    'use strict';
    const editor = document.querySelector('[data-article-draft]');
    if (!editor) return;
    let changed = editor.dataset.unsaved === 'true';
    const savePaused = editor.dataset.savePaused === 'true';
    const status = document.getElementById('article-save-status');
    const edited = () => {
        changed = true;
        if (!status) return;
        status.textContent = savePaused
            ? 'Your edits stay on this page while you check what was saved.'
            : 'You have unsaved changes. Choose Save draft when ready.';
    };
    editor.addEventListener('input', edited);
    editor.addEventListener('change', edited);
    if (!savePaused) editor.addEventListener('submit', () => { changed = false; });
    window.addEventListener('beforeunload', event => { if (!changed) return; event.preventDefault(); event.returnValue = ''; });
})();

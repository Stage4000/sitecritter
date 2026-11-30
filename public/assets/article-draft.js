(() => {
    'use strict';
    const editor = document.querySelector('[data-article-draft]');
    if (!editor) return;
    let changed = editor.dataset.unsaved === 'true';
    const savePaused = editor.dataset.savePaused === 'true';
    const status = document.getElementById('article-save-status');
    const controls = Array.from(editor.querySelectorAll('input, textarea, select'));
    const originalValues = controls.map(control => {
        if (control.tagName === 'SELECT') {
            const selected = Array.from(control.options).find(option => option.defaultSelected);
            return (selected || control.options[0])?.value ?? '';
        }
        return control.defaultValue;
    });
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
    window.addEventListener('pageshow', () => {
        // History can restore field values without input/change events, including
        // a cached document whose submit handler previously released the guard.
        if (!changed && controls.some((control, index) => control.value !== originalValues[index])) {
            changed = true;
            if (status) status.textContent = 'This page contains restored edits. Check the latest saved draft before saving again.';
        }
    });
    window.addEventListener('beforeunload', event => { if (!changed) return; event.preventDefault(); event.returnValue = ''; });
})();

(() => {
    'use strict';
    const editor = document.querySelector('[data-store-draft]');
    if (!editor || editor.querySelector('[data-store-settings-form], [data-store-product-form]')?.dataset.inlineActive === 'true') return;
    const retained = editor.dataset.unsaved === 'true';
    let changed = retained;
    const paused = editor.dataset.savePaused === 'true';
    const status = document.getElementById('store-save-status');
    const originalStatus = status?.textContent;
    const controls = Array.from(editor.querySelectorAll('input, textarea, select'));
    const original = controls.map(control => control.tagName === 'SELECT'
        ? (Array.from(control.options).find(option => option.defaultSelected) || control.options[0])?.value ?? ''
        : control.defaultValue);
    const edited = () => {
        const different = controls.some((control, index) => control.value !== original[index]);
        // Exact undo is clean only on a fresh form. Retained validation or
        // recovery data remains unconfirmed even at its original values.
        changed = retained || different;
        if (status) status.textContent = !different ? originalStatus : paused
            ? 'Keep this page open while you compare your edits with the saved details.'
            : 'You have unsaved changes. Save when you are ready.';
    };
    editor.addEventListener('input', edited);
    editor.addEventListener('change', edited);
    if (!paused) editor.addEventListener('submit', () => { changed = false; });
    window.addEventListener('pageshow', edited);
    window.addEventListener('beforeunload', event => {
        if (!changed) return;
        event.preventDefault();
        event.returnValue = '';
    });
})();

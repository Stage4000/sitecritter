(() => {
    'use strict';
    const editor = document.querySelector('[data-store-draft]');
    if (!editor || editor.querySelector('[data-store-settings-form], [data-store-product-form]')?.dataset.inlineActive === 'true') return;
    let changed = editor.dataset.unsaved === 'true';
    const paused = editor.dataset.savePaused === 'true';
    const status = document.getElementById('store-save-status');
    const controls = Array.from(editor.querySelectorAll('input, textarea, select'));
    const original = controls.map(control => control.tagName === 'SELECT'
        ? (Array.from(control.options).find(option => option.defaultSelected) || control.options[0])?.value ?? ''
        : control.defaultValue);
    const edited = () => {
        changed = true;
        if (status) status.textContent = paused
            ? 'Keep this page open while you compare your edits with the saved details.'
            : 'You have unsaved changes. Save when you are ready.';
    };
    editor.addEventListener('input', edited);
    editor.addEventListener('change', edited);
    if (!paused) editor.addEventListener('submit', () => { changed = false; });
    window.addEventListener('pageshow', () => {
        if (!changed && controls.some((control, index) => control.value !== original[index])) edited();
    });
    window.addEventListener('beforeunload', event => {
        if (!changed) return;
        event.preventDefault();
        event.returnValue = '';
    });
})();

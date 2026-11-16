(() => {
    'use strict';
    const editor = document.querySelector('[data-paid-offer-draft]');
    if (!editor) return;
    const retained = editor.dataset.unsaved === 'true';
    const paused = editor.dataset.paused === 'true';
    const status = editor.querySelector('#paid-offer-save-status');
    const fields = Array.from(editor.querySelectorAll('input:not([type="hidden"]), select'));
    const hasPages = fields.some(field => field.name === 'pages[]');
    const original = fields.map(field => field.type === 'checkbox' ? field.defaultChecked
        : field.tagName === 'SELECT' ? (Array.from(field.options).find(option => option.defaultSelected) || field.options[0])?.value
            : field.defaultValue);
    let changed = retained;
    const check = () => {
        changed = retained || fields.some((field, index) => (field.type === 'checkbox' ? field.checked : field.value) !== original[index]);
        if (!hasPages && !paused) {
            if (status) status.textContent = 'Add a page to this website before saving an offer. Typed edits are not saved.';
            return;
        }
        if (status) status.textContent = changed
            ? paused ? 'Keep this tab open while you compare your edits with the saved draft.'
                : 'You have unsaved offer changes. Choose Save and review draft when ready.'
            : 'Choose Save and review draft to keep changes. Nothing is published.';
    };
    editor.addEventListener('input', check);
    editor.addEventListener('change', check);
    window.addEventListener('pageshow', check);
    editor.querySelector('form')?.addEventListener('submit', () => { if (!paused) changed = false; });
    window.addEventListener('beforeunload', event => {
        if (!changed) return;
        event.preventDefault(); event.returnValue = '';
    });
})();

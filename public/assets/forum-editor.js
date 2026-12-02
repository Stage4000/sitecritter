(() => {
    'use strict';
    const workspace = document.querySelector('[data-forum-editor]');
    const editor = workspace?.querySelector('[data-forum-editor-fields]');
    if (!editor || editor.dataset.inlineActive === 'true') return;
    const fields = Array.from(editor.querySelectorAll('[data-draft-field]'));
    const retained = workspace.dataset.unsaved === 'true';
    const paused = workspace.dataset.paused === 'true';
    const status = workspace.querySelector('#forum-editor-status');
    let changed = retained;
    const check = () => {
        changed = retained || fields.some(field => field.value !== field.defaultValue);
        if (status) status.textContent = changed
            ? paused ? 'Keep this page open while you compare your text with the saved details.'
                : `You have unsaved changes. Choose ${workspace.dataset.saveAction} when ready.`
            : `Choose ${workspace.dataset.saveAction} to keep your changes. Nothing is published.`;
    };
    editor.addEventListener('input', check);
    window.addEventListener('pageshow', check);
    editor.addEventListener('submit', () => { if (!paused) changed = false; });
    for (const action of workspace.querySelectorAll('form')) {
        if (action === editor) continue;
        action.addEventListener('submit', event => {
            if (!changed) return;
            if (!window.confirm('Continue with this action? Your unsaved edits will not be saved. Cancel to keep editing.')) {
                event.preventDefault();
                return;
            }
            changed = false;
        });
    }
    window.addEventListener('beforeunload', event => {
        if (!changed) return;
        event.preventDefault(); event.returnValue = '';
    });
})();

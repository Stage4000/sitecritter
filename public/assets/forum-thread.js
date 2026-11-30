(() => {
    'use strict';
    const workspace = document.querySelector('[data-forum-thread]');
    const editor = workspace?.querySelector('[data-thread-editor]');
    if (!editor) return;
    const fields = Array.from(editor.querySelectorAll('input[name="title"], textarea[name="body"]'));
    const retained = workspace.dataset.unsaved === 'true';
    const paused = workspace.dataset.paused === 'true';
    const status = editor.querySelector('[role="status"]');
    let changed = retained;
    const check = () => {
        changed = retained || fields.some(field => field.value !== field.defaultValue);
        if (status) status.textContent = changed
            ? paused ? 'Your edits stay on this page while you compare them with the saved thread.'
                : 'You have unsaved thread changes. Choose Save thread when ready.'
            : 'Choose Save thread to keep edits. Nothing is published.';
    };
    editor.addEventListener('input', check);
    // Back/forward can restore field values without an input event, even after
    // submitting the old document released its navigation warning.
    window.addEventListener('pageshow', check);
    editor.addEventListener('submit', () => { if (!paused) changed = false; });
    for (const action of workspace.querySelectorAll('form')) {
        if (action === editor) continue;
        action.addEventListener('submit', event => {
            if (!changed) return;
            // Ask before the POST, not only after the server action completed.
            if (!window.confirm('Continue with this thread action? Your unsaved thread edits will not be saved. Cancel to keep editing.')) {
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

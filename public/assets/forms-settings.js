(() => {
    'use strict';
    const workspace = document.querySelector('[data-forms-settings]');
    if (!workspace) return;
    const form = workspace.querySelector('.email-settings-form');
    if (!form || form.dataset.inlineActive === 'true') return;
    const fields = Array.from(form.querySelectorAll('input[name="recipient"], input[name="enabled"]'));
    const retained = workspace.dataset.unsaved === 'true';
    const paused = workspace.dataset.savePaused === 'true';
    const status = workspace.querySelector('#forms-settings-status');
    let changed = retained;
    let pendingSubmission = null;
    const check = () => {
        pendingSubmission = null;
        changed = retained || fields.some(field => field.type === 'checkbox'
            ? field.checked !== field.defaultChecked : field.value !== field.defaultValue);
        if (status) status.textContent = changed
            ? paused ? 'Saving is paused. Keep this page open while you compare your edits with a fresh copy.'
                : 'You have unsaved email settings. Choose Save email settings when ready.'
            : 'Choose Save email settings to keep changes.';
    };
    form.addEventListener('input', check);
    form.addEventListener('change', check);
    window.addEventListener('pageshow', check);
    form.addEventListener('submit', event => {
        if (!paused) pendingSubmission = event;
    });
    window.addEventListener('beforeunload', event => {
        // A later handler can cancel submit after our listener has run.
        if (!changed || (pendingSubmission && !pendingSubmission.defaultPrevented)) return;
        event.preventDefault(); event.returnValue = '';
    });
})();

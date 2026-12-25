(() => {
    'use strict';
    const workspace = document.querySelector('[data-forum-reply], [data-forum-decision]');
    if (!workspace) return;
    const decision = workspace.hasAttribute('data-forum-decision');
    const body = workspace.querySelector(decision ? 'textarea[name="reason"]' : 'textarea[name="body"]');
    if (!body) return;
    const status = document.getElementById(decision ? 'forum-decision-status' : 'forum-reply-status');
    const retained = workspace.dataset.unsaved === 'true';
    const originalStatus = status?.textContent;
    let changed = retained;
    const paused = workspace.dataset.paused === 'true';
    const edited = () => {
        const different = body.value !== body.defaultValue;
        // Returning to a fresh form's exact text is not a pending edit.
        // A retained, unconfirmed server response still needs protection.
        changed = retained || different;
        if (status) status.textContent = !different ? originalStatus : paused
            ? 'Keep this page open while you compare your text with the saved details.'
            : decision ? 'You have an unsaved reason. Confirm the action when you are ready.'
                : 'You have an unsaved reply. Save when you are ready.';
    };
    // Preview only the current plain text; never submit, parse HTML or persist it.
    const previewButton = workspace.querySelector('[data-reply-preview]');
    const preview = workspace.querySelector('#forum-reply-preview');
    if (previewButton && preview) {
        const closePreview = () => {
            preview.hidden = true;
            previewButton.setAttribute('aria-expanded', 'false');
        };
        previewButton.hidden = false;
        previewButton.addEventListener('click', () => {
            preview.querySelector('[data-reply-preview-text]').textContent = body.value || 'No reply text yet.';
            preview.hidden = false;
            previewButton.setAttribute('aria-expanded', 'true');
            preview.querySelector('h3').focus();
        });
        preview.querySelector('[data-reply-edit]').addEventListener('click', () => {
            closePreview();
            body.focus();
        });
        // A changed draft invalidates the snapshot rather than showing old text.
        body.addEventListener('input', closePreview);
        window.addEventListener('pageshow', closePreview);
    }
    body.addEventListener('input', edited);
    if (!paused) body.form?.addEventListener('submit', () => { changed = false; });
    window.addEventListener('pageshow', edited);
    window.addEventListener('beforeunload', event => {
        if (!changed) return;
        event.preventDefault(); event.returnValue = '';
    });
})();

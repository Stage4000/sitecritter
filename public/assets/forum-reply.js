(() => {
    'use strict';
    const workspace = document.querySelector('[data-forum-reply]');
    if (!workspace) return;
    const body = workspace.querySelector('textarea[name="body"]');
    if (!body) return;
    const status = document.getElementById('forum-reply-status');
    let changed = workspace.dataset.unsaved === 'true';
    const paused = workspace.dataset.paused === 'true';
    const edited = () => {
        changed = true;
        if (status) status.textContent = paused
            ? 'Keep this page open while you compare your reply with the saved messages.'
            : 'You have an unsaved reply. Save when you are ready.';
    };
    body.addEventListener('input', edited);
    if (!paused) body.form?.addEventListener('submit', () => { changed = false; });
    window.addEventListener('pageshow', () => { if (body.value !== body.defaultValue) edited(); });
    window.addEventListener('beforeunload', event => {
        if (!changed) return;
        event.preventDefault(); event.returnValue = '';
    });
})();

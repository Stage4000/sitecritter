(() => {
    'use strict';
    const workspace = document.querySelector('[data-forum-reply], [data-forum-decision]');
    if (!workspace) return;
    const decision = workspace.hasAttribute('data-forum-decision');
    const body = workspace.querySelector(decision ? 'textarea[name="reason"]' : 'textarea[name="body"]');
    if (!body) return;
    const status = document.getElementById(decision ? 'forum-decision-status' : 'forum-reply-status');
    let changed = workspace.dataset.unsaved === 'true';
    const paused = workspace.dataset.paused === 'true';
    const edited = () => {
        changed = true;
        if (status) status.textContent = paused
            ? 'Keep this page open while you compare your text with the saved details.'
            : decision ? 'You have an unsaved reason. Confirm the action when you are ready.'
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

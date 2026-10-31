(() => {
    'use strict';
    const form = document.querySelector('[data-article-draft]');
    if (!form) return;
    let changed = form.dataset.unsaved === 'true';
    const status = document.getElementById('article-save-status');
    const edited = () => { changed = true; if (status) status.textContent = 'You have unsaved changes. Choose Save draft when ready.'; };
    form.addEventListener('input', edited);
    form.addEventListener('change', edited);
    form.addEventListener('submit', () => { changed = false; });
    window.addEventListener('beforeunload', event => { if (!changed) return; event.preventDefault(); event.returnValue = ''; });
})();

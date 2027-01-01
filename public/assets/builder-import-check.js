(() => {
    'use strict';
    const form = document.querySelector('[data-site-source-import]');
    if (!form || !window.fetch || !window.AbortController || !window.SubmitEvent || !('submitter' in SubmitEvent.prototype)) return;
    const button = form.querySelector('[data-check-source]');
    const queue = form.querySelector('[data-queue-source]');
    const result = form.querySelector('[data-check-result]');
    const file = form.elements.namedItem('import_file');
    const token = form.elements.namedItem('_csrf');
    const approval = form.elements.namedItem('replace_drafts');
    if (!button || !queue || !result || !token || !file) return;
    let active;

    function reset() {
        if (active) active.abort();
        active = null;
        queue.disabled = false;
        result.replaceChildren();
        button.removeAttribute('aria-disabled');
        if (approval) approval.checked = false;
    }

    file.addEventListener('change', reset);
    window.addEventListener('pageshow', event => { if (event.persisted) reset(); });
    form.addEventListener('submit', async event => {
        if (event.submitter !== button) return;
        event.preventDefault();
        if (active || !file.reportValidity()) return;
        const source = file.files[0];
        if (!source) return;
        const request = new AbortController();
        active = request;
        queue.disabled = true;
        const timeout = setTimeout(() => request.abort(), 30000);
        button.setAttribute('aria-disabled', 'true');
        result.textContent = 'Checking your file…';
        const data = new FormData();
        data.append('_csrf', token.value);
        data.append('import_file', source);
        try {
            const reply = await fetch(button.formAction, {
                method: 'POST', body: data, headers: {Accept: 'application/json'},
                mode: 'same-origin', redirect: 'error', signal: request.signal,
            });
            if (![200, 422].includes(reply.status) || !reply.headers.get('content-type')?.startsWith('application/json')) {
                throw new Error();
            }
            const {heading, paths, note} = await reply.json();
            if (active !== request || file.files[0] !== source) return;
            if (typeof heading !== 'string' || !Array.isArray(paths) || typeof note !== 'string') throw new Error();
            const title = document.createElement('strong');
            title.textContent = heading;
            const list = document.createElement('ul');
            for (const path of paths) {
                const row = document.createElement('li');
                row.dir = 'auto';
                row.textContent = path;
                list.append(row);
            }
            const detail = document.createElement('p');
            detail.textContent = note + ' Nothing was queued.';
            result.replaceChildren(title, ...(paths.length ? [list] : []), detail);
        } catch {
            if (active === request) result.textContent = 'Could not check the file. Nothing was queued. Refresh Builder and try again.';
        } finally {
            clearTimeout(timeout);
            if (active === request) {
                active = null;
                queue.disabled = false;
                button.removeAttribute('aria-disabled');
            }
        }
    });
})();

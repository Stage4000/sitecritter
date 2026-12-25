(() => {
    'use strict';
    const root = document.querySelector('[data-forum-editor]');
    if (!root || root.dataset.paused === 'true' || !window.fetch || !window.AbortController || !window.FormData || !window.URLSearchParams) return;
    const form = root.querySelector('[data-forum-editor-fields]');
    const name = form?.elements.namedItem('name');
    const description = form?.elements.namedItem('description');
    const revision = form?.elements.namedItem('revision');
    const identity = form?.elements.namedItem('category_identity');
    const button = form?.querySelector('button[type=submit]');
    const status = root.querySelector('#forum-editor-status');
    const feedback = root.querySelector('[data-category-feedback]');
    const error = root.querySelector('[data-category-error]');
    const recovery = root.querySelector('[data-category-recovery]');
    if (!form || !name || !description || !revision || !identity || !button || !status || !feedback || !error || !recovery) return;
    const normalize = value => value.replace(/\r\n?/g, '\n').replace(/^[\p{Z}\s]+|[\p{Z}\s]+$/gu, '');
    const valid = value => value && typeof value === 'object' && value.identity === identity.value
        && typeof value.revision === 'string' && /^[1-9][0-9]{0,9}$/.test(value.revision) && Number(value.revision) <= 4294967295
        && typeof value.values?.name === 'string' && [...value.values.name].length <= 80 && value.values.name !== ''
        && typeof value.values?.description === 'string' && [...value.values.description].length <= 400
        && !/[\x00-\x1F\x7F]/.test(value.values.name) && !/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/.test(value.values.description)
        && normalize(value.values.name) === value.values.name && normalize(value.values.description) === value.values.description;
    let saved;
    try { saved = JSON.parse(root.querySelector('[data-category-snapshot]').textContent); } catch { return; }
    if (!valid(saved) || saved.revision !== revision.value) return;
    const stateForms = [...root.querySelectorAll('[data-category-state]')];
    let retained = root.dataset.unsaved === 'true';
    let pending = null, paused = false, uncertain = false, leaving = false, generation = 0;
    const changed = () => retained || name.value !== saved.values.name || description.value !== saved.values.description;
    const update = () => {
        // Keep keyboard focus on Save while the receipt is pending. Archive/restore remain blocked.
        const moveToRecovery = paused && document.activeElement === button;
        button.disabled = paused;
        button.classList.toggle('disabled', !!pending && !paused);
        if (pending && !paused) button.setAttribute('aria-disabled', 'true');
        else button.removeAttribute('aria-disabled');
        if (moveToRecovery) recovery.focus();
        for (const action of stateForms) for (const control of action.querySelectorAll('button')) control.disabled = !!pending || paused;
        root.dataset.unsaved = changed() || uncertain || !!pending ? 'true' : 'false';
        root.dataset.paused = paused ? 'true' : 'false';
        form.setAttribute('aria-busy', pending ? 'true' : 'false');
        status.textContent = paused ? 'Saving is paused. Keep this copy open while you compare the saved category.'
            : pending ? 'Saving category… You can keep typing.'
                : changed() ? 'You have unsaved category changes. Choose Save category when ready.'
                    : 'Category details are saved. Nothing is published.';
    };
    const clearError = () => { feedback.hidden = true; };
    const pause = message => {
        paused = true; uncertain = true;
        feedback.hidden = false; error.textContent = message; recovery.hidden = false;
    };
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending || paused || !form.reportValidity()) return;
        const raw = { name: name.value, description: description.value };
        const sentRevision = revision.value;
        const operation = { controller: new AbortController(), generation: ++generation };
        const body = new URLSearchParams(new FormData(form));
        const timer = setTimeout(() => operation.controller.abort(), 30000);
        pending = operation; clearError(); update();
        try {
            const response = await fetch(form.getAttribute('action'), { method: 'POST', credentials: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json' }, body, signal: operation.controller.signal });
            if (response.headers.get('content-type')?.split(';')[0].trim().toLowerCase() !== 'application/json') throw new Error('Unverified response');
            const result = await response.json();
            if (operation.generation !== generation) return;
            if (response.ok && result?.ok === true && valid(result.snapshot)
                && Number(result.snapshot.revision) === Number(sentRevision) + 1
                && result.snapshot.values.name === normalize(raw.name) && result.snapshot.values.description === normalize(raw.description)) {
                saved = result.snapshot; revision.value = saved.revision;
                if (name.value === raw.name) name.value = saved.values.name;
                if (description.value === raw.description) description.value = saved.values.description;
                for (const action of stateForms) action.elements.namedItem('revision').value = saved.revision;
                retained = false; uncertain = false;
            } else if (response.status === 422 && result?.ok === false && typeof result.errors?.category === 'string') {
                feedback.hidden = false; error.textContent = result.errors.category;
            } else {
                pause(response.status === 409 ? 'The saved category changed. Compare a fresh copy before making another change.'
                    : 'Saving could not be confirmed. Keep your text and compare a fresh copy before making another change.');
            }
        } catch {
            if (operation.generation === generation) pause('Saving could not be confirmed. Keep your text and compare a fresh copy before making another change.');
        } finally {
            clearTimeout(timer);
            if (operation.generation === generation) {
                pending = null; update();
            }
        }
    });
    form.addEventListener('input', () => { retained = false; if (!paused) clearError(); update(); });
    for (const action of stateForms) action.addEventListener('submit', event => {
        if (pending || paused) { event.preventDefault(); return; }
        if (changed() && !window.confirm('Continue with this action? Your unsaved edits will not be saved. Cancel to keep editing.')) {
            event.preventDefault(); return;
        }
        leaving = true;
    });
    window.addEventListener('beforeunload', event => {
        if (leaving || (!changed() && !pending && !uncertain)) return;
        event.preventDefault(); event.returnValue = '';
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        ++generation; pending?.controller.abort(); pending = null; leaving = false;
        pause('This page was restored from browser history. Keep your text and compare a fresh copy before saving.'); update();
    });
    form.dataset.inlineActive = 'true';
    update();
})();

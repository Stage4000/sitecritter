(() => {
    'use strict';
    const root = document.querySelector('[data-blog-layout]');
    if (!root || root.dataset.blogSavePaused === 'true' || !window.fetch || !window.AbortController || !window.FormData || !window.URLSearchParams) return;
    const form = root.querySelector('[data-blog-layout-form]');
    const choices = form?.querySelectorAll('input[name="layout"]');
    const details = form?.elements.namedItem('show_details');
    const revision = form?.elements.namedItem('revision');
    const identity = form?.elements.namedItem('layout_identity');
    const button = form?.querySelector('button[type=submit]');
    const restore = form?.querySelector('[data-blog-restore]');
    const status = root.querySelector('#blog-layout-status');
    const feedback = root.querySelector('[data-blog-feedback]');
    const error = root.querySelector('#blog-layout-error');
    const recovery = root.querySelector('[data-blog-recovery]');
    const current = root.querySelector('[data-blog-current]');
    const layouts = new Map([
        ['reading', 'Reading'], ['feature', 'Photo feature'], ['magazine', 'Magazine'],
        ['chronicle', 'Chronicle'], ['lookbook', 'Lookbook'],
    ]);
    if (!form || !details || !revision || !identity || !button || !status || !feedback || !error || !recovery || !current) return;
    const keys = new Set([...choices].map(option => option.value));
    if (choices.length !== layouts.size || keys.size !== layouts.size || ![...keys].every(key => layouts.has(key))) return;
    const valid = value => value && typeof value === 'object' && value.identity === identity.value
        && typeof value.revision === 'string' && /^(0|[1-9][0-9]{0,18})$/.test(value.revision)
        && (value.revision.length < 19 || value.revision <= '9223372036854775807')
        && value.values && layouts.has(value.values.layout) && typeof value.values.show_details === 'boolean';
    let saved;
    try { saved = JSON.parse(root.querySelector('[data-blog-snapshot]').textContent); } catch { return; }
    if (!valid(saved) || saved.revision !== revision.value) return;
    const read = () => ({ layout: [...choices].find(field => field.checked)?.value, show_details: details.checked });
    const equal = (a,b) => a.layout === b.layout && a.show_details === b.show_details;
    const atLeast = (a,b) => a.length > b.length || (a.length === b.length && a >= b);
    let retained = root.dataset.blogUnsaved === 'true';
    let pending = null, paused = false, uncertain = false, generation = 0;
    const changed = () => retained || !equal(read(),saved.values);
    const update = () => {
        // Keep Save in the keyboard sequence while awaiting an acknowledgement.
        // A paused save remains unavailable, with an actionable recovery link.
        const moveToRecovery = paused && document.activeElement === button;
        button.disabled = paused;
        if (restore) restore.hidden = paused || uncertain || !!pending || !changed();
        button.classList.toggle('disabled', !!pending && !paused);
        if (pending && !paused) {
            button.setAttribute('aria-disabled', 'true');
            form.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-disabled');
            form.removeAttribute('aria-busy');
        }
        if (moveToRecovery) recovery.querySelector('a[href]')?.focus();
        root.dataset.blogUnsaved = changed() || uncertain || !!pending ? 'true' : 'false';
        root.dataset.blogSavePaused = paused ? 'true' : 'false';
        status.textContent = paused ? 'Saving is paused. Keep this copy open while you compare a fresh layout.'
            : pending ? 'Saving layout… You can keep choosing.'
                : changed() ? 'You have unsaved layout choices. Choose Save layout when ready.'
                    : 'Blog layout is saved. Open a saved preview to check it.';
    };
    const clearError = () => { feedback.hidden = true; };
    const pause = (message,snapshot) => {
        paused = true; uncertain = true;
        feedback.hidden = false; error.textContent = message; recovery.hidden = false;
        if (valid(snapshot)) {
            current.textContent = 'Currently saved: ' + layouts.get(snapshot.values.layout)
                + '; author and topic ' + (snapshot.values.show_details ? 'shown' : 'hidden') + '. Your choices remain below.';
            current.hidden = false;
        }
    };
    // Use the latest verified receipt. A native reset would restore the
    // page's original values, even after a later save succeeded.
    restore?.addEventListener('click', () => {
        if (paused || uncertain || pending || !changed()) return;
        const option = [...choices].find(choice => choice.value === saved.values.layout);
        if (!option) return;
        option.checked = true;
        details.checked = saved.values.show_details;
        retained = false;
        clearError();
        update();
        option.focus();
    });
    form.addEventListener('submit',async event => {
        event.preventDefault();
        if (pending || paused || !form.reportValidity()) return;
        const sent = read(), sentRevision = revision.value;
        const changedWhenSent = !equal(sent,saved.values);
        const operation = { controller: new AbortController(), generation: ++generation };
        const body = new URLSearchParams(new FormData(form));
        const timer = setTimeout(() => operation.controller.abort(),30000);
        pending = operation; clearError(); update();
        try {
            const response = await fetch(form.action, { method:'POST', credentials:'same-origin', redirect:'error',
                headers:{Accept:'application/json'}, body, signal:operation.controller.signal });
            if (response.headers.get('content-type')?.split(';')[0].trim().toLowerCase() !== 'application/json') throw new Error('Unverified response');
            const result = await response.json();
            if (operation.generation !== generation) return;
            if (response.ok && result?.ok === true && valid(result.snapshot) && atLeast(result.snapshot.revision,sentRevision)
                && (!changedWhenSent || result.snapshot.revision !== sentRevision) && equal(result.snapshot.values,sent)) {
                // Radio defaults can change other radios in their group. Leave
                // both live choices and defaults alone; compare to the receipt.
                saved = result.snapshot;
                revision.value = saved.revision;
                retained = false; uncertain = false; current.hidden = true;
            } else if (response.status === 422 && result?.ok === false && typeof result.errors?.choices === 'string') {
                feedback.hidden = false; error.textContent = result.errors.choices;
            } else {
                pause(response.status === 409 ? 'The saved layout changed. Compare a fresh copy before making another change.'
                    : 'Saving could not be confirmed. Keep your choices and compare a fresh copy before making another change.',
                response.status === 409 ? result.current : null);
            }
        } catch {
            if (operation.generation === generation) pause('Saving could not be confirmed. Keep your choices and compare a fresh copy before making another change.');
        } finally {
            clearTimeout(timer);
            if (operation.generation === generation) { pending = null; update(); }
        }
    });
    const input = () => { retained = false; if (!paused) clearError(); update(); };
    form.addEventListener('input',input); form.addEventListener('change',input);
    window.addEventListener('beforeunload',event => {
        if (!changed() && !pending && !uncertain) return;
        event.preventDefault(); event.returnValue = '';
    });
    window.addEventListener('pageshow',event => {
        if (!event.persisted) return;
        ++generation; pending?.controller.abort(); pending = null;
        pause('This page was restored from browser history. Keep your choices and compare a fresh copy before saving.'); update();
    });
    form.dataset.inlineActive = 'true';
    root.removeAttribute('data-workspace-unsaved');
    update();
})();

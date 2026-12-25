(() => {
    'use strict';
    const root = document.querySelector('[data-store-settings]');
    if (!root) return;
    const canonical = value => {
        if (typeof value !== 'string' || !/^[0-9]{1,10}$/.test(value)) return null;
        const digits = value.replace(/^0+(?=\d)/, '');
        return digits.length < 10 || digits <= '2147483647' ? digits : null;
    };
    const preview = root.querySelector('[data-stock-preview]');
    const previewField = root.querySelector('#store-low-stock-threshold');
    const updatePreview = () => {
        if (!preview || !previewField) return;
        const value = canonical(previewField.value);
        const examples = preview.querySelector('[data-stock-preview-examples]');
        const message = preview.querySelector('[data-stock-preview-status]');
        const note = preview.querySelector('[data-stock-preview-note]');
        if (!examples || !message || !note) return;
        examples.hidden = value === null;
        const content = value === null ? 'Enter a whole number from 0 to 2147483647 to see example labels.'
            : value === '0' ? 'Low-stock labels are off.' : 'Low-stock labels apply to 1 through ' + value + ' units.';
        if (message.textContent !== content) message.textContent = content;
        const explanation = root.dataset.savePaused === 'true'
            ? 'Examples reflect your entry only. Compare fresh settings before saving.'
            : 'Examples follow your entry only. Saving is required to change the labels in your Store workspace.';
        if (note.textContent !== explanation) note.textContent = explanation;
        if (value === null) return;
        for (const example of examples.querySelectorAll('[data-stock-preview-quantity]')) {
            const quantity = Number(example.dataset.stockPreviewQuantity);
            const label = example.querySelector('[data-stock-preview-label]');
            const content = quantity === 0 ? 'Out of stock' : quantity <= Number(value) ? 'Low stock' : 'Available';
            if (label && label.textContent !== content) label.textContent = content;
        }
    };
    previewField?.addEventListener('input', updatePreview);
    previewField?.addEventListener('change', updatePreview);
    updatePreview();
    if (root.dataset.savePaused === 'true' || !window.fetch || !window.AbortController || !window.FormData || !window.URLSearchParams) return;
    const form = root.querySelector('[data-store-settings-form]');
    const field = form?.elements.namedItem('low_stock_threshold');
    const revision = form?.elements.namedItem('revision');
    const identity = form?.elements.namedItem('settings_identity');
    const button = form?.querySelector('button[type=submit]');
    const status = root.querySelector('#store-save-status');
    const feedback = root.querySelector('[data-store-settings-feedback]');
    const error = root.querySelector('#store-settings-error');
    const recovery = root.querySelector('[data-store-settings-recovery]');
    const current = root.querySelector('[data-store-settings-current]');
    if (!form || !field || !revision || !identity || !button || !status || !feedback || !error || !recovery || !current) return;
    const valid = value => value && typeof value === 'object' && value.identity === identity.value
        && typeof value.revision === 'string' && /^(0|[1-9][0-9]{0,18})$/.test(value.revision)
        && (value.revision.length < 19 || value.revision <= '9223372036854775807')
        && value.values && typeof value.values.low_stock_threshold === 'string' && canonical(value.values.low_stock_threshold) === value.values.low_stock_threshold;
    let saved;
    try { saved = JSON.parse(root.querySelector('[data-store-settings-snapshot]').textContent); } catch { return; }
    if (!valid(saved) || saved.revision !== revision.value) return;
    const atLeast = (a,b) => a.length > b.length || (a.length === b.length && a >= b);
    let retained = root.dataset.unsaved === 'true';
    let pending = null, paused = false, uncertain = false, generation = 0;
    const changed = () => retained || field.value !== saved.values.low_stock_threshold;
    const update = () => {
        // Keep Save in the keyboard sequence while awaiting an acknowledgement.
        // A paused save remains unavailable, with an actionable recovery link.
        const moveToRecovery = paused && document.activeElement === button;
        button.disabled = paused;
        button.classList.toggle('disabled', !!pending && !paused);
        if (pending && !paused) {
            button.setAttribute('aria-disabled', 'true');
            form.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-disabled');
            form.removeAttribute('aria-busy');
        }
        if (moveToRecovery) recovery.querySelector('a[href]')?.focus();
        root.dataset.unsaved = changed() || uncertain || !!pending ? 'true' : 'false';
        root.dataset.savePaused = paused ? 'true' : 'false';
        updatePreview();
        status.textContent = paused ? 'Saving is paused. Keep this copy open while you compare fresh settings.'
            : pending ? 'Saving settings… You can keep typing.'
                : changed() ? 'You have an unsaved threshold. Choose Save settings when ready.'
                    : 'Store settings are saved. Stock, prices and checkout are unchanged.';
    };
    const clearError = () => { feedback.hidden = true; field.removeAttribute('aria-invalid'); };
    const pause = (message,snapshot) => {
        paused = true; uncertain = true;
        feedback.hidden = false; error.textContent = message; recovery.hidden = false;
        if (valid(snapshot)) {
            current.textContent = 'Currently saved threshold: ' + snapshot.values.low_stock_threshold + '. Your entry remains below.';
            current.hidden = false;
        }
    };
    form.addEventListener('submit',async event => {
        event.preventDefault();
        if (pending || paused || !form.reportValidity()) return;
        const raw = field.value, sent = canonical(raw), sentRevision = revision.value;
        const changedWhenSent = sent !== saved.values.low_stock_threshold;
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
                && (!changedWhenSent || result.snapshot.revision !== sentRevision) && result.snapshot.values.low_stock_threshold === sent) {
                saved = result.snapshot; revision.value = saved.revision;
                if (field.value === raw) field.value = saved.values.low_stock_threshold;
                retained = false; uncertain = false; current.hidden = true;
            } else if (response.status === 422 && result?.ok === false && typeof result.errors?.threshold === 'string') {
                feedback.hidden = false; error.textContent = result.errors.threshold; field.setAttribute('aria-invalid','true');
            } else {
                pause(response.status === 409 ? 'The saved threshold changed. Compare fresh settings before making another change.'
                    : 'Saving could not be confirmed. Keep your entry and compare fresh settings before making another change.',
                response.status === 409 ? result.current : null);
            }
        } catch {
            if (operation.generation === generation) pause('Saving could not be confirmed. Keep your entry and compare fresh settings before making another change.');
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
        pause('This page was restored from browser history. Keep your entry and compare fresh settings before saving.'); update();
    });
    form.dataset.inlineActive = 'true';
    update();
})();

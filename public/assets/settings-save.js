(() => {
    const form = document.getElementById('builder-site-settings');
    if (!form || !window.fetch || !window.FormData || !window.AbortController || !Object.fromEntries || !Element.prototype.replaceChildren) return;
    let initial;
    try { initial = JSON.parse(form.dataset.settingsSnapshot); } catch { return; }
    const fields = ['website_name', 'accent_color', 'font_pair', 'content_language', 'footer_text', 'default_seo_title', 'default_seo_description', 'business_name', 'business_phone', 'business_email', 'business_address', 'social_links'];
    const roles = ['display','heading','subheading','body','small'];
    const styleFields = roles.flatMap(role => ['text_' + role + '_family', 'text_' + role + '_size']);
    if (styleFields.every(field => form.elements.namedItem(field))) fields.push(...styleFields);
    const controls = Object.fromEntries(fields.map(field => [field, form.elements.namedItem(field)]));
    const identity = form.elements.namedItem('settings_identity');
    const version = form.elements.namedItem('settings_version');
    const button = form.querySelector('button[type=submit]');
    const status = document.getElementById('builder-settings-status');
    const feedback = document.getElementById('builder-settings-feedback');
    const comparison = document.getElementById('builder-settings-comparison');
    if (!identity || !version || !button || !status || !feedback || !comparison || fields.some(field => !controls[field]) || !/^[a-f0-9]{64}$/.test(version.value)) return;
    const supportedLanguages = new Set(Array.from(controls.content_language.options, option => option.value).filter(Boolean));
    const validValues = value => value && /^#[a-f0-9]{6}$/.test(value.accent_color) && ['original', 'modern', 'editorial', 'humanist'].includes(value.font_pair) && fields.every(field => typeof value[field] === 'string' && value[field].length <= 65536)
        && supportedLanguages.has(value.content_language)
        && styleFields.filter(field => fields.includes(field)).every(field => Array.from(controls[field].options).some(option => option.value === value[field])
            || (field.endsWith('_family') && /^google-[a-z0-9]+(?:-[a-z0-9]+)*$/.test(value[field]) && value[field].length <= 107));
    if (!validValues(initial.values)) return;
    let saved = initial.values, uncertain = form.dataset.unsaved === 'true', pending = false, generation = 0, controller;
    // Preserve the user's keyboard position while the acknowledgement is pending.
    const setSavePending = busy => {
        pending = busy;
        button.classList.toggle('disabled', busy);
        if (busy) {
            button.setAttribute('aria-disabled', 'true');
            form.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-disabled');
            form.removeAttribute('aria-busy');
        }
    };
    const dirty = () => uncertain || fields.some(field => controls[field].value !== saved[field]);
    const markDirty = () => { status.textContent = pending ? 'Saving settings. Newer edits will remain unsaved.' : dirty() ? 'Unsaved settings changes. Save before leaving this page.' : 'No unsaved settings changes.'; };
    const notice = (message, type = 'warning') => {
        feedback.className = 'alert site-notice site-notice--' + type;
        feedback.setAttribute('role', type === 'success' ? 'status' : 'alert');
        feedback.textContent = (type === 'success' ? 'Success: ' : type === 'danger' ? 'Error: ' : 'Attention: ') + message;
        feedback.hidden = false;
    };
    const valid = (snapshot, scope) => snapshot && snapshot.identity === scope && identity.value === scope && typeof snapshot.version === 'string' && /^[a-f0-9]{64}$/.test(snapshot.version) && validValues(snapshot.values);
    // Only the revision this tab actually loaded is a basis for keeping
    // unrelated changes. A native validation response can carry an older
    // submitted revision alongside a newer snapshot.
    let knownBase = !uncertain && initial.version === version.value;
    const changedWhileSaving = new Set();
    const review = new Map();
    const update = event => {
        if (pending) changedWhileSaving.add(event.target);
        review.get(event.target)?.();
        // Leaving a textarea can fire change between pointerdown and click.
        // Keep the conflict notice in place so the choice below cannot move.
        if (comparison.hidden) markDirty();
    };
    const savedOption = (control, value) => {
        if (!control.options) return null;
        const existing = Array.from(control.options).find(item => item.value === value && !item.disabled);
        if (existing || !control.name.endsWith('_family') || !value.startsWith('google-')) return existing;
        // A peer may have selected a catalog font absent from the options on
        // this tab. Preserve its validated identifier without fetching a font.
        const label = value.slice(7).replaceAll('-', ' ').replace(/\b[a-z]/g, letter => letter.toUpperCase());
        const option = new Option(label + ' (saved)', value);
        control.add(option);
        return option;
    };
    const compare = (current, sent) => {
        const list = comparison.querySelector('dl');
        list.replaceChildren();
        const summary = comparison.querySelector('summary');
        const changes = fields.filter(field => knownBase
            ? saved[field] !== current[field] : current[field] !== controls[field].value);
        summary.textContent = changes.length === 1 ? 'Review one saved change' : 'Review saved changes (' + changes.length + ')';
        for (const field of changes) {
            const control = controls[field], value = current[field];
            const label = control.labels?.[0]?.textContent.trim() || field.replaceAll('_', ' ');
            const option = savedOption(control, value);
            // Do not coerce a missing option, an invalid color or a multiline
            // value into something else when assigning a native control.
            const probe = control.cloneNode(true);
            probe.value = value;
            const supported = probe.value === value && (!control.options || option);
            if (knownBase && supported && sent[field] === saved[field] && control.value === sent[field]
                && !changedWhileSaving.has(control)) {
                control.value = value;
            }
            const term = document.createElement('dt'), row = document.createElement('dd');
            term.className = 'pt-3 border-top';
            term.textContent = label;
            row.className = 'pb-2 d-grid gap-2';
            const copy = document.createElement('span');
            copy.className = 'text-break';
            copy.style.whiteSpace = 'pre-wrap';
            copy.textContent = option?.textContent || value || 'Empty';
            const state = document.createElement('span');
            state.className = 'small text-body-secondary';
            state.setAttribute('role', 'status');
            const choice = document.createElement('button');
            choice.type = 'button';
            choice.className = 'btn btn-outline-secondary text-wrap';
            choice.style.minHeight = '44px';
            choice.setAttribute('aria-controls', control.id);
            let previous, lastValue;
            const refresh = () => {
                if (control.value === lastValue) return;
                lastValue = control.value;
                const matches = control.value === value;
                if (!matches) previous = undefined;
                state.textContent = !supported ? 'Review this setting in a new tab before retrying.'
                    : matches ? 'Using the saved value.' : 'Your edit is kept.';
                choice.hidden = !supported || (matches && previous === undefined);
                choice.textContent = matches ? 'Undo' : 'Use saved';
                choice.setAttribute('aria-label', choice.textContent + ' ' + label);
            };
            choice.addEventListener('click', () => {
                if (pending || comparison.hidden) return;
                if (control.value === value) {
                    if (previous === undefined) return;
                    control.value = previous;
                } else {
                    previous = control.value;
                    control.value = value;
                }
                const fontNote = form.querySelector('[data-font-choice-note="' + control.id + '"]');
                if (fontNote) fontNote.textContent = '';
                control.dispatchEvent(new Event('change', {bubbles:true}));
            });
            review.set(control, refresh);
            refresh();
            row.append(copy, state, choice);
            list.append(term, row);
        }
        form.after(comparison);
        comparison.hidden = false;
        comparison.open = true;
    };
    const flagField = (control, message) => {
        const detail = document.createElement('div');
        detail.className = 'invalid-feedback d-block';
        detail.id = control.id + '-inline-error';
        detail.dataset.inlineError = '';
        detail.textContent = message;
        control.after(detail);
        control.setAttribute('aria-invalid', 'true');
        control.setAttribute('aria-describedby', [control.getAttribute('aria-describedby'), detail.id].filter(Boolean).join(' '));

        // Keep focus on Save after the response. A separate control lets a
        // keyboard user reach the field even inside a closed style group.
        const link = document.createElement('button');
        link.type = 'button';
        link.className = 'btn btn-outline-danger text-wrap';
        link.style.minHeight = '44px';
        link.textContent = 'Review ' + (control.labels?.[0]?.textContent.trim() || control.name.replaceAll('_', ' '));
        link.dataset.reviewField = '';
        link.setAttribute('aria-controls', control.id);
        link.addEventListener('click', () => {
            const panel = control.closest('details');
            if (panel) panel.open = true;
            control.focus();
            control.scrollIntoView({block:'center'});
        });
        button.after(link);
    };
    // Suppress activation before native validation while pending. The submit
    // guard also handles direct requestSubmit and any other submit events.
    button.addEventListener('click', event => { if (pending) event.preventDefault(); });
    form.addEventListener('input', update); form.addEventListener('change', update);
    form.addEventListener('submit', async event => {
        event.preventDefault(); if (pending) return;
        const requestGeneration = ++generation, scope = identity.value;
        const sent = Object.fromEntries(fields.map(field => [field, controls[field].value]));
        const body = new FormData(form), requestController = new AbortController(); controller = requestController;
        const timer = setTimeout(() => requestController.abort(), 30000);
        setSavePending(true);
        feedback.hidden = true; comparison.hidden = true;
        review.clear();
        comparison.querySelector('dl').replaceChildren();
        changedWhileSaving.clear();
        const serverErrors = document.getElementById('builder-settings-errors'); if (serverErrors) serverErrors.hidden = true;
        const staleErrors = new Set([feedback.id]);
        for (const message of form.querySelectorAll('.invalid-feedback[id]')) {
            staleErrors.add(message.id);
            if (message.hasAttribute('data-inline-error')) message.remove();
            else { message.hidden = true; message.classList.remove('d-block'); }
        }
        form.querySelectorAll('[data-review-field]').forEach(link => link.remove());
        for (const field of fields) {
            const control = controls[field];
            control.removeAttribute('aria-invalid');
            const descriptions = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && !staleErrors.has(id));
            if (descriptions.length) control.setAttribute('aria-describedby', descriptions.join(' '));
            else control.removeAttribute('aria-describedby');
        }
        status.textContent = 'Saving settings…';
        try {
            const response = await fetch(form.action, { method: 'POST', body, credentials: 'same-origin', redirect: 'error', headers: { Accept: 'application/json' }, signal: requestController.signal });
            if (!(response.headers.get('Content-Type') || '').includes('application/json')) throw new Error('Unconfirmed');
            const result = await response.json(); if (requestGeneration !== generation) return;
            if (response.status === 200 && result.ok === true && valid(result.snapshot, scope)) {
                saved = result.snapshot.values; version.value = result.snapshot.version; uncertain = false; knownBase = true;
                for (const field of fields) if (controls[field].value === sent[field]) controls[field].value = saved[field];
                for (const name of document.querySelectorAll('[data-settings-site-name]')) name.textContent = saved.website_name;
                form.dispatchEvent(new CustomEvent('builder:listing-defaults', {
                    detail: {suffix: saved.default_seo_title, description: saved.default_seo_description},
                }));
                notice('Website settings saved. Publishing is a separate action.', 'success');
                status.textContent = dirty() ? 'Earlier settings saved. Your newer edits are unsaved.' : 'Settings saved. No unsaved settings changes.';
            } else if (response.status === 409 && result.ok === false && valid(result.current, scope)) {
                compare(result.current.values, sent);
                knownBase = true;
                saved = result.current.values; version.value = result.current.version; uncertain = true;
                notice('These settings changed in another tab. Compare the saved settings with your edits before saving again.');
                status.textContent = 'Your settings edits are unsaved. Compare before retrying. Review saved changes below.';
            } else if ([413, 422].includes(response.status) && result.ok === false && result.errors && typeof result.errors === 'object') {
                uncertain = true;
                for (const field of fields) if (typeof result.errors[field] === 'string' && controls[field].value === sent[field]) {
                    flagField(controls[field], result.errors[field]);
                }
                const errors = Object.entries(result.errors).filter(([field, text]) => (field === '_form' || (fields.includes(field) && controls[field].value === sent[field])) && typeof text === 'string').map(([, text]) => text);
                if (typeof result.redacted_fields?.social_links === 'string' && controls.social_links.value === sent.social_links) controls.social_links.value = result.redacted_fields.social_links;
                notice(errors.length ? errors.join(' ') : 'Review your submitted settings and save again.', 'danger'); status.textContent = 'Your settings edits are unsaved.';
            } else if ([401, 403, 404, 419].includes(response.status) && result.ok === false) {
                uncertain = true; notice('Your session or website access changed. Keep your edits and reopen this website before retrying.', 'danger'); status.textContent = 'Your settings edits are unsaved.';
            } else throw new Error('Unconfirmed');
        } catch {
            if (requestGeneration !== generation) return;
            uncertain = true; notice('Saving could not be confirmed. Your edits remain here. Review the saved settings before retrying.', 'danger'); status.textContent = 'Save unconfirmed. Your settings edits remain here.';
        } finally {
            clearTimeout(timer); if (requestGeneration === generation) { setSavePending(false); }
        }
    });
    window.addEventListener('beforeunload', event => { if (pending || dirty()) { event.preventDefault(); event.returnValue = ''; } });
    window.addEventListener('pageshow', event => {
        if (!event.persisted || !pending) return;
        ++generation; controller?.abort(); uncertain = true; setSavePending(false);
        notice('Saving could not be confirmed after returning to this page. Review the saved settings before retrying.', 'danger'); markDirty();
    });
    form.dataset.inlineActive = 'true';
})();

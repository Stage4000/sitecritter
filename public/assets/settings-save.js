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
    const validValues = value => value && ['original', 'modern', 'editorial', 'humanist'].includes(value.font_pair) && fields.every(field => typeof value[field] === 'string' && value[field].length <= 65536)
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
    const compare = values => {
        const list = comparison.querySelector('dl'); list.replaceChildren();
        for (const field of fields) {
            const label = form.querySelector('label[for="' + controls[field].id + '"]');
            const term = document.createElement('dt'), value = document.createElement('dd');
            term.textContent = label?.textContent || field.replaceAll('_', ' ');
            value.textContent = values[field]; value.className = 'text-break'; value.style.whiteSpace = 'pre-wrap';
            list.append(term, value);
        }
        comparison.hidden = false; comparison.open = true;
    };
    // Suppress activation before native validation while pending. The submit
    // guard also handles direct requestSubmit and any other submit events.
    button.addEventListener('click', event => { if (pending) event.preventDefault(); });
    form.addEventListener('input', markDirty); form.addEventListener('change', markDirty);
    form.addEventListener('submit', async event => {
        event.preventDefault(); if (pending) return;
        const requestGeneration = ++generation, scope = identity.value;
        const sent = Object.fromEntries(fields.map(field => [field, controls[field].value]));
        const body = new FormData(form), requestController = new AbortController(); controller = requestController;
        const timer = setTimeout(() => requestController.abort(), 30000);
        setSavePending(true);
        feedback.hidden = true; comparison.hidden = true;
        const serverErrors = document.getElementById('builder-settings-errors'); if (serverErrors) serverErrors.hidden = true;
        for (const id of ['settings-name-error', 'settings-font-error', 'settings-language-error']) {
            const nativeError = document.getElementById(id);
            if (nativeError) { nativeError.hidden = true; nativeError.classList.remove('d-block'); }
        }
        for (const field of fields) {
            controls[field].removeAttribute('aria-invalid');
            const descriptions = (controls[field].getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && !['settings-name-error', 'settings-font-error', 'settings-language-error', feedback.id].includes(id));
            if (descriptions.length) controls[field].setAttribute('aria-describedby', descriptions.join(' ')); else controls[field].removeAttribute('aria-describedby');
        }
        status.textContent = 'Saving settings…';
        try {
            const response = await fetch(form.action, { method: 'POST', body, credentials: 'same-origin', redirect: 'error', headers: { Accept: 'application/json' }, signal: requestController.signal });
            if (!(response.headers.get('Content-Type') || '').includes('application/json')) throw new Error('Unconfirmed');
            const result = await response.json(); if (requestGeneration !== generation) return;
            if (response.status === 200 && result.ok === true && valid(result.snapshot, scope)) {
                saved = result.snapshot.values; version.value = result.snapshot.version; uncertain = false;
                for (const field of fields) if (controls[field].value === sent[field]) controls[field].value = saved[field];
                for (const name of document.querySelectorAll('[data-settings-site-name]')) name.textContent = saved.website_name;
                form.dispatchEvent(new CustomEvent('builder:listing-defaults', {
                    detail: {suffix: saved.default_seo_title, description: saved.default_seo_description},
                }));
                notice('Website settings saved. Publishing is a separate action.', 'success');
                status.textContent = dirty() ? 'Earlier settings saved. Your newer edits are unsaved.' : 'Settings saved. No unsaved settings changes.';
            } else if (response.status === 409 && result.ok === false && valid(result.current, scope)) {
                compare(result.current.values);
                saved = result.current.values; version.value = result.current.version; uncertain = true;
                notice('These settings changed in another tab. Compare the saved settings with your edits before saving again.');
                status.textContent = 'Your settings edits are unsaved. Compare before retrying.';
            } else if ([413, 422].includes(response.status) && result.ok === false && result.errors && typeof result.errors === 'object') {
                uncertain = true;
                for (const field of fields) if (typeof result.errors[field] === 'string' && controls[field].value === sent[field]) {
                    controls[field].setAttribute('aria-invalid', 'true');
                    controls[field].setAttribute('aria-describedby', [controls[field].getAttribute('aria-describedby'), feedback.id].filter(Boolean).join(' '));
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

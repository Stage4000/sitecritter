(() => {
    'use strict';
    const form = document.getElementById('builder-editor-form');
    if (!form || form.dataset.inlineDraft !== 'true' || !window.fetch || !window.AbortController || !window.FormData
        || !window.URLSearchParams || !window.BigInt || !window.crypto?.getRandomValues || !Object.fromEntries || !Element.prototype.replaceChildren) return;
    const revision = form.elements.namedItem('access_revision');
    const status = document.getElementById('builder-save-status');
    const feedback = document.getElementById('builder-draft-feedback');
    const message = feedback?.querySelector('[data-draft-message]');
    const errors = feedback?.querySelector('[data-draft-errors]');
    const recovery = feedback?.querySelector('[data-draft-recovery]');
    const previewLink = feedback?.querySelector('[data-saved-preview-link]');
    const previewWarning = form.querySelector('[data-preview-warning]');
    const review = form.querySelector('[data-preview-review]');
    const revisions = form.querySelector('[data-revision-actions]');
    const restoreExplanation = form.querySelector('[data-restore-explanation]');
    const restorePaused = form.querySelector('[data-restore-paused]');
    const buttons = [...form.querySelectorAll('button[type=submit]')].filter(button => button.form === form);
    const service = form.dataset.serviceId, page = form.dataset.pageId;
    const path = '/services/' + service + '/builder/pages/' + page;
    const metadataFields = ['title', 'slug', 'seo_title', 'seo_description'];
    const metadataControls = Object.fromEntries(metadataFields.map(field => [field, form.elements.namedItem(field)]));
    const validMetadata = value => value && metadataFields.every(field => typeof value[field] === 'string' && value[field].length <= 262144)
        && value.title !== '' && value.seo_title !== '' && /^\/[a-z0-9/-]*$/.test(value.slug);
    const validRevision = value => typeof value === 'string' && /^(0|[1-9][0-9]{0,18})$/.test(value);
    if (!/^[1-9][0-9]{0,18}$/.test(service) || !/^[1-9][0-9]{0,18}$/.test(page)
        || form.getAttribute('action') !== path || recovery?.getAttribute('href') !== path
        || !revision || !validRevision(revision.value) || !status || !message || !errors || !buttons.length || metadataFields.some(field => !metadataControls[field])) return;
    const serialize = () => JSON.stringify([...new FormData(form)].filter(([key]) => !['_csrf', 'access_revision', 'draft_request_id'].includes(key)));
    let saved = serialize(), retained = form.dataset.unsaved === 'true';
    let paused = form.dataset.draftPaused === 'true', uncertain = paused, pending = null, generation = 0, acknowledged = false;
    const dirty = () => retained || serialize() !== saved;
    const notice = (text, kind = 'warning') => {
        feedback.className = 'alert site-notice site-notice--' + kind;
        feedback.setAttribute('role', kind === 'success' ? 'status' : 'alert');
        message.textContent = text; feedback.hidden = false;
    };
    const update = () => {
        for (const button of buttons) button.disabled = !!pending || paused;
        form.setAttribute('aria-busy', pending ? 'true' : 'false');
        const changed = dirty();
        const unsaved = changed || !!pending || uncertain;
        form.dataset.unsaved = unsaved ? 'true' : 'false';
        form.dataset.draftPaused = paused ? 'true' : 'false';
        status.className = 'badge ' + (paused || changed ? 'text-bg-warning' : pending ? 'text-bg-info' : 'text-bg-secondary');
        status.textContent = paused ? 'Saving is paused' : pending ? 'Saving draft…' : changed ? 'Unsaved changes' : acknowledged ? 'Draft saved' : 'All changes saved';
        if (previewLink) previewLink.hidden = unsaved || !feedback.classList.contains('site-notice--success');
        if (previewWarning) previewWarning.hidden = !unsaved;
        if (review) review.hidden = unsaved;
        const stale = unsaved || acknowledged;
        const report = form.querySelector('[data-draft-quality-report]');
        const warning = form.querySelector('[data-draft-quality-stale]');
        if (report) report.hidden = stale;
        if (warning) warning.hidden = !stale;
        const guidance = form.querySelector('[data-draft-loaded-guidance]');
        if (guidance) guidance.hidden = !stale;
        // The native restore form pins the revision at page load. Never offer
        // to overwrite newer edits or post that obsolete receipt after a save.
        if (revisions) revisions.disabled = stale;
        if (restoreExplanation) restoreExplanation.hidden = stale;
        if (restorePaused) restorePaused.hidden = !stale;
    };
    const clearErrors = () => {
        errors.replaceChildren(); errors.hidden = true;
        const nativeErrors = document.getElementById('builder-draft-errors');
        if (nativeErrors) nativeErrors.hidden = true;
        const nativeIds = ['draft-title-error', 'draft-slug-error', 'form-layout-error', 'form-phone-error'];
        for (const id of nativeIds) {
            const error = document.getElementById(id);
            if (error) { error.hidden = true; error.classList.remove('d-block'); }
        }
        for (const control of form.querySelectorAll('input,textarea,select')) {
            control.removeAttribute('aria-invalid');
            const refs = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && !nativeIds.includes(id) && !id.startsWith('builder-inline-error-'));
            if (refs.length) control.setAttribute('aria-describedby', refs.join(' ')); else control.removeAttribute('aria-describedby');
        }
    };
    const validErrors = value => value && typeof value === 'object' && !Array.isArray(value)
        && Object.keys(value).length > 0 && Object.keys(value).length <= 40
        && Object.entries(value).every(([field, text]) => /^[a-z_]+$/.test(field) && typeof text === 'string' && text.length > 0 && text.length <= 4096);
    const correctionControl = field => {
        const named = form.elements.namedItem(field);
        const controls = named instanceof RadioNodeList ? Array.from(named) : [named];
        return controls.find(control => control instanceof HTMLElement && form.contains(control)
            && control.matches('input:not([type=hidden]), select, textarea')
            && !control.matches(':disabled') && !control.closest('[hidden], [inert]'));
    };
    const fieldErrors = value => {
        for (const [field, text] of Object.entries(value)) {
            const item = document.createElement('li');
            const detail = document.createElement('span');
            detail.id = 'builder-inline-error-' + field;
            detail.textContent = text;
            item.append(detail);
            const control = correctionControl(field);
            if (control) {
                control.setAttribute('aria-invalid', 'true');
                control.setAttribute('aria-describedby', [...new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean).concat(detail.id))].join(' '));
                const label = Array.from(control.labels || []).map(entry => entry.textContent.trim()).filter(Boolean).join(' ')
                    || control.getAttribute('aria-label');
                if (label) {
                    const action = document.createElement('button');
                    action.type = 'button';
                    action.className = 'btn btn-outline-secondary btn-sm d-block mt-1 mb-2';
                    action.style.minHeight = '44px';
                    action.textContent = 'Go to ' + label;
                    action.addEventListener('click', () => {
                        const target = correctionControl(field);
                        if (!target) return;
                        for (let disclosure = target.closest('details'); disclosure; disclosure = disclosure.parentElement?.closest('details')) {
                            disclosure.open = true;
                        }
                        target.focus();
                    });
                    item.append(action);
                }
            }
            errors.append(item);
        }
        errors.hidden = false;
    };
    const pause = text => { paused = true; uncertain = true; recovery.hidden = false; notice(text); };
    const changed = () => {
        // A successful notice must not keep claiming that newer typing is saved.
        if (!pending && !paused && dirty()) feedback.hidden = true;
        update();
    };
    form.addEventListener('input', changed); form.addEventListener('change', changed);
    form.addEventListener('builder:block-change', changed);
    // Native section controls also emit directly on this hidden field.
    form.querySelector('[name=section_order]')?.addEventListener('input', changed);
    form.addEventListener('submit', async event => {
        if (event.defaultPrevented) return;
        event.preventDefault();
        if (pending || paused || !form.reportValidity()) return;
        const id = [...crypto.getRandomValues(new Uint8Array(16))].map(byte => byte.toString(16).padStart(2, '0')).join('');
        const operation = { generation: ++generation, controller: new AbortController(), revision: revision.value,
            values: serialize(), metadata: Object.fromEntries(metadataFields.map(field => [field, metadataControls[field].value])), id, focus: buttons.includes(document.activeElement) };
        const body = new URLSearchParams(new FormData(form)); body.set('draft_request_id', id);
        clearErrors(); recovery.hidden = true; pending = operation;
        notice('Saving your draft. You can keep typing; newer edits will remain unsaved.', 'info'); update();
        const timer = setTimeout(() => operation.controller.abort(), 30000);
        try {
            const response = await fetch(path, { method: 'POST', credentials: 'same-origin', redirect: 'error',
                headers: { Accept: 'application/json' }, body, signal: operation.controller.signal });
            if (response.headers.get('content-type')?.split(';')[0].trim().toLowerCase() !== 'application/json') throw new Error('Unconfirmed response');
            const result = await response.json();
            if (operation.generation !== generation) return;
            if (result.request_id !== id || revision.value !== operation.revision) throw new Error('Unbound response');
            const receipt = result.receipt;
            if (response.status === 200 && result.ok === true && receipt?.service_id === service && receipt.page_id === page
                && receipt.previous_revision === operation.revision && validRevision(receipt.revision)
                && BigInt(receipt.revision) > BigInt(operation.revision) && validMetadata(receipt.metadata)) {
                saved = JSON.stringify(JSON.parse(operation.values).map(([name, value]) => [name, metadataFields.includes(name) ? receipt.metadata[name] : value]));
                for (const field of metadataFields) if (metadataControls[field].value === operation.metadata[field]) metadataControls[field].value = receipt.metadata[field];
                retained = false; revision.value = receipt.revision; acknowledged = true;
                form.dispatchEvent(new CustomEvent('builder:draft-saved', { detail: { revision: receipt.revision } }));
                notice(dirty() ? 'The submitted draft was saved. Your newer edits are still unsaved.'
                    : 'Draft saved. Your public site has not changed.', 'success');
            } else if (response.status === 413 && result.ok === false && validErrors(result.errors)) {
                // Size rejection is about the whole draft, not a particular field.
                notice(result.errors._form || 'This draft is too large to save. Shorten it and choose Save draft again.', 'danger');
            } else if (response.status === 422 && result.ok === false && validErrors(result.errors) && !result.errors._form) {
                fieldErrors(result.errors); notice('Your draft was not saved. Correct the listed fields and choose Save draft again.', 'danger');
            } else if (response.status === 409 && result.ok === false) {
                pause('This draft changed in another save. Keep your edits here and compare a fresh saved copy before saving again.');
            } else throw new Error('Unconfirmed save');
        } catch {
            if (operation.generation !== generation) return;
            pause('Saving could not be confirmed or access changed. Keep this copy open and compare a fresh saved copy before saving again.');
        } finally {
            clearTimeout(timer);
            if (operation.generation === generation) {
                pending = null; update();
                if (operation.focus && document.activeElement === document.body) {
                    if (paused) recovery.focus(); else if (!errors.hidden || feedback.classList.contains('site-notice--danger')) feedback.focus(); else buttons[0].focus();
                }
            }
        }
    });
    window.addEventListener('beforeunload', event => {
        if (!dirty() && !pending && !uncertain) return;
        event.preventDefault(); event.returnValue = '';
    });
    window.addEventListener('pagehide', () => { ++generation; pending?.controller.abort(); });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        ++generation; pending?.controller.abort(); pending = null;
        pause('This editor was restored from browser history. Keep your edits and compare a fresh saved copy before saving again.'); update();
    });
    form.dataset.inlineActive = 'true';
    if (paused) pause('The previous save was stale or unconfirmed. Keep your edits and compare a fresh saved copy before saving again.');
    update();
})();

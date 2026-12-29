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
    const signIn = feedback?.querySelector('[data-draft-sign-in]');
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
    const validMetadata = (value, sent) => value && metadataFields.every(field => typeof value[field] === 'string' && value[field].length <= 262144)
        && value.title !== '' && /^\/[a-z0-9/-]*$/.test(value.slug)
        && (value.seo_title !== '' ? !Object.hasOwn(value, 'inherits_site_title')
            : value.inherits_site_title === true && sent.get('seo_title_default') === 'site' && sent.get('seo_title')?.trim() === '');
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
        refreshReview?.(unsaved && !pending);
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
    function revealControl(target) {
        for (let disclosure = target.closest('details'); disclosure; disclosure = disclosure.parentElement?.closest('details')) {
            disclosure.open = true;
        }
        target.focus({preventScroll: true});
        target.scrollIntoView({block: 'center'});
    }
    // Compare against this tab's last acknowledged form, never a guess about the current server revision.
    // Only build the review on demand. Saving, unloading and the next edit must not leave a stale list.
    function installChangeReview() {
        if (!window.HTMLDialogElement?.prototype.showModal) return null;
        const element = (tag, classes, text) => {
            const node = document.createElement(tag);
            node.className = classes;
            if (text) node.textContent = text;
            return node;
        };
        const button = (classes, text) => {
            const control = element('button', 'btn btn-sm text-wrap ' + classes, text);
            control.type = 'button';
            control.style.minHeight = '44px';
            return control;
        };
        const trigger = button('btn-outline-secondary', 'Review changes');
        trigger.hidden = true;
        trigger.setAttribute('aria-haspopup', 'dialog');
        status.after(trigger);

        const fields = values => {
            const result = new Map();
            for (const [key, value] of JSON.parse(values)) {
                if (!result.has(key)) result.set(key, []);
                result.get(key).push(value);
            }
            return result;
        };
        const readStack = entries => {
            try {
                const stack = JSON.parse(entries?.[0]);
                if (!Array.isArray(stack) || !stack.every(block => block && typeof block === 'object')) return null;
                // Legacy galleries start with an empty image slot. The studio drops it on the first block edit.
                for (const block of stack) {
                    if (block.type === 'gallery' && Array.isArray(block.items)) {
                        block.items = block.items.filter(path => path !== '');
                    }
                }
                return stack;
            } catch { return null; }
        };
        // Positions, not transient IDs, are the stable reference in an ordered stack.
        function blockDifference(old, block) {
            if (!old || old.type !== block.type) return 'Different block in this position';
            const labels = {
                heading: 'Heading', body: 'Text', subheading: 'Subheading', button: 'Button',
                style: 'Design', text_styles: 'Typography', image_url: 'Image', image_alt: 'Image description',
                draft_only: 'Draft visibility', items: 'Items', steps: 'Steps', facts: 'Facts', entries: 'Questions',
                intro: 'Introduction', submit_label: 'Submit button', success_message: 'Confirmation',
            };
            const differences = Object.keys(labels).filter(key => JSON.stringify(old[key]) !== JSON.stringify(block[key]));
            return differences.length ? differences.map(key => labels[key]).join(' · ') : 'Block settings';
        }
        const fieldLabels = new Map([
            ['title', 'Page title'], ['slug', 'Page address'], ['seo_title', 'Search title'],
            ['seo_description', 'Search description'], ['accent_color', 'Accent color'],
            ['is_homepage', 'Homepage setting'], ['hide_from_navigation', 'Navigation setting'],
            ['exclude_from_search', 'Search visibility'], ['share_card', 'Link preview'], ['section_order', 'Section order'],
            ['access_visibility', 'Page access'], ['access_offer', 'Access offer'], ['access_visitor_copy', 'Visitor message'],
        ]);
        let dialog;
        const dismiss = () => {
            if (!dialog) return;
            dialog.close();
            dialog.remove();
            dialog = null;
        };
        trigger.addEventListener('click', () => {
            const before = fields(saved);
            const current = fields(serialize());
            const differs = key => JSON.stringify(before.get(key)) !== JSON.stringify(current.get(key));
            const panel = element('dialog', 'border rounded-4 bg-body text-body shadow-lg p-0 text-break');
            panel.style.width = 'min(35rem, calc(100% - 1rem))';
            panel.setAttribute('aria-labelledby', 'draft-review-title');
            const header = element('div', 'p-3 border-bottom');
            header.style.borderTop = '4px solid var(--dash-action)';
            const top = element('div', 'd-flex align-items-center flex-wrap justify-content-between gap-2 mb-2');
            const heading = element('h2', 'h6 fw-bold mb-0', 'Changes in this tab');
            heading.id = 'draft-review-title';
            const close = button('btn-outline-secondary', 'Close');
            close.addEventListener('click', dismiss);
            top.append(heading, close);
            header.append(top, element('p', 'small text-body-secondary mb-0', acknowledged
                ? 'Compared with the last save confirmed in this tab.'
                : 'Since this editor finished loading.'));
            if (retained) header.append(element('p', 'small mt-2 mb-0', 'Earlier edits already on the page may also need saving.'));
            if (paused) header.append(element('p', 'alert alert-warning small mt-2 mb-0',
                signIn && !signIn.hidden ? message.textContent
                    : 'Saving is paused. Keep this tab open and compare the saved page before reapplying edits.'));
            panel.append(header);
            const list = element('ul', 'list-unstyled mb-0');
            const add = (label, detail, target, reason = '') => {
                const row = element('li', 'border-bottom d-flex flex-wrap align-items-center gap-2 p-3');
                const copy = element('div', 'flex-grow-1');
                copy.style.flexBasis = '8.5rem';
                copy.style.minWidth = '0';
                copy.append(element('strong', 'd-block', label));
                if (detail) {
                    const excerpt = detail.length > 160 ? detail.slice(0, 159) + '…' : detail;
                    copy.append(element('bdi', 'd-block small text-body-secondary', excerpt));
                }
                if (reason) copy.append(element('span', 'd-block small fw-semibold mt-1 text-body', reason));
                row.append(copy);
                if (target) {
                    const jump = button('btn-outline-primary', 'Go to edit');
                    jump.setAttribute('aria-label', 'Go to edit ' + label);
                    jump.addEventListener('click', () => {
                        dismiss();
                        revealControl(target);
                    });
                    row.append(jump);
                }
                list.append(row);
            };
            // Never display hidden controls, access tokens, raw block JSON or an untrusted response.
            const blocks = current.get('content_mode')?.[0] === 'blocks';
            const keys = new Set([...before.keys(), ...current.keys()]);
            for (const key of keys) {
                if (!differs(key) || key === 'block_stack_json' || key === 'content_mode') continue;
                const target = correctionControl(key);
                const label = fieldLabels.get(key) || target?.labels?.[0]?.textContent.trim();
                if (!label || (!target && !fieldLabels.has(key))) continue;
                const detail = metadataFields.includes(key) && target
                    ? target.value.trim() || 'Cleared'
                    : 'Setting changed';
                add(label, detail, target);
            }
            if (blocks && differs('block_stack_json')) {
                const first = readStack(before.get('block_stack_json'));
                const now = readStack(current.get('block_stack_json'));
                const cards = form.querySelectorAll('#block-studio:not([hidden]) .studio-card > [data-card-focus]');
                if (!first || !now || cards.length !== now.length) {
                    add('Page blocks', 'Content or order changed', cards[0]);
                } else {
                    if (first.length !== now.length) {
                        add('Block count', first.length + ' before, ' + now.length + ' now', cards[0]);
                    }
                    now.forEach((block, index) => {
                        if (JSON.stringify(first[index]) === JSON.stringify(block)) return;
                        const card = cards[index];
                        // Use the same visible label and heading as the destination in the editor.
                        const label = card.querySelector('h3')?.textContent.trim() || 'Block ' + (index + 1);
                        const caption = card.querySelector('.studio-block-caption')?.textContent.trim();
                        add(label, caption, card, blockDifference(first[index], block));
                    });
                }
            }
            if (list.children.length) panel.append(list);
            else panel.append(element('p', 'p-3 mb-0', 'No individual changes to list. Check the page and its settings before leaving.'));
            if (paused) {
                const footer = element('div', 'p-3 d-flex flex-wrap gap-2');
                for (const action of [signIn, recovery]) {
                    if (!action || action.hidden) continue;
                    const open = action.cloneNode(true);
                    open.removeAttribute('data-draft-recovery');
                    open.removeAttribute('data-draft-sign-in');
                    open.removeAttribute('aria-describedby');
                    footer.append(open);
                }
                panel.append(footer);
            }
            dialog = panel;
            form.after(panel);
            panel.addEventListener('close', () => {
                if (dialog === panel) dialog = null;
                panel.remove();
            }, {once: true});
            panel.showModal();
        });
        window.addEventListener('pagehide', dismiss);
        return visible => {
            dismiss();
            trigger.hidden = !visible;
        };
    }
    const refreshReview = installChangeReview();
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
                        revealControl(target);
                    });
                    item.append(action);
                }
            }
            errors.append(item);
        }
        errors.hidden = false;
    };
    const pause = (text, needsLogin = false) => {
        paused = true;
        uncertain = true;
        recovery.hidden = false;
        // Both the form and the visual editor focus the first available step.
        if (signIn) {
            signIn.hidden = !needsLogin;
            signIn.toggleAttribute('data-draft-recovery', needsLogin);
            recovery.toggleAttribute('data-draft-recovery', !needsLogin);
        }
        notice(text);
    };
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
            values: serialize(), id, focusedSave: buttons.find(button => button === document.activeElement) };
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
                && BigInt(receipt.revision) > BigInt(operation.revision) && validMetadata(receipt.metadata, body)) {
                const normalized = new Set(metadataFields);
                if (Object.hasOwn(receipt.metadata, 'share_card')) {
                    if (!['', 'text'].includes(receipt.metadata.share_card)) throw new Error('Invalid preview preference');
                    normalized.add('share_card');
                }
                const submitted = JSON.parse(operation.values);
                for (const [name, value] of submitted) {
                    if (!normalized.has(name)) continue;
                    const control = form.elements.namedItem(name);
                    if (control?.value === value) control.value = receipt.metadata[name];
                }
                saved = JSON.stringify(submitted.map(([name, value]) => [name, normalized.has(name) ? receipt.metadata[name] : value]));
                retained = false; revision.value = receipt.revision; acknowledged = true;
                form.dispatchEvent(new CustomEvent('builder:draft-saved', { detail: { revision: receipt.revision } }));
                notice(dirty() ? 'The submitted draft was saved. Your newer edits are still unsaved.'
                    : 'Draft saved. Your public site has not changed.', 'success');
            } else if (response.status === 413 && result.ok === false && validErrors(result.errors)) {
                // Size rejection is about the whole draft, not a particular field.
                notice(result.errors._form || 'This draft is too large to save. Shorten it and choose Save draft again.', 'danger');
            } else if (response.status === 422 && result.ok === false && validErrors(result.errors) && !result.errors._form) {
                fieldErrors(result.errors); notice('Your draft was not saved. Correct the listed fields and choose Save draft again.', 'danger');
            } else if (response.status === 401 && result.ok === false && !receipt) {
                pause('You were signed out during this save. Sign in, then return to this tab to compare the saved page and copy over your edits.', true);
            } else if (response.status === 419 && result.ok === false && !receipt) {
                pause('Your session changed. Keep this tab open. Check the account in the new tab before copying your unsaved edits to the saved page.');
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
                // Disabling Save can leave focus on that button in WebKit.
                // Do not move it if the owner has continued editing elsewhere.
                if (operation.focusedSave && (document.activeElement === document.body || document.activeElement === operation.focusedSave)) {
                    if (paused) feedback.querySelector('[data-draft-recovery]').focus();
                    else if (!errors.hidden || feedback.classList.contains('site-notice--danger')) feedback.focus();
                    else buttons[0].focus();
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

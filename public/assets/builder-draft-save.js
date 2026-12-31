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
    let writingHelp;
    const clearErrors = () => {
        writingHelp?.abort();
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
                if (!Array.isArray(stack) || stack.length > 30 || !stack.every(block => block && typeof block === 'object')) return null;
                // Legacy galleries start with an empty image slot. The studio drops it on the first block edit.
                for (const block of stack) {
                    if (block.type === 'gallery' && Array.isArray(block.items)) {
                        block.items = block.items.filter(path => path !== '');
                    }
                }
                return stack;
            } catch { return null; }
        };
        // Match unchanged copies first so insertion/removal does not turn every
        // following block into an edit. The Builder bounds a page to 30 blocks.
        // A repeated value represents equivalent copies, not a persistent ID.
        function compareBlocks(before, after) {
            const keys = before.map(block => JSON.stringify(block));
            const remaining = new Set(before.keys());
            const pair = predicate => {
                for (const index of remaining) {
                    if (!predicate(index)) continue;
                    remaining.delete(index);
                    return index;
                }
                return null;
            };
            const sources = after.map(block => {
                const key = JSON.stringify(block);
                return pair(index => keys[index] === key);
            });
            // Pair changed content of the same kind in page order. Unmatched
            // kinds are removal and insertion, never an assumed field edit.
            after.forEach((block, index) => {
                if (sources[index] === null) sources[index] = pair(i => before[i].type === block.type);
            });
            const order = sources.filter(source => source !== null).sort((a, b) => a - b);
            let next = 0;
            const changes = [];
            after.forEach((block, index) => {
                const source = sources[index];
                if (source === null) {
                    changes.push({index, source, reason: 'Added block'});
                    return;
                }
                const shifted = order[next++] !== source;
                const edited = keys[source] !== JSON.stringify(block);
                if (!shifted && !edited) return;
                const reason = edited ? blockDifference(before[source], block) : 'Different block in this position';
                changes.push({index, source, reason, shifted});
            });
            return {changes, removed: remaining};
        }

        // Plain editorial copy only. Do not walk arbitrary keys, render HTML,
        // or turn image paths, button URLs or access settings into copy actions.
        const editorialTypes = new Set(['hero','content','features','gallery','cta','faq','facts',
            'form','cards','process','testimonials','pricing']);
        function blockText(block) {
            const text = new Map();
            if (!block || !editorialTypes.has(block.type)) return text;
            const put = (label, value) => {
                if (typeof value === 'string' && value !== '') text.set(label, value);
            };
            const lines = list => Array.isArray(list) && list.every(item => typeof item === 'string') ? list.join('\n') : '';
            put('Heading', block.heading);
            if (block.type === 'hero') put('Subheading', block.subheading);
            if (['hero','content','cta','pricing'].includes(block.type)) put('Body text', block.body);
            if (['hero','content'].includes(block.type)) put('Image description', block.image_alt);
            if (['hero','cta','content'].includes(block.type)) put('Button label', block.button?.label);
            if (block.type === 'form') {
                put('Introduction', block.intro);
                put('Choice question', block.choice?.label);
                put('Answer options', lines(block.choice?.options));
                put('Message label', block.message_label);
                put('Help text', block.message_hint);
                put('Submit button', block.submit_label);
                put('Confirmation', block.success_message);
            }
            if (block.type === 'features') put('Highlights', lines(block.items));
            const groups = {
                gallery: ['Photo', block.photo_settings, {caption:'Caption', alt:'Image description'}],
                faq: ['Question', block.entries, {question:'Question', answer:'Answer'}],
                facts: ['Fact', block.facts, {value:'Value', label:'Label'}],
                cards: ['Card', block.items, {heading:'Heading', body:'Text', image_alt:'Image description'}],
                process: ['Step', block.steps, {heading:'Heading', body:'Text'}],
                testimonials: ['Quote', block.quotes, {quote:'Quote', name:'Name', role:'Role', image_alt:'Image description'}],
                pricing: ['Plan', block.plans, {heading:'Heading', price:'Price', unit:'Unit', body:'Text', badge:'Badge'}],
            };
            if (!Object.prototype.hasOwnProperty.call(groups, block.type)) return text;
            const [name, items, fields] = groups[block.type];
            if (Array.isArray(items)) items.forEach((item, index) => {
                const prefix = name + ' ' + (index + 1) + ' · ';
                for (const [key, label] of Object.entries(fields)) put(prefix + label, item?.[key]);
                if (block.type === 'pricing') put(prefix + 'Features', lines(item?.features));
                if (block.type === 'cards' || block.type === 'pricing') put(prefix + 'Button label', item?.button?.label);
            });
            return text;
        }

        function copyTools(name, copy, available, all = false) {
            const box = element('textarea', 'form-control mt-1');
            box.readOnly = true;
            box.spellcheck = false;
            box.autocomplete = 'off';
            box.dir = 'auto';
            box.rows = Math.min(all ? 9 : 6, Math.max(2, copy.split('\n', 9).length, Math.ceil(copy.length / 46)));
            box.setAttribute('aria-label', name);
            box.value = copy;
            const actions = element('div', 'd-flex flex-wrap align-items-center gap-2 mt-1');
            const canCopy = typeof navigator.clipboard?.writeText === 'function';
            const verb = canCopy ? 'Copy' : 'Select';
            const control = button(all ? 'btn-primary' : 'btn-outline-secondary', verb + (all ? ' all' : ' text'));
            if (!all) control.setAttribute('aria-label', verb + ' text · ' + name);
            const result = element('span', 'small text-body-secondary');
            result.setAttribute('role', 'status');
            control.addEventListener('click', async () => {
                if (control.hasAttribute('aria-disabled')) return;
                const startedOn = document.activeElement;
                result.textContent = '';
                if (canCopy) {
                    control.setAttribute('aria-disabled', 'true');
                    try {
                        await navigator.clipboard.writeText(copy);
                        if (box.isConnected && available()) result.textContent = 'Copied';
                        return;
                    } catch { /* Manual selection still works. */ }
                    finally { control.removeAttribute('aria-disabled'); }
                }
                if (!box.isConnected || !available()) return;
                if (document.activeElement !== startedOn) {
                    result.textContent = 'Select the text above and use Copy on your device.';
                    return;
                }
                box.focus();
                box.select();
                result.textContent = 'Text selected. Use Copy on your device.';
            });
            actions.append(control, result);
            return {box, actions};
        }

        // A recovery note is plain text for the author. Never serialize the form,
        // the old version, destinations or block data into a file or clipboard.
        function keepWriting(panel, header, passages) {
            if (!passages.length || (!paused && passages.length < 2)) return;
            const toggle = button('btn-outline-primary draft-keep', 'Keep my writing');
            const sheet = element('div', 'draft-writing-panel rounded-3 mt-3');
            sheet.hidden = true;
            sheet.id = 'draft-writing';
            toggle.setAttribute('aria-controls', sheet.id);
            toggle.setAttribute('aria-expanded', 'false');
            const tools = element('div', 'd-flex flex-wrap align-items-center gap-2 mt-3');
            const count = passages.length === 1 ? '1 changed passage' : passages.length + ' changed passages';
            tools.append(toggle, element('span', 'small text-body-secondary', count));
            header.append(tools, sheet);
            let url;
            const clear = () => {
                if (url) URL.revokeObjectURL(url);
                url = null;
                sheet.replaceChildren();
                sheet.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
            };
            panel.addEventListener('close', clear, {once:true});
            toggle.addEventListener('click', () => {
                if (!sheet.hidden) return clear();
                const intro = element('p', 'small mb-2',
                    'Check for private text first. This copy leaves out link destinations, photos, settings and removed words.');
                const words = passages.map(([label, value]) => label + '\n' + value).join('\n\n');
                const {box, actions} = copyTools('Changed writing', words, () => panel.open && !sheet.hidden, true);
                if ('download' in HTMLAnchorElement.prototype && window.Blob && window.URL?.createObjectURL) {
                    try {
                        url = URL.createObjectURL(new Blob([words], {type:'text/plain;charset=utf-8'}));
                        const link = element('a', 'btn btn-sm btn-outline-secondary d-inline-flex align-items-center text-wrap', 'Download .txt');
                        link.style.minHeight = '44px';
                        link.download = 'page-writing.txt';
                        link.href = url;
                        actions.firstElementChild.after(link);
                    } catch { /* The text can still be copied. */ }
                }
                actions.classList.replace('mt-1', 'mt-3');
                sheet.append(intro, box, actions);
                sheet.hidden = false;
                toggle.setAttribute('aria-expanded', 'true');
            });
        }

        // Only materialize full text when the owner asks. Leave a manual copy
        // path if clipboard permission is unavailable, including on a phone.
        function textReview(previous, current, collect) {
            const changed = [...new Set([...previous.keys(), ...current.keys()])]
                .filter(key => previous.get(key) !== current.get(key));
            if (!changed.length) return null;
            if (collect) {
                for (const key of changed) {
                    const value = current.get(key);
                    if (value?.trim()) collect(key, value);
                }
            }
            const details = element('details', 'w-100');
            const action = element('summary', 'fw-semibold py-2', 'Review text (' + changed.length + ')');
            action.style.minHeight = '44px';
            details.append(action);
            const contents = element('div', 'd-grid gap-3 pb-1');
            details.append(contents);
            details.addEventListener('toggle', () => {
                contents.replaceChildren();
                if (!details.open) return;
                for (const field of changed) {
                    const pair = element('div', 'p-3 rounded-3 border bg-body-tertiary');
                    pair.append(element('h3', 'h6 fw-bold mb-1', field));
                    for (const [caption, copy] of [['Before', previous.get(field)], ['In this tab', current.get(field)]]) {
                        if (copy === undefined) {
                            pair.append(element('p', 'small text-body-secondary my-2', caption + ' · Empty'));
                            continue;
                        }
                        const name = field + ' · ' + caption;
                        const title = element('label', 'd-block small fw-semibold mt-2', caption);
                        const {box, actions} = copyTools(name, copy, () => details.open);
                        title.append(box);
                        pair.append(title, actions);
                    }
                    contents.append(pair);
                }
            });
            return details;
        }

        function blockDifference(old, block) {
            if (!old || old.type !== block.type) return 'Different block in this position';
            const labels = {
                heading: 'Heading', body: 'Text', subheading: 'Subheading', button: 'Button',
                style: 'Design', text_styles: 'Typography', image_url: 'Image', image_alt: 'Image description',
                draft_only: 'Draft visibility', items: 'Items', steps: 'Steps', facts: 'Facts', entries: 'Questions',
                photo_settings: 'Photo details', choice: 'Choice question', message_label: 'Message label',
                message_hint: 'Help text', intro: 'Introduction', submit_label: 'Submit button', success_message: 'Confirmation',
                quotes: 'Quotes', plans: 'Plans', anchor: 'Section link', collect_phone: 'Phone field',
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
            const panel = element('dialog', 'draft-change-review border rounded-4 bg-body text-body shadow-lg p-0 text-break');
            panel.style.width = 'min(40rem, calc(100% - 1rem))';
            panel.style.maxHeight = '90dvh';
            panel.setAttribute('aria-labelledby', 'draft-review-title');
            const header = element('div', 'p-3 border-bottom');
            header.style.borderTop = '4px solid var(--dash-action)';
            const top = element('div', 'd-flex align-items-center flex-wrap justify-content-between gap-2 mb-2');
            const heading = element('h2', 'h5 fw-bold mb-0', 'Changes in this tab');
            heading.id = 'draft-review-title';
            const close = button('btn-outline-secondary', 'Close');
            close.addEventListener('click', dismiss);
            top.append(heading, close);
            header.append(top, element('p', 'small text-body-secondary mb-0', acknowledged
                ? 'Compared with the last save confirmed in this tab.'
                : 'Compared with the page you opened.'));
            if (retained) header.append(element('p', 'small mt-2 mb-0', 'Earlier edits already on the page may also need saving.'));
            if (paused) header.append(element('p', 'alert alert-warning small mt-2 mb-0',
                signIn && !signIn.hidden ? message.textContent
                    : 'Saving is paused. Keep this tab open while you compare the saved draft.'));
            panel.append(header);
            const passages = [];
            const list = element('ul', 'list-unstyled mb-0');
            const add = (label, detail, target, reason = '', review = null, position = '') => {
                const row = element('li', 'border-bottom d-flex flex-wrap align-items-center gap-2 p-3');
                const copy = element('div', 'flex-grow-1');
                copy.style.flexBasis = '8.5rem';
                copy.style.minWidth = '0';
                copy.append(element('strong', 'd-block', label));
                if (detail) {
                    const excerpt = detail.length > 160 ? detail.slice(0, 159) + '…' : detail;
                    copy.append(element('bdi', 'd-block small text-body-secondary', excerpt));
                }
                if (position) copy.append(element('span', 'd-block small text-body-secondary', position));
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
                if (review) {
                    review.querySelector('summary').setAttribute('aria-label', 'Review text for ' + label);
                    row.append(review);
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
                const review = metadataFields.includes(key) && target
                    ? textReview(new Map([[label, before.get(key)?.[0] || undefined]]),
                        new Map([[label, target.value || undefined]]),
                        ['title', 'seo_title', 'seo_description'].includes(key) ? (field, value) => passages.push([field, value]) : null)
                    : null;
                add(label, detail, target, '', review);
            }
            if (blocks && differs('block_stack_json')) {
                const first = readStack(before.get('block_stack_json'));
                const now = readStack(current.get('block_stack_json'));
                const cards = form.querySelectorAll('#block-studio:not([hidden]) .studio-card > [data-card-focus]');
                if (!first || !now || cards.length !== now.length) {
                    add('Page blocks', 'Content or order changed', cards[0]);
                } else {
                    const {changes, removed} = compareBlocks(first, now);
                    if (first.length !== now.length) {
                        add('Block count', first.length + ' before, ' + now.length + ' now');
                    }
                    for (const {index, source, reason, shifted} of changes) {
                        const card = cards[index];
                        const label = card.querySelector('h3')?.textContent.trim() || 'Block ' + (index + 1);
                        const caption = card.querySelector('.studio-block-caption')?.textContent.trim();
                        const prior = source === null ? null : first[source];
                        const position = shifted ? 'Previously block ' + (source + 1) : '';
                        const writing = textReview(blockText(prior), blockText(now[index]),
                            (field, value) => passages.push([label + ' · ' + field, value]));
                        add(label, caption, card, reason, writing, position);
                    }
                    for (const index of removed) {
                        const prior = first[index];
                        const heading = blockText(prior).get('Heading') || '';
                        add('Removed block ' + (index + 1), heading, null, 'No longer in this draft',
                            textReview(blockText(prior), new Map()));
                    }
                }
            }
            if (paused) {
                const links = element('div', 'd-flex flex-wrap align-items-center gap-2 mt-3');
                for (const action of [signIn, recovery]) {
                    if (!action || action.hidden) continue;
                    const open = action.cloneNode(true);
                    open.removeAttribute('data-draft-recovery');
                    open.removeAttribute('data-draft-sign-in');
                    open.removeAttribute('aria-describedby');
                    links.append(open);
                }
                header.append(links);
            }
            keepWriting(panel, header, passages);
            if (list.children.length) panel.append(list);
            else panel.append(element('p', 'p-3 mb-0', 'No individual changes to list. Check the page and its settings before leaving.'));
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
                fieldErrors(result.errors);
                const newer = serialize() !== operation.values;
                notice(newer
                    ? 'The earlier draft was not saved. These messages refer to the submitted version. Check your newer edits and save again.'
                    : 'Your draft was not saved. Correct the listed fields and choose Save draft again.', 'danger');
                if (!newer && result.errors.block_stack_json && window.TextEncoder) {
                    // Saving and the native error summary never depend on the optional locator.
                    writingHelp = new AbortController();
                    const {signal} = writingHelp;
                    import('./builder-draft-writing.js?v=1').then(({offerWritingCorrections}) => {
                        offerWritingCorrections({form, errors, submitted: body.get('block_stack_json'), revealControl, signal});
                    }).catch(() => { /* The server already explains which field to shorten. */ });
                }
            } else if (response.status === 401 && result.ok === false && !receipt) {
                pause('You were signed out during this save. Sign in, then return to this tab to compare the saved page and copy over your edits.', true);
            } else if (response.status === 419 && result.ok === false && !receipt) {
                pause('Your session changed. Keep this tab open. Check the account in the new tab before copying your unsaved edits to the saved page.');
            } else if (response.status === 409 && result.ok === false) {
                pause('This draft changed in another save. Keep your edits here and compare a fresh saved copy before saving again.');
                if (!retained && form.dataset.writingOwner && !receipt && validErrors(result.errors)
                    && Object.hasOwn(result.errors, 'access_visibility')) {
                    const before = new Map(JSON.parse(saved)).get('block_stack_json');
                    import('./builder-writing-rescue.js?v=1').then(({offerWriting}) =>
                        offerWriting({form, recovery, before, revision: operation.revision,
                            current: () => paused && operation.generation === generation})
                    ).catch(() => { /* Opening a saved copy and copying text stay available. */ });
                }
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

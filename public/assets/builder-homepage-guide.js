import {textFinder} from './builder-homepage-finder.js?v=1';
import {setupTargets} from './builder-homepage-targets.js?v=1';
import {sectionEditor} from './builder-homepage-sections.js?v=1';
import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-contact-checked-20261231';

let styles;
function stylesheet() {
    return styles ??= new Promise((resolve, reject) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = '/assets/builder-homepage-guide.css?v=5';
        link.onload = resolve;
        link.onerror = () => {
            styles = null;
            link.remove();
            reject(new Error('Missing setup styles'));
        };
        document.head.append(link);
    });
}

const destinations = {
    web: ['Booking or website link', 'url', 'https://example.com/booking'],
    email: ['Public email address', 'email', 'hello@example.com'],
    phone: ['Public phone number', 'tel', '+1 202 555 0100'],
};

// The kept-design component already validates the selection and builds an owner-local link.
// Keep that exact mix available as a separate option alongside the original designs.
function starters(dialog) {
    const choices = Array.from(dialog.querySelectorAll('[data-design]'));
    const kept = document.querySelector('.kept-design:not([hidden]) [data-use-kept][href]');
    if (!kept) return choices;
    const params = new URL(kept.href).searchParams;
    const original = choices.find(button => button.dataset.design === params.get('design'));
    if (!original) return choices;
    let picked = original;
    if (params.has('design_sections') || params.has('design_style')) {
        picked = original.cloneNode(true);
        picked.dataset.sections = params.get('design_sections') || '';
        picked.dataset.style = params.get('design_style') || '';
        choices.unshift(picked);
    }
    picked.dataset.kept = '';
    picked.querySelector('span').prepend('Your pick · ');
    dialog.querySelector('.hg-choices').prepend(picked);
    return [picked, ...choices.filter(choice => choice !== picked)];
}

export async function openGuide(opener) {
    await stylesheet();
    const dialog = document.querySelector('[data-homepage-guide]').content.querySelector('dialog').cloneNode(true);
    const find = selector => dialog.querySelector(selector);
    const all = selector => Array.from(dialog.querySelectorAll(selector));
    const choices = starters(dialog);
    const form = find('form');
    const controls = all('[data-field]');
    const fields = Object.fromEntries(controls.map(input => [input.dataset.field, input]));
    const steps = all('[data-step]');
    const next = find('[data-next]');
    const back = find('[data-back]');
    const feedback = find('.hg-feedback');
    const viewport = find('[data-guide-preview]');
    const loading = find('.hg-loading');
    const expand = find('[data-expand]');
    const drafts = new Map();
    let step = 0;
    let current;
    let singleMatch;
    let width = '1200';
    let debounce;
    let controller;
    let rendered;
    let targets;
    let invalid;
    let deadline;
    let dirty = false;
    let leaving = false;

    const copy = sectionEditor(dialog, {
        onEdit() {
            dirty = true;
            update(280);
        },
        navigate(index, keepFocus = false) {
            copy.show(index);
            describeNext();
            find('.hg-scroll').scrollTop = 0;
            if (!keepFocus) copy.focus();
            focusSection();
        },
        focusPreview: focusSection,
    });

    const finder = textFinder(dialog, reveal);

    // A design owns its edits. Offer only the last successfully previewed
    // opening, never addresses, button actions, form content or sample text.
    const opening = {
        title: 'page title',
        hero_subheading: 'short line',
        hero_heading: 'headline',
        hero_body: 'introduction',
    };
    const reuse = find('.hg-reuse');
    const reuseButton = find('[data-reuse-opening]');
    let source;
    function changed(draft) {
        return Object.keys(opening).filter(key => draft.values[key] !== draft.initial[key]);
    }

    function offerReuse() {
        const draft = drafts.get(current);
        const canTry = source && current !== source.button && !changed(draft).length;
        reuse.hidden = !draft.restore && !canTry;
        if (reuse.hidden) return;
        const from = draft.restore?.from ?? source.button;
        const label = from.querySelector('span').textContent;
        find('[data-reuse-title]').textContent = (draft.restore ? 'Copied from ' : 'Your writing in ') + label;
        find('#hg-reuse-summary').textContent = (draft.restore?.keys ?? source.keys).map(key => opening[key]).join(' · ');
        reuseButton.textContent = draft.restore ? 'Undo copy' : 'Copy here';
    }

    reuseButton.addEventListener('click', () => {
        if (step !== 1 || reuse.hidden) return;
        const draft = drafts.get(current);
        if (draft.restore) {
            for (const key of draft.restore.keys) draft.values[key] = draft.initial[key];
            draft.restore = null;
        } else {
            if (!source || changed(draft).length || current === source.button) return;
            const {button, keys, values} = source;
            for (const key of keys) draft.values[key] = values[key];
            draft.restore = {keys, from: button};
        }
        dirty = true;
        populate(draft.values);
        offerReuse();
        if (reuse.hidden) fields.title.focus();
        update();
    });

    function fieldFor(key) {
        return Object.hasOwn(fields, key) ? fields[key] : copy.inputs.get(key);
    }

    function reveal(input) {
        show(Number(input.closest('[data-step]').dataset.step), Number(input.closest('[data-section]')?.dataset.section || 0));
        input.focus({preventScroll: true});
        input.scrollIntoView({block: 'center', behavior: 'instant'});
    }

    function enableTargets() {
        targets?.active(step !== 0 && Boolean(form.elements.version.value) && !dialog.classList.contains('expanded'));
    }

    function focusSection() {
        const doc = rendered?.contentDocument;
        if (!doc) return;
        const key = document.activeElement?.dataset.copy;
        if (step === 1 && copy.selected) {
            if (copy.previewIndex !== null) targets?.follow(document.activeElement, copy.previewIndex);
            return;
        }
        if (step === 2 && key) return targets?.follow(document.activeElement, doc.querySelectorAll('[data-builder-block]').length - 1);
        const selector = {
            hero_heading: '.hero h1', hero_subheading: '.hero .lead', hero_body: '.hero .content-copy',
            button_label: '.hero .button', destination: '.hero .button', address: '.hero .button',
            form_heading: '#contact h2', form_intro: '#contact .content-copy',
            form_phone: '#contact [name=phone]', form_submit_label: '#contact button',
        }[document.activeElement?.dataset.field];
        const target = selector && doc.querySelector(selector);
        if (target) {
            const bounds = target.getBoundingClientRect();
            if (bounds.top < 0 || bounds.bottom > doc.defaultView.innerHeight) {
                target.scrollIntoView({block: 'center', behavior: 'instant'});
            }
        } else if (step === 2) doc.getElementById('contact')?.scrollIntoView({block: 'start', behavior: 'instant'});
        else doc.defaultView.scrollTo({top: 0, behavior: 'instant'});
    }

    function resize() {
        fitPreview(viewport, width);
        focusSection();
    }
    const observer = new ResizeObserver(resize);

    function setAddress() {
        const detail = destinations[fields.destination.value];
        fields.address.closest('label').hidden = !detail;
        find('[data-public-warning]').hidden = !detail;
        fields.address.disabled = !detail;
        if (detail) {
            find('[data-address-label]').textContent = detail[0];
            fields.address.type = detail[1];
            fields.address.placeholder = detail[2];
        }
    }

    function populate(values) {
        for (const [key, input] of Object.entries(fields)) {
            if (key === 'form_phone') input.checked = values[key] === 'optional';
            else input.value = values[key];
        }
        setAddress();
    }

    // A failed preview or a conflict can leave changes spread over many steps.
    // Include only the selected design and the current public destination. Never
    // copy the form payload, saved alternate addresses or another design's edits.
    function editedText() {
        const draft = drafts.get(current);
        if (!draft) return '';
        const lines = [];
        const add = (name, value) => lines.push(name + '\n' + (value || '(cleared)'));
        for (const [key, input] of Object.entries(fields)) {
            if (input.disabled || draft.initial[key] === draft.values[key]) continue;
            const label = key === 'address' ? find('[data-address-label]').textContent
                : Array.from(input.labels[0].childNodes).filter(node => node.nodeType === Node.TEXT_NODE)
                    .map(node => node.textContent.trim()).join(' ');
            if (key === 'destination') add(label, input.selectedOptions[0].textContent);
            else if (key === 'form_phone') add(label, input.checked ? 'Yes' : 'No');
            else add(label, input.value);
        }
        for (const section of draft.sections) {
            for (const field of section.fields) {
                if (!Object.hasOwn(draft.copy, field.key)) continue;
                const number = draft.sections.filter(item => item.type === section.type).length > 1
                    ? ' ' + (section.index + 1) : '';
                const name = [section.name + number, field.group, field.label].filter(Boolean).join(' · ');
                add(name, draft.copy[field.key]);
            }
        }
        return lines.join('\n\n');
    }

    const collect = find('[data-collect]');
    const recovery = find('.hg-recovery');
    const writing = recovery.querySelector('textarea');
    function selectEdits() {
        writing.focus();
        writing.select();
        writing.scrollTop = 0;
    }
    collect.addEventListener('click', () => {
        if (leaving) return;
        // Keep the guide open if the owner asks for their text during the final check.
        cancelCheck();
        writing.value = editedText();
        recovery.showModal();
        selectEdits();
    });
    recovery.querySelector('[data-select-edits]').addEventListener('click', selectEdits);
    // The browser queues 'close'. Waiting for it can steal focus from Retry or
    // erase the next copy if the owner immediately reopens the dialog.
    function dismissEdits() {
        writing.value = '';
        recovery.close();
        collect.focus();
    }
    recovery.querySelector('[data-return]').addEventListener('click', dismissEdits);
    recovery.addEventListener('cancel', event => {
        event.preventDefault();
        dismissEdits();
    });

    function fail(message, field) {
        clearTimeout(deadline);
        viewport.setAttribute('aria-busy', 'false');
        loading.hidden = true;
        feedback.hidden = false;
        find('.hg-actions').prepend(collect);
        collect.hidden = !editedText();
        find('[data-check-pages]').hidden = true;
        find('[role=alert]').textContent = message;
        const input = fieldFor(field);
        invalid = input;
        describeNext();
        find('[data-retry]').hidden = Boolean(input);
        if (input) {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', 'homepage-issue');
        }
    }

    // A previous step must never trap the owner away from an invalid field.
    function describeNext() {
        find('[data-next] span').textContent = ['Edit opening', copy.more ? 'Next section' : 'Set up contact', 'Open in Builder'][step];
        if (step === 0 && current.hidden) {
            find('[data-next] span').textContent = singleMatch ? 'Preview match' : 'Show my pick';
            next.disabled = false;
            return;
        }
        next.disabled = !form.elements.version.value || (step === 2 && !feedback.hidden);
        if (!invalid) return;
        const elsewhere = Boolean(invalid.closest('[hidden]'));
        next.disabled = !elsewhere;
        if (elsewhere) find('[data-next] span').textContent = 'Return to field';
    }

    async function render(signal) {
        deadline = setTimeout(() => {
            controller.abort();
            fail('The preview took too long. Your edits are still here.');
        }, 15000);
        const payload = new URLSearchParams(new FormData(form));
        payload.set('operation', 'preview');
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: payload, credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal,
            });
            const result = await response.json();
            if (signal.aborted) return;
            if (!response.ok && result.message) return fail(result.message, result.field);
            if (!response.ok || result.identity !== form.elements.identity.value || !/^[a-f0-9]{64}$/.test(result.version)
                || !Array.isArray(result.sections) || !/^[a-f0-9]{64}$/.test(result.source)
                || !result.html || !result.fields) throw new Error('Unexpected preview');
            const frame = previewFrame('Your private homepage preview');
            frame.style.visibility = 'hidden';
            signal.addEventListener('abort', () => {
                if (rendered !== frame) frame.remove();
            }, {once: true});
            frame.addEventListener('load', () => {
                if (signal.aborted) return;
                const doc = frame.contentDocument;
                if (!doc?.querySelector('main') || !doc.getElementById('contact') || doc.querySelector('script,form,iframe')) {
                    frame.remove();
                    return fail('Preview unavailable. Check the design and try again.');
                }
                clearTimeout(deadline);
                makeReadOnly(doc);
                rendered?.remove();
                rendered = frame;
                frame.style.visibility = '';
                if (!drafts.has(current)) {
                    const draft = {
                        initial: {...result.fields}, values: result.fields, addresses: {},
                        sections: result.sections, copy: {source: result.source},
                    };
                    drafts.set(current, draft);
                    copy.bind(draft);
                }
                if (step === 0) populate(drafts.get(current).values);
                targets = setupTargets(doc, drafts.get(current), fieldFor, input => {
                    if (rendered === frame && !signal.aborted && !leaving) reveal(input);
                });
                find('[data-copy-tip]').textContent = targets.interactive
                    ? 'Click text in the preview or use Find to jump to a field.'
                    : 'Use Find to jump to a price, heading or phrase.';
                focusSection();
                const hidden = copy.hiddenCount;
                const totals = hidden ? (result.count - hidden) + ' visible · ' + hidden + ' draft only' : result.count + ' sections';
                find('.hg-summary').textContent = current.dataset.label + ' · ' + totals;
                form.elements.version.value = result.version;
                find('.hg-handoff span').append(collect);
                collect.hidden = !editedText();
                enableTargets();
                viewport.setAttribute('aria-busy', 'false');
                loading.hidden = true;
                describeNext();
            }, {once: true});
            frame.srcdoc = result.html;
            viewport.append(frame);
        } catch {
            if (!signal.aborted) fail('Couldn’t load the preview. Your edits are still here.');
        }
    }

    function update(delay = 0) {
        cancelCheck();
        clearTimeout(debounce);
        clearTimeout(deadline);
        invalid = null;
        controller?.abort();
        controller = new AbortController();
        form.elements.version.value = '';
        describeNext();
        enableTargets();
        const draft = drafts.get(current);
        form.elements.personalization.value = JSON.stringify(draft?.values || {});
        form.elements.section_edits.value = draft ? JSON.stringify(draft.copy) : '';
        feedback.hidden = true;
        collect.hidden = true;
        for (const input of all('[aria-invalid=true]')) {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
        viewport.setAttribute('aria-busy', 'true');
        loading.hidden = false;
        debounce = setTimeout(() => render(controller.signal), delay);
    }

    function choose(button) {
        if (current === button) return;
        current = button;
        for (const choice of choices) {
            choice.setAttribute('aria-checked', String(choice === current));
            choice.tabIndex = choice === current ? 0 : -1;
        }
        if (search.value) filterChoices();
        form.elements.design.value = button.dataset.design;
        form.elements.design_sections.value = button.dataset.sections || '';
        form.elements.design_style.value = button.dataset.style || '';
        find('.hg-summary').textContent = button.dataset.label;
        if (drafts.has(button)) {
            populate(drafts.get(button).values);
            copy.bind(drafts.get(button));
        }
        rendered?.remove();
        rendered = null;
        targets = null;
        update();
    }
    for (const button of choices) {
        button.dataset.label = button.querySelector('span').textContent.replace(/^Your pick · /, '');
        button.addEventListener('click', () => choose(button));
        button.addEventListener('keydown', event => {
            const available = choices.filter(choice => !choice.hidden);
            const index = available.indexOf(button);
            const position = {
                ArrowLeft: index - 1, ArrowRight: index + 1, ArrowUp: index - 1, ArrowDown: index + 1,
                Home: 0, End: available.length - 1,
            }[event.key];
            if (!Number.isInteger(position)) return;
            event.preventDefault();
            const target = available[(position + available.length) % available.length];
            target.focus();
            choose(target);
        });
    }
    const search = steps[0].querySelector('[type=search]');
    const fold = text => text.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase();
    const searchIndex = new Map(choices.map(choice => [choice, fold([
        choice.textContent, choice.title, choice.dataset.design, choice.dataset.terms,
    ].join(' '))]));

    function filterChoices() {
        const words = fold(search.value).trim().split(/\s+/).filter(Boolean);
        const visible = choices.filter(choice => {
            choice.hidden = !words.every(word => searchIndex.get(choice).includes(word));
            return !choice.hidden;
        });
        singleMatch = visible.length === 1 ? visible[0] : null;
        steps[0].toggleAttribute('data-filtering', words.length > 0);
        steps[0].toggleAttribute('data-single', Boolean(singleMatch));
        const tabStop = current.hidden ? visible[0] : current;
        for (const choice of choices) choice.tabIndex = choice === tabStop ? 0 : -1;
        const count = visible.length;
        const result = count ? count + (count === 1 ? ' design' : ' designs') : 'No designs found. Try another word.';
        find('.hg-results').textContent = words.length ? result + (current.hidden
            ? ' · Still previewing ' + current.dataset.label + '.'
            : '') : '';
        describeNext();
    }
    function restoreSelection() {
        search.value = '';
        filterChoices();
        current.focus();
    }
    search.addEventListener('input', filterChoices);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape' && search.value) {
            event.preventDefault();
            restoreSelection();
            return;
        }
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const match = choices.find(choice => !choice.hidden);
        if (match) {
            choose(match);
            match.focus();
        }
    });
    for (const input of controls) {
        input.addEventListener('focus', focusSection);
        input.addEventListener('input', () => {
            dirty = true;
            const draft = drafts.get(current);
            const key = input.dataset.field;
            if (Object.hasOwn(opening, key)) {
                if (source?.button === current) source = null;
                draft.restore = null;
                reuse.hidden = true;
            }
            if (key === 'destination') {
                draft.addresses[draft.values.destination] = fields.address.value;
                setAddress();
                fields.address.value = draft.values.address = draft.addresses[input.value] || '';
            }
            draft.values[key] = key === 'form_phone' ? (input.checked ? 'optional' : 'hidden') : input.value;
            update(280);
        });
    }
    find('[data-retry]').addEventListener('click', () => update());

    function show(index, section = 0) {
        cancelCheck();
        if (step === 1 && index === 0 && form.elements.version.value) {
            const draft = drafts.get(current);
            const keys = changed(draft);
            if (!draft.restore && keys.length) {
                const values = Object.fromEntries(keys.map(key => [key, draft.values[key]]));
                source = {button: current, keys, values};
            }
        }
        step = index;
        finder.hidden = step === 0;
        enableTargets();
        if (step === 1) {
            copy.show(section);
            offerReuse();
        }
        steps.forEach((panel, i) => { panel.hidden = i !== step; });
        all('ol li').forEach((item, i) => {
            if (i === step) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
            item.classList.toggle('complete', i < step);
        });
        back.textContent = step === 0 ? 'Cancel' : 'Back';
        describeNext();
        find('.hg-scroll').scrollTop = 0;
        if (step === 1) copy.focus();
        else if (step === 0 && search.value) search.focus({preventScroll: true});
        else steps[step].querySelector('h3').focus({preventScroll: true});
        focusSection();
    }
    for (const button of all('[data-width]')) {
        button.addEventListener('click', () => {
            width = button.dataset.width;
            for (const size of all('[data-width]')) size.setAttribute('aria-pressed', String(button === size));
            resize();
        });
    }
    function expanded(value) {
        cancelCheck();
        expand.setAttribute('aria-expanded', String(value));
        expand.textContent = value ? 'Edit' : 'Expand';
        dialog.classList.toggle('expanded', value);
        finder.hidden = value || step === 0;
        enableTargets();
    }
    expand.addEventListener('click', () => expanded(!dialog.classList.contains('expanded')));

    function close() {
        if (!dirty || window.confirm('Discard your homepage edits and close setup?')) dialog.close();
    }
    function resume(event) {
        if (event.persisted && leaving) {
            leaving = false;
            update();
        }
    }
    function beforeLeave(event) {
        if (!dialog.open || !dirty || leaving) return;
        event.preventDefault();
        event.returnValue = '';
    }
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (dialog.classList.contains('expanded')) expanded(false);
        else close();
    });
    dialog.addEventListener('close', () => {
        window.removeEventListener('beforeunload', beforeLeave);
        window.removeEventListener('pageshow', resume);
        cancelCheck();
        observer.disconnect();
        clearTimeout(debounce);
        clearTimeout(deadline);
        controller?.abort();
        dialog.remove();
        opener.focus();
    }, {once: true});
    find('[data-close]').addEventListener('click', close);
    back.addEventListener('click', () => {
        if (step === 2) return show(1, copy.selected);
        if (step === 1 && copy.selected) return show(1, copy.selected - 1);
        if (step === 1) return show(0);
        close();
    });
    // Final navigation replaces the document. Recheck first with the same form data so a
    // competing first page or expired session can be explained without losing the guide.
    let checking;
    function cancelCheck() {
        if (!checking) return;
        checking.abort();
        checking = null;
        describeNext();
    }
    async function openBuilder() {
        if (checking || leaving) return;
        const request = new AbortController();
        checking = request;
        const payload = new URLSearchParams(new FormData(form));
        payload.set('operation', 'check');
        next.disabled = true;
        find('[data-next] span').textContent = 'Checking…';
        const expired = setTimeout(() => {
            if (checking !== request) return;
            cancelCheck();
            failedCheck('The check took too long. Your writing is still here.');
        }, 15000);
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: payload, credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                signal: request.signal,
            });
            const result = await response.json();
            if (checking !== request || !dialog.open) return;
            if (!response.ok) {
                if (response.status === 409) {
                    const help = editedText() ? 'Keep this tab open to copy your writing.' : 'Review the latest pages before continuing.';
                    failedCheck('Your website changed. ' + help, '', true);
                } else {
                    failedCheck(result.message || 'Couldn’t check the preview. Your writing is still here.', result.field);
                }
                return;
            }
            if (result.identity !== form.elements.identity.value || result.version !== form.elements.version.value) {
                failedCheck('The preview changed. Try again to review your writing.');
                return;
            }
            leaving = true;
            form.requestSubmit();
        } catch {
            if (checking !== request || !dialog.open) return;
            leaving = false;
            failedCheck('Couldn’t check the preview. Your writing is still here.');
        } finally {
            clearTimeout(expired);
            if (checking === request) checking = null;
        }
    }
    function failedCheck(message, field, pages = false) {
        // Keep the last reviewed draft available on every step so the owner can copy their work.
        // The final action stays disabled until a fresh preview succeeds.
        fail(message, field);
        find('[data-check-pages]').hidden = !pages;
        if (invalid) reveal(invalid);
        else find(pages ? '[data-check-pages]' : '[data-retry]').focus();
    }
    next.addEventListener('click', () => {
        // Never advance into a filtered-out page, including after a late preview response.
        if (step === 0 && current.hidden) {
            if (!singleMatch) return restoreSelection();
            choose(singleMatch);
            current.focus();
            return;
        }
        if (invalid) {
            reveal(invalid);
            return;
        }
        if (!form.elements.version.value) return;
        if (step === 1 && copy.more) return show(1, copy.selected + 1);
        if (step < 2) return show(step + 1);
        openBuilder();
    });
    document.body.append(dialog);
    dialog.showModal();
    if (viewport.clientWidth < 520) find('[data-width="390"]').click();
    observer.observe(viewport);
    window.addEventListener('beforeunload', beforeLeave);
    window.addEventListener('pageshow', resume);
    choose(choices[0]);
    show(0);
}

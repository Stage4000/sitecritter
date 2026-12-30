import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {sampleChanges, sampleError} from './builder-canvas-sample-text.js?v=4';
import {samplePreview} from './builder-canvas-sample-preview.js?v=photo-stack-release-composed-20261230';

function element(tag, text) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    return node;
}

export function openSampleReview(tools, {panel, opener, fields, kept, finish}) {
    const {form, signal, payload, render, recovery, read} = tools;
    const find = key => panel.querySelector('[data-sample-' + key + ']');
    const guard = orderGuard(tools, 'Personalize text');
    const controller = new AbortController();
    const original = payload.value;
    const blocks = JSON.parse(original);
    const summary = read();
    const groups = [...new Set(fields.map(field => field.index))];
    const menu = find('block');
    const list = find('fields');
    const note = find('note');
    const apply = find('apply');
    const discard = find('discard');
    const issue = panel.querySelector('.sample-unavailable');
    const progress = panel.querySelector('progress');
    const priority = find('priority');
    const edits = new Map();
    // Unchecked proposals live only in this dialog. Validation, preview and the
    // undo transaction continue to see exactly the included edits.
    const excluded = new Map();
    const review = find('review');
    const comparison = find('edits');
    const content = panel.querySelector('.sample-content');
    const controls = new Map();
    const untouched = field => !edits.has(field.id) && !kept.has(field.id);
    const pending = field => edits.has(field.id) ? Boolean(sampleError(field, edits.get(field.id))) : !kept.has(field.id);
    const at = index => fields.filter(field => field.index === index);
    const details = fields.filter(field => field.detail).sort((a, b) => Number(b.price) - Number(a.price));
    const preview = samplePreview({panel, render, fields, edits, shortcuts, update, signal: controller.signal,
        pick(index) {
            const here = at(index);
            choose(here.find(pending) || here[0], false, true);
        },
    });
    let current, proposal, mode = 'after', visited = false;
    const observer = new MutationObserver(update);

    function close() {
        signal.removeEventListener('abort', close);
        observer.disconnect();
        controller.abort();
        panel.close();
        panel.remove();
        if (!signal.aborted && opener.isConnected) opener.focus({preventScroll: true});
    }

    function confirm(value) {
        discard.hidden = !value;
        find('actions').hidden = value;
        // Leave the modal's back button available as another way to cancel.
        for (const region of panel.querySelectorAll('.sample-switch, .sample-scroll, .sample-navigation, .sample-progress, .sample-stage')) {
            region.inert = value;
        }
        if (value) find('continue').focus();
        else controls.get(current)?.input.focus();
    }

    function back() {
        if (!discard.hidden) confirm(false);
        else if (!comparison.hidden) returnToFields();
        else if (edits.size || excluded.size) confirm(true);
        else close();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            if (!discard.hidden || !edits.size || apply.disabled) return;
            note.textContent = excluded.size
                ? 'Apply the selected edits first. Then save the page.'
                : 'Apply these edits first. Then save the page.';
            apply.focus();
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            back();
        }
    }

    function focusPreview() {
        const text = mode === 'after' ? edits.get(current.id)?.trim() : null;
        preview.select(current, text || current.value);
    }

    function update() {
        const count = edits.size;
        const blocked = guard();
        const before = count && mode === 'before';
        const problem = before ? '' : proposal.issue;
        const unavailable = problem || preview.issue;
        const verified = proposal.value && proposal.value === preview.verified;
        issue.hidden = !unavailable;
        issue.querySelector('p').textContent = unavailable || '';
        find('retry').hidden = !preview.issue;
        review.hidden = !count && !excluded.size;
        find('problem').hidden = !proposal.field || !comparison.hidden;
        find('next').hidden = Boolean(proposal.field) || !comparison.hidden;
        const none = !count && excluded.size;
        apply.disabled = Boolean(none || blocked || before || unavailable || !verified);
        apply.textContent = none ? 'Apply edits' : count ? 'Apply ' + count + (count === 1 ? ' edit' : ' edits') : 'Done';
        note.textContent = blocked || (none ? 'Select an edit to apply.'
            : before ? 'Choose After to apply edits.'
            : problem ? (proposal.field ? 'Check block ' + (proposal.field.index + 1) + ' · ' + proposal.field.label : problem)
                : preview.issue ? 'Check the preview before applying.'
                    : !verified ? 'Checking your preview…'
                        : excluded.size ? excluded.size + ' excluded. Apply only the selected edits.'
                            : count ? 'Undo as one edit. Save separately.'
                            : 'Only the words you edit will change.');
    }

    function show(defer = false, retry = false) {
        for (const button of panel.querySelectorAll('[data-sample-mode]')) {
            button.setAttribute('aria-pressed', String(button.dataset.sampleMode === mode));
        }
        preview.show(mode === 'before' ? original : proposal.value, {defer, retry});
        focusPreview();
        update();
    }

    function plan(defer = false) {
        proposal = sampleChanges(blocks, fields, edits);
        if (proposal.value && edits.size) {
            const problem = recovery.problem(proposal.blocks);
            if (problem) proposal = {issue: problem};
        }
        mode = 'after';
        show(defer);
    }

    function nextLabel() {
        find('next').querySelector('span').textContent = !visited && pending(current) ? 'Review field' : 'Next field';
    }

    function totals() {
        const remaining = fields.filter(pending);
        progress.value = fields.length - remaining.length;
        find('count').textContent = progress.value + ' of ' + fields.length + ' reviewed';
        find('next').disabled = !remaining.length;
        nextLabel();
        const first = details.find(pending);
        priority.hidden = !first;
        if (first) priority.textContent = first.price ? 'Check sample prices' : 'Check key details';
        for (const option of menu.options) {
            const index = Number(option.value);
            const done = !remaining.some(item => item.index === index);
            const heading = edits.get(index + '/heading')?.trim();
            const label = heading ? (index + 1) + '. ' + summary.blocks[index].type + ': ' + heading : summary.labels[index];
            option.text = (done ? '✓ ' : '') + label;
        }
        find('keep-block').disabled = !at(current.index).some(untouched);
    }

    function paint(field) {
        const {card, input, error, action} = controls.get(field);
        const changed = edits.has(field.id);
        const keep = kept.has(field.id);
        const problem = changed ? sampleError(field, input.value) : '';
        error.textContent = problem;
        error.hidden = !problem;
        input.setAttribute('aria-invalid', String(Boolean(problem)));
        card.toggleAttribute('data-changed', changed);
        card.querySelector('small').hidden = !excluded.has(field.id);
        card.toggleAttribute('data-kept', keep);
        action.textContent = changed ? 'Restore' : keep ? 'Kept' : 'Keep';
        action.setAttribute('aria-label', action.textContent + ' · ' + field.label);
        if (changed) action.removeAttribute('aria-pressed');
        else action.setAttribute('aria-pressed', String(keep));
    }

    function makeField(field) {
        const card = element('div');
        card.className = 'sample-field';
        const header = element('div');
        const id = 'starter-field-' + fields.indexOf(field);
        const label = element('label', field.label);
        label.htmlFor = id;
        const action = element('button');
        action.type = 'button';
        const input = element(field.max >= 160 || field.value.includes('\n') ? 'textarea' : 'input');
        if (input.tagName === 'TEXTAREA') input.rows = field.max > 400 ? 3 : 2;
        else input.type = 'text';
        input.id = id;
        input.autocomplete = 'off';
        input.value = edits.get(field.id) ?? field.value;
        input.maxLength = Math.max(field.max, field.value.length);
        input.setAttribute('aria-describedby', id + '-issue');
        const error = element('p');
        error.id = id + '-issue';
        error.setAttribute('role', 'alert');
        controls.set(field, {card, input, error, action});
        header.append(label, action);
        card.append(header, input, error, element('small', 'Edit excluded. Use Review edits to bring it back.'));
        list.append(card);
        paint(field);
        input.addEventListener('focus', () => {
            current = field;
            visited = true;
            nextLabel();
            focusPreview();
        });
        input.addEventListener('input', () => {
            kept.delete(field.id);
            excluded.delete(field.id);
            if (input.value.trim() === field.value) edits.delete(field.id);
            else edits.set(field.id, input.value);
            current = field;
            paint(field);
            totals();
            plan(true);
            // An inline problem or longer footer can take space below the input.
            if (input.matches(':focus')) input.scrollIntoView({block: 'nearest'});
        });
        action.addEventListener('click', () => {
            current = field;
            if (edits.delete(field.id)) {
                input.value = field.value;
                plan();
            } else {
                if (!kept.delete(field.id)) kept.add(field.id);
                focusPreview();
            }
            paint(field);
            totals();
        });
    }

    function showFields() {
        content.hidden = false;
        comparison.hidden = true;
        find('items').replaceChildren();
        review.textContent = 'Review edits';
        update();
    }

    function returnToFields() {
        showFields();
        focusPreview();
        review.focus();
    }

    function makeChange(field) {
        const item = element('li');
        const title = 'Block ' + (field.index + 1) + ' · ' + field.label;
        const value = edits.get(field.id) ?? excluded.get(field.id);
        const include = element('input');
        include.type = 'checkbox';
        include.autocomplete = 'off';
        include.checked = edits.has(field.id);
        include.setAttribute('aria-label', 'Include ' + title);
        const label = element('label');
        label.append(include, element('span', title));
        const edit = element('button', 'Edit');
        edit.type = 'button';
        edit.setAttribute('aria-label', 'Edit ' + title);
        const header = element('div');
        header.append(label, edit);
        const copy = element('dl');
        copy.append(element('dt', 'Original'), element('dd', field.value),
            element('dt', 'Proposed'), element('dd', value.trim() || 'Empty field'));
        item.append(header, copy);
        const problem = sampleError(field, value);
        if (problem) item.append(element('p', problem));

        edit.disabled = !include.checked;
        include.addEventListener('change', () => {
            edit.disabled = !include.checked;
            if (include.checked) {
                kept.delete(field.id);
                excluded.delete(field.id);
                edits.set(field.id, value);
            } else {
                edits.delete(field.id);
                excluded.set(field.id, value);
            }
            const control = controls.get(field);
            if (control) {
                control.input.value = include.checked ? value : field.value;
                paint(field);
            }
            totals();
            plan();
        });
        edit.addEventListener('click', () => choose(field, true));
        item.addEventListener('focusin', () => choose(field));
        return item;
    }

    function showChanges() {
        const rows = fields.filter(field => edits.has(field.id) || excluded.has(field.id)).map(makeChange);
        if (!rows.length) return;
        find('items').replaceChildren(...rows);
        content.hidden = true;
        comparison.hidden = false;
        review.textContent = 'Back to fields';
        update();
        comparison.scrollTop = 0;
        comparison.querySelector('h3').focus({preventScroll: true});
    }

    function choose(field, focus = false, reveal = false) {
        if (!field) return;
        if (!comparison.hidden && (focus || reveal)) showFields();
        const switched = current?.index !== field.index;
        current = field;
        visited = focus || reveal;
        if (switched) {
            menu.value = String(field.index);
            find('prev-block').disabled = groups[0] === field.index;
            find('next-block').disabled = groups.at(-1) === field.index;
            controls.clear();
            list.replaceChildren();
            const items = at(field.index);
            const sources = new Set(items.map(item => item.source));
            find('origin').textContent = sources.size === 1 ? field.source : summary.blocks[field.index].type;
            for (const item of items) makeField(item);
            panel.querySelector('.sample-scroll').scrollTop = 0;
            panel.querySelector('.sample-content').scrollTop = 0;
        }
        totals();
        focusPreview();
        if (focus || reveal) {
            const {input, card} = controls.get(field);
            if (focus) input.focus({preventScroll: true});
            card.scrollIntoView({block: 'nearest'});
            input.scrollIntoView({block: 'nearest'});
        }
    }

    function step(delta) {
        const index = groups[groups.indexOf(current.index) + delta];
        if (index === undefined) return;
        choose(at(index)[0]);
        if (!panel.contains(document.activeElement) || document.activeElement.disabled) menu.focus();
    }

    function advance() {
        // On a short screen the first field can be below the guide.
        // Reach it on the first press, then advance from the visited input.
        const start = fields.indexOf(current) + Number(visited);
        const next = fields.slice(start).find(pending) || fields.find(pending);
        if (next) choose(next, true);
    }

    function commit() {
        // Revalidate even when a hidden input changed without dispatching an event.
        if (!discard.hidden || (!edits.size && excluded.size) || guard() || !proposal.value || mode === 'before' && edits.size
            || preview.verified !== proposal.value || preview.issue) return update();
        if (edits.size && recovery.problem(proposal.blocks)) return plan();
        const focus = edits.has(current.id) ? current : fields.find(field => edits.has(field.id));
        close();
        finish(kept, focus && proposal.blocks, focus?.index);
    }

    for (const index of groups) menu.add(new Option(summary.labels[index], String(index)));
    menu.addEventListener('change', () => choose(at(Number(menu.value))[0]));
    find('prev-block').addEventListener('click', () => step(-1));
    find('next-block').addEventListener('click', () => step(1));
    find('next').addEventListener('click', advance);
    priority.addEventListener('click', () => choose(details.find(pending), true));
    find('problem').addEventListener('click', () => choose(proposal.field, true));
    find('keep-block').addEventListener('click', () => {
        for (const field of at(current.index).filter(untouched)) {
            kept.add(field.id);
            paint(field);
        }
        totals();
        if (!find('next').disabled) advance();
        else menu.focus();
    });
    for (const button of panel.querySelectorAll('[data-sample-mode]')) {
        button.addEventListener('click', () => { mode = button.dataset.sampleMode; show(); });
    }
    find('retry').addEventListener('click', () => {
        show(false, true);
        if (comparison.hidden) menu.focus();
        else review.focus();
    });
    review.addEventListener('click', () => comparison.hidden ? showChanges() : returnToFields());
    find('apply').addEventListener('click', commit);
    find('close').addEventListener('click', back);
    find('continue').addEventListener('click', () => confirm(false));
    find('leave').addEventListener('click', close);
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); event.stopPropagation(); back(); });
    // Until Apply these edits live only in the dialog. A temporarily
    // unchecked suggestion can still be brought back in Review edits.
    window.addEventListener('beforeunload', event => {
        if (!edits.size && !excluded.size) return;
        event.preventDefault();
        event.returnValue = '';
    }, {signal: controller.signal});
    signal.addEventListener('abort', close, {once: true});
    observer.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    progress.max = fields.length;
    panel.showModal();
    choose(fields.find(field => field.index === summary.index && pending(field)) || fields.find(pending) || fields[0]);
    plan();
}

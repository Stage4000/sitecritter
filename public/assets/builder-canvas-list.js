import {draftPreview} from './builder-canvas-draft-preview.js?v=photo-stack-release-composed-20261230';
import {itemTarget} from './builder-canvas-selection.js?v=4';
import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {lists, problem, readRows} from './builder-canvas-list-data.js?v=2';

export function editItemList({dialog, form, read, payload, render, saving, recovery, apply, signal}, focusItem, entries) {
    const original = payload.value;
    const blocks = JSON.parse(original);
    const {index, labels} = read();
    const block = blocks[index];
    const spec = lists.get(block?.type);
    if (!spec || entries.dataset.itemKey !== spec.key) return;
    const originalRows = block[spec.key] ?? [];
    if (!Array.isArray(originalRows) || originalRows.length !== entries.childElementCount || originalRows.length > spec.limit) return;
    const noun = entries.dataset.itemName;
    const title = 'Edit ' + noun.toLowerCase() + 's';
    const panel = dialog.querySelector('[data-item-list-template]').content.querySelector('dialog').cloneNode(true);
    const lifetime = new AbortController();
    const blocked = orderGuard({form, payload, saving}, title);
    const find = key => panel.querySelector('[data-list-' + key + ']');
    const list = find('rows');
    const paste = panel.querySelector('#edit-list-paste');
    const source = panel.querySelector('#edit-list-source');
    const mode = panel.querySelector('#edit-list-mode');
    const error = panel.querySelector('#edit-list-problem');
    const leave = find('leave');
    let lastAction;
    const viewport = panel.querySelector('[data-organize-frame]');
    const toggle = panel.querySelector('[data-organize-view]');
    const copyRows = () => originalRows.map(row => ({...row}));
    let rows = copyRows();
    let selected = Number(entries.dataset.itemIndex) || 0;
    let proposed, issue = '', count = 0;
    const section = doc => doc.querySelector('[data-canvas-block="' + index + '"]');
    const preview = draftPreview({
        panel, name: 'organize', title: 'Proposed ' + noun.toLowerCase() + 's', signal: lifetime.signal,
        render, shortcuts,
        update, decorate, reveal, retain: true,
    });

    function update() {
        const warning = blocked() || issue || preview.issue;
        const waiting = !warning && proposed !== preview.verified;
        const pendingPaste = !paste.hidden;
        find('apply').disabled = pendingPaste || !count || waiting || Boolean(warning);
        find('retry').hidden = !preview.issue || !!issue || pendingPaste;
        find('reset').disabled = !count || pendingPaste;
        find('undo').hidden = !lastAction || pendingPaste;
        if (lastAction) find('undo').textContent = (lastAction.redo ? 'Redo ' : 'Undo ') + lastAction.action;
        find('add').disabled = rows.length >= spec.limit;
        find('count').textContent = rows.length + ' of ' + spec.limit + ' ' + noun.toLowerCase() + 's';
        find('summary').textContent = pendingPaste ? 'Review pasted rows first' : count
            ? count + (count === 1 ? ' row changed' : ' rows changed') : 'Editing a copy';
        find('note').classList.toggle('has-issue', Boolean(warning));
        find('note').textContent = warning || (waiting ? 'Checking the preview…'
            : pendingPaste ? 'The preview only shows reviewed rows.'
            : count ? 'Apply as one edit, then save your draft.' : 'Your draft stays unchanged until you apply.');
        const empty = panel.querySelector('[data-organize-empty]');
        const doc = viewport.querySelector('iframe')?.contentDocument;
        empty.hidden = !warning && (waiting || Boolean(doc && section(doc)));
        viewport.style.visibility = empty.hidden ? '' : 'hidden';
        empty.textContent = warning ? 'Preview paused' : block.draft_only
            ? 'This block is draft only.' : 'Complete a row to see its preview.';
    }

    function check(retry = false) {
        count = 0;
        issue = blocked();
        rows.forEach((row, i) => {
            const originalRow = originalRows[i];
            const changed = !originalRow || spec.columns.some(c => (originalRow[c.key] ?? '') !== (row[c.key] ?? ''));
            const group = list.children[i];
            group.toggleAttribute('data-changed', changed);
            group.querySelector('button').hidden = !changed;
            const previous = group.querySelector('[data-previous]');
            previous.hidden = !changed;
            if (changed && originalRow) {
                previous.textContent = spec.columns.filter(c => (originalRow[c.key] ?? '') !== (row[c.key] ?? ''))
                    .map(c => c.name + ' was “' + (originalRow[c.key] || 'Empty') + '”').join(' · ');
            }
            if (changed) count++;
            let message = '';
            for (const column of spec.columns) {
                const input = group.querySelector('[data-field="' + column.key + '"]');
                const invalid = changed && problem(column, row[column.key] ?? '');
                if (invalid) input.setAttribute('aria-invalid', 'true');
                else input.removeAttribute('aria-invalid');
                message ||= invalid;
            }
            group.querySelector('p').textContent = message || '';
            if (message) issue ||= 'Row ' + (i + 1) + ' · ' + message;
        });
        block[spec.key] = count ? rows : originalRows;
        proposed = count ? JSON.stringify(blocks) : original;
        if (count && !issue) issue = recovery.problem(blocks);
        preview.show(issue ? null : proposed, {retry, defer: !retry && count > 0});
        update();
    }

    function decorate(doc) {
        const style = doc.createElement('style');
        style.textContent = '[data-list-active] { outline:3px solid #b41e33 !important; outline-offset:-3px; box-shadow:inset 0 0 0 5px white; }';
        doc.head.append(style);
    }

    function reveal(doc, caption) {
        const previous = doc.querySelector('[data-list-active]');
        if (previous?.matches('details')) previous.open = false;
        previous?.removeAttribute('data-list-active');
        const root = section(doc);
        const target = itemTarget(root, list.children[selected]);
        if (target) {
            target.setAttribute('data-list-active', '');
            if (target.matches('details')) target.open = true;
        }
        caption.textContent = target ? noun + ' ' + (selected + 1) + ' · Links and forms are off.'
            : block.draft_only ? 'This block stays hidden from visitors.' : 'Incomplete rows stay in your draft.';
        (target || root)?.scrollIntoView({block: 'center', behavior: 'instant'});
    }

    function select(i, focus = false) {
        selected = Math.max(0, Math.min(i, rows.length - 1));
        for (const group of list.children) group.toggleAttribute('data-current', Number(group.dataset.editorEntry) === selected);
        if (focus) (list.children[selected]?.querySelector('[data-field]') || find('add')).focus();
        preview.focus();
    }

    function rowEditor(row, i) {
        const group = document.createElement('fieldset');
        group.dataset.editorEntry = String(i);
        const legend = document.createElement('legend');
        legend.textContent = noun + ' ' + (i + 1);
        const reset = document.createElement('button');
        reset.type = 'button';
        reset.textContent = originalRows[i] ? 'Revert' : 'Remove';
        reset.setAttribute('aria-label', reset.textContent + ' ' + noun.toLowerCase() + ' ' + (i + 1));
        reset.addEventListener('click', () => {
            remember(originalRows[i] ? 'revert' : 'removal');
            if (originalRows[i]) rows[i] = {...originalRows[i]};
            else rows.splice(i, 1);
            draw(i);
        });
        const note = document.createElement('p');
        note.id = 'edit-list-issue-' + i;
        group.append(legend);
        const change = document.createElement('div');
        change.className = 'list-row-change';
        const previous = document.createElement('span');
        previous.dataset.previous = '';
        previous.textContent = 'New ' + noun.toLowerCase();
        change.append(previous, reset);
        for (const column of spec.columns) {
            const label = document.createElement('label');
            label.textContent = column.name;
            const input = document.createElement(column.multi ? 'textarea' : 'input');
            if (column.multi) input.rows = 2;
            input.dataset.field = column.key;
            input.value = row[column.key] ?? '';
            input.setAttribute('aria-describedby', note.id);
            input.addEventListener('focus', () => select(i));
            input.addEventListener('input', () => {
                lastAction = null;
                row[column.key] = input.value;
                check();
            });
            label.append(input);
            group.append(label);
        }
        group.append(note, change);
        return group;
    }

    // Only the two scalar fields change here. Keep nested settings on their
    // existing rows, and never let an older snapshot replace a later edit.
    function remember(action, redo = false) {
        lastAction = {action, redo, selected, rows: rows.map(row => ({...row}))};
    }
    find('undo').addEventListener('click', () => {
        if (!lastAction || !paste.hidden) return;
        const snapshot = lastAction;
        remember(snapshot.action, !snapshot.redo);
        rows = snapshot.rows;
        draw(snapshot.selected);
    });

    function draw(i) {
        list.replaceChildren(...rows.map(rowEditor));
        check();
        select(i, true);
    }

    function close() {
        leave.close();
        lifetime.abort();
        state.disconnect();
        signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }

    function showPaste(show) {
        paste.hidden = !show;
        find('close').setAttribute('aria-label', show ? 'Back to list' : 'Cancel list editing');
        find('close').title = show ? 'Back to list' : 'Cancel';
        find('edit').hidden = show;
        find('paste').setAttribute('aria-expanded', String(show));
        for (const key of ['paste', 'apply', 'reset']) find(key).hidden = show;
        for (const key of ['insert', 'back']) find(key).hidden = !show;
        error.textContent = '';
        source.removeAttribute('aria-invalid');
        source.value = '';
        if (show) {
            while (mode.length > 2) mode.remove(2);
            for (let i = 1; i < rows.length; i++) {
                mode.add(new Option('Row ' + (i + 1), String(i)));
            }
            mode.value = rows.length === spec.limit ? 'update' : 'append';
            explain();
            source.focus();
        } else find('paste').focus();
        update();
    }

    function range() {
        const start = mode.value === 'append' ? rows.length : mode.value === 'update' ? 0 : Number(mode.value);
        if (!mode.value || !Number.isInteger(start) || start < 0 || start > rows.length) {
            return {error: 'Choose a row in this list.'};
        }
        return {start, ...readRows(source.value, spec, start)};
    }

    function explain() {
        error.textContent = '';
        source.removeAttribute('aria-invalid');
        const effect = find('effect');
        const result = range();
        if (result.error) {
            const available = spec.limit - rows.length;
            if (mode.value !== 'append') {
                effect.textContent = 'Update the two fields in order. Other settings stay in place.';
            } else {
                effect.textContent = available ? available + (available === 1 ? ' more row fits.' : ' more rows fit.')
                    : 'This list is full. Choose a row to update instead.';
            }
            return;
        }
        const {start} = result;
        const updated = Math.min(rows.length - start, result.rows.length);
        const added = result.rows.length - updated;
        const changes = [];
        if (updated) changes.push(updated === 1 ? 'Update row ' + (start + 1) + '.'
            : 'Update rows ' + (start + 1) + '–' + (start + updated) + '.');
        if (added) changes.push('Add ' + added + (added === 1 ? ' row.' : ' rows.'));
        effect.textContent = changes.join(' ') + (updated ? ' Other settings stay in place.' : '');
    }

    find('paste').addEventListener('click', () => showPaste(true));
    mode.addEventListener('change', explain);
    source.addEventListener('input', explain);
    find('back').addEventListener('click', cancel);
    find('insert').addEventListener('click', () => {
        const result = range();
        if (result.error) {
            find('effect').textContent = '';
            error.textContent = result.error;
            source.setAttribute('aria-invalid', 'true');
            source.focus();
            return;
        }
        const {start} = result;
        remember('paste');
        result.rows.forEach((row, i) => { rows[start + i] = {...rows[start + i], ...row}; });
        showPaste(false);
        draw(start);
    });

    find('add').addEventListener('click', () => {
        if (rows.length >= spec.limit) return;
        lastAction = null;
        rows.push({});
        draw(rows.length - 1);
    });
    find('reset').addEventListener('click', () => {
        remember('reset');
        rows = copyRows();
        draw(Number(entries.dataset.itemIndex) || 0);
    });
    toggle.addEventListener('click', () => {
        const show = panel.dataset.view === 'blocks';
        panel.dataset.view = show ? 'preview' : 'blocks';
        toggle.textContent = show ? 'List' : 'Preview';
        toggle.setAttribute('aria-expanded', String(show));
        if (!show && paste.hidden) list.children[selected]?.scrollIntoView({block: 'nearest'});
    });
    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            cancel();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            if (leave.open) return;
            if (!paste.hidden) find('insert').focus();
            else if (!find('apply').disabled) find('apply').focus();
        }
    }

    function cancel() {
        if (leave.open) return leave.close();
        const pending = !paste.hidden;
        if (pending && !source.value) return showPaste(false);
        if (!pending && !count) return close();
        leave.querySelector('h3').textContent = pending ? 'Discard this paste?' : 'Discard list changes?';
        leave.querySelector('p').textContent = pending ? 'Your other list edits will stay here.'
            : 'These edits have not been applied to your page.';
        find('discard').textContent = pending ? 'Discard paste' : 'Discard changes';
        leave.showModal();
        find('keep').focus();
    }
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); cancel(); });
    find('keep').addEventListener('click', () => leave.close());
    find('discard').addEventListener('click', () => {
        leave.close();
        if (paste.hidden) close();
        else showPaste(false);
    });
    find('close').addEventListener('click', cancel);
    window.addEventListener('beforeunload', event => {
        if (!count && (paste.hidden || !source.value)) return;
        event.preventDefault();
        event.returnValue = '';
    }, {signal: lifetime.signal});
    find('retry').addEventListener('click', () => check(true));
    find('apply').addEventListener('click', () => {
        check();
        if (leave.open || !paste.hidden || issue || !count || proposed !== preview.verified) return;
        close();
        apply(blocks, index);
        focusItem(selected);
    });

    const state = new MutationObserver(() => check());
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    form.addEventListener('builder:block-change', () => check(), {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    panel.querySelector('h2').textContent = title;
    panel.querySelector('[data-organize-page]').textContent = labels[index];
    find('format').textContent = spec.columns.map(column => column.name).join('  |  ');
    find('add').textContent = 'Add ' + noun.toLowerCase();
    find('help').textContent = ({
        cards: 'Photos and buttons stay with each card.',
        pricing: 'Units, features, badges and buttons stay with each package.',
        testimonials: 'Keep each quote with its author. Photos and roles stay in place.',
    })[block.type] || 'Fill in both fields for each row you change.';
    dialog.append(panel);
    panel.showModal();
    draw(selected);
}

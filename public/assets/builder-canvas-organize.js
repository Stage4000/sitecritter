import {draftPreview} from './builder-canvas-draft-preview.js?v=photo-stack-release-composed-20261230';
import {orderGuard, orderPhoto} from './builder-canvas-order-tools.js?v=1';
import {organizeStack} from './builder-canvas-organize-stack.js?v=4';
import {connectOrganizerMoves} from './builder-canvas-organize-drag.js?v=1';

export function connectOrganizer(options, limit, matchingLayers) {
    const {dialog, signal} = options;
    const opener = dialog.querySelector('[data-organize-open]');
    const source = dialog.querySelector('[data-organizer]');
    if (!opener || !source) return;
    opener.hidden = false;
    function open(positions) {
        const panel = source.content.querySelector('dialog').cloneNode(true);
        dialog.append(panel);
        organize(options, limit, panel, positions);
    }
    opener.addEventListener('click', () => open([]), {signal});
    dialog.querySelector('[data-organize-matches]')?.addEventListener('click', () => {
        const positions = matchingLayers();
        if (positions.length) open(positions);
    }, {signal});
}

function organize({form, payload, read, render, saving, recovery, apply, signal}, limit, panel, positions) {
    const find = key => panel.querySelector('[data-organize-' + key + ']');
    const field = key => form.elements.namedItem(key)?.value;
    const list = find('list');
    const all = find('all');
    const target = find('target');
    const move = find('move');
    const visibility = find('visibility');
    const note = find('note');
    const lifetime = new AbortController();
    const original = payload.value;
    const {blocks: labels, index} = read();
    const stack = organizeStack({blocks: JSON.parse(original), labels, limit, slug: field('slug')?.trim() || ''});
    const preview = draftPreview({
        panel, render, signal: lifetime.signal, shortcuts, update, decorate, reveal,
        name: 'organize', title: 'Proposed page order',
    });
    const cancelDrag = connectOrganizerMoves({
        list, stack, signal: lifetime.signal,
        move: (from, to) => action('move', to, from),
    });
    for (const i of positions) stack.select(i, true);
    let current = positions[0] ?? index;
    let value = original, problem = '';

    const blocked = orderGuard({form, payload, saving}, 'Organize');
    const review = removalReview({
        find, stack, blocked, cancelDrag, list,
        onRemove(removing) {
            if (stack.remove(removing)) refresh('remove', removing.size);
        },
    });

    function update() {
        const changed = value !== original;
        const pending = value !== preview.verified;
        const visible = find('frame').querySelector('iframe')?.contentDocument?.querySelector('[data-canvas-block]');
        const issue = blocked() || problem || preview.issue || (!pending && !visible && stack.removed().length
            ? 'No blocks would be visible. Undo the removal or include a complete block.' : '');
        find('apply').disabled = !changed || pending || Boolean(issue);
        review.update();
        find('undo').disabled = !stack.canUndo;
        find('redo').disabled = !stack.canRedo;
        find('retry').hidden = !preview.issue || Boolean(blocked());
        note.classList.toggle('has-issue', Boolean(issue));
        find('summary').textContent = changed && !issue ? stack.summary() : '';
        note.textContent = issue || (changed ? pending ? 'Checking your changes…'
            : 'Apply as one edit, then save in Builder.' : 'Drag a handle to move a block or a selection.');
        const empty = find('empty');
        empty.hidden = !issue && (pending || Boolean(visible));
        empty.textContent = issue ? 'Preview paused' : 'No blocks are visible to visitors.';
    }

    function check(retry = false) {
        const blocks = stack.rows.map(row => row.block);
        value = JSON.stringify(blocks);
        problem = blocked() || (value !== original && (stack.linkIssue() || recovery.problem(blocks, stack.removed())));
        preview.show(problem ? null : value, {retry, defer: !retry && value !== original});
        update();
    }

    function decorate(doc) {
        const style = doc.createElement('style');
        style.textContent = '[data-canvas-block]:hover{outline:2px dashed #be1e38;outline-offset:-2px}' +
            '[data-canvas-block][data-picked]{outline:2px solid #be1e38;outline-offset:-2px;box-shadow:inset 0 0 0 3px white}';
        doc.head.append(style);
        for (const block of doc.querySelectorAll('[data-canvas-block]')) {
            const label = list.children[Number(block.dataset.canvasBlock)]?.querySelector('label');
            const photo = block.querySelector('img');
            if (!photo || !label) continue;
            orderPhoto(find('frame'), label, photo);
        }
        doc.addEventListener('click', event => {
            event.preventDefault();
            const block = event.target.closest('[data-canvas-block]');
            if (!block) return;
            const i = Number(block.dataset.canvasBlock);
            if (stack.rows[i]) choose(i, !stack.selected.has(i), event.shiftKey);
        });
    }

    function reveal(doc, caption) {
        for (const node of doc.querySelectorAll('[data-canvas-block]')) {
            node.toggleAttribute('data-picked', stack.selected.has(Number(node.dataset.canvasBlock)));
        }
        const block = doc.querySelector('[data-canvas-block="' + current + '"]');
        const row = stack.rows[current];
        if (!block) {
            caption.textContent = (current + 1) + '. ' + row.title + (row.block.draft_only
                ? ' · Draft only. Hidden from visitors.' : ' · No visible content in this block.');
            return;
        }
        caption.textContent = 'Select blocks here or in the list. Links and forms are off.';
        const {top, height} = block.getBoundingClientRect();
        const win = doc.defaultView;
        win.scrollTo(0, win.scrollY + top - Math.max(0, (win.innerHeight - height) / 2));
    }

    function controls() {
        cancelDrag();
        const {group, form, destinations, include, remaining} = stack.choices();
        const count = group.length;
        const total = stack.rows.length;
        all.checked = count === total;
        all.indeterminate = count > 0 && count < total;
        find('count').textContent = count ? count + ' of ' + total + ' selected'
            : 'Select all · ' + total + (total === 1 ? ' block' : ' blocks');
        find('clear').disabled = !count;
        for (const [i, input] of list.querySelectorAll('input').entries()) input.checked = stack.selected.has(i);
        const options = destinations.map(({title, at}) => new Option(title, at));
        target.replaceChildren(new Option('Move to…', ''), ...options);
        target.disabled = !options.length;
        move.disabled = true;
        find('copy').disabled = !count || form || count > remaining;
        visibility.disabled = !count || form;
        find('remove').disabled = !count;
        visibility.querySelector('span').textContent = include ? 'Include' : 'Draft only';
        find('slash').style.display = include ? 'none' : '';
        let hint = 'Shift selects a range. Alt + ↑ or ↓ moves blocks.';
        if (form) hint = 'You can move a form. Deselect it to duplicate or change visibility.';
        else if (count > remaining) hint = 'Up to ' + limit + ' blocks per page. Room for ' + remaining + ' more.';
        else if (count) hint = include ? 'Include returns these blocks to the next publish.'
            : 'Draft only keeps blocks editable and hides them from the next publish.';
        find('guidance').textContent = hint;
        preview.focus();
    }

    function choose(i, checked, range) {
        cancelDrag();
        stack.select(i, checked, range);
        current = i;
        controls();
        list.children[i].scrollIntoView({block: 'nearest'});
    }

    function draw() {
        list.replaceChildren();
        stack.rows.forEach((row, i) => {
            const item = document.createElement('li');
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.setAttribute('aria-keyshortcuts', 'Alt+ArrowUp Alt+ArrowDown Alt+Home Alt+End');
            const number = document.createElement('span');
            number.textContent = String(i + 1).padStart(2, '0');
            const title = document.createElement('strong');
            title.textContent = row.title;
            const detail = document.createElement('small');
            detail.textContent = row.type + (row.copy ? ' · Copy' : '') + (row.block.draft_only ? ' · Draft only' : '');
            input.addEventListener('click', event => choose(i, input.checked, event.shiftKey));
            input.addEventListener('keydown', event => {
                if (event.shiftKey && event.key === ' ') {
                    event.preventDefault();
                    choose(i, !input.checked, true);
                }
            });
            label.append(input, number, title, detail);
            label.title = row.title;
            item.append(label, find('handle').content.cloneNode(true));
            list.append(item);
        });
        check();
        controls();
        list.children[current].scrollIntoView({block: 'nearest'});
    }

    function action(kind, position = target.value ? Number(target.value) : null, from) {
        cancelDrag();
        if (kind === 'undo' || kind === 'redo') {
            if (!stack[kind]()) return;
        } else if (!stack.change(kind, position, from)) return;
        refresh(kind, position);
    }

    function refresh(kind, detail) {
        current = stack.focus;
        draw();
        const count = stack.selected.size;
        const announcement = find('announcement');
        if (kind === 'move') {
            announcement.textContent = count === 1 ? 'Moved to position ' + (detail + 1) + '.'
                : 'Moved ' + count + ' blocks to positions ' + (detail + 1) + ' through ' + (detail + count) + '.';
        } else if (kind === 'remove') {
            announcement.textContent = (detail === 1 ? '1 block' : detail + ' blocks') + ' removed. Undo to bring back the selection.';
        } else announcement.textContent = '';
        const input = list.children[current].querySelector('input');
        if (input.offsetWidth) input.focus({preventScroll: true});
        else find('view').focus();
    }

    function close() {
        review.close();
        lifetime.abort();
        state.disconnect();
        signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (!cancelDrag()) close();
        } else if (event.ctrlKey || event.metaKey) {
            const key = event.key.toLowerCase();
            if (['s', 'z', 'y'].includes(key)) event.preventDefault();
            if (key === 'z') action(event.shiftKey ? 'redo' : 'undo');
            if (key === 'y' && !event.shiftKey) action('redo');
        }
    }

    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); if (!cancelDrag()) close(); });
    for (const type of ['input', 'change']) panel.addEventListener(type, event => event.stopPropagation());
    target.addEventListener('change', () => { move.disabled = target.value === ''; });
    all.addEventListener('change', () => { stack.chooseAll(all.checked); controls(); });
    find('clear').addEventListener('click', () => { stack.chooseAll(false); controls(); all.focus(); });
    for (const key of ['move', 'copy', 'visibility', 'undo', 'redo']) find(key).addEventListener('click', () => action(key));
    find('close').addEventListener('click', close);
    find('view').addEventListener('click', event => {
        cancelDrag();
        const show = panel.dataset.view === 'blocks';
        panel.dataset.view = show ? 'preview' : 'blocks';
        event.currentTarget.textContent = show ? 'Blocks' : 'Preview';
        event.currentTarget.setAttribute('aria-expanded', String(show));
        if (!show) list.children[current].scrollIntoView({block: 'nearest'});
    });
    find('retry').addEventListener('click', () => check(true));
    find('apply').addEventListener('click', () => {
        // Check the live page and undo budget again, even if nothing in
        // the modal changed since the last successful render.
        check();
        if (find('apply').disabled || problem || value === original || preview.verified !== value) return;
        close();
        apply(JSON.parse(value), stack.focus, 'content', stack.removed());
    });
    const state = new MutationObserver(() => check());
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    form.addEventListener('builder:block-change', () => check(), {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    find('page').textContent = field('title') || 'Untitled page';
    panel.showModal();
    draw();
    list.children[current].querySelector('input').focus();
}

// Checkboxes here belong only to this review. Nothing in Layers changes
// until the author confirms, and only Apply can change the editor draft.
function removalReview({find, stack, blocked, cancelDrag, onRemove, list}) {
    const dialog = find('review');
    const choices = find('choices');
    const confirm = find('confirm');
    const entries = new Map();

    function selection() {
        return new Set([...entries].filter(([, box]) => box.checked).map(([row]) => row));
    }

    function update() {
        if (!dialog.open) return;
        const removing = selection();
        const left = stack.rows.length - removing.size;
        const reason = blocked() || (!entries.size ? 'These blocks are protected from group removal.'
            : stack.removalIssue(removing));
        find('tally').textContent = removing.size + ' to remove · ' + left + (left === 1 ? ' block left' : ' blocks left');
        find('warning').textContent = reason;
        confirm.textContent = removing.size ? 'Remove ' + removing.size : 'Remove';
        confirm.disabled = Boolean(reason);
    }

    function close() {
        if (dialog.open) dialog.close();
        entries.clear();
        choices.replaceChildren();
    }

    function addRow(row, i) {
        const reason = stack.protection(row);
        const line = document.createElement(reason ? 'div' : 'label');
        const marker = document.createElement(reason ? 'span' : 'input');
        if (reason) {
            marker.textContent = 'Stays';
        } else {
            marker.type = 'checkbox';
            marker.checked = true;
            entries.set(row, marker);
        }
        const number = document.createElement('span');
        number.textContent = String(i + 1).padStart(2, '0');
        const name = document.createElement('bdi');
        name.textContent = row.title;
        const detail = document.createElement('small');
        detail.textContent = reason || row.type + (row.copy ? ' · Copy' : '') + (row.block.draft_only ? ' · Draft only' : '');
        const copy = document.createElement('span');
        copy.append(number, ' ', name, detail);
        line.append(marker, copy);
        const photo = list.children[i].querySelector('canvas');
        if (photo) {
            const thumb = photo.cloneNode();
            thumb.getContext('2d')?.drawImage(photo, 0, 0);
            line.append(thumb);
        }
        choices.append(line);
    }

    find('remove').addEventListener('click', () => {
        cancelDrag();
        if (dialog.open || !stack.selected.size) return;
        stack.rows.forEach((row, i) => { if (stack.selected.has(i)) addRow(row, i); });
        dialog.showModal();
        dialog.scrollTop = 0;
        update();
    });
    dialog.addEventListener('cancel', event => { event.stopPropagation(); event.preventDefault(); close(); });
    dialog.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.ctrlKey || event.metaKey) && ['s', 'z', 'y'].includes(event.key.toLowerCase())) {
            event.preventDefault();
        }
    });
    choices.addEventListener('change', update);
    find('back').addEventListener('click', close);
    confirm.addEventListener('click', () => {
        if (!dialog.open) return;
        update();
        if (confirm.disabled) return;
        const removing = selection();
        close();
        onRemove(removing);
    });
    return {update, close};
}

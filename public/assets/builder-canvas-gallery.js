import {draftPreview} from './builder-canvas-draft-preview.js?v=photo-contact-checked-20261231';
import {renderedDescriptions} from './builder-canvas-image-placements.js?v=2';
import {orderGuard, orderPhoto} from './builder-canvas-order-tools.js?v=1';
import {itemDrag} from './builder-canvas-item-drag.js?v=1';

const field = (node, key) => node.querySelector('[data-gallery-' + key + ']');
const bytes = new TextEncoder();

// Keep each occurrence, even for two identical URLs. A caption, a deliberate
// empty alt and a saved crop all belong to this occurrence, not the file.
function photoEntry(template, position, original, total) {
    const row = template.content.querySelector('li').cloneNode(true);
    const caption = field(row, 'caption');
    const mode = field(row, 'mode');
    const alt = field(row, 'alt');
    const error = field(row, 'error');
    const hint = field(row, 'hint');
    const select = field(row, 'select');
    const place = field(row, 'position');
    const label = field(row, 'label');
    label.id = 'gallery-text-label-' + position;
    for (let i = 1; i <= total; i++) place.add(new Option(String(i), String(i)));
    const earlier = field(row, 'earlier');
    const later = field(row, 'later');
    caption.value = original?.caption ?? '';
    alt.value = original?.alt ?? '';
    mode.value = original?.alt === undefined ? 'inherit' : original.alt ? 'custom' : 'decorative';
    error.id = 'gallery-text-error-' + position;
    const entry = {row, select, earlier, later, caption, alt, mode, position, hint, place};

    entry.number = i => {
        row.dataset.editorEntry = String(i);
        const name = 'Photo ' + (i + 1);
        field(row, 'number').textContent = name;
        select.setAttribute('aria-label', name + ' of ' + total);
        place.setAttribute('aria-label', 'Move to position for photo ' + (i + 1));
        place.value = String(i + 1);
        earlier.setAttribute('aria-label', 'Move photo ' + (i + 1) + ' earlier');
        later.setAttribute('aria-label', 'Move photo ' + (i + 1) + ' later');
        earlier.disabled = i === 0;
        later.disabled = i === total - 1;
        for (const [input, label] of [[caption, 'Caption'], [alt, 'Alt text'], [mode, 'Accessibility']]) {
            input.setAttribute('aria-label', label + ' for photo ' + (i + 1));
        }
    };

    entry.read = () => {
        const item = {...original};
        if (caption.value) item.caption = caption.value;
        else delete item.caption;
        if (mode.value === 'inherit') delete item.alt;
        else item.alt = mode.value === 'decorative' ? '' : alt.value;
        alt.closest('label').hidden = mode.value !== 'custom';
        hint.hidden = mode.value !== 'inherit';
        label.textContent = item.caption || item.alt || 'Edit details';
        return Object.keys(item).length ? item : null;
    };
    entry.compact = on => {
        if (on) select.setAttribute('aria-describedby', label.id);
        else select.removeAttribute('aria-describedby');
    };

    entry.problem = () => {
        const messages = [];
        for (const [input, label] of [[caption, 'Caption'], [alt, 'Alt text']]) {
            const value = input.value;
            let issue;
            if (input === alt && mode.value !== 'custom') issue = '';
            else if (input === alt && !value.trim()) issue = 'Write alt text or choose another accessibility option.';
            else if (/[\x00-\x1f\x7f]/.test(value)) issue = label + ' must be a single line without control characters.';
            else if (bytes.encode(value).length > 400) issue = label + ' exceeds 400 bytes. Shorten it to continue.';
            if (issue) {
                messages.push(issue);
                input.setAttribute('aria-invalid', 'true');
                input.setAttribute('aria-describedby', error.id);
            } else {
                input.removeAttribute('aria-invalid');
                input.removeAttribute('aria-describedby');
            }
        }
        error.hidden = !messages.length;
        error.textContent = messages.join(' ');
        return messages.length > 0;
    };
    return entry;
}

export function editGallery({dialog, form, read, payload, render, saving, recovery, apply, signal}, trigger) {
    const {index, labels} = read();
    const initial = payload.value;
    const blocks = JSON.parse(initial);
    const gallery = blocks[index];
    const paths = gallery?.items;
    if (gallery?.type !== 'gallery' || !paths?.length) return;
    const panel = field(dialog, 'editor').content.querySelector('dialog').cloneNode(true);
    const find = key => field(panel, key);
    const list = find('list');
    const leave = find('leave');
    const compact = find('compact');
    compact.hidden = paths.length < 2;
    const toggle = panel.querySelector('[data-organize-view]');
    const viewport = panel.querySelector('[data-organize-frame]');
    const note = find('note');
    const blocked = orderGuard({form, payload, saving}, 'Arrange photos');
    const lifetime = new AbortController();
    const options = {signal: lifetime.signal};
    const entries = paths.map((_, i) => photoEntry(find('row'), i, gallery.photo_settings?.[i], paths.length));
    const selected = trigger.closest('.photo-gallery').querySelector('[data-visual-photo][aria-pressed=true]');
    let current = entries[Number(selected?.dataset.visualPhoto)] || entries[0];
    let order = entries.slice();
    const moves = [];
    const cancelDrag = itemDrag(list, move, lifetime.signal);
    let proposal = initial, error = '';
    const section = doc => doc.querySelector('[data-canvas-block="' + index + '"]');
    // Use the same comparison as Page images, before the sandbox substitutes
    // placeholders for unavailable or linked files. Identical paths can have
    // different text and crops. Never pair a stale preview with these edits.
    function inspect(doc) {
        if (gallery.draft_only) return !section(doc);
        if (section(doc)?.querySelectorAll('.gallery-grid > .gallery-card').length !== order.length) return false;
        const rows = gallery.items.map((path, i) => ({
            path, index, gallery: i, focus: gallery.photo_settings?.[i]?.focus,
        }));
        const edits = new Map(rows.map((row, i) => {
            const photo = gallery.photo_settings?.[i];
            // The server trims ASCII spaces after rejecting control characters.
            // Keep non-breaking spaces in captions and alternative text.
            const trim = value => value?.replace(/^ +| +$/g, '');
            return [row, {alt: trim(photo?.alt), caption: trim(photo?.caption) || ''}];
        }));
        return Boolean(renderedDescriptions(doc, rows, edits));
    }

    const preview = draftPreview({
        panel, render, signal: lifetime.signal, name: 'organize', title: 'Proposed gallery',
        shortcuts, update, decorate, reveal, inspect, retain: true,
        verify: (doc, blocks, matches) => matches ? '' : 'The preview didn’t match these photos. Try again.',
    });

    function update() {
        const issue = blocked() || error || preview.issue;
        const waiting = proposal !== preview.verified;
        const changed = proposal !== initial;
        find('apply').disabled = Boolean(issue || waiting || !changed);
        find('retry').hidden = !preview.issue || Boolean(blocked() || error);
        find('undo').disabled = !moves.length;
        find('summary').textContent = 'Photo ' + (order.indexOf(current) + 1) + ' of ' + order.length;
        note.classList.toggle('has-issue', Boolean(issue));
        note.textContent = issue || (waiting ? 'Checking preview…' : panel.hasAttribute('data-compact')
            ? 'Drag the handle or choose a position. Select a photo to edit its text.' : changed
            ? 'Apply as one edit, then save your page.' : 'Move photos, edit captions or review alt text.');
        const empty = panel.querySelector('[data-organize-empty]');
        const doc = viewport.querySelector('iframe:not([hidden])')?.contentDocument;
        empty.hidden = !issue && (waiting || Boolean(doc && section(doc)));
        viewport.style.visibility = empty.hidden ? '' : 'hidden';
        empty.textContent = issue ? 'Preview paused' : 'This block is draft only.';
    }

    function check(retry = false) {
        gallery.items = order.map(entry => paths[entry.position]);
        const settings = order.map(entry => entry.read());
        if (settings.some(Boolean)) gallery.photo_settings = settings;
        else delete gallery.photo_settings;
        proposal = JSON.stringify(blocks);
        if (preview.verified !== proposal) {
            for (const entry of order) {
                if (!entry.hint.hidden) {
                    entry.hint.textContent = '';
                    entry.hint.setAttribute('aria-busy', 'true');
                }
            }
        }
        const invalid = order.filter(entry => entry.problem());
        compact.disabled = invalid.length > 0;
        error = blocked() || (invalid.length ? 'Check the text for photo ' + (order.indexOf(invalid[0]) + 1) + '.'
            : proposal !== initial && recovery.problem(blocks));
        preview.show(error ? null : proposal, {retry, defer: !retry && proposal !== initial});
        update();
    }

    function decorate(doc) {
        const area = section(doc);
        if (!area) return;
        // Reserve guidance space before sizing the iframe. Inserting it from
        // the resize callback would resize that same frame on a phone.
        panel.querySelector('[data-organize-context]').textContent =
            'Use the list to edit. Crops and descriptions move with each photo.';
        const style = doc.createElement('style');
        style.textContent = '.gallery-card {cursor:pointer} .gallery-card .gallery-zoom {display:none!important}' +
            '[data-gallery-current] {outline:3px solid #b41e33;outline-offset:2px;box-shadow:0 0 0 3px white}';
        doc.head.append(style);
        const cards = area.querySelectorAll('.gallery-grid > .gallery-card');
        order.forEach((entry, i) => {
            const card = cards[i];
            const img = card?.querySelector('img');
            if (img && !entry.select.querySelector('canvas')) orderPhoto(viewport, entry.select, img, 3);
            if (entry.mode.value === 'inherit') {
                entry.hint.removeAttribute('aria-busy');
                entry.hint.textContent = !img ? 'Preview unavailable' : img.alt ? 'Default · ' + img.alt : 'No default description';
            }
            card?.addEventListener('click', () => {
                if (preview.verified !== proposal) return;
                choose(entry, true);
            });
        });
    }

    function reveal(doc) {
        const area = section(doc);
        const cards = area?.querySelectorAll('.gallery-grid > .gallery-card');
        const selected = cards?.[order.indexOf(current)];
        area?.querySelector('[data-gallery-current]')?.removeAttribute('data-gallery-current');
        selected?.setAttribute('data-gallery-current', '');
        selected?.scrollIntoView({block: 'center', inline: 'nearest', behavior: 'instant'});
    }

    function choose(entry, focus = false) {
        current = entry;
        for (const item of order) {
            item.select.setAttribute('aria-pressed', String(item === current));
        }
        if (focus) {
            if (entry.select.getClientRects().length) entry.select.focus({preventScroll: true});
            entry.row.scrollIntoView({block: 'nearest'});
        }
        preview.focus();
        update();
    }

    function compactView(on) {
        cancelDrag();
        panel.toggleAttribute('data-compact', on);
        compact.setAttribute('aria-pressed', String(on));
        for (const entry of order) entry.compact(on);
        choose(current, true);
    }

    function draw() {
        cancelDrag();
        list.replaceChildren(...order.map((entry, i) => {
            entry.number(i);
            return entry.row;
        }));
        check();
        choose(current, true);
    }

    function move(from, to) {
        if (from === to) return choose(order[from], true);
        if (!order[from] || !order[to]) return;
        moves.push(order.slice());
        if (moves.length > 30) moves.shift();
        [current] = order.splice(from, 1);
        order.splice(to, 0, current);
        draw();
    }

    function close() {
        lifetime.abort();
        state.disconnect();
        signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }

    function cancel() {
        if (leave.open) return leave.close();
        if (proposal === initial) return close();
        leave.showModal();
        find('keep').focus();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (!cancelDrag()) cancel();
        } else if (event.ctrlKey || event.metaKey) {
            if (event.key.toLowerCase() === 's') {
                event.preventDefault();
                if (!leave.open && !find('apply').disabled) find('apply').focus();
            }
        } else if (event.altKey && event.target === current.select) {
            const from = order.indexOf(current);
            const positions = {Home: 0, End: order.length - 1, ArrowUp: from - 1, ArrowDown: from + 1};
            if (!Object.hasOwn(positions, event.key)) return;
            event.preventDefault();
            move(from, positions[event.key]);
        }
    }

    for (const entry of order) {
        entry.row.addEventListener('focusin', () => {
            if (current !== entry) choose(entry);
        });
        entry.select.addEventListener('click', () => {
            choose(entry);
            if (panel.hasAttribute('data-compact')) {
                compactView(false);
                entry.caption.focus();
            }
        });
        entry.place.addEventListener('change', () => {
            move(order.indexOf(entry), Number(entry.place.value) - 1);
            entry.place.focus({preventScroll: true});
        });
        entry.earlier.addEventListener('click', () => move(order.indexOf(entry), order.indexOf(entry) - 1));
        entry.later.addEventListener('click', () => move(order.indexOf(entry), order.indexOf(entry) + 1));
        entry.mode.addEventListener('change', () => {
            check();
            if (entry.mode.value === 'custom') entry.alt.focus();
        });
        for (const input of [entry.caption, entry.alt]) {
            input.addEventListener('input', () => check());
        }
    }
    compact.addEventListener('click', () => compactView(!panel.hasAttribute('data-compact')));
    toggle.addEventListener('click', () => {
        const show = panel.dataset.view === 'blocks';
        panel.dataset.view = show ? 'preview' : 'blocks';
        toggle.textContent = show ? 'Edit' : 'Preview';
        toggle.setAttribute('aria-expanded', String(show));
        if (!show) current.row.scrollIntoView({block: 'nearest'});
    });
    find('undo').addEventListener('click', () => {
        if (!moves.length) return;
        order = moves.pop();
        draw();
    });
    find('retry').addEventListener('click', () => check(true));
    find('apply').addEventListener('click', () => {
        check();
        if (leave.open || error || proposal === initial || preview.verified !== proposal) return;
        const active = order.indexOf(current);
        close();
        apply(blocks, index);
        const photo = dialog.querySelector('.visual-fields [data-visual-photo="' + active + '"]');
        if (photo?.getClientRects().length) photo.focus();
    });
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); if (!cancelDrag()) cancel(); });
    find('close').addEventListener('click', cancel);
    find('cancel').addEventListener('click', cancel);
    find('keep').addEventListener('click', () => leave.close());
    find('discard').addEventListener('click', () => { leave.close(); close(); });
    window.addEventListener('beforeunload', event => {
        if (proposal === initial) return;
        event.preventDefault();
        event.returnValue = '';
    }, options);
    const state = new MutationObserver(() => check());
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    form.addEventListener('builder:block-change', () => check(), options);
    signal.addEventListener('abort', close, {once: true});
    panel.querySelector('[data-organize-page]').textContent = labels[index];
    find('count').textContent = paths.length + (paths.length === 1 ? ' photo' : ' photos');
    dialog.append(panel);
    panel.showModal();
    draw();
}

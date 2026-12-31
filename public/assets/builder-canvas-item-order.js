import {draftPreview} from './builder-canvas-draft-preview.js?v=photo-contact-checked-20261231';
import {canvasItem, itemTarget} from './builder-canvas-selection.js?v=4';
import {orderGuard, orderPhoto} from './builder-canvas-order-tools.js?v=1';
import {editItemList} from './builder-canvas-list.js?v=photo-contact-checked-20261231';
import {itemDrag} from './builder-canvas-item-drag.js?v=1';

// Keep the entire typed item intact. Names, image URLs and visible positions
// are not identities. Two items may even be identical until the next edit.
function makeRow(item, index, noun) {
    const row = document.createElement('li');
    const button = document.createElement('button');
    button.type = 'button';
    const grip = document.createElement('i');
    grip.dataset.grip = '';
    grip.setAttribute('aria-hidden', 'true');
    grip.title = 'Drag to move';
    const number = document.createElement('span');
    const title = document.createElement('strong');
    const detail = document.createElement('small');
    const text = value => value?.trim().replace(/\s+/g, ' ');
    title.textContent = text(item.heading || item.question || item.name || item.value) || 'Untitled ' + noun;
    title.title = title.textContent;
    const description = text(item.price ? [item.price, item.unit].filter(Boolean).join(' ') :
        item.answer || item.quote || item.label || item.body) || 'Add details';
    detail.textContent = description;
    button.append(number, title, detail, grip);
    row.append(button);
    return {item, index, row, button, number, detail, description};
}

export function connectItemOrder(tools, focusItem) {
    const {dialog, signal, prepare} = tools;
    const source = dialog.querySelector('[data-item-order]');
    if (dialog.querySelector('[data-gallery-editor]')) {
        dialog.dataset.galleryTools = '';
        let retry = false;
        dialog.addEventListener('click', async event => {
            const trigger = event.target.closest('[data-gallery-organize]');
            if (!trigger || trigger.hasAttribute('aria-busy') || dialog.querySelector('.gallery-edit[open]')) return;
            prepare();
            const original = tools.payload.value;
            const {index} = tools.read();
            trigger.setAttribute('aria-busy', 'true');
            const status = trigger.closest('.photo-strip').querySelector('.photo-organize-notice');
            status.textContent = 'Opening gallery editor…';
            try {
                // A failed module request can remain cached for this document.
                // Give the owner a second local URL without reloading the page.
                const {editGallery} = retry ? await import('./builder-canvas-gallery.js?v=photo-contact-checked-20261231&retry=1')
                    : await import('./builder-canvas-gallery.js?v=photo-contact-checked-20261231');
                if (signal.aborted || !trigger.isConnected) return;
                if (tools.payload.value !== original || tools.read().index !== index) {
                    status.textContent = 'The page changed. Open the gallery again.';
                    return;
                }
                status.textContent = '';
                trigger.textContent = 'Arrange & caption';
                editGallery(tools, trigger);
            } catch {
                if (signal.aborted || !trigger.isConnected) return;
                if (retry) {
                    status.textContent = 'Edit each photo below. Save your page before reloading to try again.';
                } else {
                    status.textContent = 'Could not open the gallery. Try again or edit each photo below.';
                    trigger.textContent = 'Retry arranging photos';
                    retry = true;
                }
            } finally {
                trigger.removeAttribute('aria-busy');
            }
        }, {signal});
    }
    dialog.addEventListener('click', event => {
        const trigger = event.target.closest('[data-arrange-open], [data-edit-list]');
        if (!trigger || !source || dialog.querySelector('.item-order[open], .item-list-editor[open]')) return;
        prepare();
        const entries = trigger.closest('.visual-item-editor').querySelector('.studio-item-list');
        if (trigger.hasAttribute('data-edit-list')) {
            editItemList(tools, focusItem, entries);
            return;
        }
        const panel = source.content.querySelector('dialog').cloneNode(true);
        arrange(tools, focusItem, panel, entries);
    }, {signal});
}

function arrange({dialog, form, read, payload, render, saving, recovery, apply, signal}, focusItem, panel, entries) {
    const original = payload.value;
    const blocks = JSON.parse(original);
    const {index, labels} = read();
    const block = blocks[index];
    const key = entries.dataset.itemKey;
    const noun = entries.dataset.itemName.toLowerCase();
    const items = block?.[key];
    if (!Array.isArray(items) || items.length < 2 || items.length !== entries.childElementCount) return;
    const title = 'Arrange ' + noun + 's';
    const blocked = orderGuard({form, payload, saving}, title);
    const find = key => panel.querySelector('[data-order-' + key + ']');
    const list = find('list');
    const viewport = panel.querySelector('[data-organize-frame]');
    const toggle = panel.querySelector('[data-organize-view]');
    const note = find('note');
    const source = items.map((item, i) => makeRow(item, i, noun));
    const history = [];
    let order = source.slice();
    let current = order[Number(entries.dataset.itemIndex)] || order[0];
    let value = original, issue = '';
    const lifetime = new AbortController();
    const cancelDrag = itemDrag(list, move, lifetime.signal);
    const preview = draftPreview({
        panel, render, signal: lifetime.signal, shortcuts, update, decorate, reveal,
        name: 'organize', title: 'Proposed ' + noun + ' order',
    });
    const positions = () => {
        const i = order.indexOf(current);
        return {Home: 0, ArrowUp: Math.max(0, i - 1), ArrowDown: Math.min(order.length - 1, i + 1), End: order.length - 1};
    };
    const pageBlock = doc => doc.querySelector('[data-canvas-block="' + index + '"]');

    function update() {
        const warning = blocked() || issue || preview.issue;
        const changed = value !== original;
        const waiting = value !== preview.verified;
        const targets = positions();
        for (const button of panel.querySelectorAll('[data-order-move]')) {
            button.disabled = order[targets[button.dataset.orderMove]] === current;
        }
        find('apply').disabled = !changed || waiting || Boolean(warning);
        find('undo').disabled = !history.length;
        find('reset').disabled = !order.some((entry, i) => entry.index !== i);
        find('retry').hidden = !preview.issue || Boolean(blocked());
        const i = order.indexOf(current);
        find('summary').textContent = entries.dataset.itemName + ' ' + (i + 1) + ' of ' + items.length
            + (current.index === i ? '' : ' · Moved from ' + (current.index + 1));
        note.classList.toggle('has-issue', Boolean(warning));
        note.textContent = warning || (waiting ? 'Checking the preview…' : changed
            ? 'Apply as one edit, then save in Builder.' : 'Your draft stays unchanged until you apply.');
        const empty = panel.querySelector('[data-organize-empty]');
        const doc = viewport.querySelector('iframe')?.contentDocument;
        empty.hidden = !warning && (waiting || Boolean(doc && pageBlock(doc)));
        viewport.style.visibility = empty.hidden ? '' : 'hidden';
        empty.textContent = warning ? 'Preview paused' : block.draft_only
            ? 'This block is draft only.' : 'Complete the items in Content to see a preview.';
    }

    function check(retry = false) {
        block[key] = order.map(row => row.item);
        value = JSON.stringify(blocks);
        issue = blocked() || (value !== original && recovery.problem(blocks));
        preview.show(issue ? null : value, {retry, defer: !retry && value !== original});
        update();
    }

    function decorate(doc) {
        const section = pageBlock(doc);
        const style = doc.createElement('style');
        style.textContent = '[data-arrange-entry] { cursor:pointer; }' +
            '[data-arrange-entry]:hover { outline: 2px dashed #b41e33; outline-offset: -3px; }' +
            '[data-order-picked] { outline: 3px solid #b41e33 !important; outline-offset: -3px; box-shadow: inset 0 0 0 5px white; }';
        doc.head.append(style);
        for (const entry of order) {
            const target = canvasItem(section, entry.row);
            entry.row.toggleAttribute('data-missing', !target);
            entry.detail.textContent = target ? entry.description : block.draft_only ? 'Draft only' : 'Incomplete · Not shown';
            if (!target) continue;
            target.dataset.arrangeEntry = entry.row.dataset.editorEntry;
            const photo = target.querySelector('img');
            if (photo && !entry.button.querySelector('canvas')) orderPhoto(viewport, entry.button, photo);
        }
        doc.addEventListener('click', event => {
            event.preventDefault();
            const entry = event.target.closest('[data-arrange-entry]');
            if (entry && doc === viewport.querySelector('iframe')?.contentDocument) {
                choose(order[Number(entry.dataset.arrangeEntry)]);
            }
        });
    }

    function reveal(doc, caption) {
        const section = pageBlock(doc);
        const previous = doc.querySelector('[data-order-picked]');
        if (previous?.matches('details')) previous.open = false;
        previous?.removeAttribute('data-order-picked');
        const target = itemTarget(section, current.row);
        if (target) {
            target.setAttribute('data-order-picked', '');
            if (target.matches('details')) target.open = true;
        }
        caption.textContent = target ? 'Select an item here or in the list. Links and forms are off.'
            : block.draft_only ? 'This block stays hidden from visitors.' : 'This item needs more details in Content.';
        const area = target || section;
        if (area) area.scrollIntoView({block: area.offsetHeight > doc.defaultView.innerHeight ? 'start' : 'center', behavior: 'instant'});
    }

    function choose(entry, focus = false) {
        current = entry;
        for (const item of order) item.button.setAttribute('aria-pressed', String(item === current));
        if (focus && entry.button.getClientRects().length) entry.button.focus({preventScroll: true});
        entry.row.scrollIntoView({block: 'nearest'});
        preview.focus();
        update();
    }

    function draw() {
        cancelDrag();
        list.replaceChildren(...order.map(({row, number}, i) => {
            number.textContent = String(i + 1);
            row.dataset.editorEntry = String(i);
            return row;
        }));
        check();
        choose(current, true);
    }

    function remember() {
        history.push({order: order.slice(), current});
        if (history.length > 30) history.shift();
    }

    function move(from, to) {
        if (from === to) return choose(order[from], true);
        remember();
        [current] = order.splice(from, 1);
        order.splice(to, 0, current);
        draw();
    }

    function undo() {
        if (!history.length) return;
        ({order, current} = history.pop());
        draw();
    }

    function close() {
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
            if (['s', 'y', 'z'].includes(key)) event.preventDefault();
            if (key === 'z' && !event.shiftKey) {
                cancelDrag();
                undo();
            }
        } else if (list.contains(event.target) && Object.hasOwn(positions(), event.key)) {
            event.preventDefault();
            cancelDrag();
            const to = positions()[event.key];
            if (event.altKey) move(order.indexOf(current), to);
            else choose(order[to], true);
        }
    }

    for (const entry of source) {
        const select = () => { if (current !== entry) choose(entry); };
        entry.button.addEventListener('focus', select);
        entry.button.addEventListener('click', select);
    }
    for (const button of panel.querySelectorAll('[data-order-move]')) {
        button.addEventListener('click', () => move(order.indexOf(current), positions()[button.dataset.orderMove]));
    }
    find('undo').addEventListener('click', undo);
    find('reset').addEventListener('click', () => {
        remember();
        order = source.slice();
        draw();
    });
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); if (!cancelDrag()) close(); });
    find('close').addEventListener('click', close);
    toggle.addEventListener('click', () => {
        const show = panel.dataset.view === 'blocks';
        panel.dataset.view = show ? 'preview' : 'blocks';
        toggle.textContent = show ? 'List' : 'Preview';
        toggle.setAttribute('aria-expanded', String(show));
        if (!show) current.row.scrollIntoView({block: 'nearest'});
    });
    find('retry').addEventListener('click', () => check(true));
    find('apply').addEventListener('click', () => {
        check();
        if (issue || value === original || preview.verified !== value) return;
        close();
        apply(blocks, index);
        focusItem(order.indexOf(current));
    });

    const state = new MutationObserver(() => check());
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    form.addEventListener('builder:block-change', () => check(), {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    panel.querySelector('h2').textContent = title;
    panel.querySelector('[data-organize-page]').textContent = labels[index];
    find('count').textContent = items.length + ' ' + noun + 's';
    dialog.append(panel);
    panel.showModal();
    draw();
}

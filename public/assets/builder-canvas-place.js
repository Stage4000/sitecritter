import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {placementPreview} from './builder-canvas-place-preview.js?v=photo-stack-release-composed-20261230';

// A tap still belongs to the original control. Only hand the pointer to
// the placement dialog once it has moved beyond normal click tolerance.
function whenMoving(trigger, event, begin) {
    const press = new AbortController();
    const stop = () => press.abort();
    trigger.setPointerCapture(event.pointerId);
    trigger.addEventListener('lostpointercapture', stop, {signal: press.signal});
    trigger.addEventListener('pointermove', move => {
        if (move.pointerId !== event.pointerId || Math.hypot(move.clientX - event.clientX, move.clientY - event.clientY) < 7) return;
        stop();
        begin(move);
    }, {signal: press.signal});
}

export function connectBlockPlacement(options) {
    const {dialog, library, signal, previewDocument} = options;
    const template = dialog.querySelector('[data-place-template]')?.content;
    if (!template) return;
    const tray = dialog.querySelector('.visual-library');
    const results = library.palette.querySelector('[data-palette-options]');
    const help = library.palette.querySelector('[data-place-help]');
    const stage = dialog.querySelector('[data-canvas-preview]');
    const grip = template.querySelector('.place-grip');

    // Leave ordinary clicks, keyboard insertion, scrolling on touch devices,
    // multi-select and the page form's non-visual picker alone.
    function refresh() {
        const available = !tray.hidden && previewDocument();
        for (const item of results.querySelectorAll('[data-insert]')) {
            const card = item.closest('.studio-preset-card');
            if (!card) continue;
            const existing = card.querySelector('.place-grip');
            if (!available || !library.placeable(item)) {
                existing?.remove();
            } else if (!existing) {
                const handle = grip.cloneNode(true);
                handle.setAttribute('aria-describedby', item.querySelector('strong').id);
                card.append(handle);
            }
        }
        help.hidden = !results.querySelector('.place-grip');
    }
    const changes = new MutationObserver(refresh);
    changes.observe(results, {childList: true, subtree: true, attributes: true, attributeFilter: ['aria-pressed', 'disabled']});
    changes.observe(stage, {attributes: true, attributeFilter: ['aria-busy']});
    changes.observe(tray, {attributes: true, attributeFilter: ['hidden']});
    signal.addEventListener('abort', () => {
        changes.disconnect();
        for (const button of results.querySelectorAll('.place-grip')) button.remove();
        help.hidden = true;
    }, {once: true});

    function launch(trigger, pointer) {
        if (tray.hidden || !tray.contains(trigger) || tray.closest('dialog') !== dialog || dialog.querySelector('dialog[open]')) return;
        const item = trigger.closest('.studio-preset-card').querySelector('[data-insert]');
        const entry = library.placeable(item);
        const source = previewDocument();
        if (entry && source) openPlacement({...options, template, item, entry, source, trigger, pointer});
    }
    tray.addEventListener('click', event => {
        const handle = event.target.closest('.place-grip');
        if (handle) launch(handle);
    });
    tray.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing || event.key.toLowerCase() !== 'p') return;
        const item = event.target.closest('[data-insert],.place-grip');
        if (!item?.parentElement.querySelector('.place-grip')) return;
        event.preventDefault();
        launch(item);
    });
    tray.addEventListener('dragstart', event => {
        if (event.target.closest('.studio-preset-card:has(.place-grip)')) event.preventDefault();
    });
    tray.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0) return;
        const handle = event.target.closest('.place-grip');
        const item = event.target.closest('[data-insert]');
        if (!handle && (event.pointerType !== 'mouse' || !item?.parentElement.querySelector('.place-grip'))) return;
        const trigger = handle || item;
        whenMoving(trigger, event, move => launch(trigger, move));
    });
}

function openPlacement({dialog, form, library, read, payload, signal, saving, problem, previewDocument, onTry,
    template, item, entry, source, trigger, pointer, photos}) {
    const panel = template.querySelector('dialog').cloneNode(true);
    const find = selector => panel.querySelector(selector);
    const position = find('#place-position');
    const add = find('[data-place-add]');
    const trial = find('[data-place-try]');
    const note = find('[data-place-note]');
    const list = find('.place-order ol');
    const sample = find('.place-sample');
    const ghost = find('.place-drag');
    const {blocks, labels} = read();
    const anchor = library.insertionIndex();
    const blocked = orderGuard({form, payload, saving}, 'Add block');
    const lifetime = new AbortController();
    const state = new MutationObserver(check);
    let ready = false;
    let failed = '';
    let animation, lastScroll;

    function close() {
        if (lifetime.signal.aborted) return;
        lifetime.abort();
        signal.removeEventListener('abort', close);
        cancelAnimationFrame(animation);
        state.disconnect();
        panel.close();
        panel.remove();
        if (!signal.aborted && trigger.isConnected) trigger.focus({preventScroll: true});
    }

    function check() {
        const changed = anchor === null || anchor !== library.insertionIndex() || library.placeable(item) !== entry
            || previewDocument() !== source || !item.isConnected;
        const issue = failed || blocked() || (changed && 'The page changed. Go back to blocks and try again.');
        note.textContent = issue || (ready ? '' : 'Preparing page…');
        note.hidden = ready && !issue;
        add.disabled = trial.disabled = Boolean(issue) || !ready;
        return !add.disabled;
    }

    function apply() {
        if (lifetime.signal.aborted || !check()) return;
        const at = position.selectedIndex;
        const result = library.plan([entry], at);
        const issue = result.issue || problem(result.blocks);
        if (issue) {
            failed = issue;
            check();
            return;
        }
        close();
        library.insert([entry], result.blocks, at);
    }

    const rows = [...labels, entry.title].map((_, i) => {
        const row = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.addEventListener('click', () => choose(i));
        row.append(button);
        list.append(row);
        return button;
    });
    find('[data-place-count]').textContent = rows.length;
    find('#place-name').textContent = entry.title;
    find('.place-page').textContent = form.elements.namedItem('title').value || 'Untitled page';
    for (const art of panel.querySelectorAll('.place-art')) art.append(library.thumbnail(entry));
    position.add(new Option('At the beginning'));
    for (const label of labels) position.add(new Option('After ' + label));
    position.selectedIndex = anchor;

    function choose(index, reveal = true) {
        if (index === null || !rows[index]) return;
        position.selectedIndex = index;
        const location = index === 0 ? 'At the beginning' : 'After ' + blocks[index - 1].type;
        find('[data-place-context]').textContent = (index + 1) + ' of ' + rows.length + ' · ' + location;
        for (const [i, button] of rows.entries()) {
            const sourceIndex = i < index ? i : i - 1;
            const here = i === index;
            const label = here ? entry.title : labels[sourceIndex].replace(/^\d+\. /, '')
                + (blocks[sourceIndex].draft ? ' · Draft only' : '');
            if (button.textContent !== label) button.textContent = label;
            button.setAttribute('aria-pressed', String(here));
            button.setAttribute('aria-label', 'Position ' + (i + 1) + ', ' + label);
            button.tabIndex = here ? 0 : -1;
        }
        const active = rows[index];
        if (list.contains(document.activeElement)) active.focus({preventScroll: true});
        if (active.offsetTop < list.scrollTop || active.offsetTop + active.offsetHeight > list.scrollTop + list.clientHeight) {
            list.scrollTop = active.offsetTop - (list.clientHeight - active.offsetHeight) / 2;
        }
        preview.mark(index, reveal);
    }

    dialog.append(panel);
    panel.showModal();
    const preview = placementPreview({
        panel, source, blocks, entry, photos: photos(), signal: lifetime.signal, current: () => position.selectedIndex,
        ready() {
            ready = true;
            check();
            if (pointer) drag(pointer);
        },
        fail(issue) { failed = issue; check(); },
    });
    choose(anchor);
    const {scroll, target} = preview;
    scroll.addEventListener('click', event => choose(target(event.clientX, event.clientY)));
    position.addEventListener('change', () => choose(position.selectedIndex));
    trial.hidden = library.example(item) !== entry;
    trial.addEventListener('click', () => {
        if (check()) onTry(entry, trial, {index: position.selectedIndex, size: find('[data-place-size][aria-pressed=true]').dataset.placeSize});
    });
    add.addEventListener('click', apply);
    find('[data-place-back]').addEventListener('click', close);
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (!pointer && (event.ctrlKey || event.metaKey) && event.key === 'Enter') {
            event.preventDefault();
            apply();
        } else if ((event.ctrlKey || event.metaKey) && ['s', 'z', 'y'].includes(event.key.toLowerCase())) {
            event.preventDefault();
        } else if (!pointer && !event.altKey && !event.ctrlKey && !event.metaKey && event.target !== position) {
            const index = position.selectedIndex;
            const next = {ArrowUp: index - 1, ArrowDown: index + 1, Home: 0, End: labels.length}[event.key];
            if (next === undefined) return;
            event.preventDefault();
            choose(next);
        }
    });

    // A drag from the library may end outside the page. Never fall through
    // to a click on the original insert button when the modal disappears.
    function point(event) {
        pointer = event;
        const index = target(event.clientX, event.clientY);
        panel.toggleAttribute('data-over-page', index !== null);
        if (index !== null && index !== position.selectedIndex) choose(index, false);
        const label = index === null ? (ready ? 'Release to cancel' : 'Preparing…') : 'Drop at ' + (index + 1) + ' of ' + rows.length;
        const caption = ghost.lastElementChild;
        if (caption.textContent !== label) caption.textContent = label;
        const left = Math.max(6, Math.min(event.clientX - ghost.offsetWidth / 2, panel.clientWidth - ghost.offsetWidth - 6));
        let top = event.clientY - ghost.offsetHeight - 26;
        if (index !== null) {
            const marker = preview.marker();
            if (top < marker.bottom && top + ghost.offsetHeight > marker.top - 8) top = marker.top - ghost.offsetHeight - 10;
        }
        if (top < 6) top = event.clientY + 34;
        ghost.style.transform = 'translate(' + left + 'px,' + top + 'px)';
    }
    function autoScroll(time) {
        animation = null;
        if (!pointer || !ready || !panel.hasAttribute('data-over-page')) return;
        const box = scroll.getBoundingClientRect();
        const edge = Math.min(80, box.height / 5);
        const distance = Math.min(0, pointer.clientY - box.top - edge) + Math.max(0, pointer.clientY - box.bottom + edge);
        if (!distance) return;
        const top = scroll.scrollTop;
        const elapsed = lastScroll ? Math.min(32, time - lastScroll) : 16;
        lastScroll = time;
        scroll.scrollTop += distance * elapsed / 64;
        if (scroll.scrollTop !== top) {
            point(pointer);
            animation = requestAnimationFrame(autoScroll);
        }
    }
    function drag(event) {
        if (pointer?.pointerId !== event.pointerId) return;
        point(event);
        if (!animation) animation = requestAnimationFrame(autoScroll);
    }
    function start(event) {
        lastScroll = 0;
        panel.dataset.dragging = '';
        ghost.hidden = false;
        panel.setPointerCapture(event.pointerId);
        pointer = event;
        drag(event);
    }
    if (pointer) start(pointer);
    sample.addEventListener('pointerdown', event => {
        if (event.button === 0 && event.isPrimary && ready && !pointer) whenMoving(sample, event, start);
    });
    panel.addEventListener('pointermove', drag);
    panel.addEventListener('pointerup', event => {
        if (pointer?.pointerId !== event.pointerId) return;
        const index = target(event.clientX, event.clientY);
        pointer = null;
        ghost.hidden = true;
        delete panel.dataset.dragging;
        delete panel.dataset.overPage;
        if (index === null) return close();
        choose(index, false);
        apply();
    });
    for (const name of ['pointercancel', 'lostpointercapture']) {
        panel.addEventListener(name, event => {
            // The sample releases its own capture as the dialog takes over.
            if (event.target === panel && pointer?.pointerId === event.pointerId) close();
        });
    }
    window.addEventListener('blur', () => { if (pointer) close(); }, {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    library.palette.addEventListener('builder:palette-closed', close, {signal: lifetime.signal});
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    check();
}

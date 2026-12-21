import {finderIndex} from './builder-canvas-finder-results.js?v=2';
import {layerPreviews} from './builder-canvas-layer-preview.js?v=1';

const symbols = {
    add: 'M5 12h14M12 5v14',
    text: 'M4 7V4h16v3M12 4v16M8 20h8',
    photo: 'M3 4h18v16H3zM3 17l5-5 4 4 5-6 4 4M8 8h.1',
    header: 'M3 4h18v16H3zM3 10h18M6 7h2m7 0h3',
    footer: 'M3 4h18v16H3zM3 14h18M6 17h2m7 0h3',
    style: 'M3 5h18M3 12h18M3 19h18M8 3v4M16 10v4M9 17v4',
    layers: 'M2 7l10-5 10 5-10 5zM2 12l10 5 10-5M2 17l10 5 10-5',
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0zM15 15l6 6',
    link: 'M10 14l4-4M12 6l2-2a4.25 4.25 0 0 1 6 6l-3 3a4.25 4.25 0 0 1-6 0M12 18l-2 2a4.25 4.25 0 0 1-6-6l3-3a4.25 4.25 0 0 1 6 0',
    page: 'M5 3h10l4 4v14H5zM14 3v6h5M9 13h6m-6 4h4',
    preview: 'M2 12q10-16 20 0-10 16-20 0M15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0',
    check: 'M3 12l6 6L21 6',
    next: 'M6 12h12m-5-5 5 5-5 5',
};

function icon(name) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    const shape = document.createElementNS(ns, 'path');
    shape.setAttribute('d', symbols[name]);
    svg.append(shape);
    return svg;
}

function excerpt({field, start, end}) {
    const text = document.createElement('bdi');
    const mark = document.createElement('mark');
    mark.textContent = field.value.slice(start, end);
    const from = Math.max(0, start - 14);
    text.append((from ? '…' : '') + field.value.slice(from, start), mark,
        field.value.slice(end, end + 40) + (end + 40 < field.value.length ? '…' : ''));
    return text;
}

function option(row, position, total, library) {
    const result = document.createElement('div');
    result.setAttribute('role', 'option');
    result.id = 'finder-option-' + position;
    result.dataset.position = String(position);
    result.setAttribute('aria-posinset', String(position + 1));
    result.setAttribute('aria-setsize', String(total));
    const art = document.createElement('span');
    art.setAttribute('aria-hidden', 'true');
    const body = document.createElement('span');
    const label = document.createElement('strong');
    const caption = document.createElement('small');
    if (row.entry) {
        art.className = 'finder-tile';
        art.append(library.thumbnail(row.entry));
        label.textContent = row.title;
        caption.textContent = 'Open in Add block · ' + row.entry.kind;
    } else if (row.block) {
        art.className = 'finder-number';
        art.textContent = String(row.index + 1).padStart(2, '0');
        if (!row.block.draft) {
            const tile = document.createElement('canvas');
            tile.dataset.layerPreview = String(row.index);
            tile.width = 208;
            tile.height = 136;
            tile.hidden = true;
            art.append(tile);
        }
        label.append(row.hit ? excerpt(row.hit) : row.title);
        caption.textContent = 'Block ' + (row.index + 1) + ' · ' + row.block.type
            + (row.hit ? ' · ' + row.hit.field.label : '') + (row.block.draft ? ' · Draft only' : '');
    } else {
        art.append(icon(row.icon));
        caption.textContent = row.caption;
        label.textContent = row.title;
    }
    body.append(label, caption);
    result.append(art, body, icon('next'));
    return result;
}

const pageSize = 16;

export function connectCanvasFinder(options) {
    const {dialog, signal, commit} = options;
    const trigger = dialog.querySelector('[data-finder-open]');
    if (/Mac|iPhone|iPad/.test(navigator.platform)) trigger.querySelector('kbd').textContent = '⌘ K';
    trigger.title += ' (' + trigger.querySelector('kbd').textContent + ')';

    function open() {
        if (signal.aborted || !dialog.open || dialog.querySelector('dialog[open]')) return;
        commit();
        const source = dialog.querySelector('[data-canvas-finder]');
        const panel = source.content.firstElementChild.cloneNode(true);
        dialog.append(panel);
        panel.addEventListener('close', () => panel.remove(), {once: true});
        start(panel, options);
    }
    trigger.addEventListener('click', open, {signal});
    return open;
}

function start(panel, options) {
    const {dialog, signal, read, library, prepare, openLibrary, payload, pick} = options;
    const input = panel.querySelector('input');
    const list = panel.querySelector('[role=listbox]');
    const thumbnails = layerPreviews({
        list, stage: dialog.querySelector('[data-canvas-preview]'), previewDocument: options.previewDocument,
    });
    // On phones the soft keyboard may resize only the visual viewport.
    // Leave the browser in charge of pinch zoom and viewport panning.
    const viewport = window.visualViewport;
    function fit() {
        if (!viewport) return;
        const reduced = viewport.scale === 1 && viewport.height < window.innerHeight - 1;
        panel.toggleAttribute('data-keyboard', reduced);
        if (reduced) {
            panel.style.setProperty('--finder-height', viewport.height + 'px');
            panel.style.setProperty('--finder-top', viewport.offsetTop + 'px');
        } else panel.style.removeProperty('--finder-height');
    }
    viewport?.addEventListener('resize', fit);
    viewport?.addEventListener('scroll', fit);
    fit();
    function cleanup() {
        thumbnails.clear();
        viewport?.removeEventListener('resize', fit);
        viewport?.removeEventListener('scroll', fit);
    }
    signal.addEventListener('abort', cleanup, {once: true});
    panel.addEventListener('close', () => {
        cleanup();
        signal.removeEventListener('abort', cleanup);
    }, {once: true});
    const scopes = panel.querySelectorAll('[data-scope]');
    const compact = panel.querySelector('.finder-scope-select');
    const empty = panel.querySelector('.finder-empty');
    const status = panel.querySelector('[role=status]');
    const pager = panel.querySelector('.finder-pager');
    const previous = pager.querySelector('[data-step="-1"]');
    const next = pager.querySelector('[data-step="1"]');
    let snapshot, search, rows, current;
    let scope = 'all';

    function refresh() {
        // Use the same availability checks as Page setup without opening it.
        dialog.dispatchEvent(new Event('builder:inspect-tools'));
        snapshot = payload.value;
        search = finderIndex(options, read(), JSON.parse(snapshot || '[]'));
        filter();
    }

    function filter() {
        rows = search(input.value.trim(), scope);
        current = 0;
        paint();
    }

    function paint() {
        const offset = Math.floor(current / pageSize) * pageSize;
        const end = Math.min(offset + pageSize, rows.length);
        const more = rows.length > pageSize;
        list.replaceChildren(...rows.slice(offset, end).map((row, i) => option(row, offset + i, rows.length, library)));
        if (list.querySelector('canvas')) thumbnails.show();
        else thumbnails.clear();
        list.scrollTop = 0;
        empty.hidden = rows.length > 0;
        list.hidden = !rows.length;
        pager.hidden = !more;
        previous.disabled = !offset;
        next.disabled = end === rows.length;
        status.textContent = more ? (offset + 1) + '–' + end + ' of ' + rows.length
            : rows.length + (rows.length === 1 ? ' result' : ' results');
        input.setAttribute('aria-expanded', String(Boolean(rows.length)));
        if (!rows.length) {
            input.removeAttribute('aria-activedescendant');
            empty.querySelector('p').textContent = scope === 'add' && read().blocks.length >= library.blockLimit
                ? 'This page has reached the limit of ' + library.blockLimit + ' blocks.'
                : scope === 'page' ? 'Try a block name or a phrase from this page.'
                : scope === 'add' ? 'Try another name. Only blocks you can add to this page appear here.'
                : 'Try “menu”, “photos” or “search listing”.';
        } else highlight();
    }

    function highlight() {
        const active = list.children[current % pageSize];
        for (const item of list.children) item.setAttribute('aria-selected', String(item === active));
        input.setAttribute('aria-activedescendant', active.id);
        active.scrollIntoView({block: 'nearest'});
    }

    function move(position) {
        if (!rows.length) return;
        const target = Math.min(rows.length - 1, Math.max(0, position));
        const samePage = Math.floor(current / pageSize) === Math.floor(target / pageSize);
        current = target;
        if (samePage) highlight();
        else paint();
    }

    function choose(position) {
        const row = rows[position];
        if (!row || signal.aborted || !panel.open) return;
        // A save receipt or a reordered stack must never direct a click to a
        // different field. Show the updated matches for a fresh selection.
        if (snapshot !== payload.value || (row.entry && library.choiceProblem(row.entry))) {
            refresh();
            status.textContent = 'Page changed. Choose again.';
            input.focus();
            return;
        }
        panel.close();
        prepare();
        if (row.entry) {
            openLibrary();
            library.reveal(row.entry);
        } else if (row.block) pick(row.index, row.hit);
        else row.open();
    }

    function browse(name) {
        scope = name;
        compact.value = scope;
        for (const button of scopes) button.setAttribute('aria-pressed', String(button.dataset.scope === scope));
        input.focus({preventScroll: true});
        filter();
    }
    for (const button of scopes) {
        compact.add(new Option(button.textContent, button.dataset.scope));
        button.addEventListener('click', () => browse(button.dataset.scope));
    }
    compact.addEventListener('change', () => browse(compact.value));
    for (const button of [previous, next]) button.addEventListener('click', () => {
        input.focus({preventScroll: true});
        move((Math.floor(current / pageSize) + Number(button.dataset.step)) * pageSize);
    });
    panel.querySelector('[data-finder-close]').addEventListener('click', () => panel.close());
    panel.querySelector('[data-finder-reset]').addEventListener('click', () => {
        input.value = '';
        browse('tools');
    });
    list.addEventListener('click', event => {
        const item = event.target.closest('[role=option]');
        if (item) choose(Number(item.dataset.position));
    });
    input.addEventListener('input', filter);
    panel.addEventListener('keydown', event => {
        // Never pass save or history shortcuts through a search dialog.
        event.stopPropagation();
        if (event.isComposing) return;
        const key = event.key;
        if (key === 'Escape') {
            event.preventDefault();
            panel.close();
        } else if (event.ctrlKey || event.metaKey) {
            if (key.toLowerCase() === 's') event.preventDefault();
            if (key.toLowerCase() === 'k') {
                event.preventDefault();
                input.select();
            }
        } else if (event.target === input && !event.altKey && !event.shiftKey) {
            if (key === 'Enter') {
                event.preventDefault();
                if (!event.repeat) choose(current);
            } else if (['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown'].includes(key)) {
                event.preventDefault();
                const distance = key.startsWith('Page') ? pageSize : 1;
                move(current + (key.endsWith('Up') ? -distance : distance));
            }
        }
    });

    refresh();
    panel.showModal();
}

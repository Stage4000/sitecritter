import {createCanvasLibrary} from './builder-canvas-library.js?v=4';
import {connectPageGallery, preservePage} from './builder-canvas-starters.js?v=photo-stack-release-composed-20261230';
import {findMatches, textFields} from './builder-canvas-find-text.js?v=6';
import {layerPreviews} from './builder-canvas-layer-preview.js?v=1';

function excerpt({field, start, end}) {
    const from = Math.max(0, start - 22);
    const text = document.createElement('em');
    const mark = document.createElement('mark');
    mark.textContent = field.value.slice(start, end);
    text.append((from ? '…' : '') + field.value.slice(from, start), mark,
        field.value.slice(end, end + 26) + (field.value.length > end + 26 ? '…' : ''));
    return text;
}

// Page changes are navigation, never a silent save. If the active page has
// pending edits, leave this tab intact and explain where the link will open.
function createPages({dialog, form, signal, beforeOpen, setup, read}) {
    const toggle = dialog.querySelector('[data-canvas-pages]');
    const drawer = dialog.querySelector('#visual-pages');
    const current = drawer.querySelector('[data-current-page]');
    const search = drawer.querySelector('[data-page-filter]');
    const rows = Array.from(drawer.querySelectorAll('li'));
    const count = drawer.querySelector('[data-page-count]');
    const note = drawer.querySelector('#visual-pages-note');
    const links = drawer.querySelectorAll('a');
    const list = drawer.querySelector('.visual-page-list');
    const clear = drawer.querySelector('[data-page-clear]');
    const available = () => rows.filter(row => !row.hidden);
    const first = () => available()[0]?.firstElementChild;
    const failure = drawer.querySelector('[data-page-error]');
    let peek;
    connectPageGallery({dialog, form, signal});

    function filter() {
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        const local = read().blocks.filter(block => !block.draft).map(block => block.kind + ' ' + block.type).join(' ');
        let matches = 0;
        clear.hidden = !search.value;
        for (const row of rows) {
            const title = row.querySelector('strong').textContent;
            const address = row.querySelector('small').textContent;
            const types = row === current.parentElement ? local
                : row.dataset.pageTypes + ' ' + row.querySelector('em').textContent;
            const text = [title, address, types].join(' ').toLowerCase();
            row.hidden = !terms.every(term => text.includes(term));
            if (!row.hidden) matches++;
        }
        count.textContent = matches
            ? matches + ' of ' + rows.length + (rows.length === 1 ? ' page' : ' pages')
            : 'No matching pages. Try another name, address or block type.';
    }

    function update() {
        if (drawer.hidden) return;
        const field = name => form.elements.namedItem(name).value.trim();
        current.querySelector('strong').textContent = field('title') || 'Untitled page';
        current.querySelector('small').textContent = field('slug') || 'Choose a page address';
        const preserve = preservePage(form);
        for (const link of links) {
            if (preserve) {
                link.target = '_blank';
                link.setAttribute('aria-describedby', note.id);
            } else {
                link.removeAttribute('target');
                link.removeAttribute('aria-describedby');
            }
        }
        note.hidden = !preserve;
        note.textContent = preserve ? 'Other pages open in a new tab to keep your edits here.' : '';
        filter();
        peek?.sync();
    }

    function close() {
        if (drawer.hidden) return;
        drawer.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
    }

    toggle.addEventListener('click', () => {
        if (!drawer.hidden) { close(); return; }
        beforeOpen();
        toggle.setAttribute('aria-expanded', 'true');
        drawer.hidden = false;
        search.value = '';
        failure.hidden = true;
        list.scrollTop = 0;
        update();
        drawer.scrollTop = 0;
        search.focus();
        // Reveal a result when it fits, keeping the focused search field
        // and its outline in view even in landscape with enlarged type.
        const bounds = drawer.getBoundingClientRect();
        const space = bounds.bottom - list.getBoundingClientRect().top;
        const above = search.getBoundingClientRect().top - bounds.top - 5;
        drawer.scrollTop += Math.min(above, Math.max(0, 140 - space));
    });
    drawer.querySelector('[data-close-pages]').addEventListener('click', close);
    current.addEventListener('click', () => { close(); setup(); });
    search.addEventListener('input', () => { list.scrollTop = 0; filter(); });
    clear.addEventListener('click', () => {
        search.value = '';
        filter();
        search.focus();
    });
    list.addEventListener('keydown', event => {
        if (event.isComposing || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        const visible = available();
        const row = event.target.closest('li');
        const index = visible.indexOf(row);
        if (index < 0) return;
        let target;
        switch (event.key) {
            case 'Home': target = first(); break;
            case 'End': target = visible.at(-1).firstElementChild; break;
            case 'ArrowDown': target = (visible[index + 1] || row).firstElementChild; break;
            case 'ArrowUp': target = visible[index - 1]?.firstElementChild || search; break;
            case 'ArrowLeft': target = row.firstElementChild; break;
            case 'ArrowRight': target = row.querySelector('[data-peek-page]'); break;
            default: return;
        }
        event.preventDefault();
        target?.focus();
    });
    list.addEventListener('click', async event => {
        const opener = event.target.closest('[data-peek-page]');
        if (!opener || peek) return;
        failure.hidden = true;
        try {
            const {peekPages} = await import('./builder-canvas-page-peek.js?v=photo-stack-release-composed-20261230');
            if (signal.aborted || drawer.hidden || peek || opener.closest('li').hidden) return;
            const pages = [...list.querySelectorAll('li:not([hidden]) [data-peek-page]')];
            peek = peekPages({dialog, form, pages, opener, signal, closed() { peek = null; }});
        } catch {
            failure.hidden = false;
        }
    });
    search.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            (event.key === 'ArrowDown' ? first() : available().at(-1)?.firstElementChild)?.focus();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            first()?.click();
        }
    });
    const observer = new MutationObserver(update);
    observer.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused', 'data-unsaved']});
    form.addEventListener('builder:draft-saved', update, {signal});
    form.addEventListener('input', update, {signal});
    signal.addEventListener('abort', () => observer.disconnect(), {once: true});
    return {close, get open() { return !drawer.hidden; }};
}

// The page editor has one picker, including its private library and current
// restrictions. Temporarily dock that picker on the canvas instead of copying it.
export function createCanvasTools({dialog, form, library, read, pick, reorder, inserted, commit, setup, signal, onTry, payload, previewDocument}) {
    const find = selector => dialog.querySelector(selector);
    const layers = find('.visual-layers');
    const list = find('[data-layer-list]');
    const search = find('[data-layer-search]');
    const organizeMatches = find('[data-organize-matches]');
    let layerMatches;
    const views = layers.querySelectorAll('[data-layer-view]');
    const previews = layerPreviews({list, stage: find('[data-canvas-preview]'), previewDocument});
    let visual = true;
    const add = find('[data-canvas-add]');
    const toggle = find('[data-canvas-layers]');
    const tray = find('.visual-library');
    const placement = find('.visual-placement');
    const reference = find('[data-place-target]');
    const sides = tray.querySelectorAll('[data-place]');
    const {palette} = library;
    const browser = createCanvasLibrary({dialog, library, signal, onTry});
    const pages = createPages({
        dialog, form, signal, setup, read,
        beforeOpen() { hide(); commit(); },
    });
    const home = document.createComment('block picker');
    let count = 0;

    let dragFrom = null;

    function moveLayer(from, to) {
        const {blocks} = read();
        if (!blocks[from] || !blocks[to] || from === to) return;
        const scroll = layers.scrollTop;
        const listScroll = list.scrollTop;
        reorder(from, to);
        showLayers();
        layers.scrollTop = scroll;
        list.scrollTop = listScroll;
        list.children[to].querySelector('button').focus();
        find('[data-layer-feedback]').textContent = blocks[from].type + ' moved to position ' + (to + 1) + '.';
    }

    function enableReorder(button, position) {
        button.draggable = true;
        button.setAttribute('aria-describedby', 'visual-layer-help');
        button.setAttribute('aria-keyshortcuts', 'Alt+ArrowUp Alt+ArrowDown');
        button.addEventListener('keydown', event => {
            if (!event.altKey || event.isComposing) return;
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;
            event.preventDefault();
            moveLayer(position, position + (event.key === 'ArrowUp' ? -1 : 1));
        });
        button.addEventListener('dragstart', event => {
            dragFrom = position;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', 'SiteCritter block');
        });
        button.addEventListener('dragover', event => {
            if (dragFrom === null || dragFrom === position) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            button.dataset.drop = dragFrom < position ? 'after' : 'before';
        });
        button.addEventListener('dragleave', event => {
            if (!button.contains(event.relatedTarget)) delete button.dataset.drop;
        });
        button.addEventListener('drop', event => {
            event.preventDefault();
            if (dragFrom !== null) moveLayer(dragFrom, position);
        });
    }
    list.addEventListener('dragend', () => {
        dragFrom = null;
        for (const option of list.querySelectorAll('[data-drop]')) delete option.dataset.drop;
    });

    function layerRows() {
        dragFrom = null;
        const {index, labels, blocks} = read();
        const query = search.value.trim();
        const matches = new Map();
        if (query) {
            const fields = textFields(JSON.parse(payload.value));
            for (const hit of findMatches(fields, query, {drafts: true, onePerBlock: true})) {
                matches.set(hit.field.index, hit);
            }
        }
        const positions = [];
        const movable = !query && blocks.length > 1;
        find('[data-layer-help]').hidden = !movable;
        list.replaceChildren();
        blocks.forEach((block, position) => {
            const direct = labels[position].toLowerCase().includes(query.toLowerCase());
            const hit = matches.get(position);
            if (!direct && !hit) return;
            positions.push(position);
            const row = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            if (movable) enableReorder(button, position);
            if (index === position) button.setAttribute('aria-current', 'true');
            const number = document.createElement('span');
            number.textContent = String(position + 1).padStart(2, '0');
            if (visual && !block.draft) {
                const tile = document.createElement('canvas');
                tile.width = 312;
                tile.height = 204;
                tile.dataset.layerPreview = String(position);
                tile.setAttribute('aria-hidden', 'true');
                tile.hidden = true;
                button.append(tile);
            }
            const text = document.createElement('strong');
            text.textContent = block.title || block.type;
            const type = document.createElement('small');
            type.textContent = block.type + (block.draft ? ' · Draft only' : '');
            button.append(number, text, type);
            if (!direct) button.append(excerpt(hit));
            button.addEventListener('click', () => {
                hideLayers();
                pick(position, !direct || hit?.field.path[0] === 'heading' ? hit : null);
            });
            row.append(button);
            list.append(row);
        });
        if (organizeMatches) {
            // Use the exact displayed positions, including drafts and nested
            // text matches. Repeated words in one block still select it once.
            layerMatches = query && positions.length ? {query, positions, snapshot: payload.value} : null;
            organizeMatches.hidden = !layerMatches;
        }
        if (visual) previews.show();
        else previews.clear();
        find('[data-layer-count]').textContent = list.children.length
            ? list.children.length + ' of ' + blocks.length + (blocks.length === 1 ? ' block' : ' blocks')
            : 'No matching blocks. Try a word or position.';
    }

    function hideLayers() {
        if (layers.hidden) return;
        dragFrom = null;
        previews.clear();
        layers.hidden = true;
        layerMatches = null;
        list.replaceChildren();
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
    }

    function hide() {
        pages.close();
        if (!tray.hidden) library.close();
        hideLayers();
    }

    function place(side) {
        for (const button of sides) button.setAttribute('aria-pressed', String(button.dataset.place === side));
    }

    // Choosing a gap keeps the inspector on the same block and preserves
    // the current search. Editing the block updates its label in the menu.
    function targets(labels, index = reference.selectedIndex) {
        reference.replaceChildren(...labels.map((label, i) => new Option(label, String(i))));
        reference.selectedIndex = index;
        reference.title = labels[index] || '';
    }
    reference.addEventListener('change', () => {
        const side = placement.querySelector('[data-place][aria-pressed=true]').dataset.place;
        library.place(side, reference.selectedIndex);
        reference.title = reference.selectedOptions[0]?.textContent || '';
    });

    function openLibrary(side = 'after') {
        if (add.disabled) return;
        commit();
        if (!tray.hidden) { hide(); return; }
        pages.close();
        hideLayers();
        const {labels, index} = read();
        count = labels.length;
        placement.hidden = !count;
        targets(labels, index);
        place(side);
        palette.replaceWith(home);
        find('[data-palette-slot]').append(palette);
        tray.hidden = false;
        add.setAttribute('aria-expanded', 'true');
        library.open(index, add);
        if (side === 'before') library.place(side);
        browser.open();
        tray.scrollTop = 0;
        palette.querySelector('[data-palette-search]').focus();
    }

    palette.addEventListener('builder:palette-closed', () => {
        if (tray.hidden) return;
        browser.close();
        home.replaceWith(palette);
        tray.hidden = true;
        add.setAttribute('aria-expanded', 'false');
        // The shared insertion handler redraws the stack and selects the new
        // card synchronously after closing its picker. Wait for both steps.
        if (read().labels.length !== count) {
            queueMicrotask(() => { if (!signal.aborted) inserted(); });
        }
    }, {signal});

    for (const button of sides) {
        button.addEventListener('click', () => {
            place(button.dataset.place);
            library.place(button.dataset.place);
        });
    }
    for (const choice of views) {
        choice.addEventListener('click', () => {
            visual = choice.dataset.layerView === 'visual';
            for (const button of views) button.setAttribute('aria-pressed', String(button === choice));
            layerRows();
        });
    }
    list.addEventListener('keydown', event => {
        if (event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const row = event.target.closest('li');
        if (!row) return;
        let next;
        if (event.key === 'ArrowUp') next = row.previousElementSibling;
        else if (event.key === 'ArrowDown') next = row.nextElementSibling || row;
        else if (event.key === 'Home') next = list.firstElementChild;
        else if (event.key === 'End') next = list.lastElementChild;
        else return;
        event.preventDefault();
        (next?.querySelector('button') || search).focus();
    });
    search.addEventListener('input', () => {
        list.scrollTop = 0;
        layerRows();
    });
    search.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Enter' || event.key === 'ArrowDown') event.preventDefault();
        if (event.key === 'Enter') {
            if ((event.ctrlKey || event.metaKey) && layerMatches) organizeMatches.click();
            else list.querySelector('button')?.click();
        }
        if (event.key === 'ArrowDown') list.querySelector('button')?.focus();
    });
    find('[data-canvas-close-layers]').addEventListener('click', hideLayers);
    function showLayers() {
        search.value = '';
        find('[data-layer-feedback]').textContent = '';
        layers.hidden = false;
        layerRows();
        layers.scrollTop = 0;
        list.scrollTop = 0;
        toggle.setAttribute('aria-expanded', 'true');
    }
    toggle.addEventListener('click', () => {
        if (!layers.hidden) { hideLayers(); return; }
        hide();
        commit();
        showLayers();
        search.focus();
    });
    add.addEventListener('click', () => openLibrary());
    find('[data-blank-add]').addEventListener('click', () => openLibrary());
    return {
        hide, openLibrary,
        matchingLayers() {
            if (layers.hidden || !layerMatches) return [];
            if (layerMatches.snapshot !== payload.value || layerMatches.query !== search.value.trim()) {
                layerRows();
                find('[data-layer-feedback]').textContent = 'The results changed. Review the list before organizing.';
                search.focus();
                return [];
            }
            return layerMatches.positions;
        },
        update() {
            if (!layers.hidden) layerRows();
            if (!tray.hidden) targets(read().labels);
        },
        get open() { return pages.open || !layers.hidden || !tray.hidden; },
    };
}

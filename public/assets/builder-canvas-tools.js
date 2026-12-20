import {createCanvasLibrary} from './builder-canvas-library.js?v=3';
import {connectPageGallery, preservePage} from './builder-canvas-starters.js?v=1';

// Page changes are navigation, never a silent save. If the active page has
// pending edits, leave this tab intact and explain where the link will open.
function createPages({dialog, form, signal, beforeOpen, setup}) {
    const toggle = dialog.querySelector('[data-canvas-pages]');
    const drawer = dialog.querySelector('#visual-pages');
    const current = drawer.querySelector('[data-current-page]');
    const search = drawer.querySelector('[data-page-filter]');
    const rows = Array.from(drawer.querySelectorAll('li'));
    const count = drawer.querySelector('[data-page-count]');
    const note = drawer.querySelector('#visual-pages-note');
    const links = drawer.querySelectorAll('a');
    const first = () => drawer.querySelector('li:not([hidden]) > :is(a,button)');
    connectPageGallery({dialog, form, signal});

    function filter() {
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        let matches = 0;
        for (const row of rows) {
            const title = row.querySelector('strong').textContent;
            const address = row.querySelector('small').textContent;
            const text = (title + ' ' + address).toLowerCase();
            row.hidden = !terms.every(term => text.includes(term));
            if (!row.hidden) matches++;
        }
        count.textContent = matches
            ? matches + ' of ' + rows.length + (rows.length === 1 ? ' page' : ' pages')
            : 'No matching pages. Try another name or address.';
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
        update();
        drawer.scrollTop = 0;
        search.focus({preventScroll: true});
    });
    drawer.querySelector('[data-close-pages]').addEventListener('click', close);
    current.addEventListener('click', () => { close(); setup(); });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            first()?.focus();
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
export function createCanvasTools({dialog, form, library, read, pick, reorder, inserted, commit, setup, signal, onTry}) {
    const find = selector => dialog.querySelector(selector);
    const layers = find('.visual-layers');
    const list = find('[data-layer-list]');
    const search = find('[data-layer-search]');
    const add = find('[data-canvas-add]');
    const toggle = find('[data-canvas-layers]');
    const tray = find('.visual-library');
    const placement = find('.visual-placement');
    const sides = tray.querySelectorAll('[data-place]');
    const {palette} = library;
    const browser = createCanvasLibrary({dialog, library, signal, onTry});
    const pages = createPages({
        dialog, form, signal, setup,
        beforeOpen() { hide(); commit(); },
    });
    const home = document.createComment('block picker');
    let count = 0;

    let dragFrom = null;

    function moveLayer(from, to) {
        const {blocks} = read();
        if (!blocks[from] || !blocks[to] || from === to) return;
        const scroll = layers.scrollTop;
        reorder(from, to);
        showLayers();
        layers.scrollTop = scroll;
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
        const query = search.value.trim().toLowerCase();
        const movable = !query && blocks.length > 1;
        find('[data-layer-help]').hidden = !movable;
        list.replaceChildren();
        blocks.forEach((block, position) => {
            if (!labels[position].toLowerCase().includes(query)) return;
            const row = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            if (movable) enableReorder(button, position);
            if (index === position) button.setAttribute('aria-current', 'true');
            const number = document.createElement('span');
            number.textContent = String(position + 1).padStart(2, '0');
            const text = document.createElement('strong');
            text.textContent = block.title || block.type;
            const type = document.createElement('small');
            type.textContent = block.type + (block.draft ? ' · Draft only' : '');
            button.append(number, text, type);
            button.addEventListener('click', () => {
                hideLayers();
                pick(position);
            });
            row.append(button);
            list.append(row);
        });
        find('[data-layer-count]').textContent = list.children.length
            ? list.children.length + ' of ' + blocks.length + (blocks.length === 1 ? ' block' : ' blocks')
            : 'No matching blocks. Try a heading or position.';
    }

    function hideLayers() {
        if (layers.hidden) return;
        dragFrom = null;
        layers.hidden = true;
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

    function openLibrary(side = 'after') {
        if (add.disabled) return;
        commit();
        if (!tray.hidden) { hide(); return; }
        pages.close();
        hideLayers();
        const {labels, index} = read();
        count = labels.length;
        placement.hidden = !count;
        find('[data-place-target]').textContent = labels[index] || '';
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
    search.addEventListener('input', layerRows);
    search.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Enter') list.querySelector('button')?.click();
        if (event.key === 'ArrowDown') list.querySelector('button')?.focus();
    });
    find('[data-canvas-close-layers]').addEventListener('click', hideLayers);
    function showLayers() {
        search.value = '';
        find('[data-layer-feedback]').textContent = '';
        layerRows();
        layers.hidden = false;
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
        update() {
            if (!layers.hidden) layerRows();
            if (!tray.hidden) {
                const {index, labels} = read();
                find('[data-place-target]').textContent = labels[index] || '';
            }
        },
        get open() { return pages.open || !layers.hidden || !tray.hidden; },
    };
}

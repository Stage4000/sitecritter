// The page editor has one picker, including its private library and current
// restrictions. Temporarily dock that picker on the canvas instead of copying it.
export function createCanvasTools({dialog, library, read, pick, reorder, inserted, commit, signal}) {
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
        if (!tray.hidden) library.close();
        hideLayers();
    }

    function place(side) {
        for (const button of sides) button.setAttribute('aria-pressed', String(button.dataset.place === side));
    }

    function openLibrary() {
        if (add.disabled) return;
        commit();
        if (!tray.hidden) { hide(); return; }
        hideLayers();
        const {labels, index} = read();
        count = labels.length;
        placement.hidden = !count;
        find('[data-place-target]').textContent = labels[index] || '';
        place('after');
        palette.replaceWith(home);
        find('[data-palette-slot]').append(palette);
        tray.hidden = false;
        add.setAttribute('aria-expanded', 'true');
        library.open(index, add);
        tray.scrollTop = 0;
        palette.querySelector('[data-palette-search]').focus({preventScroll: true});
    }

    palette.addEventListener('builder:palette-closed', () => {
        if (tray.hidden) return;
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
    add.addEventListener('click', openLibrary);
    find('[data-blank-add]').addEventListener('click', openLibrary);
    return {
        hide, openLibrary,
        update() {
            if (!layers.hidden) layerRows();
        },
        get open() { return !layers.hidden || !tray.hidden; },
    };
}

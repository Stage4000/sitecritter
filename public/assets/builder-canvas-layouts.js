import {layoutPreview} from './builder-canvas-layout-preview.js?v=photo-stack-release-composed-20261230';

// Try one layout on the author's block. A catalog row is display metadata,
// never a replacement for the text, images, items or links in the draft.
function withLayout(block, layout) {
    const style = {...block.style, layout};
    if (!['hero-editorial-masthead', 'hero-document-cover', 'hero-consultation-title-rail'].includes(layout)) {
        delete style.illustrated;
    }
    const result = {...block, style};
    if (block.type === 'form') result.layout = layout;
    return result;
}

function connectResults(panel, choices, current, choose) {
    const results = panel.querySelector('[data-layout-results]');
    const count = panel.querySelector('[data-layout-count]');
    const reveal = panel.querySelector('[data-layout-reveal]');
    const search = panel.querySelector('[data-layout-search]');
    const previous = panel.querySelector('[data-layout-prev]');
    const next = panel.querySelector('[data-layout-next]');
    const pageSize = 8;
    let offset = 0;
    let matches = choices;
    let selected = current, held, alternate;

    function mark() {
        reveal.hidden = !choices.some(choice => choice.id === selected);
        reveal.title = matches.some(choice => choice.id === selected)
            ? 'Show selected layout in list' : 'Show selected layout and reset search';
        reveal.setAttribute('aria-label', reveal.title);
        for (const button of results.querySelectorAll('[data-layout-id]')) {
            const id = button.dataset.layoutId;
            button.setAttribute('aria-pressed', String(id === selected));
            const side = button.querySelector('b');
            side.textContent = held === id ? 'A' : alternate === id ? 'B' : '';
            side.hidden = !side.textContent;
        }
    }

    function show(start) {
        offset = start;
        results.replaceChildren();
        for (const choice of matches.slice(offset, offset + pageSize)) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'studio-preset';
            button.dataset.layoutId = choice.id;
            const title = document.createElement('span');
            title.textContent = choice.title;
            button.append(choice.graphic(), title);
            if (choice.id === current || choice.favorite) {
                const tag = document.createElement('small');
                tag.textContent = choice.id === current ? 'Current' : 'Favorite';
                button.append(tag);
            }
            button.append(document.createElement('b'));
            button.addEventListener('click', () => choose(choice));
            results.append(button);
        }
        mark();
        previous.disabled = offset === 0;
        next.disabled = offset + pageSize >= matches.length;
        count.textContent = matches.length
            ? (offset + 1) + '–' + (offset + results.childElementCount) + ' of ' + matches.length
            : 'No matches';
        if (!matches.length) {
            const clear = document.createElement('button');
            clear.type = 'button';
            clear.className = 'studio-button';
            clear.textContent = 'Clear search';
            clear.addEventListener('click', () => { search.value = ''; filter(); search.focus(); });
            results.append(clear);
        }
        results.scrollTop = 0;
    }

    function filter() {
        const words = search.value.toLowerCase().trim().split(/\s+/);
        matches = choices.filter(choice => words.every(word => choice.search.includes(word)));
        show(0);
    }

    function focusAt(index) {
        const bounded = Math.min(matches.length - 1, Math.max(0, index));
        const start = Math.floor(bounded / pageSize) * pageSize;
        if (start !== offset) show(start);
        results.children[bounded - offset]?.focus();
    }

    reveal.addEventListener('click', () => {
        if (!matches.some(choice => choice.id === selected)) {
            search.value = '';
            filter();
        }
        focusAt(matches.findIndex(choice => choice.id === selected));
    });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.key !== 'ArrowDown' || event.isComposing) return;
        event.preventDefault();
        results.firstElementChild?.focus();
    });
    results.addEventListener('keydown', event => {
        if (event.isComposing || event.ctrlKey || event.metaKey || event.altKey || !matches.length) return;
        const tiles = Array.from(results.children);
        const position = tiles.indexOf(event.target);
        if (position < 0) return;
        const index = offset + position;
        const columns = tiles.filter(tile => tile.offsetTop === tiles[0].offsetTop).length;
        switch (event.key) {
            case 'ArrowDown': focusAt(index + columns); break;
            case 'ArrowUp': index >= columns ? focusAt(index - columns) : search.focus(); break;
            case 'ArrowRight': focusAt(index + 1); break;
            case 'ArrowLeft': focusAt(index - 1); break;
            case 'PageDown': focusAt(index + pageSize); break;
            case 'PageUp': focusAt(index - pageSize); break;
            case 'Home': focusAt(0); break;
            case 'End': focusAt(matches.length - 1); break;
            default: return;
        }
        event.preventDefault();
    });
    previous.addEventListener('click', () => focusAt(offset - pageSize));
    next.addEventListener('click', () => focusAt(offset + pageSize));
    const initial = Math.max(0, choices.findIndex(choice => choice.id === current));
    show(Math.floor(initial / pageSize) * pageSize);
    return (id, first, second) => {
        selected = id;
        held = first;
        alternate = second;
        mark();
    };
}

export function browseLayouts({dialog, render, signal, payload, index, block, size, choices, apply}) {
    const panel = dialog.querySelector('[data-layout-dialog]').content.firstElementChild.cloneNode(true);
    const find = selector => panel.querySelector(selector);
    const boards = find('.layout-boards');
    const template = find('.layout-frame');
    template.remove();
    const name = find('[data-layout-name]');
    const help = find('#visual-layouts-help');
    const helpText = help.textContent;
    const summary = find('#layout-selection');
    const use = find('[data-layout-apply]');
    const original = find('[data-layout-original]');
    const compare = find('[data-layout-compare]');
    const expand = find('[data-layout-expand]');
    const devices = panel.querySelectorAll('[data-layout-width]');
    const sides = find('.layout-sides');
    const first = find('[data-layout-side=A]');
    const second = find('[data-layout-side=B]');
    const search = find('[data-layout-search]');
    const snapshot = payload.value;
    const blocks = JSON.parse(snapshot);
    const source = blocks[index];
    const current = source.style?.layout || (source.type === 'form' && source.layout) || 'stacked';
    const starting = {id: current, block: source, title: 'Current layout'};
    const observer = new ResizeObserver(resize);
    let width = size === 'fit' ? (dialog.clientWidth < 640 ? '390' : '1200') : size;
    // Outside comparison, the single preview lives in browsing. While
    // comparing, A stays mounted and only B follows the catalog.
    let held, browsing, active, lastChoice;
    const mark = connectResults(panel, choices, current, choose);

    function close() {
        observer.disconnect();
        signal.removeEventListener('abort', close);
        held?.remove();
        browsing?.remove();
        panel.close();
        panel.remove();
    }

    function resize() {
        held?.fit(width);
        browsing?.fit(width);
    }

    function enlarge(on) {
        panel.toggleAttribute('data-layout-expanded', on);
        find('.layout-picker').hidden = on;
        expand.setAttribute('aria-expanded', String(on));
        expand.title = on ? 'Show layouts' : 'Expand preview';
        expand.setAttribute('aria-label', expand.title);
        resize();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (panel.hasAttribute('data-layout-expanded')) {
                enlarge(false);
                expand.focus();
            } else close();
        } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    }

    function update() {
        const {option, ready} = active;
        const comparing = Boolean(held);
        panel.toggleAttribute('data-layout-comparing', comparing);
        panel.toggleAttribute('data-layout-pair', Boolean(held && browsing));
        sides.hidden = !comparing;
        compare.disabled = !comparing && !ready;
        compare.setAttribute('aria-pressed', String(comparing));
        compare.title = comparing ? 'Stop comparing and keep the selected preview' : 'Keep this layout and compare another';
        original.disabled = option === starting && !lastChoice;
        original.setAttribute('aria-pressed', String(option === starting && Boolean(lastChoice)));
        use.disabled = !ready || option === starting;
        const side = comparing ? (active === held ? 'A' : 'B') : '';
        use.textContent = side ? 'Use layout ' + side : 'Use layout';
        name.textContent = comparing ? width + ' px' : option.title;
        if (comparing) {
            first.querySelector('span').textContent = held.option.title;
            second.querySelector('span').textContent = browsing?.option.title ?? 'Choose another';
            first.setAttribute('aria-pressed', String(active === held));
            second.setAttribute('aria-pressed', String(active === browsing));
            first.title = 'A · ' + held.option.title + ' (pinned)';
            second.title = browsing ? 'B · ' + browsing.option.title : 'Choose another layout';
        }
        held?.element.toggleAttribute('data-selected', active === held);
        browsing?.element.toggleAttribute('data-selected', active === browsing);
        help.textContent = comparing ? 'A stays pinned. Choose another layout for B, then select the one to use.' : helpText;
        const description = option.title + (comparing && !browsing ? '. Choose another layout to compare.' : '');
        if (summary.textContent !== description) summary.textContent = description;
        mark(option.id, held?.option.id, held ? browsing?.option.id : null);
        resize();
    }

    function select(pane, focus = false) {
        active = pane;
        if (focus) {
            if (held) (active === held ? first : second).focus();
            else if (panel.hasAttribute('data-layout-expanded')) expand.focus();
            else search.focus();
        }
        update();
    }

    function stopComparing() {
        const other = active === held ? browsing : held;
        other?.remove();
        held = null;
        browsing = active;
        if (active.option !== starting) lastChoice = active.option;
        update();
    }

    function reject(pane, message) {
        // On a rejected render, discard both sides and any cached response.
        // A previously loaded option must not stay armed after access changes.
        active = pane;
        if (held) stopComparing();
        lastChoice = null;
        delete starting.result;
        pane.fail(message);
    }

    function show(option, activate = true) {
        browsing?.remove();
        const element = template.cloneNode(true);
        const pane = layoutPreview({
            element, option, blocks, index, render, shortcuts, update,
            select: focus => select(pane, focus),
            rejected: message => reject(pane, message),
        });
        boards.append(element);
        browsing = pane;
        if (activate) active = pane;
        if (option !== starting) lastChoice = option;
        pane.show();
    }

    function choose(choice) {
        if (held?.option.id === choice.id) return select(held);
        if (browsing?.option.id === choice.id && !browsing.failed) return select(browsing);
        if (choice.id === current) return show(starting);
        if (lastChoice?.id === choice.id && lastChoice.result) return show(lastChoice);
        show({id: choice.id, title: choice.title, block: withLayout(source, choice.id)});
    }

    // Keep the software keyboard out of the way until the author asks to type.
    const touch = matchMedia('(pointer: coarse)').matches;
    if (touch) search.autofocus = false;
    compare.hidden = !choices.some(choice => choice.id !== current);
    compare.addEventListener('click', event => {
        if (held) return stopComparing();
        held = active;
        browsing = null;
        const other = held.option === starting ? lastChoice : starting;
        if (other?.result) show(other, false);
        else {
            enlarge(false);
            update();
            if (!touch || !event.detail) search.focus();
        }
    });
    first.addEventListener('click', () => select(held));
    second.addEventListener('click', () => {
        if (browsing) return select(browsing);
        enlarge(false);
        search.focus();
    });
    sides.addEventListener('keydown', event => {
        if (!browsing || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        select(event.key === 'ArrowLeft' ? held : browsing, true);
    });
    original.addEventListener('click', () => choose(active.option === starting ? lastChoice : starting));
    expand.hidden = false;
    expand.addEventListener('click', () => enlarge(!panel.hasAttribute('data-layout-expanded')));
    for (const button of devices) {
        button.addEventListener('click', () => {
            width = button.dataset.layoutWidth;
            for (const device of devices) device.setAttribute('aria-pressed', String(device === button));
            if (held) name.textContent = width + ' px';
            resize();
        });
        button.setAttribute('aria-pressed', String(button.dataset.layoutWidth === width));
    }
    find('[data-layout-block]').textContent = block.type + (block.title ? ' · ' + block.title : '');
    find('[data-layout-cancel]').addEventListener('click', close);
    use.addEventListener('click', () => {
        if (use.disabled || !active.ready || active.option === starting) return;
        if (payload.value !== snapshot) return reject(active, 'Your page changed. Close this preview and choose a layout again.');
        const chosen = active.option.block;
        close();
        apply(chosen);
    });
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => {
        event.stopPropagation();
        event.preventDefault();
        close();
    });
    signal.addEventListener('abort', close, {once: true});
    dialog.append(panel);
    panel.showModal();
    find('[data-layout-id][aria-pressed=true]')?.scrollIntoView({block: 'nearest'});
    observer.observe(boards);
    show(starting);
}

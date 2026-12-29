import {createGoalPicker} from './builder-canvas-goals.js?v=1';

const icons = {
    compass: 'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0zM16 8l-2.5 5.5L8 16l2.5-5.5z',
    check: 'M5 12l4 4L19 6',
    arrow: 'M4 12h16m-6-6 6 6-6 6',
    all: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
    header: 'M3 4h18v16H3zM3 9h18M7 13h6M7 16h4',
    article: 'M4 5h16M4 10h16M4 15h16M4 20h10',
    list: 'M4 5h1m4 0h11M4 12h1m4 0h11M4 19h1m4 0h11',
    features: 'M3 5h7v14H3zM14 5h7v14h-7zM3 11h7M14 11h7',
    people: 'M3 20v-1a5 5 0 0 1 5-5h2a5 5 0 0 1 5 5v1M9 4a3.5 3.5 0 1 0 .01 0M16 4a3.5 3.5 0 0 1 0 7m1 3a5 5 0 0 1 4 5v1',
    gallery: 'M3 4h18v16H3zM3 17l5-5 4 4 5-6 4 4M8 8h.1',
    faq: 'M5 3h14a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H9l-5 3v-3a2 2 0 0 1-1-2V5a2 2 0 0 1 2-2M10 8a2 2 0 1 1 3 2l-1 1m0 3h.1',
    form: 'M4 4h16v6H4zM4 14h10v6H4zM17 17h3',
    action: 'M8 8l13 5-5 2 4 5-2 2-4-5-3 4zM4 4l1 1M3 10h1m6-7v1',
    pricing: 'M3 3h9l9 9-9 9-9-9zM8 7a1 1 0 1 0 .01 0',
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0zm-2 5 6 6',
    close: 'M6 6l12 12M6 18 18 6',
    fit: 'M3 4h18v2l-7 7v5l-4 2v-7L3 6z',
    preview: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7zm13 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
    favorites: 'M12 3l2.8 5.8 6.4.9-4.6 4.5 1.1 6.3-5.7-3-5.7 3 1.1-6.3-4.6-4.5 6.4-.9z',
    recent: 'M3 10a9 9 0 1 1 1 7M3 5v5h5m4-3v5l3 2',
    reset: 'M4 10a8 8 0 1 1 1 7M4 4v6h6',
};

function icon(name) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.dataset.libraryIcon = name;
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('width', '18');
    svg.setAttribute('height', '18');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.7');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', icons[name] || icons.all);
    svg.append(path);
    return svg;
}

// The select is the source of both the available categories and the current
// filter. On narrow canvases it replaces this column, including its tab stop.
function categoryList(select) {
    const list = document.createElement('div');
    list.className = 'visual-library-categories';
    list.dataset.starterControl = '';
    list.setAttribute('role', 'group');
    list.setAttribute('aria-label', 'Block categories');
    list.setAttribute('aria-description', 'Use the up and down arrows to change category.');
    const buttons = Array.from(select.options, option => {
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.libraryCategory = option.value;
        button.setAttribute('aria-controls', 'block-palette-results');
        button.append(icon(option.value), option.label);
        button.addEventListener('click', () => {
            select.value = option.value;
            select.dispatchEvent(new Event('change', {bubbles: true}));
        });
        return button;
    });
    list.append(...buttons);
    list.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing) return;
        const index = buttons.indexOf(event.target);
        const next = {
            ArrowDown: buttons[index + 1], ArrowUp: buttons[index - 1],
            Home: buttons[0], End: buttons.at(-1),
        }[event.key];
        if (!next) return;
        event.preventDefault();
        next.focus();
        next.click();
    });
    function sync() {
        for (const button of buttons) {
            const active = select.value === button.dataset.libraryCategory;
            button.setAttribute('aria-pressed', String(active));
            button.tabIndex = active ? 0 : -1;
        }
    }
    return {list, sync};
}

// A content task can look like a block search. Use only the links this
// site already offers, never derive a destination from the search text.
function contentShortcut(dialog, results, search) {
    const tools = new Map();
    for (const link of dialog.querySelectorAll('[data-website-tools] a[data-tool-search]')) {
        for (const term of link.dataset.toolSearch.split('|')) tools.set(term, link);
    }
    const slot = document.createElement('div');
    slot.setAttribute('aria-live', 'polite');
    slot.className = 'library-content-shortcut';
    const empty = results.querySelector('[data-palette-empty]');
    results.querySelector('.library-goal-suggestion, [data-palette-empty]').before(slot);

    function sync(filtered) {
        const query = search.value.trim().toLowerCase().replace(/\s+/g, ' ');
        const tool = !filtered && tools.get(query);
        slot.replaceChildren();
        if (!tool) return;
        const link = document.createElement('a');
        link.setAttribute('href', tool.getAttribute('href'));
        link.target = '_blank';
        link.rel = 'noopener';
        const name = document.createElement('strong');
        name.textContent = tool.querySelector('strong').textContent;
        const hint = document.createElement('span');
        hint.textContent = tool.querySelector('small').textContent;
        const note = document.createElement('small');
        note.textContent = 'Site tool · Opens in a new tab';
        link.append(note, name, hint, tool.querySelector('svg').cloneNode(true));
        slot.append(link);
    }

    function arrow(event) {
        // An insertable block or suggested goal always takes precedence.
        if (event.key !== 'ArrowDown' || event.defaultPrevented || event.isComposing || empty.hidden) return;
        if (!slot.firstElementChild) return;
        event.preventDefault();
        slot.firstElementChild.focus();
    }
    search.addEventListener('keydown', arrow);
    return {sync, remove() {
        search.removeEventListener('keydown', arrow);
        slot.remove();
    }};
}

// Dock the actual picker controls. The same nodes retain the page editor's
// insertion, paging, private sections, restrictions and keyboard handlers.
export function createCanvasLibrary({dialog, library, signal, onTry}) {
    const tray = dialog.querySelector('.visual-library');
    const placement = tray.querySelector('.visual-placement');
    const restore = [];

    // With enlarged text the card can be taller than the visible tray.
    // Keep its name in view as the keyboard moves between thumbnails.
    tray.addEventListener('focusin', event => {
        const card = event.target;
        if (card.matches('.studio-preset:focus-visible') && card.offsetHeight > tray.clientHeight) {
            card.querySelector('strong')?.scrollIntoView({block: 'center'});
        }
    }, {signal});

    function close() {
        while (restore.length) restore.pop()();
    }

    function open() {
        const palette = tray.querySelector('[data-palette]');
        const find = selector => palette.querySelector(selector);
        const search = find('[data-palette-search]');
        const category = find('[data-palette-category]');
        const {list, sync} = categoryList(category);
        const results = document.createElement('div');
        results.className = 'visual-library-results';
        results.dataset.starterControl = '';
        find('[data-palette-favorite-status]').before(list, results);
        while (results.nextSibling) results.append(results.nextSibling);
        find('.studio-palette-head').prepend(placement);
        const clear = find('[data-clear-palette-recent]');
        const reset = find('[data-palette-reset]');
        const toolbar = find('.studio-favorites-toolbar');
        find('[data-palette-result-status]').after(clear, reset);
        const goals = library?.hasAuthoredBlocks ? createGoalPicker({library, icon, search, reset}) : null;
        const content = contentShortcut(dialog, results, search);
        restore.push(() => {
            content.remove();
            goals?.remove();
            toolbar.append(clear, reset);
            tray.prepend(placement);
            list.remove();
            results.replaceWith(...results.childNodes);
        });

        const magnifier = icon('search');
        const placeholder = search.placeholder;
        search.before(magnifier);
        search.placeholder = 'Search blocks';
        restore.push(() => {
            search.placeholder = placeholder;
            magnifier.remove();
        });
        for (const name of ['close', 'fit', 'favorites', 'recent', 'reset']) {
            const button = find(name === 'close' ? '[data-close-palette]' : '[data-palette-' + name + ']');
            const graphic = icon(name);
            const titled = button.hasAttribute('title');
            if (!titled) button.title = button.textContent;
            button.prepend(graphic);
            restore.push(() => {
                graphic.remove();
                if (!titled) button.removeAttribute('title');
            });
        }

        // Every filter, page change and reset updates the same native status.
        // Keep the filters in place while returning to the new first result.
        function refresh() {
            sync();
            goals?.sync();
            content.sync(library?.goal || category.value || toolbar.querySelector('[aria-pressed=true]'));
            results.scrollTop = 0;
            for (const button of results.querySelectorAll('.studio-layout-view')) {
                if (button.querySelector('svg')) continue;
                button.prepend(icon('preview'));
                const entry = library.example(button.parentElement.querySelector('[data-insert]'));
                if (!entry) continue;
                const trial = document.createElement('button');
                trial.type = 'button';
                trial.className = 'studio-button studio-try';
                trial.textContent = 'Try on page';
                trial.setAttribute('aria-haspopup', 'dialog');
                trial.setAttribute('aria-describedby', button.getAttribute('aria-describedby'));
                trial.addEventListener('click', () => onTry(entry, trial));
                button.title = 'Preview this block on its own';
                button.after(trial);
            }
            tray.classList.toggle('is-filtered', Boolean(library?.goal || search.value || category.value
                || find('.studio-favorites-toolbar [aria-pressed=true]')));
        }
        const changes = new MutationObserver(refresh);
        changes.observe(find('[data-palette-result-status]'), {childList: true});
        refresh();
        restore.push(() => {
            changes.disconnect();
            for (const trial of results.querySelectorAll('.studio-try')) {
                trial.previousElementSibling.removeAttribute('title');
                trial.remove();
            }
            for (const graphic of results.querySelectorAll('[data-library-icon=preview]')) graphic.remove();
            tray.classList.remove('is-filtered');
        });
    }

    signal.addEventListener('abort', close, {once: true});
    return {open, close};
}

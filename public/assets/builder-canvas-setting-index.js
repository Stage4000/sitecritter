import {available, blockSettings, filterSettings} from './builder-canvas-setting-fields.js?v=2';

const paths = {
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0ZM15 15l6 6',
    close: 'M6 6l12 12M6 18 18 6',
    text: 'M4 5h16M4 10h12M4 15h16M4 20h9',
    type: 'M4 8V5h16v3M12 5v15M8 20h8',
    heading: 'M5 5v14M19 5v14M5 12h14',
    motion: 'M3 5h8M3 12h4M3 19h8M12 8l7 4-7 4z',
    photo: 'M3 4h18v16H3zM3 17l6-6 5 5 3-3 4 4M17 8a1 1 0 1 0-2 0 1 1 0 1 0 2 0Z',
    focus: 'M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6M16 12a4 4 0 1 1-8 0 4 4 0 1 1 8 0Z',
    link: 'M9 8l3-3a5 5 0 0 1 7 7l-3 3M8 9l-3 3a5 5 0 0 0 7 7l3-3M9 15l6-6',
    toggle: 'M8 6h8a6 6 0 1 1 0 12H8A6 6 0 0 1 8 6ZM11 12a2 2 0 1 0-4 0 2 2 0 1 0 4 0Z',
    spacing: 'M4 3h16M4 21h16M12 6v12M9 9l3-3 3 3M9 15l3 3 3-3',
    tone: 'M5 19 19 5M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM11 19l8-8',
    layout: 'M3 4h18v16H3zM12 4v16M3 10h9',
    choice: 'M4 6h16M4 12h10M4 18h6M14 17l2 2 5-6',
    go: 'M9 6l6 6-6 6',
};

function icon(name) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('viewBox', '0 0 24 24');
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', paths[name] || paths.text);
    svg.append(path);
    return svg;
}

function node(tag, text) {
    const el = document.createElement(tag);
    if (text) el.textContent = text;
    return el;
}

function button(label, action) {
    const el = node('button');
    el.type = 'button';
    el.setAttribute('aria-label', label);
    el.addEventListener('click', action);
    return el;
}

// Use only pixels already available to this inspector. Creating an img here
// could repeat a private request or load a linked image without permission.
function marker(item) {
    if (item.icon === 'tone') {
        const swatch = node('span');
        swatch.className = 'setting-tone';
        swatch.dataset.tone = item.control.dataset.value;
        return swatch;
    }
    if (item.icon === 'photo' && item.title === 'Image URL') {
        const image = item.control.closest('.studio-media').querySelector('.studio-images img');
        if (image?.complete && image.naturalWidth && image.currentSrc.startsWith(location.origin + '/')) {
            const tile = node('canvas');
            tile.width = tile.height = 80;
            tile.setAttribute('aria-hidden', 'true');
            const size = Math.min(image.naturalWidth, image.naturalHeight);
            const context = tile.getContext('2d');
            if (context) {
                context.drawImage(image, (image.naturalWidth - size) / 2, (image.naturalHeight - size) / 2,
                    size, size, 0, 0, tile.width, tile.height);
                return tile;
            }
        }
    }
    return icon(item.icon);
}

export function connectSettingIndex(dialog, fields, reveal, signal) {
    const panel = dialog.querySelector('.visual-inspector');
    const trigger = button('Find a block setting', () => open());
    trigger.dataset.settingIndex = '';
    trigger.title = 'Find a setting in this block (Alt + Shift + J)';
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.setAttribute('aria-keyshortcuts', 'Alt+Shift+J');
    trigger.append(icon('search'));
    panel.querySelector('.visual-tabs').append(trigger);
    let menu;
    let observer;

    function close() {
        observer?.disconnect();
        menu?.close();
        menu?.remove();
        menu = null;
    }
    signal.addEventListener('abort', close, {once: true});
    dialog.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.repeat || event.isComposing || !event.altKey || !event.shiftKey
            || event.metaKey || event.ctrlKey || event.code !== 'KeyJ' || event.target.closest('dialog') !== dialog
            || !trigger.getClientRects().length) return;
        event.preventDefault();
        open();
    });

    function open(writing) {
        if (menu || signal.aborted || !trigger.getClientRects().length) return;
        const all = blockSettings(fields, {writing: Boolean(writing)});
        const entries = writing ? all.filter(item => writing.canWrite(item.control)) : all;
        if (!entries.length) return;
        menu = node('dialog');
        menu.className = 'setting-index';
        menu.setAttribute('aria-label', writing ? 'Edit block text' : 'Find a block setting');
        const head = node('div');
        const heading = node('div');
        heading.append(node('strong', writing ? 'Edit text' : 'Find a setting'), node('small', panel.querySelector('#visual-section').selectedOptions[0].text));
        const dismiss = button(writing ? 'Close text search' : 'Close setting search', close);
        dismiss.append(icon('close'));
        head.append(heading, dismiss);

        const box = node('label');
        const input = node('input');
        input.type = 'search';
        input.autocomplete = 'off';
        input.placeholder = writing ? 'Find text' : 'Search settings and values';
        input.setAttribute('aria-label', writing ? 'Find text in this block' : input.placeholder);
        input.autofocus = true;
        box.append(icon('search'), input);

        const filters = node('div');
        filters.setAttribute('role', 'group');
        filters.setAttribute('aria-label', 'Filter block settings');
        const status = node('span');
        status.setAttribute('role', 'status');
        status.className = 'visually-hidden';
        const list = node('div');
        list.className = 'setting-results';
        let view = '';
        let rows = [];
        const scopes = writing ? [] : [['', 'All'], ['content', 'Content'], ['design', 'Design']];
        for (const [key, name] of scopes) {
            const tab = button(name, () => {
                view = key;
                refresh();
            });
            tab.dataset.scope = key;
            tab.textContent = name;
            filters.append(tab);
        }

        function choose(item) {
            if (!available(fields, item.control) || (writing && !writing.canWrite(item.control))) {
                status.textContent = 'Settings changed. Close and reopen the list.';
                return;
            }
            close();
            reveal(item.control, {view: item.view, align: 'center'});
            writing?.writeField(item.control);
        }
        function refresh() {
            const visible = filterSettings(entries, input.value, view);
            for (const tab of filters.children) tab.setAttribute('aria-pressed', String(tab.dataset.scope === view));
            list.replaceChildren();
            rows = [];
            let previous;
            for (const item of visible) {
                if (previous !== item.group) {
                    list.append(node('h3', item.group));
                    previous = item.group;
                }
                const row = button(item.title, () => choose(item));
                const description = node('span');
                const value = node('small', item.value || 'Not set');
                description.append(node('strong', item.title), value);
                row.append(marker(item), description, icon('go'));
                row.setAttribute('aria-description', item.group + ' · ' + value.textContent);
                row.tabIndex = rows.length ? -1 : 0;
                list.append(row);
                rows.push(row);
            }
            const kind = writing ? 'text field' : 'setting';
            status.textContent = rows.length + ' ' + kind + (rows.length === 1 ? '' : 's');
            if (!rows.length) {
                const resetLabel = 'Show all ' + kind + 's';
                const reset = button(resetLabel, () => {
                    view = input.value = '';
                    refresh();
                    input.focus();
                });
                reset.textContent = resetLabel;
                const empty = node('div');
                empty.append(node('strong', 'No matching ' + kind + 's'), reset);
                list.append(empty);
            }
            list.scrollTop = 0;
        }

        menu.addEventListener('keydown', event => {
            event.stopPropagation();
            if (event.isComposing) return;
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') event.preventDefault();
            if (event.key === 'Escape') {
                event.preventDefault();
                if (!input.value) return close();
                input.value = '';
                refresh();
                input.focus();
                return;
            }
            if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
            if (event.target === input && event.key === 'Enter') {
                event.preventDefault();
                rows[0]?.click();
                return;
            }
            const index = rows.indexOf(event.target);
            if (!rows.length || (event.target !== input && index < 0)) return;
            if (event.key === 'ArrowDown') rows[(index + 1) % rows.length].focus();
            else if (event.key === 'ArrowUp') (index === 0 ? input : rows[index < 0 ? rows.length - 1 : index - 1]).focus();
            else if (index >= 0 && event.key === 'Home') rows[0].focus();
            else if (index >= 0 && event.key === 'End') rows.at(-1).focus();
            else return;
            event.preventDefault();
        });
        input.addEventListener('input', refresh);
        menu.addEventListener('cancel', event => { event.preventDefault(); close(); });
        menu.append(head, box);
        if (!writing) menu.append(filters);
        menu.append(status, list);
        dialog.append(menu);
        refresh();
        function size() {
            menu?.style.setProperty('--setting-width', panel.clientWidth + 'px');
        }
        size();
        observer = new ResizeObserver(size);
        observer.observe(panel);
        menu.showModal();
    }

    function canPickText(locator) {
        return [...fields.querySelectorAll('.studio-field input[type=text], .studio-field textarea')]
            .some(input => available(fields, input) && locator.canWrite(input));
    }

    return {trigger, close, canPickText, pickText: open};
}

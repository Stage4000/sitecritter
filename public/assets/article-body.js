(() => {
    'use strict';
    const editor = document.querySelector('[data-article-body-editor]');
    const budget = editor?.querySelector('[data-body-budget]');
    if (!editor || !budget || !window.TextEncoder) return;
    // Native fields remain the source for the counter, reading view and save.
    const encoder = new TextEncoder();
    const field = (row, key) => row.querySelector('[name$="[' + key + ']"]');
    const nativeText = value => value.replace(/\r\n|\r|\n/g, '\r\n');
    // PHP encodes both Unicode line separators as six ASCII bytes in JSON.
    const jsonBytes = value => encoder.encode(JSON.stringify(value)
        .replace(/\u2028/g, '\\u2028').replace(/\u2029/g, '\\u2029')).length;
    const update = () => {
        let items = 0;
        const blocks = [...editor.querySelectorAll('[data-body-section]')].map(section => {
            const read = suffix => field(section, suffix)?.value ?? '';
            const type = read('type');
            if (type === 'image') return { type, asset_id: Number(read('asset_id')), alt_text: read('alt_text'), caption: nativeText(read('caption')) };
            if (type === 'h2' || type === 'h3') return { type: 'heading', level: type === 'h2' ? 2 : 3, text: read('text') };
            if (type === 'ul' || type === 'ol') {
                const input = field(section, 'text');
                const lines = input.value === '' ? [] : input.value.split('\n');
                items += lines.length;
                const long = lines.length > 20 ? -1 : lines.findIndex(line => encoder.encode(line).length > 2000);
                const error = lines.length > 20 ? 'Use up to 20 items in this list.'
                    : items > 100 ? 'Use up to 100 list items across your article.'
                    : long !== -1 ? 'Shorten item ' + (long + 1) + ' to 2,000 bytes or less.' : '';
                input.setCustomValidity(error);
                return {type:'list', ordered:type === 'ol', items:lines};
            }
            return { type: 'paragraph', text: nativeText(read('text')) };
        });
        const used = jsonBytes({format:1, blocks});
        budget.dataset.over = String(used > 50000);
        const text = `${used.toLocaleString('en-US')} of 50,000 document bytes across all sections${used > 50000 ? ' — shorten the body before saving.' : '.'}`;
        if (budget.textContent !== text) budget.textContent = text;
        return used;
    };
    editor.addEventListener('input', update);
    editor.addEventListener('change', update);
    // Native history restoration can populate fields after the first count.
    window.addEventListener('pageshow', update);
    update();

    const form = editor.closest('form[data-article-draft]');
    const list = editor.querySelector('.article-body-sections');
    const templates = new Map([...editor.querySelectorAll('template[data-body-template]')]
        .map(template => [template.dataset.bodyTemplate, template]));
    if (!form?.requestSubmit || !list || templates.size !== 6 || !window.HTMLDialogElement?.prototype.showModal) return;

    const photos = new Map([...editor.querySelector('template[data-article-photos]').content.querySelectorAll('[data-asset]')]
        .map(el => [el.dataset.asset, el.dataset.path]));
    const undoField = form.elements.namedItem('body_undo');
    const nativeUndo = editor.querySelector('button[value="undo"]');
    const rows = () => Array.from(list.children);
    const kind = row => field(row, 'type').value;
    const name = row => templates.get(kind(row))?.dataset.label || 'Section';
    const fields = row => row.querySelector('.article-body-fields');
    const ordinal = row => Number(row.dataset.bodySection) + 1;
    const icons = {
        outline: 'M4 6h1m4 0h11M4 12h1m4 0h11M4 18h1m4 0h11',
        read: 'M12 6C9 4 6 4 2 5v14c4-1 7-1 10 1 3-2 6-2 10-1V5c-4-1-7-1-10 1v14',
        plus: 'M12 4v16M4 12h16',
        undo: 'M9 5 4 10l5 5M4 10h10a6 6 0 0 1 0 12',
        more: 'M5 12h.2M12 12h.2M19 12h.2',
        up: 'm6 15 6-6 6 6', down: 'm6 9 6 6 6-6', close: 'm6 6 12 12M18 6 6 18',
        edit: 'm15 5 4 4M4 20l4-1L21 6l-4-4L4 15z',
    };
    function node(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined) el.textContent = text;
        return el;
    }
    function button(label, action, icon, compact = false) {
        const control = node('button', 'story-button');
        control.type = 'button';
        if (icon) {
            const ns = 'http://www.w3.org/2000/svg';
            const svg = document.createElementNS(ns, 'svg');
            svg.setAttribute('viewBox', '0 0 24 24');
            svg.setAttribute('aria-hidden', 'true');
            const path = document.createElementNS(ns, 'path');
            path.setAttribute('d', icons[icon]);
            if (icon === 'more') path.setAttribute('stroke-width', '4');
            svg.append(path);
            control.append(svg);
        }
        if (compact) {
            control.title = label;
            control.setAttribute('aria-label', label);
        } else control.append(node('span', '', label));
        control.addEventListener('click', action);
        return control;
    }

    // Keep dialog controls outside the draft form so they can never submit it.
    function dialog(title, reader = false) {
        const panel = node('dialog', 'story-dialog');
        if (reader) panel.classList.add('story-reader');
        const heading = node('h2', '', title);
        heading.id = 'story-dialog-title';
        panel.setAttribute('aria-labelledby', heading.id);
        const header = node('div', 'story-dialog-top');
        const content = node('div', 'story-dialog-content');
        const close = () => {
            panel.close();
            panel.remove();
        };
        const dismiss = button('Close', close, 'close', true);
        header.append(heading, dismiss);
        panel.append(header, content);
        panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
        return {content, close, show() {
            document.body.append(panel);
            panel.showModal();
        }};
    }

    const limitsLabel = node('summary');
    const tools = node('div', 'story-tools');
    const outline = button('Outline', () => {
        const collapse = outline.getAttribute('aria-pressed') !== 'true';
        for (const row of rows()) expand(row, !collapse);
        syncTools();
        tools.scrollIntoView({block: 'nearest'});
    }, 'outline');
    const read = button('Read', readDraft, 'read');
    read.setAttribute('aria-haspopup', 'dialog');
    const add = button('Add', () => chooseSection(null), 'plus');
    const save = button('Save', () => form.requestSubmit());
    save.setAttribute('aria-label', 'Save article draft');
    save.classList.add('story-primary');
    add.setAttribute('aria-haspopup', 'dialog');
    const undo = button('Undo last section removal', restore, 'undo', true);
    const status = node('div', 'story-status');
    status.setAttribute('role', 'status');
    const empty = editor.querySelector('[data-body-empty]');
    tools.append(outline, read, add, save);
    const feedback = node('div', 'story-feedback');
    feedback.append(status, undo);
    list.before(tools, feedback);
    let removed = null;
    let serial = 0;
    const maxSections = 30, maxPhotos = 8;
    const parts = new WeakMap();

    function snippet(row) {
        const value = kind(row) === 'image'
            ? field(row, 'caption').value || field(row, 'alt_text').value || field(row, 'asset_id').selectedOptions[0]?.textContent
            : field(row, 'text').value;
        return (value || '').trim().replace(/\s+/g, ' ').slice(0, 120) || 'Empty section';
    }
    function syncTools() {
        const sections = rows();
        outline.disabled = sections.length === 0;
        const collapsed = sections.length > 0 && sections.every(row => fields(row).hidden);
        outline.setAttribute('aria-pressed', String(collapsed));
        outline.querySelector('span').textContent = collapsed ? 'Edit all' : 'Outline';
        undo.hidden = !undoField.value;
        empty.hidden = !!sections.length;
        if (nativeUndo) nativeUndo.parentElement.hidden = true;
    }
    function expand(row, open) {
        const {toggle, sample} = parts.get(row);
        fields(row).hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        sample.hidden = open;
        if (!open) sample.textContent = snippet(row);
    }
    function edit(row) {
        expand(row, true);
        syncTools();
        fields(row).querySelector('textarea,select,input:not([type=hidden])').focus({preventScroll:true});
        row.scrollIntoView({block:'start'});
    }
    function prepare(row) {
        const header = node('div', 'story-row-top');
        const toggle = button('', () => {
            expand(row, fields(row).hidden);
            syncTools();
        });
        toggle.classList.add('story-toggle');
        const number = node('span', 'story-index');
        const sample = node('span', 'story-snippet');
        const label = node('span', 'story-label');
        label.append(node('span', '', name(row)), sample);
        toggle.replaceChildren(number, label);
        fields(row).id = 'story-fields-' + (++serial);
        toggle.setAttribute('aria-controls', fields(row).id);
        const up = button('Move up', () => move(row, ordinal(row)-2, up), 'up', true);
        const down = button('Move down', () => move(row, ordinal(row), down), 'down', true);
        const more = button('Section actions', () => actions(row), 'more', true);
        more.setAttribute('aria-haspopup', 'dialog');
        const heading = row.querySelector('h3');
        heading.replaceChildren(toggle);
        header.append(heading, up, down, more);
        if (kind(row) !== 'image') fields(row).querySelector('label').classList.add('visually-hidden');
        row.prepend(header);
        // The original form remains fully usable without this enhancement.
        row.querySelector('.article-body-controls').remove();
        parts.set(row, {toggle, number, sample, up, down, more});
        expand(row, true);
    }
    function numberRows() {
        const sections = rows();
        limitsLabel.textContent = 'Writing limits · ' + sections.length + (sections.length === 1 ? ' section' : ' sections');
        sections.forEach((row, index) => {
            const n = index + 1;
            row.dataset.bodySection = String(index);
            for (const input of fields(row).querySelectorAll('[name^="body_blocks["]')) {
                input.name = input.name.replace(/^body_blocks\[\d+\]/, 'body_blocks[' + index + ']');
            }
            for (const position of row.querySelectorAll('[data-body-number]')) position.textContent = String(n);
            const {number, up, down, more} = parts.get(row);
            number.textContent = String(n);
            up.disabled = index === 0;
            down.disabled = n === sections.length;
            for (const [control, text] of [[up, 'Move section ' + n + ' up'], [down, 'Move section ' + n + ' down'], [more, 'Section ' + n + ' actions']]) {
                control.title = text;
                control.setAttribute('aria-label', text);
            }
        });
        syncTools();
    }
    function changed(announcement) {
        numberRows();
        form.dataset.sectionChanges = 'true';
        editor.dispatchEvent(new Event('article:sections', {bubbles:true}));
        editor.dispatchEvent(new Event('input', {bubbles:true}));
        // Read the new position only after renumbering moved or cloned rows.
        status.textContent = announcement();
    }
    function move(row, to, focus) {
        const sections = rows();
        const from = sections.indexOf(row);
        if (to < 0 || to >= sections.length || from === to) return;
        sections.splice(from, 1);
        list.insertBefore(row, sections[to] ?? null);
        changed(() => name(row) + ' moved to section ' + ordinal(row) + '.');
        const controls = parts.get(row);
        const target = focus && !focus.disabled ? focus : controls.toggle;
        target.focus({preventScroll:true});
        row.querySelector('.story-row-top').scrollIntoView({block:'nearest'});
    }

    function allowed(type) {
        if (list.childElementCount >= maxSections) return 'This article already has 30 sections. Remove one to make room.';
        if (type === 'image' && rows().filter(row => kind(row) === 'image').length >= maxPhotos) {
            return 'This article already has eight inline photos. Replace one or choose another type of section.';
        }
        return '';
    }
    function warn(message) {
        status.textContent = message;
        status.tabIndex = -1;
        status.focus();
    }
    // Count the native POST separately from the smaller, normalized document.
    // Even refresh and undo discard an oversized or malformed set of rows.
    function rawSection(row) {
        const data = {type:kind(row)};
        for (const key of data.type === 'image' ? ['asset_id', 'caption', 'alt_text'] : ['text']) {
            data[key] = nativeText(field(row, key).value);
        }
        return data;
    }
    const unreadable = data => Object.values(data).some(value => /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value));
    function insert(type, index, copy = null) {
        const reason = allowed(type);
        if (reason) return warn(reason);
        const row = templates.get(type).content.firstElementChild.cloneNode(true);
        // IDs stay attached to their fields for the lifetime of the page.
        // Only the ordered form names and visible positions change on a move.
        const prefix = 'body-new-' + (serial + 1);
        for (const attr of ['id', 'for', 'aria-describedby']) {
            for (const el of row.querySelectorAll('[' + attr + ']')) {
                el.setAttribute(attr, el.getAttribute(attr).replace('body-template-' + type, prefix));
            }
        }
        if (copy) {
            for (const key of type === 'image' ? ['asset_id', 'caption', 'alt_text'] : ['text']) {
                const source = field(copy, key), target = field(row, key);
                target.value = source.value;
                if (target.value !== source.value) return warn('Choose an available photo before duplicating this section.');
            }
        }
        prepare(row);
        list.insertBefore(row, list.children[index] ?? null);
        changed(() => name(row) + (copy ? ' duplicated' : ' added') + ' at section ' + ordinal(row) + '.');
        edit(row);
    }
    function remove(row) {
        const position = ordinal(row) - 1;
        // The same one-step undo survives the native Refresh photo choices action.
        const record = {position, row:rawSection(row)};
        if (unreadable(record.row)) return warn('Remove hidden control characters from this section so it can be restored.');
        if (jsonBytes(record) > 131072) return warn('Shorten this section first so it can be restored.');
        undoField.value = JSON.stringify(record);
        removed = {position, row};
        row.remove();
        changed(() => name(row) + ' removed. You can undo the last removal.');
        undo.focus();
    }
    function restore() {
        if (!removed) return nativeUndo?.click();
        const {position, row} = removed;
        const reason = allowed(kind(row));
        if (reason) return warn(reason);
        list.insertBefore(row, list.children[position] ?? null);
        undoField.value = '';
        removed = null;
        changed(() => name(row) + ' restored to section ' + ordinal(row) + '.');
        parts.get(row).toggle.focus();
    }
    function chooseSection(after) {
        const index = after ? ordinal(after) : list.childElementCount;
        const panel = dialog(after ? 'Add after section ' + index : 'Add a section');
        const grid = node('div', 'story-choices');
        const hints = {paragraph:'Text', h2:'H2', h3:'H3', ul:'• •', ol:'1. 2.', image:'Photo'};
        for (const [type, template] of templates) {
            const entry = button(template.dataset.label, () => {
                panel.close();
                insert(type, index);
            });
            const badge = node('span', 'story-kind', hints[type]);
            badge.setAttribute('aria-hidden', 'true');
            entry.prepend(badge);
            entry.disabled = !!allowed(type);
            grid.append(entry);
        }
        panel.content.append(grid);
        const limit = allowed('image');
        if (limit) panel.content.append(node('p', 'story-hint', limit));
        panel.show();
    }
    function actions(row) {
        const panel = dialog('Section ' + ordinal(row) + ' · ' + name(row));
        const select = node('select');
        select.id = 'story-position';
        const label = node('label', '', 'Move to position');
        label.htmlFor = select.id;
        for (const item of rows()) {
            const option = node('option', '', ordinal(item) + ' · ' + snippet(item).slice(0, 45));
            option.value = item.dataset.bodySection;
            option.selected = row === item;
            select.append(option);
        }
        const relocate = button('Move', () => {
            panel.close();
            move(row, Number(select.value));
        });
        relocate.disabled = true;
        select.addEventListener('change', () => { relocate.disabled = select.value === row.dataset.bodySection; });
        const position = node('div', 'story-position');
        position.append(select, relocate);
        const actions = node('div', 'story-options');
        const after = button('Insert after', () => { panel.close(); chooseSection(row); }, 'plus');
        const copy = button('Duplicate', () => { panel.close(); insert(kind(row), ordinal(row), row); });
        const discard = button('Remove section ' + ordinal(row), () => { panel.close(); remove(row); });
        discard.classList.add('story-discard');
        actions.append(after, copy, discard);
        panel.content.append(node('p', 'story-excerpt', snippet(row)), label, position, actions);
        panel.show();
    }

    function photo(row) {
        const figure = node('figure');
        const select = field(row, 'asset_id');
        const path = photos.get(select.value) ?? '';
        const alt = field(row, 'alt_text').value;
        const caption = field(row, 'caption').value;
        const unavailable = node('p', 'story-missing', select.value
            ? 'Photo unavailable. ' + alt : 'Choose an inline photo.');
        const site = form.dataset.serviceId;
        if (/^[1-9]\d*$/.test(site) && path.startsWith('/uploads/service-' + site + '/')
            && /^\/uploads\/service-\d+\/[A-Za-z0-9_-]+\.(png|jpe?g|gif|webp)$/i.test(path)) {
            const image = node('img');
            image.loading = 'lazy';
            image.referrerPolicy = 'no-referrer';
            image.alt = alt;
            image.addEventListener('error', () => image.replaceWith(unavailable), {once:true});
            image.src = path;
            figure.append(image);
        } else figure.append(unavailable);
        if (caption) figure.append(node('figcaption', '', caption));
        return figure;
    }
    function readingBlock(row) {
        const type = kind(row);
        if (type === 'image') return photo(row);
        // Section values are form data. Only literal reader elements are allowed.
        const text = field(row, 'text')?.value ?? '';
        if (!text.trim()) return node('p', 'story-missing', 'Empty ' + name(row).toLowerCase());
        if (type === 'ul' || type === 'ol') {
            const lines = type === 'ol' ? node('ol') : node('ul');
            const items = text.split('\n', 21);
            for (const line of items.slice(0, 20)) lines.append(node('li', '', line));
            if (items.length > 20) lines.append(node('li', 'story-missing', 'Showing the first 20 items. Shorten this list before saving.'));
            return lines;
        }
        if (type === 'h2') return node('h2', '', text);
        if (type === 'h3') return node('h3', '', text);
        return node('p', '', text);
    }
    function readDraft() {
        const panel = dialog('Read draft', true);
        const article = node('article');
        const title = form.elements.namedItem('title').value.trim();
        const summary = form.elements.namedItem('summary').value;
        article.append(node('h1', '', title || 'Untitled article'));
        if (summary) article.append(node('p', 'story-intro', summary));
        for (const row of rows()) {
            const section = node('div', 'story-page-section');
            const change = button('Edit section ' + ordinal(row), () => { panel.close(); edit(row); }, 'edit', true);
            section.append(readingBlock(row), change);
            article.append(section);
        }
        if (!list.childElementCount) article.append(node('p', 'story-missing', 'Add a section to start writing.'));
        panel.content.append(node('p', 'story-hint', 'Current text and inline photos. Save your draft to preview the website layout.'), article);
        panel.show();
    }

    for (const row of rows()) prepare(row);
    numberRows();
    editor.classList.add('story-editor');
    const help = editor.querySelector('#body-help');
    const limits = node('details', 'story-limits');
    help.before(limits);
    limits.append(limitsLabel, help);
    editor.querySelector('.article-body-add').addEventListener('click', event => {
        const control = event.target.closest('button[value^="add:"]');
        if (!control || !templates.has(control.value.slice(4))) return;
        event.preventDefault();
        control.closest('details').open = false;
        insert(control.value.slice(4), list.childElementCount);
    });
    form.addEventListener('submit', event => {
        const data = rows().map(rawSection);
        const bad = data.findIndex(unreadable);
        if (bad !== -1 || jsonBytes(data) > 131072) {
            event.preventDefault();
            warn(bad !== -1 ? 'Remove hidden control characters from section ' + (bad + 1) + ' before continuing.'
                : 'Shorten this article before continuing. Your text is still here, but it is too large to send safely.');
            return;
        }
        if (event.submitter?.name === 'body_action' || update() <= 50000) return;
        event.preventDefault();
        budget.tabIndex = -1;
        budget.focus();
    });
    list.addEventListener('invalid', event => {
        const row = event.target.closest('[data-body-section]');
        if (row) { expand(row, true); syncTools(); }
    }, true);
    window.addEventListener('pageshow', () => {
        for (const row of rows()) if (fields(row).hidden) expand(row, false);
    });
})();

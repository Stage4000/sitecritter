import {layoutPreview} from './design-layout-preview.js?v=1';

const labels = {
    hero: 'Opening', content: 'Story', form: 'Contact form', pricing: 'Pricing',
    facts: 'Key facts', features: 'Features', process: 'How it works', cards: 'Services', faq: 'FAQ',
};
const role = id => id.split('.')[1];
const middle = id => !['hero', 'form'].includes(role(id));
const same = (a, b) => a.join(',') === b.join(',');
const icons = {
    swap: 'M3 8h17l-4-4m5 12H4l4 4',
    up: 'M12 20V4m-7 7 7-7 7 7',
    down: 'M12 4v16m-7-7 7 7 7-7',
    remove: 'M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7',
};

function element(tag, text) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    return node;
}

function control(name, icon, action) {
    const button = element('button');
    button.type = 'button';
    button.title = name;
    button.setAttribute('aria-label', name);
    button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + icons[icon] + '"/></svg>';
    button.addEventListener('click', action);
    return button;
}

// Each history entry is just an ordered list of built-in section IDs. A
// candidate lives outside that history until the owner chooses Use section.
export function openLayout({template, opener, link, url, key, titles, choices, limit}) {
    const dialog = template.content.querySelector('dialog').cloneNode(true);
    const find = selector => dialog.querySelector(selector);
    const sample = !link;
    const title = titles[key];
    const catalog = Object.keys(choices);
    const original = catalog.filter(id => id.startsWith(key + '.'));
    const initial = url.searchParams.get('design_sections')?.split(',') ?? original;
    const history = [{ids: initial, index: 0}];
    let position = 0;
    const current = () => history[position];
    let browsing = null;
    let drag = null;
    let ready = false;

    const inspector = find('.layout-inspector');
    const list = inspector.querySelector('ol');
    const add = find('[data-add]');
    const undo = find('[data-undo]');
    const redo = find('[data-redo]');
    const reset = find('[data-reset]');
    const browser = find('.layout-browser');
    const filter = find('[data-kind-filter]');
    const place = find('[data-insert-after]');
    const options = find('.layout-options');
    const note = find('[data-note]');
    const feedback = find('.layout-feedback');
    const edit = find('[data-edit]');
    const keep = find('[data-keep]');
    const apply = find('[data-apply]');
    const host = opener.closest('dialog');
    const preview = layoutPreview({dialog, choices, title, sample, available, select, shortcuts});
    const targetChange = new MutationObserver(() => available(ready));

    function path(ids) {
        const target = new URL(url);
        if (same(ids, original)) target.searchParams.delete('design_sections');
        else target.searchParams.set('design_sections', ids.join(','));
        return target;
    }

    function available(value) {
        ready = value;
        const active = !browsing && value;
        keep.disabled = !active;
        edit.setAttribute('aria-disabled', String(!active));
        if (!sample && active) edit.href = path(current().ids).href;
        else edit.removeAttribute('href');
        apply.disabled = !browsing?.choice || !value;
        if (browsing) {
            note.textContent = browsing.choice ? choices[browsing.choice].heading
                : 'Select a section to preview it on this page.';
        } else if (sample) {
            note.textContent = 'Keep this layout in this tab. Edit the text and photos after signup.';
        } else {
            // The canvas can finish a save or acquire new edits while this is open.
            const separate = link.target === '_blank';
            edit.textContent = separate ? 'Edit in new tab' : 'Start editing';
            if (separate) edit.target = '_blank';
            else edit.removeAttribute('target');
            note.textContent = separate ? 'Opens in a new tab to keep your edits here.'
                : 'Edit the text and photos before saving your new page.';
        }
    }

    function render(ids = current().ids, index = current().index) {
        const source = path(ids);
        source.hash = '';
        if (!sample) source.searchParams.set('design_preview', '1');
        preview.render(source, ids, index);
    }

    function tile(id, option) {
        const button = element('button');
        button.type = 'button';
        const swatch = element('span');
        swatch.dataset.swatch = id;
        swatch.setAttribute('aria-hidden', 'true');
        const name = element('span');
        const source = titles[id.split('.')[0]];
        name.append(element('small', labels[role(id)]), element('strong', choices[id].heading));
        if (option) name.append(element('span', source));
        button.append(swatch, name);
        return button;
    }

    function focusRow(action) {
        const row = list.querySelector('[aria-current=true]');
        const target = action && row.parentElement.querySelector('[data-action="' + action + '"]:enabled');
        (target || row).focus({preventScroll: true});
        row.parentElement.scrollIntoView({block: 'nearest'});
    }

    function select(index, fromList = false) {
        if (browsing || index < 0 || dialog.hasAttribute('data-expanded')) return;
        current().index = index;
        preview.highlight(index, fromList);
        for (const [i, row] of [...list.children].entries()) {
            row.firstElementChild.setAttribute('aria-current', String(i === index));
            const actions = row.querySelector('.layout-move');
            if (actions) actions.hidden = i !== index;
        }
        list.children[index].scrollIntoView({block: 'nearest'});
    }

    function move(index, delta, action) {
        const ids = [...current().ids];
        const to = index + delta;
        if (to < 1 || to >= ids.length - 1) return;
        ids.splice(to, 0, ...ids.splice(index, 1));
        change(ids, to, 'Section moved to position ' + (to + 1) + '.', action);
    }

    function finishDrag() {
        if (!drag) return;
        drag.source.removeAttribute('data-moving');
        drag.target?.removeAttribute('data-drop');
        drag = null;
    }

    function outline() {
        finishDrag();
        const {ids, index} = current();
        undo.disabled = position === 0;
        redo.disabled = position === history.length - 1;
        reset.disabled = same(ids, original);
        add.disabled = ids.length >= limit;
        find('[data-help]').textContent = add.disabled ? 'This page has reached its limit of ' + limit + ' sections.'
            : 'The opening button links to the form at the end. You can swap either section.';
        find('[data-total]').textContent = String(ids.length);
        list.replaceChildren();
        ids.forEach((id, i) => {
            const row = element('li');
            const item = tile(id, false);
            item.title = choices[id].heading;
            item.setAttribute('aria-current', String(i === index));
            item.addEventListener('click', () => select(i, true));
            const swap = control('Replace ' + choices[id].heading, 'swap', () => browse(i, false));
            swap.dataset.action = 'swap';
            row.append(item, swap);
            if (middle(id)) {
                const actions = element('div');
                actions.className = 'layout-move';
                actions.hidden = i !== index;
                const up = control('Move up', 'up', () => move(i, -1, 'up'));
                const down = control('Move down', 'down', () => move(i, 1, 'down'));
                up.disabled = i === 1;
                down.disabled = i === ids.length - 2;
                up.dataset.action = 'up';
                down.dataset.action = 'down';
                const remove = control('Remove section', 'remove', () => {
                    const next = [...ids];
                    next.splice(i, 1);
                    change(next, i, choices[id].heading + ' removed.');
                });
                remove.append('Remove');
                actions.append(up, down, remove);
                row.append(actions);
                // The fixed opening and contact form are never drop targets.
                item.draggable = ids.length > 3;
                if (item.draggable) {
                    item.setAttribute('aria-keyshortcuts', 'Alt+ArrowUp Alt+ArrowDown');
                    item.title += ' · Alt + ↑ or ↓ to move';
                }
                item.addEventListener('dragstart', event => {
                    drag = {index: i, source: row};
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', labels[role(id)]);
                    row.setAttribute('data-moving', '');
                });
                item.addEventListener('dragend', finishDrag);
                row.addEventListener('dragover', event => {
                    if (!drag || i === drag.index) return;
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'move';
                    drag.target?.removeAttribute('data-drop');
                    drag.target = row;
                    row.dataset.drop = i < drag.index ? 'before' : 'after';
                });
                row.addEventListener('dragleave', event => {
                    if (!row.contains(event.relatedTarget)) row.removeAttribute('data-drop');
                });
                row.addEventListener('drop', event => {
                    if (!drag || i === drag.index) return;
                    event.preventDefault();
                    move(drag.index, i - drag.index);
                });
                item.addEventListener('keydown', event => {
                    if (event.altKey && ['ArrowUp', 'ArrowDown'].includes(event.key)) {
                        event.preventDefault();
                        move(i, event.key === 'ArrowUp' ? -1 : 1);
                    }
                });
            }
            list.append(row);
        });
    }

    function change(ids, index, text, action, reviewed = false) {
        history.splice(position + 1);
        history.push({ids, index});
        if (history.length > 50) history.shift();
        position = history.length - 1;
        outline();
        if (reviewed) available(true);
        else render();
        focusRow(action);
        feedback.textContent = text;
    }

    function travel(step) {
        if (!history[position + step] || browsing) return;
        position += step;
        outline();
        render();
        focusRow();
        feedback.textContent = step < 0 ? 'Change undone.' : 'Change restored.';
    }

    function trySection(id) {
        browsing.choice = id;
        const ids = [...current().ids];
        ids.splice(browsing.index, browsing.insert ? 0 : 1, id);
        browsing.proposal = ids;
        render(ids, browsing.index);
    }

    function showOptions() {
        options.replaceChildren();
        options.scrollTop = 0;
        for (const id of browsing.ids) {
            if (filter.value && role(id) !== filter.value) continue;
            const item = tile(id, true);
            item.title = choices[id].heading;
            item.setAttribute('aria-pressed', String(browsing.choice === id));
            item.addEventListener('click', () => {
                for (const button of options.children) button.setAttribute('aria-pressed', String(button === item));
                trySection(id);
            });
            options.append(item);
        }
    }

    function mode() {
        browser.hidden = find('.layout-apply').hidden = !browsing;
        inspector.hidden = find('.layout-commit').hidden = Boolean(browsing);
        undo.disabled = Boolean(browsing) || position === 0;
        redo.disabled = Boolean(browsing) || position === history.length - 1;
    }

    function browse(index, insert) {
        const {ids} = current();
        const fixed = !insert && !middle(ids[index]);
        const candidates = catalog.filter(id => !ids.includes(id)
            && (fixed ? role(id) === role(ids[index]) : middle(id)));
        browsing = {index, insert, ids: candidates};
        preview.highlight(insert ? index - 1 : index, true);
        mode();
        available(ready);
        browser.querySelector('h3').textContent = insert ? 'Add a section' : 'Replace ' + labels[role(ids[index])].toLowerCase();
        filter.replaceChildren(new Option('All sections', ''));
        for (const type of new Set(candidates.map(role))) filter.add(new Option(labels[type], type));
        filter.hidden = fixed;
        place.hidden = !insert;
        if (insert) {
            place.replaceChildren();
            ids.slice(0, -1).forEach((id, i) => {
                const name = labels[role(id)] + ' · ' + choices[id].heading;
                place.add(new Option('After ' + (i + 1) + '. ' + name, String(i + 1)));
            });
            place.value = String(index);
        }
        if (!fixed && !insert && candidates.some(id => role(id) === role(ids[index]))) filter.value = role(ids[index]);
        showOptions();
        find('[data-cancel]').focus();
    }

    function cancel() {
        const {choice, insert, index} = browsing;
        browsing = null;
        mode();
        if (choice) render();
        else {
            preview.highlight(current().index, true);
            available(ready);
        }
        if (insert) add.focus();
        else list.children[index].querySelector('[data-action=swap]').focus();
    }

    function close() {
        targetChange.disconnect();
        preview.close();
        dialog.close();
        dialog.remove();
        if (opener.isConnected) opener.focus();
    }

    function back() {
        if (drag) finishDrag();
        else if (dialog.hasAttribute('data-expanded')) preview.expanded(false);
        else if (browsing) cancel();
        else close();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            back();
        }
        if (event.ctrlKey || event.metaKey) {
            const key = event.key.toLowerCase();
            if (['z', 'y', 's'].includes(key)) event.preventDefault();
            if (key === 'z' || key === 'y') travel(key === 'y' || event.shiftKey ? 1 : -1);
        }
    }

    function plans() {
        close();
        host.close();
        document.querySelector('[data-see-builder]').click();
    }
    keep.addEventListener('click', () => {
        if (!ready || browsing) return;
        const memory = document.querySelector('[data-design-memory]');
        const selection = path(current().ids).searchParams.get('design_sections');
        try {
            sessionStorage.setItem(memory.dataset.designMemory, selection ? key + ':' + selection : key);
        } catch {
            note.textContent = 'This browser can’t keep the layout. You can build it again after signup.';
            const skip = element('button', 'See plans without keeping');
            skip.type = 'button';
            skip.addEventListener('click', plans);
            note.append(skip);
            skip.focus();
            return;
        }
        memory.dispatchEvent(new Event('change'));
        plans();
    });
    place.addEventListener('change', () => {
        browsing.index = Number(place.value);
        if (browsing.choice) trySection(browsing.choice);
        else preview.highlight(browsing.index - 1, true);
    });
    filter.addEventListener('change', () => {
        if (browsing.choice) {
            browsing.choice = browsing.proposal = null;
            render(current().ids, browsing.insert ? browsing.index - 1 : browsing.index);
        }
        showOptions();
    });
    add.addEventListener('click', () => browse(Math.min(current().index + 1, current().ids.length - 1), true));
    undo.addEventListener('click', () => travel(-1));
    redo.addEventListener('click', () => travel(1));
    reset.addEventListener('click', () => change(original, 0, 'Original design restored.'));
    find('[data-discard]').addEventListener('click', cancel);
    find('[data-cancel]').addEventListener('click', cancel);
    apply.addEventListener('click', () => {
        if (!ready || !browsing?.proposal) return;
        const {proposal, index, insert} = browsing;
        browsing = null;
        mode();
        // This exact selection is already in the verified preview. Keep
        // the same frame, scroll position and downloaded images on Apply.
        change(proposal, index, insert ? 'Section added.' : 'Section replaced.', null, true);
    });
    find('[data-close]').addEventListener('click', back);
    dialog.addEventListener('keydown', shortcuts);
    dialog.addEventListener('cancel', event => { event.preventDefault(); back(); });
    find('h2').textContent = title;
    edit.hidden = sample;
    keep.hidden = !sample;
    if (link) targetChange.observe(link, {attributes: true, attributeFilter: ['target']});
    document.body.append(dialog);
    dialog.showModal();
    outline();
    render();
}

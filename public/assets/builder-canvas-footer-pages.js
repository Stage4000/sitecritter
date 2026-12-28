// Work on a local selection until Update links. A page serving as the
// featured button can have a reserved link, but never a second public link.
export function footerPageChooser({find, apply}) {
    const dialog = find('.footer-chooser');
    const search = find('[data-footer-search]');
    const selected = find('[data-footer-chosen]');
    const clear = find('[data-footer-clear]');
    const list = find('[data-footer-choices]');
    const confirm = find('[data-footer-apply]');
    const note = find('[data-footer-slot-note]');
    const found = find('[data-footer-found]');
    const tally = find('[data-footer-tally]');
    const choices = new Map();
    let original;
    let chosen;
    let onlySelected;

    function open(pages, draft) {
        original = new Map(draft.items.map(item => [item.id, item]));
        chosen = new Set(original.keys());
        const reserved = original.has(draft.action);
        onlySelected = false;
        search.value = '';
        note.hidden = !draft.action;
        if (draft.action) {
            note.textContent = pages.get(draft.action).title + (reserved
                ? ' is the button and holds one slot. You can free its slot in Links.'
                : ' appears separately as the featured button.');
        }
        choices.clear();
        list.replaceChildren();
        for (const page of pages.values()) {
            if (page.id === draft.action) continue;
            const row = document.createElement('label');
            const box = document.createElement('input');
            box.type = 'checkbox';
            box.value = page.id;
            box.checked = chosen.has(page.id);
            const text = document.createElement('span');
            const name = document.createElement('strong');
            name.textContent = page.title;
            const path = document.createElement('small');
            path.textContent = page.path;
            text.append(name, path);
            const number = document.createElement('span');
            number.setAttribute('aria-hidden', 'true');
            number.className = 'footer-choice-number';
            row.append(box, text, number);
            list.append(row);
            choices.set(page.id, {box, row, number, terms: [page.title, page.path, original.get(page.id)?.label].join(' ').toLowerCase()});
        }
        update();
        dialog.showModal();
        search.focus();
    }

    function links() {
        const items = [...original.values()].filter(item => chosen.has(item.id));
        for (const id of chosen) {
            if (!original.has(id)) items.push({id, label: ''});
        }
        return items;
    }

    function update() {
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        let count = 0;
        selected.setAttribute('aria-pressed', String(onlySelected));
        const order = links().map(item => item.id).filter(id => choices.has(id));
        for (const {box, row, number, terms: keywords} of choices.values()) {
            number.hidden = !box.checked;
            if (box.checked) {
                number.textContent = order.indexOf(box.value) + 1;
                box.setAttribute('aria-description', 'Link ' + number.textContent + ' of ' + order.length);
            } else box.removeAttribute('aria-description');
            row.hidden = (onlySelected && !box.checked) || !terms.every(term => keywords.includes(term));
            box.disabled = !box.checked && chosen.size >= 8;
            if (!row.hidden) count++;
        }
        const summary = count === 0 ? 'No pages match.' : count + (count === 1 ? ' page' : ' pages');
        tally.textContent = chosen.size + ' of 8 slots used';
        found.textContent = summary + (chosen.size === 8 ? ' · Remove a link to choose another.' : '');
        clear.hidden = count > 0 || (!onlySelected && !search.value);
        confirm.disabled = chosen.size === original.size && [...chosen].every(id => original.has(id));
    }

    list.addEventListener('change', event => {
        const box = event.target;
        if (choices.get(box.value)?.box !== box) return;
        if (!box.checked) chosen.delete(box.value);
        else if (chosen.size < 8) chosen.add(box.value);
        else box.checked = false;
        update();
        if (box.closest('label').hidden) selected.focus();
    });
    search.addEventListener('input', update);
    selected.addEventListener('click', () => {
        onlySelected = !onlySelected;
        const ids = onlySelected ? links().map(item => item.id) : choices.keys();
        for (const id of ids) {
            const choice = choices.get(id);
            if (choice) list.append(choice.row);
        }
        update();
    });
    clear.addEventListener('click', () => {
        search.value = '';
        if (onlySelected) selected.click();
        else update();
        search.focus();
    });
    dialog.addEventListener('keydown', event => {
        event.stopPropagation();
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
        if (event.target === search && event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            list.querySelector('label:not([hidden]) input:enabled')?.focus();
        }
    });
    find('[data-footer-cancel]').addEventListener('click', () => dialog.close());
    confirm.addEventListener('click', () => {
        if (!dialog.open || confirm.disabled || chosen.size > 8) return;
        dialog.close();
        apply(links());
    });
    return {open, close: () => dialog.close()};
}

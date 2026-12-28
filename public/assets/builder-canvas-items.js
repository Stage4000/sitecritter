// Only the visual inspector shows one entry at a time. All edits and actions
// still belong to the page form, which gets its original groups back on exit.
function entryPicker(list) {
    const parent = list.parentElement;
    const footer = parent.querySelector('.studio-item-footer');
    const guidance = parent.querySelector('.studio-item-guidance');
    const singular = list.dataset.itemName;
    const noun = singular.toLowerCase();
    const arrange = document.createElement('button');
    arrange.type = 'button';
    arrange.dataset.arrangeOpen = '';
    arrange.className = 'studio-button';
    arrange.textContent = 'Arrange';
    arrange.setAttribute('aria-label', 'Arrange ' + noun + 's');
    arrange.setAttribute('aria-haspopup', 'dialog');
    footer.querySelector('button').after(arrange);
    const nav = document.createElement('div');
    nav.className = 'visual-item-picker';
    const select = document.createElement('select');
    select.setAttribute('aria-label', 'Edit ' + noun);
    const picker = document.createElement('div');
    picker.className = 'visual-item-choice';
    const tips = document.createElement('details');
    tips.className = 'visual-item-tips';
    if (guidance) {
        const summary = document.createElement('summary');
        summary.textContent = 'About ' + noun + 's';
        tips.append(summary, guidance);
        parent.append(tips);
    }
    const next = arrow('Next ' + noun, 1);
    const previous = arrow('Previous ' + noun, -1);
    picker.append(previous, select, next);
    const editList = document.createElement('button');
    editList.type = 'button';
    editList.className = 'studio-button visual-edit-list';
    editList.dataset.editList = '';
    editList.textContent = 'Edit as a list';
    editList.setAttribute('aria-haspopup', 'dialog');
    nav.append(footer, picker, editList);
    list.before(nav);
    parent.classList.add('visual-item-editor');
    let entries = [];
    let expanded = [];

    function arrow(label, delta) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'studio-button';
        button.title = label;
        button.setAttribute('aria-label', label);
        button.addEventListener('click', () => {
            pick(select.selectedIndex + delta);
            if (button.disabled) select.focus();
        });
        return button;
    }

    function choose(index) {
        if (!entries[index]) return;
        list.dataset.itemIndex = String(index);
        select.selectedIndex = index;
        previous.disabled = index === 0;
        next.disabled = index === entries.length - 1;
        entries.forEach((entry, i) => {
            entry.hidden = i !== index;
            if (entry.tagName === 'DETAILS') entry.open = i === index;
        });
    }
    // A canvas click and a rebuild also choose an item. Only the inspector
    // picker should bring the corresponding item into view on the page.
    function pick(index) {
        choose(index);
        list.dispatchEvent(new Event('builder:pick-item', {bubbles: true}));
    }
    select.addEventListener('change', () => pick(select.selectedIndex));

    function sync() {
        const rebuilt = entries.length !== list.childElementCount || entries[0] !== list.children[0];
        if (rebuilt) {
            entries = Array.from(list.children);
            expanded = entries.map(entry => entry.open);
            select.replaceChildren();
            for (const [index, entry] of entries.entries()) {
                const commands = entry.querySelector('.studio-item-actions');
                const fields = entry.querySelector('.studio-entry-fields') || entry;
                fields.querySelector('.studio-field').before(commands);
                select.add(new Option('', String(index)));
            }
        }
        picker.hidden = !entries.length;
        arrange.hidden = entries.length < 2;
        for (const [i, entry] of entries.entries()) {
            const title = entry.querySelector('[data-entry-property="name"]') ?? entry.querySelector('[data-entry-property]');
            const name = title.value.trim().replace(/\s+/g, ' ');
            const label = singular + ' ' + (i + 1) + ' · ' + (name || 'Add details');
            if (select.options[i].textContent !== label) select.options[i].textContent = label;
        }
        if (rebuilt) choose(Number(list.dataset.itemIndex));
    }

    // Inline typing mirrors the field before it becomes a draft edit.
    // Reuse the normal item titles without running the form's input handler.
    list.addEventListener('builder:entry-text', sync);

    function release() {
        list.removeEventListener('builder:entry-text', sync);
        for (const [index, entry] of entries.entries()) {
            entry.hidden = false;
            if (entry.tagName === 'DETAILS') entry.open = expanded[index];
            const actions = entry.querySelector('.studio-item-actions');
            actions.parentElement.append(actions);
        }
        if (guidance) parent.prepend(guidance);
        arrange.remove();
        list.after(footer);
        parent.classList.remove('visual-item-editor');
        nav.remove();
        tips.remove();
    }

    function reveal(control) {
        const index = entries.indexOf(control.closest('[data-editor-entry]'));
        if (index >= 0) choose(index);
    }

    return {list, sync, release, reveal, focus(index) { pick(index); select.focus(); }};
}

export function connectItemPicker(fields) {
    let picker;
    return {
        sync() {
            const list = fields.querySelector('.studio-item-list');
            if (picker?.list !== list) {
                picker?.release();
                picker = list ? entryPicker(list) : null;
            }
            picker?.sync();
        },
        reveal(control) { picker?.reveal(control); },
        focus(index) { picker?.focus(index); },
        release() {
            picker?.release();
            picker = null;
        },
    };
}

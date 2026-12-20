// One ordered list serves the editor, the saved theme and the visitor header.
// A move at the top level takes all of that page's sublinks with it.
export function headerMenu({find, edit, message}) {
    const action = find('[data-header-action]');
    const list = find('[data-header-items]');
    const undo = find('[data-menu-undo]');
    const jump = find('[data-menu-jump]');
    const history = [];
    let draft, pages;

    const title = item => item.label || pages.get(item.id).title;
    const children = id => draft.items.filter(item => item.parent === id);
    const roots = () => draft.items.filter(item => !item.parent && item.id !== draft.action);
    const path = item => pages.get(item.id).path;
    let reveal;

    // Remember only this frame's menu links before the preview strips hrefs.
    // Focusing a row can then show its group without writing or fetching a page.
    function connect(doc) {
        const nav = doc.querySelector('.sc-header nav');
        const menu = nav?.querySelector(':scope > details');
        const links = new Map();
        if (nav?.querySelector('.sc-branch')) {
            for (const link of nav.querySelectorAll('.links a[href]')) {
                links.set(link.getAttribute('href'), link);
            }
        }
        reveal = address => {
            const link = links.get(address);
            const view = doc.defaultView;
            if (!link || !view?.frameElement || view.frameElement.inert) return;
            if (menu) menu.open = true;
            const group = link.closest('.sc-branch')?.querySelector('details');
            for (const submenu of nav.querySelectorAll('.sc-parent details')) {
                submenu.open = submenu === group;
            }
            const box = link.getBoundingClientRect();
            if (box.top < 0 || box.bottom > view.innerHeight) {
                view.scrollBy(0, box.top - view.innerHeight / 2);
            }
        };
        return reveal;
    }

    function remember(item) {
        // Undo placement changes without undoing subsequent typing or branding.
        history.push({
            id: item.id,
            action: draft.action,
            items: draft.items.map(({id, parent}) => parent ? {id, parent} : {id}),
            original: draft.layout === 'original' ? JSON.stringify(draft) : '',
        });
        if (history.length > 30) history.shift();
    }

    function focusLink(id, selector = 'input') {
        const row = Array.from(list.children).find(entry => entry.dataset.menuId === id);
        row.querySelector(selector).focus();
    }

    jump.addEventListener('change', () => {
        if (jump.value) {
            focusLink(jump.value);
            reveal?.(pages.get(jump.value).path);
        }
        jump.value = '';
    });

    function changed(item, note, focus = 'input', restoring = false) {
        render();
        edit(true, restoring, path(item));
        focusLink(item.id, focus);
        if (!find('[data-design-message]').classList.contains('site-design-warning')) message(note);
    }

    function move(item, step) {
        const siblings = item.parent ? children(item.parent) : roots();
        const index = siblings.indexOf(item);
        const other = siblings[index + step];
        if (index === -1 || !other) return;
        remember(item);
        // Swap complete groups, leaving the featured button's slot intact.
        if (item.parent) {
            const a = draft.items.indexOf(item);
            const b = draft.items.indexOf(other);
            [draft.items[a], draft.items[b]] = [other, item];
        } else {
            const order = draft.items.filter(link => !link.parent);
            const a = order.indexOf(item);
            const b = order.indexOf(other);
            [order[a], order[b]] = [other, item];
            draft.items = order.flatMap(link => [link, ...children(link.id)]);
        }
        changed(item, 'Moved ' + title(item) + ' to position ' + (index + step + 1) + '.');
    }

    function place(item, parent, focus) {
        if ((item.parent || '') === parent || item.id === draft.action || children(item.id).length) return;
        const main = roots().find(link => link.id === (parent || item.parent));
        if (!main || main === item) return;
        remember(item);
        draft.items.splice(draft.items.indexOf(item), 1);
        const after = children(main.id).at(-1) || main;
        if (parent) item.parent = parent;
        else delete item.parent;
        draft.items.splice(draft.items.indexOf(after) + 1, 0, item);
        changed(item, 'Moved ' + title(item) + (parent ? ' under ' + title(main) : ' to the main menu') + '.', focus);
    }

    function ungroup(item) {
        const sublinks = children(item.id);
        if (!sublinks.length) return;
        remember(item);
        for (const link of sublinks) delete link.parent;
        changed(item, 'Moved the links under ' + title(item) + ' to the main menu.');
    }

    undo.addEventListener('click', () => {
        const previous = history.pop();
        if (!previous) return;
        const labels = new Map(draft.items.map(link => [link.id, link.label]));
        draft.items = previous.items.map(link => ({...link, label: labels.get(link.id)}));
        draft.action = previous.action;
        if (draft.layout === 'studio' && previous.original === JSON.stringify({...draft, layout: 'original'})) {
            draft.layout = 'original';
        }
        changed(draft.items.find(link => link.id === previous.id), 'Restored the previous menu order.', 'input', true);
    });

    action.addEventListener('change', () => {
        const item = draft.items.find(link => link.id === (action.value || draft.action));
        if (!item || item.parent || children(item.id).length) return;
        remember(item);
        draft.action = action.value;
        render();
        edit(true, false, path(item));
        action.focus();
    });

    // Keep large menus linear in size. In a long list only the active
    // selector needs all the destinations. Retain its visible value on blur.
    function placement(select, item, main, options) {
        select.add(new Option('Main menu', ''));
        if (!item.parent && main.length < 2) return;
        select.parentElement.hidden = false;
        const selected = item.parent || '';
        const lazy = !jump.hidden;
        function choice(id, persistent) {
            const entry = options.get(id);
            const option = new Option('Under ' + entry.button.textContent, id);
            if (persistent) entry.parents.push(option);
            return option;
        }
        const current = selected && choice(selected, true);
        let expanded = false;
        function populate() {
            if (expanded) return;
            expanded = true;
            select.length = 1;
            for (const link of main) {
                if (link !== item) select.add(link.id === selected ? current : choice(link.id, !lazy));
            }
            select.value = selected;
        }
        function collapse() {
            select.length = 1;
            if (current) select.add(current);
            select.value = selected;
            expanded = false;
        }
        if (lazy) {
            collapse();
            select.addEventListener('pointerdown', populate);
            select.addEventListener('focus', populate);
            select.addEventListener('blur', collapse);
        } else populate();
        select.addEventListener('change', () => place(item, select.value, 'select'));
    }

    function render() {
        const main = roots();
        const nested = draft.items.filter(item => item.parent);
        const featured = draft.items.find(item => item.id === draft.action);
        const total = main.length + (featured ? 1 : 0);
        find('[data-header-empty]').hidden = !!total;
        find('[data-header-links]').hidden = !total;
        find('[data-header-feature]').hidden = !featured;
        find('[data-menu-help]').hidden = !nested.length;
        find('[data-menu-count]').textContent = total + (total === 1 ? ' main link' : ' main links');
        find('[data-menu-nested]').textContent = nested.length ? nested.length + ' nested' : '';
        undo.hidden = !history.length;
        action.replaceChildren(new Option('No button', ''));
        jump.hidden = draft.items.length < 6;
        jump.replaceChildren(new Option('Jump to a link…', ''));
        list.replaceChildren();
        const options = new Map(draft.items.map(link => [link.id, {button: new Option('', link.id), parents: []}]));
        // Include paths when labels would otherwise be indistinguishable.
        function refreshNames() {
            const counts = new Map();
            for (const link of draft.items) counts.set(title(link), (counts.get(title(link)) || 0) + 1);
            for (const link of draft.items) {
                const name = title(link) + (counts.get(title(link)) > 1 ? ' · ' + path(link) : '');
                const {button, parents} = options.get(link.id);
                if (button.textContent === name) continue;
                button.textContent = name;
                for (const entry of parents) entry.textContent = 'Under ' + name;
            }
        }
        refreshNames();
        const ordered = draft.items.filter(item => item !== featured);
        if (featured) ordered.push(featured);

        for (const item of ordered) {
            const page = pages.get(item.id);
            const sublinks = children(item.id);
            const destination = new Option(title(item) + ' · ' + page.path, item.id);
            jump.add(destination);
            const option = options.get(item.id).button;
            option.disabled = !!item.parent || !!sublinks.length;
            action.add(option);
            const row = find('[data-header-row]').content.firstElementChild.cloneNode(true);
            row.dataset.menuId = item.id;
            row.addEventListener('focusin', () => reveal?.(page.path));
            row.classList.toggle('header-action-row', item === featured);
            row.classList.toggle('menu-child', !!item.parent);
            const label = row.querySelector('input');
            label.value = item.label;
            label.placeholder = page.title;
            label.setAttribute('aria-label', 'Menu label for ' + page.title);
            row.querySelector('bdi').textContent = page.path;
            row.querySelector('[data-menu-tag]').textContent = item === featured ? 'Button'
                : sublinks.length ? sublinks.length + (sublinks.length === 1 ? ' sublink' : ' sublinks') : '';
            label.addEventListener('input', () => {
                item.label = label.value.trim();
                destination.textContent = title(item) + ' · ' + page.path;
                refreshNames();
                edit(false, false, path(item));
            });

            const parent = row.querySelector('[data-menu-parent]');
            parent.setAttribute('aria-label', 'Menu position for ' + page.title);
            parent.parentElement.hidden = true;
            if (!sublinks.length && item !== featured) placement(parent, item, main, options);
            const split = row.querySelector('[data-menu-ungroup]');
            split.hidden = !sublinks.length;
            split.setAttribute('aria-label', 'Ungroup links under ' + page.title);
            split.addEventListener('click', () => ungroup(item));

            const siblings = item.parent ? children(item.parent) : main;
            for (const button of row.querySelectorAll('[data-direction]')) {
                const step = Number(button.dataset.direction);
                button.disabled = item === featured || !siblings[siblings.indexOf(item) + step];
                button.setAttribute('aria-label', 'Move ' + page.title + (step < 0 ? ' up' : ' down'));
                button.addEventListener('click', () => move(item, step));
            }
            row.addEventListener('keydown', event => {
                if (!event.altKey || event.ctrlKey || event.metaKey || event.isComposing || event.target === parent
                    || !['ArrowUp', 'ArrowDown', 'ArrowRight', 'ArrowLeft'].includes(event.key)) return;
                event.preventDefault();
                if (event.key === 'ArrowLeft') place(item, '');
                else if (event.key === 'ArrowRight') {
                    const previous = main[main.indexOf(item) - 1];
                    if (previous) place(item, previous.id);
                } else move(item, event.key === 'ArrowDown' ? 1 : -1);
            });
            list.append(row);
        }
        action.value = draft.action;
    }

    function install(value, links) {
        draft = value;
        pages = links;
        history.length = 0;
        render();
    }
    return {install, connect};
}

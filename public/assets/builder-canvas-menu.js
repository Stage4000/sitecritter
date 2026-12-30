import {pickMenuSections} from './builder-canvas-menu-sections.js?v=photo-stack-release-composed-20261230';
import {menuDrag} from './builder-canvas-menu-order.js?v=1';

// One ordered list serves the editor, the saved theme and the visitor header.
// A move at the top level takes all of that page's sublinks with it.
export function headerMenu({find, edit, message, panel, signal, store, form}) {
    const action = find('[data-header-action]');
    const list = find('[data-header-items]');
    const undo = find('[data-menu-undo]');
    const jump = find('[data-menu-jump]');
    const history = [];
    const add = find('[data-menu-sections]');
    const arrange = find('[data-menu-arrange]');
    const container = find('[data-header-links]');
    let draft, pages, snapshot;
    let arranging = false;

    const title = item => item.label || pages.get(item.id).title;
    const children = id => draft.items.filter(item => item.parent === id);
    const roots = () => draft.items.filter(item => !item.parent && item.id !== draft.action);
    const path = item => pages.get(item.id).path;
    const peers = item => item.parent ? children(item.parent) : roots();
    const stopDrag = menuDrag(list, panel, signal, id => {
        const item = draft.items.find(link => link.id === id);
        if (!arranging || !item || item.id === draft.action) return;
        const group = peers(item);
        if (group.length < 2) return;
        return {
            ids: group.map(link => link.id),
            tails: group.map(link => children(link.id).at(-1)?.id || link.id),
            commit: step => move(item, step),
        };
    });
    let reveal;

    function mode(value) {
        arranging = value;
        container.toggleAttribute('data-arranging', value);
        arrange.setAttribute('aria-pressed', String(value));
        arrange.textContent = value ? 'Edit links' : 'Arrange links';
        find('[data-arrange-help]').hidden = !value;
    }

    arrange.addEventListener('click', () => {
        mode(!arranging);
        render();
        arrange.scrollIntoView({block: 'nearest'});
    });

    // Remember only this frame's menu links before the preview strips hrefs.
    // Focusing a row can then show its group without writing or fetching a page.
    function connect(doc) {
        const nav = doc.querySelector('.sc-header nav');
        const menu = nav?.querySelector(':scope > details');
        const links = new Map();
        if (nav?.querySelector('.sc-branch, a[href*="#"]')) {
            for (const link of nav.querySelectorAll('.links a[href]')) {
                const href = link.getAttribute('href');
                links.set(href, link);
            }
        }
        reveal = address => {
            const link = links.get(address) || (address.includes('#') && links.get(address.slice(address.indexOf('#'))));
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

    function remember(item, operation = 'move') {
        // Undo placement changes without undoing subsequent typing or branding.
        history.push({
            id: item.id,
            operation,
            action: draft.action,
            items: draft.items.map(link => ({...link})),
            original: draft.layout === 'original' ? JSON.stringify(draft) : '',
        });
        if (history.length > 30) history.shift();
    }

    function focusLink(id, selector = 'input') {
        const row = Array.from(list.children).find(entry => entry.dataset.menuId === id);
        row.querySelector(arranging ? '[data-menu-edit]' : selector).focus();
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
        const siblings = peers(item);
        const index = siblings.indexOf(item);
        const other = siblings[index + step];
        if (index === -1 || !other || index + step === index) return;
        remember(item);
        // Insert within the sibling slots, preserving the featured button's
        // original slot and taking all sublinks with their parent.
        siblings.splice(index, 1);
        siblings.splice(index + step, 0, item);
        let next = 0;
        if (item.parent) {
            draft.items = draft.items.map(link => link.parent === item.parent ? siblings[next++] : link);
        } else {
            const order = draft.items.filter(link => !link.parent)
                .map(link => link.id === draft.action ? link : siblings[next++]);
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
        draft.items = previous.items.map(link => ({...link, label: labels.get(link.id) ?? link.label}));
        draft.action = previous.action;
        if (draft.layout === 'studio' && previous.original === JSON.stringify({...draft, layout: 'original'})) {
            draft.layout = 'original';
        }
        if (previous.operation === 'add') {
            mode(false);
            render();
            edit(true, true);
            add.focus();
        } else {
            const note = previous.operation === 'remove' ? 'Restored the section link.' : 'Restored the previous menu order.';
            changed(draft.items.find(link => link.id === previous.id), note, 'input', true);
        }
    });

    function available() {
        const selected = new Set(draft.items.map(item => item.id));
        return snapshot.sections.filter(section => !selected.has(section.id));
    }

    add.addEventListener('click', () => {
        pickMenuSections({
            panel, signal, store, snapshot, form, sections: available(),
            apply(selected) {
                const items = selected.map(section => ({id: section.id, label: ''}));
                remember(items[0], 'add');
                draft.items.push(...items);
                changed(items[0], items.length === 1 ? 'Added a section link.' : 'Added ' + items.length + ' section links.');
            },
        });
    });

    function removeSection(item) {
        remember(item, 'remove');
        for (const link of children(item.id)) delete link.parent;
        if (draft.action === item.id) draft.action = '';
        const index = draft.items.indexOf(item);
        draft.items.splice(index, 1);
        changed(draft.items[index] || draft.items.at(-1), 'Removed the menu link. The block is still on the page.');
    }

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
        stopDrag();
        const main = roots();
        arrange.hidden = main.length < 2 && !main.some(item => children(item.id).length > 1);
        if (arrange.hidden) mode(false);
        const nested = draft.items.filter(item => item.parent);
        const featured = draft.items.find(item => item.id === draft.action);
        const total = main.length + (featured ? 1 : 0);
        find('[data-header-empty]').hidden = !!total;
        find('[data-header-links]').hidden = !total;
        find('[data-header-feature]').hidden = !featured;
        find('[data-menu-help]').hidden = !nested.length;
        find('[data-menu-count]').textContent = total + (total === 1 ? ' main link' : ' main links');
        find('[data-menu-nested]').textContent = nested.length ? nested.length + ' nested' : '';
        const remaining = available().length;
        const capacity = snapshot.sectionLimit - (snapshot.sections.length - remaining);
        add.hidden = !remaining || !capacity;
        find('[data-menu-summary]').textContent = remaining === 1 ? '1 saved section available' : remaining + ' saved sections available';
        const guide = find('[data-menu-guide]');
        guide.hidden = remaining > 0 && capacity > 0;
        if (!guide.hidden && snapshot.sections.length) {
            guide.textContent = !capacity ? 'Remove a section link to add another.' :
                'All saved section links are in this menu. To include another block, give it a section link and save the page.';
        }
        undo.hidden = !history.length;
        const last = history.at(-1)?.operation;
        undo.querySelector('span').textContent = last === 'add' ? 'Undo add' : last === 'remove' ? 'Undo removal' : 'Undo move';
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
            const name = item.id.includes('#') ? page.title + ' · ' + page.path : page.title;
            label.setAttribute('aria-label', 'Menu label for ' + name);
            row.querySelector('bdi').textContent = page.path;
            row.querySelector('[data-menu-tag]').textContent = item === featured ? 'Button'
                : sublinks.length ? sublinks.length + (sublinks.length === 1 ? ' sublink' : ' sublinks') : '';
            if (item.id.includes('#')) {
                const remove = row.querySelector('[data-menu-remove]');
                remove.hidden = false;
                remove.setAttribute('aria-label', 'Remove section link to ' + name);
                remove.addEventListener('click', () => removeSection(item));
                if (!row.querySelector('[data-menu-tag]').textContent) row.querySelector('[data-menu-tag]').textContent = 'Section';
            }
            label.addEventListener('input', () => {
                item.label = label.value.trim();
                destination.textContent = title(item) + ' · ' + page.path;
                refreshNames();
                edit(false, false, path(item));
            });

            const parent = row.querySelector('[data-menu-parent]');
            parent.setAttribute('aria-label', 'Menu position for ' + name);
            parent.parentElement.hidden = true;
            if (!sublinks.length && item !== featured) placement(parent, item, main, options);
            const split = row.querySelector('[data-menu-ungroup]');
            split.hidden = !sublinks.length;
            split.setAttribute('aria-label', 'Ungroup links under ' + name);
            split.addEventListener('click', () => ungroup(item));

            const siblings = item.parent ? children(item.parent) : main;
            if (arranging) {
                row.querySelector('[data-menu-grip]').hidden = item === featured || siblings.length < 2;
                const editLink = row.querySelector('[data-menu-edit]');
                editLink.querySelector('strong').textContent = title(item);
                const group = item.parent ? 'Under ' + title(main.find(link => link.id === item.parent)) : row.querySelector('[data-menu-tag]').textContent;
                editLink.querySelector('small').textContent = page.path + (group ? ' · ' + group : '');
                editLink.setAttribute('aria-label', 'Edit ' + title(item) + ' · ' + page.path + (group ? ' · ' + group : ''));
                if (siblings.length > 1 && item !== featured) {
                    editLink.setAttribute('aria-keyshortcuts', 'ArrowUp ArrowDown Home End');
                }
                editLink.addEventListener('click', () => {
                    mode(false);
                    focusLink(item.id);
                });
                editLink.addEventListener('keydown', event => {
                    if (event.altKey || event.metaKey || event.ctrlKey || event.isComposing) return;
                    const index = siblings.indexOf(item);
                    if (index < 0) return;
                    const moves = {ArrowUp: -1, ArrowDown: 1, Home: -index, End: siblings.length - 1 - index};
                    if (!Object.hasOwn(moves, event.key)) return;
                    const step = moves[event.key];
                    event.preventDefault();
                    if (step) move(item, step);
                });
            }
            for (const button of row.querySelectorAll('[data-direction]')) {
                const step = Number(button.dataset.direction);
                button.disabled = item === featured || !siblings[siblings.indexOf(item) + step];
                button.setAttribute('aria-label', 'Move ' + name + (step < 0 ? ' up' : ' down'));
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

    function install(value, links, state) {
        mode(false);
        draft = value;
        snapshot = state;
        pages = new Map(links);
        for (const section of state.sections) pages.set(section.id, section);
        history.length = 0;
        render();
    }
    return {install, connect};
}

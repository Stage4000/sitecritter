import {selectionOrder} from './builder-canvas-selection-order.js?v=1';
import {selectionPreview} from './builder-canvas-selection-preview.js?v=1';
import {pageBlocks} from './builder-canvas-page-blocks.js?v=1';

export function connectBlockSelection(options) {
    const {dialog, library, signal} = options;
    const template = dialog.querySelector('[data-block-selection]');
    if (!template) return;
    const palette = library.palette;
    const open = template.content.querySelector('[data-select-many]').cloneNode(true);
    palette.querySelector('[data-close-palette]').before(open);
    signal.addEventListener('abort', () => open.remove(), {once: true});
    const copy = template.content.querySelector('[data-copy-page-blocks]')?.cloneNode(true);
    if (copy) {
        dialog.querySelector('#visual-pages .visual-new-actions').append(copy);
        copy.addEventListener('click', event => {
            dialog.querySelector('[data-canvas-add]').click();
            launch(event, copy);
        });
    }
    open.addEventListener('click', event => launch(event, null));
    function launch(event, shortcut) {
        const tray = palette.closest('.visual-library');
        if (!tray || tray.hidden || dialog.querySelector('.block-selection[open]')) return;
        const panel = template.content.querySelector('dialog').cloneNode(true);
        dialog.append(panel);
        const touch = event.detail > 0 && matchMedia('(pointer: coarse)').matches;
        start({...options, panel, open, tray, touch, shortcut});
    }
}

function start({dialog, form, library, read, render, payload, signal, saving, problem, panel, open, tray, touch, shortcut}) {
    const find = selector => panel.querySelector(selector);
    const browser = find('.selection-browser');
    const canvas = find('.selection-canvas');
    const list = find('.selection-list');
    const empty = find('.selection-empty');
    const notice = find('[data-selection-status]');
    const help = find('[data-selection-help]');
    const position = find('#selection-position');
    const add = find('[data-selection-add]');
    const discard = find('[data-selection-discard]');
    const tabs = panel.querySelectorAll('[data-selection-view]');
    const previewTab = find('[data-selection-view=preview]');
    const orderTab = find('[data-selection-view=order]');
    const backButton = find('[data-selection-back]');
    const search = tray.querySelector('[data-palette-search]');
    const field = name => form.elements.namedItem(name)?.value;
    const entries = [];
    const selection = {entries, toggle};
    const lifetime = new AbortController();
    const preview = selectionPreview({panel, render, plan, signal: lifetime.signal, shortcuts, locate});
    const pages = pageBlocks({panel, form, library, entries, toggle, render, shortcuts, signal: lifetime.signal});
    const order = selectionOrder({list, entries, thumbnail: pages?.thumbnail ?? library.thumbnail, move, remove, locate});
    const {labels} = read();
    const capacity = library.blockLimit - labels.length;
    const home = document.createComment('Block library');
    const anchor = library.insertionIndex();
    const identity = () => JSON.stringify([form.dataset.serviceId, form.dataset.pageId, field('access_revision'),
        field('access_visibility'), payload.value, library.insertionIndex()]);
    const original = identity();
    let current = -1;
    let browsing = shortcut ? 'pages' : 'browse';
    let confirming;

    function plan() {
        const {busy, paused} = saving.snapshot();
        if (busy) return {issue: 'A save is in progress. Wait for it to finish.'};
        if (anchor === null || original !== identity() || paused) {
            return {issue: 'The draft changed. Return to Add block and check the page before adding blocks.'};
        }
        const offset = position.selectedIndex;
        const proposed = library.plan(entries, offset);
        if (proposed.issue) return proposed;
        return {blocks: proposed.blocks, offset, length: entries.length, issue: problem(proposed.blocks)};
    }

    function stop(restore = true) {
        if (lifetime.signal.aborted) return;
        confirming?.abort();
        lifetime.abort();
        signal.removeEventListener('abort', stop);
        if (discard.open) discard.close();
        home.replaceWith(tray);
        library.selectStarters(null);
        panel.close();
        panel.remove();
        if (!restore || signal.aborted || tray.hidden) return;
        if (shortcut) {
            library.close();
            dialog.querySelector('[data-canvas-pages]').click();
            shortcut.focus();
        } else open.focus({preventScroll: true});
    }

    function back() {
        if (confirming) {
            confirming.abort();
            confirming = null;
            check();
            return;
        }
        if (panel.dataset.view !== browsing) return view(browsing, true);
        if (entries.length) discard.showModal();
        else stop();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (discard.open) discard.close();
            else back();
        } else if ((event.ctrlKey || event.metaKey) && event.key === 'Enter' && !discard.open) {
            // Skip long result grids without implicitly adding or saving.
            event.preventDefault();
            if (!entries.length) return;
            if (orderTab.getClientRects().length) view('order');
            list.children[current].querySelector('button').focus();
        } else if ((event.ctrlKey || event.metaKey) && ['z', 'y', 's'].includes(event.key.toLowerCase())) {
            if (event.key.toLowerCase() === 's' || (event.target !== search && event.target !== pages?.search)) event.preventDefault();
        }
    }

    function view(next, focus = false) {
        if (confirming || (next === 'preview' && previewTab.disabled)) return;
        if (next === 'browse' || next === 'pages') browsing = next;
        panel.dataset.view = next;
        backButton.title = next === browsing ? (shortcut ? 'Back to Pages' : 'Back to Add block') : 'Back to browsing';
        backButton.setAttribute('aria-label', backButton.title);
        browser.hidden = next !== 'browse';
        canvas.hidden = next !== 'preview';
        pages?.show(next === 'pages');
        for (const tab of tabs) tab.setAttribute('aria-pressed', String(tab.dataset.selectionView === next));
        if (next === 'preview') preview.show(position.selectedIndex + current);
        else preview.stop();
        if (next === 'order') list.children[current]?.scrollIntoView({block: 'nearest'});
        if (focus) {
            if (next === 'browse') search.focus({preventScroll: true});
            else if (next === 'pages') pages.picker.focus();
            else if (next === 'preview') previewTab.focus();
            else orderTab.focus();
        }
    }

    function locate(i) {
        if (!entries[i]) return;
        current = i;
        order.highlight(i);
        if (panel.dataset.view === 'preview') preview.reveal(position.selectedIndex + i);
        else view('preview', true);
        if (list.clientWidth) list.children[i].scrollIntoView({block: 'nearest'});
    }

    function check() {
        const issue = entries.length ? plan().issue : '';
        position.disabled = !!confirming || !labels.length;
        add.disabled = !!confirming || !entries.length || !!issue;
        previewTab.disabled = add.disabled;
        help.toggleAttribute('data-issue', !!issue);
        help.textContent = issue || (confirming ? 'Checking the saved blocks…' : entries.length
            ? 'Adds editable blocks to your draft. Undo removes the group.'
            : 'Your draft stays as it is until you add the blocks.');
        return issue;
    }

    function update(text, focus = false) {
        const count = entries.length;
        const label = count === 1 ? '1 block' : count + ' blocks';
        library.selectStarters(selection);
        pages?.update();
        find('[data-selection-count]').textContent = count;
        find('[data-selection-limit]').textContent = count + ' of ' + capacity + ' selected';
        add.textContent = count ? 'Add ' + label : 'Add blocks';
        list.hidden = !count;
        find('.selection-shortcuts').hidden = !count;
        empty.hidden = !!count;
        order.update(current, focus);
        const issue = check();
        notice.textContent = [text, label + ' selected.', issue].filter(Boolean).join(' ');
        if (!count) {
            if (panel.dataset.view === 'preview') view(browsing, true);
            else if (focus) find('[data-selection-browse]').focus();
        } else if (panel.dataset.view === 'preview') preview.show(position.selectedIndex + current);
    }

    function toggle(entry) {
        if (confirming) return;
        const index = entries.indexOf(entry);
        if (index >= 0) return remove(index, false);
        entries.push(entry);
        current = entries.length - 1;
        update(entry.title + ' selected.');
    }

    function move(from, to) {
        if (confirming || !entries[from] || !entries[to] || from === to) return;
        const [entry] = entries.splice(from, 1);
        entries.splice(to, 0, entry);
        current = to;
        update(entry.title + ' moved to position ' + (to + 1) + '.', true);
    }

    function remove(i, focus = true) {
        if (confirming) return;
        const [entry] = entries.splice(i, 1);
        current = Math.min(i, entries.length - 1);
        update(entry.title + ' removed.', focus);
    }

    find('[data-selection-page]').textContent = field('title') || 'Untitled page';
    position.add(new Option(labels.length ? 'At the beginning' : 'On this empty page'));
    for (const label of labels) position.add(new Option('After ' + label));
    position.selectedIndex = anchor;
    position.disabled = !labels.length;
    position.addEventListener('change', () => {
        check();
        if (panel.dataset.view === 'preview') preview.show(position.selectedIndex + current);
    });
    add.addEventListener('click', async () => {
        if (confirming || !entries.length) return;
        const {blocks, offset, issue} = plan();
        if (issue) {
            check();
            notice.textContent = issue;
            return;
        }
        if (pages?.hasCopies()) {
            const controller = confirming = new AbortController();
            check();
            const error = await pages.verify(controller.signal, blocks);
            if (controller.signal.aborted) return;
            confirming = null;
            const changed = check();
            if (changed || error) {
                help.setAttribute('data-issue', '');
                notice.textContent = help.textContent = changed || error;
                return;
            }
        }
        stop(false);
        library.insert(entries, blocks, offset);
    });
    for (const tab of tabs) tab.addEventListener('click', () => view(tab.dataset.selectionView));
    backButton.addEventListener('click', back);
    find('[data-selection-browse]').addEventListener('click', () => view(browsing, true));
    find('[data-selection-keep]').addEventListener('click', () => discard.close());
    find('[data-selection-leave]').addEventListener('click', stop);
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); back(); });
    signal.addEventListener('abort', stop, {once: true});
    library.palette.addEventListener('builder:palette-closed', stop, {signal: lifetime.signal});
    const state = new MutationObserver(check);
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    const layout = new ResizeObserver(() => {
        // On wide screens the order list sits beside the browser at all times.
        if (panel.dataset.view === 'order' && !orderTab.getClientRects().length) {
            view(browsing, document.activeElement === document.body);
        }
    });
    layout.observe(panel);
    lifetime.signal.addEventListener('abort', () => {
        state.disconnect();
        layout.disconnect();
    }, {once: true});

    // Move the existing picker, including its searches, filters and paging.
    // The page form keeps ownership of the draft and of its undo history.
    tray.replaceWith(home);
    browser.append(tray);
    panel.showModal();
    update('');
    if (shortcut) return view('pages', true);
    // A tap should reveal the library without opening the phone keyboard.
    (touch ? find('[data-selection-view=browse]') : search).focus();
}

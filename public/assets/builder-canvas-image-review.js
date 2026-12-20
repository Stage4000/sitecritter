import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {loadBlockFrame} from './builder-canvas-block-preview.js?v=2';
import {imagePlacements, imageProposal, descriptionError, renderedDescriptions} from './builder-canvas-image-placements.js?v=1';

const count = (n, label) => n + ' ' + label + (n === 1 ? '' : 's');

export function connectImageReview(tools, {sameOriginImage, showPhoto, publish}) {
    const {dialog, form, payload, signal, recovery} = tools;
    const template = dialog.querySelector('[data-image-review]');
    const settings = dialog.querySelector('[data-images-open]');
    const review = dialog.querySelector('[data-release-images]');
    const shortcut = dialog.querySelector('[data-images-inspector]');
    const access = form.elements.namedItem('access_visibility');
    const rows = () => access?.value === 'members' || !tools.read().blocks.length
        ? [] : imagePlacements(JSON.parse(payload.value), recovery.names);

    function open(event) {
        const opener = event.currentTarget;
        if (opener.hidden || dialog.querySelector('.image-review[open]')) return;
        tools.prepare();
        const images = rows();
        if (!images.length) return;
        const panel = template.content.firstElementChild.cloneNode(true);
        dialog.append(panel);
        const selected = opener === shortcut ? tools.read().index : -1;
        const tile = dialog.querySelector('[data-visual-photo][aria-pressed=true]');
        const item = dialog.querySelector('.visual-fields [data-editor-entry]:not([hidden])');
        const initial = images.find(row => row.index === selected &&
            (row.gallery === undefined || String(row.gallery) === tile?.dataset.visualPhoto) &&
            (row.entry === undefined || String(row.entry) === item?.dataset.editorEntry))
            ?? images.find(row => row.index === selected);
        openImages(tools, {panel, images, initial, opener, sameOriginImage,
            show(row) {
                if (opener === review) review.closest('dialog').close();
                showPhoto(row);
            },
            apply(blocks, index) {
                if (opener === review) review.closest('dialog').close();
                tools.apply(blocks, index);
                if (opener === review) publish();
            },
        });
    }

    function availability() {
        settings.hidden = !rows().length;
        if (access?.value === 'members') shortcut.hidden = true;
    }
    const drawer = new MutationObserver(availability);
    drawer.observe(settings.closest('[data-visual-page]'), {attributeFilter: ['hidden']});
    signal.addEventListener('abort', () => drawer.disconnect(), {once: true});
    for (const trigger of [settings, shortcut, review]) trigger.addEventListener('click', open, {signal});
    access?.addEventListener('change', availability, {signal});
    return {
        sync(index, block, fields) {
            shortcut.hidden = !block || block.draft || access?.value === 'members' || !fields.querySelector('.studio-photo')
                || (['cards', 'testimonials'].includes(block.kind) && !rows().some(row => row.index === index));
        },
        summarize() {
            const total = rows().length;
            review.hidden = !total;
            review.querySelector('small').textContent = count(total, 'image');
        },
    };
}

function openImages({form, payload, saving, render, signal, recovery}, options) {
    const {panel, images, opener, sameOriginImage, show, apply} = options;
    const find = key => panel.querySelector('[data-images-' + key + ']');
    const search = find('search');
    const filter = find('filter');
    const list = find('list');
    const input = find('text');
    const save = find('apply');
    const viewport = find('frame');
    const blocked = orderGuard({form, payload, saving}, 'Page images');
    const original = payload.value;
    const edits = new Map();
    const tiles = new Map();
    const observer = new MutationObserver(update);
    let matches = [];
    let current;
    let copied;
    let controller;
    let failure = '';
    const text = row => edits.get(row) ?? row.original;
    function status(row) {
        if (edits.has(row)) return edits.get(row) ? 'Edited description' : 'Decorative';
        if (!row.original) return 'Empty alt text';
        return row.text === undefined ? 'From library' : 'Described';
    }

    function close() {
        signal.removeEventListener('abort', close);
        observer.disconnect();
        controller?.abort();
        panel.close();
        panel.remove();
        if (!signal.aborted && opener.isConnected) opener.focus({preventScroll: true});
    }

    // Only the same site and the built-in library can supply thumbnails.
    // In particular, never fetch a pasted external URL to make a contact sheet.
    function photo(node, row) {
        const src = sameOriginImage(row.path);
        if (!src) {
            node.textContent = /^https?:/i.test(row.path) ? 'External image hidden' : 'No preview';
            return;
        }
        const image = document.createElement('img');
        image.alt = '';
        image.loading = 'lazy';
        image.addEventListener('error', () => {
            if (node.contains(image)) node.textContent = 'Image unavailable';
        }, {once: true});
        image.src = src;
        node.replaceChildren(image);
    }

    function tile(row) {
        const button = document.createElement('button');
        button.type = 'button';
        const picture = document.createElement('span');
        picture.className = 'image-swatch';
        photo(picture, row);
        const location = document.createElement('small');
        location.textContent = row.source;
        const title = document.createElement('strong');
        title.textContent = row.name;
        const label = document.createElement('span');
        label.className = 'image-badge';
        button.append(picture, location, title, label);
        button.addEventListener('click', () => {
            choose(row);
            panel.dataset.editing = '';
            input.focus({preventScroll: true});
            input.scrollIntoView({block: 'nearest'});
        });
        tiles.set(row, button);
        return button;
    }

    function paint(row) {
        const button = tiles.get(row);
        button.toggleAttribute('data-edited', edits.has(row));
        button.lastElementChild.textContent = edits.has(row) ? 'Edited' : status(row);
        if (text(row)) button.setAttribute('aria-description', text(row));
        else button.removeAttribute('aria-description');
    }

    function choose(row) {
        current = row;
        find('detail').hidden = !row;
        if (row) {
            const index = matches.indexOf(row);
            find('index').textContent = 'Image ' + (index + 1) + ' of ' + matches.length;
            find('prev').disabled = index === 0;
            find('next').disabled = index === matches.length - 1;
            find('source').textContent = row.source;
            find('name').textContent = row.name;
            find('caption').textContent = row.caption || '';
            input.maxLength = row.limit;
            input.value = text(row);
            photo(find('photo'), row);
        } else delete panel.dataset.editing;
        for (const item of matches) {
            const button = tiles.get(item);
            button.setAttribute('aria-pressed', String(item === row));
            button.tabIndex = item === row ? 0 : -1;
        }
        update();
    }

    function refresh() {
        const term = search.value.toLowerCase().trim();
        matches = images.filter(row => {
            if (filter.value === 'empty' && text(row)) return false;
            if (filter.value === 'reused' && row.uses < 2) return false;
            if (filter.value === 'changed' && !edits.has(row)) return false;
            return [row.source, row.name, row.caption, row.original, text(row)].some(s => s?.toLowerCase().includes(term));
        });
        list.replaceChildren(...matches.map(row => tiles.get(row)));
        find('clear').hidden = Boolean(matches.length);
        find('count').textContent = matches.length
            ? count(matches.length, 'image') + ' · In page order' : 'No matching images';
        choose(matches.includes(current) ? current : matches[0]);
        list.scrollTop = 0;
    }

    // Propagation is opt-in and restricted to identical uses. Never override
    // an intentional difference, even if both placements point to one file.
    function matching() {
        const value = edits.get(current);
        if (!value || descriptionError(current, value)) return [];
        return images.filter(row => row.path === current.path && row.original === current.original &&
            row.text === current.text && !edits.has(row) && !descriptionError(row, value));
    }

    function update() {
        const issue = blocked();
        const changed = edits.size;
        const invalid = [...edits].find(([row, value]) => descriptionError(row, value));
        const checking = Boolean(controller);
        const problem = issue || (invalid ? 'Check the description in ' + invalid[0].source + '.' : failure);
        find('fix').hidden = !invalid || Boolean(issue);
        const label = changed ? 'Discard image changes' : 'Close image review';
        find('close').title = label;
        find('close').setAttribute('aria-label', label);
        save.disabled = !changed || checking || Boolean(problem);
        save.textContent = changed ? 'Apply ' + changed : 'Apply';
        save.setAttribute('aria-label', 'Apply ' + count(changed, 'change'));
        find('retry').hidden = Boolean(issue) || checking || (!failure && tiles.size > 0);
        find('undo').hidden = !copied;
        find('notice').textContent = problem || (checking ? 'Checking the preview…' : changed
            ? count(changed, 'change') + ' · Apply to this draft only'
            : 'Check what screen readers will read in each block.');
        if (!current) return;
        const error = descriptionError(current, text(current));
        input.setAttribute('aria-invalid', String(Boolean(error)));
        find('error').textContent = error;
        find('length').textContent = input.value.length + ' / ' + current.limit;
        find('status').textContent = status(current);
        find('reset').hidden = !edits.has(current);
        const before = find('before');
        before.hidden = !edits.has(current);
        before.querySelector('p').textContent = current.original || 'Empty alt text';
        find('decorative').hidden = !text(current) && (edits.has(current) || current.text === '');
        find('content').hidden = Boolean(changed);
        find('content').disabled = Boolean(issue);
        const others = matching().length;
        find('copy').hidden = find('copy-help').hidden = !others;
        find('copy').textContent = 'Copy to ' + count(others, 'matching use');
    }

    function change(value, explicit = false) {
        failure = '';
        if (!explicit && value === current.original) edits.delete(current);
        else edits.set(current, value);
        if (copied?.includes(current)) {
            copied = copied.filter(row => row !== current);
            if (!copied.length) copied = null;
        }
        paint(current);
        update();
    }

    // Check the real renderer on entry and before applying. Edits between
    // those checks stay local, including searches, typing and batch copies.
    async function check() {
        if (controller || blocked()) return update();
        if ([...edits].some(([row, value]) => descriptionError(row, value))) return;
        const checking = new Map(edits);
        const blocks = imageProposal(original, checking);
        const applying = Boolean(checking.size);
        failure = applying ? recovery.problem(blocks) : '';
        if (failure) return update();
        controller = new AbortController();
        const request = controller;
        const timeout = setTimeout(() => request.abort(), 15000);
        find('undo').disabled = true;
        const body = panel.querySelector('.image-review-body');
        body.inert = true;
        update();
        try {
            const result = await loadBlockFrame({
                render, signal: request.signal, viewport, blocks: JSON.stringify(blocks), title: 'Check page images',
                inspect: doc => renderedDescriptions(doc, images, checking),
            }).catch(() => ({issue: 'Couldn’t check the preview. Your draft is unchanged.'}));
            if (!panel.open || blocked() || checking.size !== edits.size ||
                [...checking].some(([row, value]) => edits.get(row) !== value)) return;
            if (request.signal.aborted) failure = 'The preview took too long. Try again.';
            else if (result.issue) failure = result.issue;
            else if (!result.details) failure = 'The preview images didn’t match this page. Check the blocks or try again.';
            else if (applying) {
                failure = recovery.problem(blocks);
                if (failure) return;
                const focus = edits.has(current) ? current : edits.keys().next().value;
                close();
                apply(blocks, focus.index);
            } else {
                const uses = new Map();
                for (const row of images) uses.set(row.path, (uses.get(row.path) || 0) + 1);
                for (const row of images) {
                    row.original = result.details.get(row);
                    row.uses = uses.get(row.path);
                    tile(row);
                    paint(row);
                }
                filter.disabled = search.disabled = false;
                current = options.initial;
                refresh();
                if (options.initial) {
                    panel.dataset.editing = '';
                    tiles.get(current).scrollIntoView({block: 'nearest'});
                }
            }
        } finally {
            clearTimeout(timeout);
            viewport.replaceChildren();
            controller = null;
            body.inert = false;
            find('undo').disabled = false;
            if (panel.open) {
                update();
                if (!applying && !failure && !blocked()) (options.initial ? input : search).focus();
                if (!find('retry').hidden) find('retry').focus();
            }
        }
    }

    function step(offset) {
        const next = matches[matches.indexOf(current) + offset];
        if (!next) return;
        choose(next);
        tiles.get(current).scrollIntoView({block: 'nearest'});
        const button = find(offset === 1 ? 'next' : 'prev');
        if (button.disabled) find(offset === 1 ? 'prev' : 'next').focus();
    }

    search.addEventListener('input', refresh);
    filter.addEventListener('change', refresh);
    find('clear').addEventListener('click', () => {
        search.value = '';
        filter.value = 'all';
        refresh();
        search.focus();
    });
    search.addEventListener('keydown', event => {
        if (!event.isComposing && ['Enter', 'ArrowDown'].includes(event.key)) {
            event.preventDefault();
            (list.firstElementChild || find('clear')).focus();
        }
    });
    list.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const index = Array.from(list.children).indexOf(event.target);
        const columns = getComputedStyle(list).gridTemplateColumns.split(' ').length;
        const next = {ArrowDown: index + columns, ArrowUp: index - columns, ArrowLeft: index - 1,
            ArrowRight: index + 1, Home: 0, End: matches.length - 1}[event.key];
        if (typeof next !== 'number') return;
        event.preventDefault();
        list.children[next]?.focus();
    });
    input.addEventListener('input', () => change(input.value.trim()));
    find('reset').addEventListener('click', () => {
        input.value = current.original;
        change(current.original);
        input.focus();
    });
    find('decorative').addEventListener('click', () => {
        input.value = '';
        change('', current.text !== '');
        input.focus();
    });
    find('copy').addEventListener('click', () => {
        copied = matching();
        for (const row of copied) {
            edits.set(row, edits.get(current));
            paint(row);
        }
        update();
        find('undo').focus();
    });
    find('undo').addEventListener('click', () => {
        if (!copied) return;
        for (const row of copied) {
            edits.delete(row);
            paint(row);
        }
        copied = null;
        failure = '';
        refresh();
        if (current) input.focus();
        else search.focus();
    });
    find('prev').addEventListener('click', () => step(-1));
    find('next').addEventListener('click', () => step(1));
    find('back').addEventListener('click', () => {
        delete panel.dataset.editing;
        refresh();
        if (current) tiles.get(current).focus();
        else search.focus();
    });
    find('content').addEventListener('click', () => {
        if (!current || blocked() || edits.size) return;
        close();
        show(current);
    });
    find('fix').addEventListener('click', () => {
        const row = [...edits.keys()].find(item => descriptionError(item, text(item)));
        if (!row) return;
        filter.value = 'all';
        search.value = '';
        refresh();
        tiles.get(row).click();
    });
    find('close').addEventListener('click', close);
    find('retry').addEventListener('click', check);
    save.addEventListener('click', check);
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
    });
    signal.addEventListener('abort', close, {once: true});
    observer.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    find('title').textContent = form.elements.namedItem('title').value || 'Untitled page';
    panel.showModal();
    check();
}

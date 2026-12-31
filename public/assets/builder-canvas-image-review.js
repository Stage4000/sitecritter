import {canMakeCopy, openWebPhoto} from './builder-canvas-web-photo.js?v=1';
import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-contact-checked-20261231';
import {photoPicker} from './builder-canvas-photo-picker.js?v=photo-contact-checked-20261231';
import {photoReuse} from './builder-canvas-photo-reuse.js?v=photo-contact-checked-20261231';
import {previewPhotos} from './builder-canvas-photo-preview.js?v=photo-contact-checked-20261231';
import {focusControl} from './builder-canvas-photos.js?v=7';
import {compareCrops} from './builder-canvas-framing.js?v=photo-contact-checked-20261231';
import {
    imagePlacements, imageProposal, imageFocus, galleryCaption, descriptionError, renderedDescriptions,
} from './builder-canvas-image-placements.js?v=2';

const count = (n, label) => n + ' ' + label + (n === 1 ? '' : 's');

export function connectImageReview(tools, {sameOriginImage, showPhoto, publish, hasUploads, rememberUpload}) {
    const {dialog, form, payload, signal, recovery} = tools;
    const template = dialog.querySelector('[data-image-review]');
    const stage = dialog.querySelector('[data-images-stage]');
    const settings = dialog.querySelector('[data-images-open]');
    const review = dialog.querySelector('[data-release-images]');
    const shortcut = dialog.querySelector('[data-images-inspector]');
    const access = form.elements.namedItem('access_visibility');
    const rows = () => access?.value === 'members' || !tools.read().blocks.length
        ? [] : imagePlacements(JSON.parse(payload.value), recovery.names);

    function open(event) {
        showReview(event.currentTarget);
    }

    function showReview(opener, location = null) {
        if (opener.hidden || dialog.querySelector('.image-review[open]')) return;
        tools.prepare();
        const images = rows();
        if (!images.length) return;
        // Count only rendered images in this exact block. Incomplete cards
        // and blank gallery slots may have gaps in their source indexes.
        const target = location && images.filter(row => row.index === location.block)[location.number - 1];
        if (location && !target) return;
        const panel = template.content.firstElementChild.cloneNode(true);
        dialog.append(panel);
        const selected = opener === shortcut ? tools.read().index : -1;
        const tile = dialog.querySelector('[data-visual-photo][aria-pressed=true]');
        const item = dialog.querySelector('.visual-fields [data-editor-entry]:not([hidden])');
        const initial = target ?? images.find(row => row.index === selected &&
            (row.gallery === undefined || String(row.gallery) === tile?.dataset.visualPhoto) &&
            (row.entry === undefined || String(row.entry) === item?.dataset.editorEntry))
            ?? images.find(row => row.index === selected);
        openImages(tools, {panel, images, initial, opener, sameOriginImage, hasUploads, rememberUpload,
            show(row) {
                if (opener === review) review.closest('dialog').close();
                showPhoto(row);
            },
            apply(blocks, focus) {
                if (opener === review) review.closest('dialog').close();
                tools.apply(blocks, focus.index);
                if (opener === review) publish();
                else if (focus.entry !== undefined || focus.gallery !== undefined) showPhoto(focus);
            },
        });
    }

    let snapshot;
    function availability() {
        const key = access?.value === 'members' ? null : payload.value;
        if (snapshot === key) return;
        snapshot = key;
        if (access?.value === 'members') shortcut.hidden = true;
        const entries = rows();
        settings.hidden = stage.hidden = !entries.length;
        stage.querySelector('[data-photo-total]').textContent = entries.length;
        stage.setAttribute('aria-label', 'Photos · ' + count(entries.length, 'image') + ' on this page');
        const paths = [];
        for (const row of entries) {
            const path = sameOriginImage(row.path);
            if (path && !paths.includes(path)) paths.push(path);
            if (paths.length === 2) break;
        }
        const photos = stage.querySelector('.stage-photos');
        photos.hidden = !paths.length;
        if (paths.length === photos.childElementCount &&
            paths.every((path, i) => photos.children[i].getAttribute('src') === path)) return;
        photos.replaceChildren(...paths.map(path => {
            const image = new Image();
            image.alt = '';
            image.onerror = () => { image.hidden = true; };
            image.src = path;
            return image;
        }));
    }
    const drawer = new MutationObserver(availability);
    drawer.observe(settings.closest('[data-visual-page]'), {attributeFilter: ['hidden']});
    signal.addEventListener('abort', () => drawer.disconnect(), {once: true});
    for (const trigger of [settings, shortcut, review, stage]) trigger.addEventListener('click', open, {signal});
    access?.addEventListener('change', availability, {signal});
    return {
        openLocation(location) {
            showReview(stage, location);
        },
        sync(index, block, fields) {
            availability();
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

function openImages({dialog, form, payload, saving, render, signal, recovery}, options) {
    const {panel, images, opener, sameOriginImage, show, apply} = options;
    const find = key => panel.querySelector('[data-images-' + key + ']');
    const search = find('search');
    const filter = find('filter');
    const list = find('list');
    const input = find('text');
    const caption = find('caption');
    const save = find('apply');
    const viewport = find('frame');
    const leave = find('leave');
    const blocked = orderGuard({form, payload, saving}, 'Page images');
    const original = payload.value;
    const edits = new Map();
    const lifetime = new AbortController();
    const tiles = new Map();
    const observer = new MutationObserver(update);
    let matches = [];
    let current;
    let copied;
    let controller;
    let failure = '';
    const replacement = row => edits.get(row)?.photo;
    const pathOf = row => replacement(row)?.path ?? row.path;
    const baseline = row => replacement(row)?.description ?? row.original;
    const text = row => edits.get(row)?.alt ?? baseline(row);
    const editedText = row => edits.get(row)?.alt !== undefined;
    const captionError = row => descriptionError(row, edits.get(row)?.caption, 'caption');
    const invalidRow = () => [...edits.keys()].find(row => captionError(row) || descriptionError(row, text(row)));
    const available = () => matches.filter(row => !edits.has(row));
    const ready = () => panel.open && !controller && !blocked();

    // Replace the record on every edit. A pending render can reject a stale
    // record by identity, and one placement always counts as one change.
    function setField(row, key, value) {
        const next = {...edits.get(row)};
        if (value === undefined) delete next[key];
        else next[key] = value;
        if (Object.keys(next).length) edits.set(row, next);
        else edits.delete(row);
        failure = '';
        paint(row);
    }

    function countUses() {
        const uses = new Map();
        for (const row of images) uses.set(pathOf(row), (uses.get(pathOf(row)) || 0) + 1);
        for (const row of images) row.uses = uses.get(pathOf(row));
    }

    function status(row) {
        if (editedText(row)) return text(row) ? 'Edited description' : 'Decorative';
        if (replacement(row)) return text(row) ? 'New description' : 'Empty alt text';
        if (!row.original) return 'Empty alt text';
        return row.text === undefined ? 'From library' : 'Described';
    }

    function close() {
        signal.removeEventListener('abort', close);
        observer.disconnect();
        lifetime.abort();
        controller?.abort();
        leave.close();
        panel.close();
        panel.remove();
        if (!signal.aborted && opener.isConnected) opener.focus({preventScroll: true});
    }

    function requestClose() {
        if (!edits.size) return close();
        if (leave.open) return;
        // A late preview must never apply behind the owner's decision.
        controller?.abort(leave);
        find('leave-title').textContent = 'Discard ' + count(edits.size, 'image change') + '?';
        leave.showModal();
    }

    // Only the same site and the built-in library can supply thumbnails.
    // In particular, never fetch a pasted external URL to make a contact sheet.
    function photo(node, row, path = pathOf(row)) {
        const src = sameOriginImage(path);
        if (!src) {
            node.textContent = /^https?:/i.test(path) ? 'External image hidden' : 'No preview';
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

    function focusDetail() {
        // On small screens start with the picture in view and the keyboard closed.
        if (find('back').getClientRects().length) {
            find('detail').scrollTop = 0;
            find('replace').focus({preventScroll: true});
        } else {
            input.focus({preventScroll: true});
            input.scrollIntoView({block: 'nearest'});
        }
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
            focusDetail();
        });
        tiles.set(row, button);
        return button;
    }

    function paint(row) {
        const button = tiles.get(row);
        const focus = imageFocus(row, edits.get(row));
        const image = button.querySelector('img');
        if (image) image.style.objectPosition = focus ? focus[0] + '% ' + focus[1] + '%' : '';
        button.toggleAttribute('data-edited', edits.has(row));
        button.lastElementChild.textContent = replacement(row) ? 'New photo' : edits.has(row) ? 'Edited' : status(row);
        if (text(row)) button.setAttribute('aria-description', text(row));
        else button.removeAttribute('aria-description');
    }

    function changeFocus(row, point) {
        if (current !== row || !ready()) return;
        const initial = replacement(row) ? null : row.focus ?? null;
        setField(row, 'focus', String(point) === String(initial) ? undefined : point);
        update();
    }

    function focusSettings(row) {
        const host = find('focus');
        const src = sameOriginImage(pathOf(row));
        host.replaceChildren();
        find('framing').hidden = !src;
        if (!src) return;
        host.append(focusControl(src, imageFocus(row, edits.get(row)), point => changeFocus(row, point)));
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
            const replaced = Boolean(replacement(row));
            const gallery = row.gallery !== undefined;
            find('section').textContent = gallery ? '' : row.caption || '';
            find('gallery').hidden = !gallery;
            caption.value = gallery ? galleryCaption(row, edits.get(row)) : '';
            panel.querySelector('.photo-adjustments').hidden = !replaced;
            find('web').hidden = replaced || !sameOriginImage(row.path) || !canMakeCopy(row.path, form.dataset.serviceId);
            find('note').textContent = replacement(row)?.smaller
                ? 'Smaller copy in Media. Check the framing before applying.' : gallery
                ? 'Previous caption and crop cleared.' : 'Check the new description.';
            input.maxLength = row.limit;
            input.value = text(row);
            photo(find('photo'), row);
            focusSettings(row);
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
            if (filter.value === 'starter' && !sameOriginImage(pathOf(row)).startsWith('/assets/builder-demos/')) return false;
            if (filter.value === 'empty' && text(row)) return false;
            if (filter.value === 'reused' && row.uses < 2) return false;
            if (filter.value === 'changed' && !edits.has(row)) return false;
            const label = row.gallery === undefined ? row.caption : galleryCaption(row, edits.get(row));
            return [row.source, row.name, label, baseline(row), text(row)].some(s => s?.toLowerCase().includes(term));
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
        const value = edits.get(current)?.alt;
        if (!value || replacement(current) || descriptionError(current, value)) return [];
        return images.filter(row => row.path === current.path && row.original === current.original &&
            row.text === current.text && !edits.has(row) && !descriptionError(row, value));
    }

    function update() {
        const issue = blocked();
        const changed = edits.size;
        const invalid = invalidRow();
        const checking = Boolean(controller);
        const field = invalid && captionError(invalid) ? 'caption' : 'description';
        const problem = issue || (invalid ? 'Check the ' + field + ' in ' + invalid.source + '.' : failure);
        find('fix').hidden = !invalid || Boolean(issue);
        const label = changed ? 'Discard image changes' : 'Close image review';
        find('close').title = label;
        find('close').setAttribute('aria-label', label);
        const locked = checking || Boolean(issue) || !current;
        find('batch').hidden = tiles.size > 0 && available().length < 2;
        find('batch').disabled = find('replace').disabled = find('restore').disabled = locked;
        reuse.update();
        find('web').disabled = find('view').disabled = find('framing').disabled = locked || Boolean(invalid);
        save.disabled = !changed || checking || Boolean(problem);
        save.textContent = changed ? 'Apply ' + changed : 'Apply';
        save.setAttribute('aria-label', 'Apply ' + count(changed, 'change'));
        find('retry').hidden = Boolean(issue) || checking || (!failure && tiles.size > 0);
        find('undo').hidden = !copied;
        find('notice').textContent = problem || (checking ? 'Checking the preview…' : changed
            ? count(changed, 'change') + ' · Apply to this draft only'
            : 'Choose a photo to replace it or edit its description.');
        if (!current) return;
        const error = descriptionError(current, text(current));
        const invalidCaption = captionError(current);
        caption.setAttribute('aria-invalid', String(Boolean(invalidCaption)));
        find('caption-error').textContent = invalidCaption;
        input.setAttribute('aria-invalid', String(Boolean(error)));
        find('error').textContent = error;
        find('length').textContent = input.value.length + ' / ' + current.limit;
        find('status').textContent = status(current);
        find('reset').hidden = !editedText(current);
        const before = find('before');
        before.hidden = !editedText(current);
        before.querySelector('p').textContent = baseline(current) || 'Empty alt text';
        find('decorative').hidden = !text(current) && (editedText(current) || replacement(current) || current.text === '');
        find('content').hidden = Boolean(changed);
        find('content').disabled = Boolean(issue);
        const others = matching().length;
        find('copy').hidden = find('copy-help').hidden = !others;
        find('copy').textContent = 'Copy to ' + count(others, 'matching use');
    }

    function keepCopies(keep) {
        if (!copied) return;
        copied = copied.filter(keep);
        if (!copied.length) copied = null;
    }

    function change(value, explicit = false) {
        setField(current, 'alt', !explicit && value === baseline(current) ? undefined : value);
        keepCopies(row => row !== current);
        update();
    }

    // Check the real renderer on entry and before applying. Edits between
    // those checks stay local, including searches, typing and batch copies.
    async function check() {
        if (controller || blocked()) return update();
        if (invalidRow()) return;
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
            if (!panel.open || request.signal.reason === leave || blocked() || checking.size !== edits.size ||
                [...checking].some(([row, value]) => edits.get(row) !== value)) return;
            if (request.signal.aborted) failure = 'The preview took too long. Try again.';
            else if (result.issue) failure = result.issue;
            else if (!result.details) failure = 'The preview images didn’t match this page. Check the blocks or try again.';
            else if (applying) {
                failure = recovery.problem(blocks);
                if (failure) return;
                const focus = edits.has(current) ? current : edits.keys().next().value;
                close();
                apply(blocks, focus);
            } else {
                countUses();
                for (const row of images) {
                    row.original = result.details.get(row);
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
                if (!applying && !failure && !blocked()) {
                    if (options.initial) focusDetail();
                    else search.focus();
                }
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

    function repaint(changed) {
        failure = '';
        countUses();
        for (const row of changed) {
            photo(tiles.get(row).firstElementChild, row);
            paint(row);
        }
        current = changed[0];
        filter.value = 'all';
        search.value = '';
        refresh();
        tiles.get(current).scrollIntoView({block: 'nearest'});
    }

    function replacePhotos(changes) {
        for (const [row, asset] of changes) {
            const prior = replacement(row) ? replacement(row).prior : edits.get(row);
            edits.set(row, {photo: {...asset, prior}});
        }
        keepCopies(row => !changes.has(row));
        repaint([...changes.keys()]);
        if (find('batch').hidden && !panel.hasAttribute('data-editing')) tiles.get(current).focus();
    }
    const picker = photoPicker({
        panel, dialog, form, signal: lifetime.signal, images, sameOriginImage, ready, pathOf,
        current: () => current, hasUploads: options.hasUploads, rememberUpload: options.rememberUpload,
        apply: replacePhotos,
    });
    const reuse = photoReuse({
        panel, images, edits, picker, sameOriginImage, photo, current: () => current, ready, signal: lifetime.signal,
        apply(changes) {
            replacePhotos(changes);
            find('restore').focus();
        },
    });
    find('batch').onclick = () => picker.batch(find('batch'), available());
    find('replace').onclick = () => picker.replace(find('replace'));
    find('restore').onclick = () => {
        if (!ready() || !replacement(current)) return;
        const {prior} = replacement(current);
        if (prior) edits.set(current, prior);
        else edits.delete(current);
        repaint([current]);
        find('replace').focus();
    };
    find('web').onclick = () => {
        const row = current;
        if (!row || !ready() || invalidRow() || replacement(row) || !sameOriginImage(row.path)) return;
        const uses = [row, ...images.filter(other =>
            other !== row && other.path === row.path && !replacement(other))];
        const prior = new Map(uses.map(item => [item, edits.get(item)]));
        openWebPhoto({
            panel, form, signal: lifetime.signal, path: row.path, name: row.name, uses: uses.length,
            stale: () => blocked() || (!ready() || current !== row || uses.some(item => edits.get(item) !== prior.get(item))
                ? 'The photo changed. Close and reopen Page images.' : ''),
            apply(asset, all) {
                const path = asset.public_path;
                const selected = all ? uses : [row];
                // The server may reuse an earlier copy. Keep both the current
                // and restorable gallery paths unique, even on a partial edit.
                if (path === row.path || sameOriginImage(path) !== path || !path.endsWith('.jpg')
                    || selected.some(item => item.gallery !== undefined && images.some(other =>
                        other.index === item.index && (other.path === path || pathOf(other) === path)))) {
                    return 'Check Site images. This copy cannot be used here or is already in the gallery.';
                }
                options.rememberUpload(asset);
                for (const item of selected) {
                    const before = prior.get(item);
                    const next = {...before, photo: {path, description: item.original, prior: before, smaller: true}};
                    const point = imageFocus(item, before);
                    if (point) next.focus = point;
                    if (item.gallery !== undefined) next.caption = galleryCaption(item, before);
                    edits.set(item, next);
                }
                keepCopies(item => !selected.includes(item));
                repaint(selected);
            },
        });
    };
    find('framing').onclick = () => {
        const row = current;
        if (!row || !ready() || invalidRow()) return;
        const src = sameOriginImage(pathOf(row));
        if (!src) return;
        const snapshot = () => JSON.stringify(imageProposal(original, edits));
        const blocks = snapshot();
        compareCrops({
            panel, row, src, render, blocks, signal: lifetime.signal,
            initial: imageFocus(row, edits.get(row)),
            inspect: doc => renderedDescriptions(doc, images, edits),
            stale: () => blocked() || (!ready() || row !== current || snapshot() !== blocks
                ? 'The photo changed. Reopen the comparison.' : ''),
            accept(point) {
                changeFocus(row, point);
                focusSettings(row);
            },
        });
    };
    find('view').onclick = () => {
        if (!current || !ready() || invalidRow()) return;
        previewPhotos({
            panel, signal: lifetime.signal, render, original, images, matches, current, edits, blocked,
            done(row) {
                choose(row);
                tiles.get(row).scrollIntoView({block: 'nearest'});
                find('view').focus();
            },
        });
    };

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
    caption.addEventListener('input', () => {
        if (current?.gallery === undefined) return;
        const value = caption.value.trim();
        const previous = replacement(current) ? '' : galleryCaption(current);
        setField(current, 'caption', value === previous ? undefined : value);
        update();
    });
    input.addEventListener('input', () => change(input.value.trim()));
    find('reset').addEventListener('click', () => {
        input.value = baseline(current);
        change(input.value);
        input.focus();
    });
    find('decorative').addEventListener('click', () => {
        input.value = '';
        change('', current.text !== '');
        input.focus();
    });
    find('copy').addEventListener('click', () => {
        copied = matching();
        for (const row of copied) setField(row, 'alt', text(current));
        update();
        find('undo').focus();
    });
    find('undo').addEventListener('click', () => {
        if (!copied) return;
        for (const row of copied) setField(row, 'alt', undefined);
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
        const row = invalidRow();
        if (!row) return;
        filter.value = 'all';
        search.value = '';
        refresh();
        tiles.get(row).click();
        (captionError(row) ? caption : input).focus();
    });
    find('close').addEventListener('click', requestClose);
    find('keep').addEventListener('click', () => leave.close());
    find('discard').addEventListener('click', close);
    find('retry').addEventListener('click', check);
    save.addEventListener('click', check);
    // The Media picker is a sibling dialog. A late save or revision change
    // while it held focus must also disable operations back on this sheet.
    panel.addEventListener('focusin', () => { if (blocked()) update(); });
    panel.addEventListener('cancel', event => {
        event.preventDefault();
        requestClose();
    });
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.defaultPrevented || event.isComposing) return;
        const reviewing = event.target.closest('dialog') === panel;
        if (reviewing && event.key === 'Escape' && edits.size) {
            event.preventDefault();
            requestClose();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            if (!reviewing || save.disabled) return;
            find('notice').textContent = 'Apply these changes first. Then save the page.';
            save.focus();
        }
    });
    window.addEventListener('beforeunload', event => {
        if (!edits.size) return;
        event.preventDefault();
        event.returnValue = '';
    }, {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    observer.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    find('title').textContent = form.elements.namedItem('title').value || 'Untitled page';
    panel.showModal();
    check();
}

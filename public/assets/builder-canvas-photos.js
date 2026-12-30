// The inspector borrows the page form's media model. Selection, drag position
// and picker mode are view state and never go into the block history.
function node(tag, className = '', text = '') {
    const el = document.createElement(tag);
    el.className = className;
    el.textContent = text;
    return el;
}

function button(label, action) {
    const el = node('button', 'studio-button', label);
    el.type = 'button';
    el.addEventListener('click', action);
    return el;
}

// Short screens and large text move scrolling from the fields to the inspector.
// Keep the drag surface inside that viewport so touch users can reach its edges.
function reveal(panel) {
    const fields = panel.closest('.visual-fields, [data-images-detail]');
    if (!fields || !panel.open) return;
    const scroller = getComputedStyle(fields).overflowY === 'visible' ? fields.closest('.visual-inspector') : fields;
    if (!scroller.clientHeight) return;
    if (panel.classList.contains('photo-focus')) {
        const space = scroller.clientHeight - panel.querySelector('summary').offsetHeight - 24;
        panel.style.setProperty('--photo-height', Math.max(64, space) + 'px');
    }
    const box = panel.getBoundingClientRect();
    const viewport = scroller.getBoundingClientRect();
    const top = box.top - viewport.top - 6;
    const bottom = box.bottom - viewport.bottom + 6;
    if (top < 0 || bottom > 0) scroller.scrollTop += Math.min(top, bottom > 0 ? bottom : top);
}

function openImages(picker) {
    picker.open = true;
    picker.querySelector('summary').focus({preventScroll: true});
    reveal(picker);
}

function positionPhoto(image, point) {
    image.style.objectPosition = point ? point[0] + '% ' + point[1] + '%' : '';
}

function linkedImage(path) {
    return /^https?:\/\//i.test(path);
}

export function focusControl(src, focus, change, preview) {
    const panel = node(preview ? 'div' : 'details', 'photo-focus');
    const summary = preview ? node('div', 'framing-original', 'Original photo') : node('summary', '', 'Image focus');
    const coordinates = node('span');
    summary.append(coordinates);
    const surface = node('button', 'photo-surface');
    surface.type = 'button';
    surface.setAttribute('aria-label', 'Set image focus with the arrow keys');
    const image = node('img');
    image.alt = '';
    image.draggable = false;
    const marker = node('span', 'photo-marker');
    const readout = node('span', 'visually-hidden');
    readout.setAttribute('role', 'status');
    const reset = button('Reset focus', () => {
        set(null);
        surface.focus();
    });
    const help = node('p', '', preview
        ? 'Drag or tap to set focus. Use the arrow keys, or hold Shift for smaller steps.'
        : 'Choose the detail to keep in view when the layout crops this photo. Click or use the arrow keys.');
    if (preview) surface.setAttribute('aria-description', help.textContent);
    const clamp = value => Math.min(100, Math.max(0, Math.round(value)));
    let point = focus;
    function paint(position) {
        const [x, y] = position ?? [50, 50];
        preview?.(position);
        marker.style.left = x + '%';
        marker.style.top = y + '%';
        coordinates.textContent = x + '% · ' + y + '%';
    }
    function update() {
        paint(point);
        if (!point) coordinates.textContent = 'Default';
        reset.disabled = !point;
        readout.textContent = point ? 'Focus at ' + point[0] + '% across and ' + point[1] + '% down.' : 'Using layout focus.';
    }
    function set(next) {
        if (String(next) === String(point)) return update();
        point = next;
        update();
        reveal(panel);
        change(next);
    }
    function position(event) {
        const box = image.getBoundingClientRect();
        return [clamp(100 * (event.clientX - box.left) / box.width), clamp(100 * (event.clientY - box.top) / box.height)];
    }
    surface.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0 || !image.naturalWidth) return;
        surface.setPointerCapture(event.pointerId);
        paint(position(event));
    });
    surface.addEventListener('pointermove', event => {
        if (surface.hasPointerCapture(event.pointerId)) paint(position(event));
    });
    surface.addEventListener('pointerup', event => {
        if (surface.hasPointerCapture(event.pointerId)) set(position(event));
    });
    surface.addEventListener('lostpointercapture', update);
    surface.addEventListener('click', event => {
        if (!event.detail) set([50, 50]);
    });
    surface.addEventListener('keydown', event => {
        const step = event.shiftKey ? 1 : 5;
        const [x, y] = point ?? [50, 50];
        const direction = {ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowDown: [0, step], ArrowUp: [0, -step]}[event.key];
        if (!direction || event.altKey || event.metaKey || event.ctrlKey) return;
        event.preventDefault();
        set([clamp(x + direction[0]), clamp(y + direction[1])]);
    });
    image.addEventListener('error', () => {
        surface.hidden = true;
        help.textContent = 'Image unavailable. Check the selected photo.';
    }, {once: true});
    image.addEventListener('load', () => {
        if (panel.contains(document.activeElement)) reveal(panel);
    }, {once: true});
    surface.append(image, marker);
    panel.append(summary, surface, help, reset, readout);
    if (preview) image.src = src;
    else panel.addEventListener('toggle', () => {
        if (panel.open && !image.hasAttribute('src')) image.src = src;
        reveal(panel);
    });
    update();
    return panel;
}

function colorShortcut(itemCommand, thumbnail) {
    const pick = itemCommand('Pick page color from this photo',
        'm12 7 5-5a3.54 3.54 0 0 1 5 5l-5 5M9 5l10 10M10 7 3 14v4l-1 4 4-1h4l7-7', () => {
            pick.dispatchEvent(new CustomEvent('builder:photo-accent', {bubbles: true, detail: thumbnail()}));
        });
    pick.dataset.photoAccent = '';
    pick.setAttribute('aria-haspopup', 'dialog');
    return pick;
}

function singlePhoto(media, {block, sameOriginImage, descriptionInput, removeImage, itemCommand, sync}) {
    const preview = media.querySelector('.studio-images');
    const picker = media.querySelector('.studio-media-controls');
    const change = itemCommand('Choose image', 'M3 5h11m5 4v10H3V5m17-3v6m-3-3h6M3 16l5-5 4 4 2-2 5 5', () => openImages(picker));
    change.className = 'photo-change';
    const message = node('span', 'photo-note');
    const action = node('span', 'photo-source');
    const label = node('span');
    action.append(change.querySelector('svg'), label);
    change.append(message, action);
    const info = node('div', 'photo-info');
    const status = node('span', 'visually-hidden');
    status.setAttribute('role', 'status');
    const description = button('', () => {
        picker.open = true;
        descriptionInput.focus();
        revealDescription();
    });
    const text = node('span');
    description.append(node('span', 'photo-alt', 'ALT'), text);
    const remove = itemCommand('Remove image', 'M3 6h18M6 6l1 15h10l1-15M10 10v7m4-7v7M9 6V3h6v3', () => {
        if (!block.image_url || !removeImage()) return;
        picker.open = false;
        change.focus();
        status.textContent = 'Image removed from this block. Undo to restore it.';
    });
    remove.append(node('span', '', 'Remove'));
    remove.setAttribute('aria-description', 'Remove from this block only. You can undo this change.');
    const color = colorShortcut(itemCommand, () => image);
    color.hidden = true;
    info.append(description, color, remove);
    preview.after(info, status);
    media.classList.add('photo-single');
    let panel;
    let image;
    let previousAlt;
    const entry = media.closest('[data-editor-entry]');

    // Only the selected card or quote needs a result before the owner
    // scrolls. Leave the hidden entries and gallery thumbnails lazy.
    function checkSelection() {
        if (image && !entry?.hidden) image.loading = 'eager';
    }
    entry?.addEventListener('toggle', checkSelection);

    // Opening the picker inserts thumbnails above the original description
    // field. Reveal it again after that layout change, without moving focus.
    function revealDescription() {
        if (document.activeElement === descriptionInput) descriptionInput.scrollIntoView({block: 'nearest'});
    }
    picker.addEventListener('toggle', revealDescription);

    function dimensions() {
        color.hidden = false;
        message.textContent = image.naturalWidth + ' × ' + image.naturalHeight;
    }
    function unavailable() {
        color.hidden = true;
        delete change.dataset.preview;
        message.textContent = 'Image unavailable';
        change.setAttribute('aria-description', message.textContent);
        if (panel?.contains(document.activeElement)) change.focus();
        panel?.remove();
    }
    function detachImage() {
        color.hidden = true;
        image?.removeEventListener('load', dimensions);
        image?.removeEventListener('error', unavailable);
        panel?.remove();
        panel = null;
    }

    function refresh() {
        const alt = block.image_alt?.trim() || '';
        if (alt !== previousAlt) {
            previousAlt = alt;
            const title = alt ? 'Edit image description' : 'Set image description';
            description.title = alt || title;
            description.setAttribute('aria-label', title);
            if (alt) description.setAttribute('aria-description', alt);
            else description.removeAttribute('aria-description');
            text.textContent = alt || 'Set description';
        }
        info.hidden = !block.image_url;

        // The form rebuilds the thumbnail on every source edit, even if the
        // new address also has no local preview. Never reuse the old status.
        if (preview.contains(change)) {
            if (image) positionPhoto(image, block.image_focus);
            return;
        }
        detachImage();
        image = preview.querySelector('img');
        const path = sameOriginImage(block.image_url);
        label.textContent = block.image_url ? 'Replace image' : 'Choose image';
        change.title = label.textContent;
        change.setAttribute('aria-label', label.textContent);
        change.removeAttribute('aria-description');
        delete change.dataset.preview;
        message.textContent = '';
        status.textContent = '';
        preview.append(change);
        if (!path || !image) {
            if (block.image_url) {
                message.textContent = linkedImage(block.image_url)
                    ? 'External image hidden in this preview' : 'Image unavailable';
                change.setAttribute('aria-description', message.textContent);
            }
            return;
        }
        checkSelection();
        if (image.complete && !image.naturalWidth) return unavailable();
        change.dataset.preview = '';
        if (image.complete) dimensions();
        else image.addEventListener('load', dimensions, {once: true});
        image.addEventListener('error', unavailable, {once: true});
        positionPhoto(image, block.image_focus);
        panel = focusControl(path, block.image_focus, point => {
            if (point) block.image_focus = point;
            else delete block.image_focus;
            sync();
        });
        media.append(panel);
    }
    function release() {
        detachImage();
        if (image) positionPhoto(image, null);
        entry?.removeEventListener('toggle', checkSelection);
        picker.removeEventListener('toggle', revealDescription);
        media.classList.remove('photo-single');
        info.remove();
        status.remove();
        change.remove();
    }
    return {refresh, release};
}

function gallery(media, binding) {
    const {block, moveImage, replaceAt, replaceImage, sameOriginImage, field, itemCommand, sync} = binding;
    const lifetime = new AbortController();
    const {signal} = lifetime;
    const native = media.querySelector('.studio-images');
    const picker = media.querySelector('.studio-media-controls');
    const summary = picker.querySelector('summary');
    const panel = node('section', 'photo-gallery');
    panel.setAttribute('aria-label', 'Gallery images');
    const head = node('div', 'photo-heading');
    const count = node('strong');
    const add = button('Add', () => openPicker(null));
    add.append(node('span', '', ' photos'));
    add.setAttribute('aria-label', 'Add photos');
    const replace = button('Replace', () => openPicker(index));
    head.append(count, replace, add);
    const strip = node('div', 'photo-strip');
    const grid = node('div', 'photo-grid');
    grid.setAttribute('role', 'group');
    grid.setAttribute('aria-label', 'Select a gallery image');
    const settings = node('div', 'photo-settings');
    const status = node('span', 'visually-hidden');
    status.setAttribute('role', 'status');
    native.hidden = true;
    const organize = node('button', 'studio-button', 'Arrange & caption');
    organize.type = 'button';
    organize.dataset.galleryOrganize = '';
    organize.setAttribute('aria-haspopup', 'dialog');
    const notice = node('p', 'photo-organize-notice');
    notice.setAttribute('role', 'status');
    strip.append(head, organize, notice, grid);
    panel.append(strip, settings, status);
    native.after(panel);
    const replaceBox = node('div', 'photo-replace');
    const cancel = button('Cancel replacement', () => {
        replaceAt(null);
        focusSelected();
    });
    const address = node('input');
    address.type = 'url';
    address.placeholder = 'https://…';
    address.maxLength = 1000;
    address.setAttribute('aria-label', 'Replacement image URL');
    const error = node('small');
    error.setAttribute('role', 'status');
    const apply = button('Use link', () => {
        let url;
        try { url = new URL(address.value.trim()); } catch { /* handled below */ }
        if (url?.protocol !== 'https:' || url.username || url.password || url.host === location.host) {
            error.textContent = 'Enter an external HTTPS link or choose an uploaded image.';
        } else if (!replaceImage(url.href)) {
            error.textContent = 'This image is already in the gallery.';
        }
    });
    address.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            apply.click();
        }
    });
    address.addEventListener('input', () => { error.textContent = ''; });
    picker.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.isComposing || event.defaultPrevented || replaceBox.hidden) return;
        event.preventDefault();
        cancel.click();
    }, {signal});
    replaceBox.append(node('p', '', 'The new photo starts with its own description and no caption or focus point.'), address, apply, cancel, error);
    replaceBox.hidden = true;
    picker.append(replaceBox);

    let index = 0;
    let previous;
    let buttons = [];
    function focusSelected() {
        const next = buttons[index] ?? summary;
        next.focus();
        next.scrollIntoView({block: 'nearest'});
    }
    function openPicker(position) {
        if (position !== null || picker.hasAttribute('data-replace-photo')) replaceAt(position);
        openImages(picker);
    }
    picker.addEventListener('builder:photo-mode', () => {
        replaceBox.hidden = !picker.hasAttribute('data-replace-photo');
        error.textContent = '';
        address.value = '';
    }, {signal});
    picker.addEventListener('builder:photo-replaced', event => {
        choose(event.detail);
        focusSelected();
        status.textContent = 'Image ' + (index + 1) + ' replaced.';
    }, {signal});

    picker.addEventListener('builder:photos-added', event => {
        choose(event.detail);
        focusSelected();
        status.textContent = 'Gallery updated.';
    }, {signal});

    function move(position) {
        if (position !== null && (position < 0 || position >= buttons.length)) return;
        const from = index;
        index = position ?? Math.max(0, Math.min(index, buttons.length - 2));
        moveImage(from, position);
        focusSelected();
        status.textContent = position === null ? 'Image removed.' : 'Image moved to position ' + (position + 1) + '.';
    }

    function choose(position) {
        index = position;
        buttons.forEach((tile, i) => {
            tile.setAttribute('aria-pressed', String(i === index));
            tile.tabIndex = i === index ? 0 : -1;
        });
        settings.replaceChildren();
        replace.hidden = !buttons.length;
        if (!buttons.length) return;
        const number = index + 1;
        replace.setAttribute('aria-label', 'Replace image ' + number);
        const src = sameOriginImage(block.items[index]);
        const current = block.photo_settings?.[index] ?? {};
        function edit(property, value) {
            const photos = block.photo_settings ?? Array(block.items.length).fill(null);
            const photo = {...photos[position]};
            if (value === null) delete photo[property];
            else photo[property] = value;
            photos[position] = Object.keys(photo).length ? photo : null;
            if (photos.some(Boolean)) block.photo_settings = photos;
            else delete block.photo_settings;
        }

        const tools = node('div', 'photo-actions');
        const earlier = itemCommand('Move image ' + number + ' earlier', 'M20 12H4m7-7-7 7 7 7', () => move(index - 1), !index);
        const later = itemCommand('Move image ' + number + ' later', 'M4 12h16m-7-7 7 7-7 7', () => move(index + 1), number === buttons.length);
        const remove = itemCommand('Remove image ' + number, 'M3 6h18M6 6l1 15h10l1-15M10 10v7m4-7v7M9 6V3h6v3', () => move(null));
        tools.append(node('strong', '', 'Image ' + number), earlier, later, remove);
        const caption = field('Caption', current.caption, value => edit('caption', value || null),
            {max: 180, placeholder: 'Optional text below the photo'});
        caption.dataset.photoCaption = '';
        const alt = field('Image description (alt text)', current.alt, value => edit('alt', value.trim() ? value : null),
            {max: 180, placeholder: 'Describe the image for screen readers'});
        const mode = node('label', 'studio-field');
        const select = node('select');
        select.add(new Option(src ? 'Use library description' : 'No library description', 'library'));
        select.add(new Option('Write a description', 'custom'));
        select.add(new Option('Decorative image', 'decorative'));
        select.value = current.alt === undefined ? 'library' : current.alt ? 'custom' : 'decorative';
        mode.append(node('span', 'studio-label', 'Accessibility'), select);
        alt.hidden = select.value !== 'custom';
        select.addEventListener('change', () => {
            alt.hidden = select.value !== 'custom';
            const input = alt.querySelector('input');
            if (!alt.hidden) input.focus();
            edit('alt', select.value === 'decorative' ? '' : !alt.hidden && input.value.trim() ? input.value : null);
            sync();
        });
        settings.append(tools, caption, mode, alt);
        const thumbnail = buttons[index].querySelector('img');
        if (src && thumbnail) {
            const color = colorShortcut(itemCommand, () => thumbnail);
            color.hidden = !thumbnail.naturalWidth;
            if (!thumbnail.complete) thumbnail.addEventListener('load', () => { color.hidden = false; }, {once: true});
            // Keep the existing keyboard path from the selected tile to Move earlier/later.
            later.after(color);
            settings.append(focusControl(src, current.focus, point => {
                positionPhoto(thumbnail, point);
                edit('focus', point);
                sync();
            }));
        }
    }

    function refresh() {
        if (previous === block.items) return;
        if (previous && block.items.length === previous.length + 1 && previous.every((path, i) => path === block.items[i])) {
            index = previous.length;
        }
        previous = block.items;
        count.textContent = 'Photos · ' + block.items.length + ' / 12';
        add.disabled = block.items.length >= 12;
        organize.hidden = !block.items.length || !panel.closest('[data-gallery-tools]');
        notice.hidden = organize.hidden;
        grid.replaceChildren();
        buttons = block.items.map((path, position) => {
            const src = sameOriginImage(path);
            const tile = node('button', 'photo-tile');
            tile.type = 'button';
            tile.dataset.visualPhoto = String(position);
            const label = 'Image ' + (position + 1);
            tile.setAttribute('aria-label', label);
            tile.title = label;
            const note = node('span', 'photo-missing');
            function unavailable() {
                note.textContent = 'Missing';
                tile.setAttribute('aria-description', 'Image unavailable');
                if (buttons[index] !== tile) return;
                const focus = settings.querySelector('.photo-focus');
                if (focus?.contains(document.activeElement)) tile.focus();
                focus?.remove();
            }
            if (src) {
                const image = node('img');
                image.alt = '';
                image.loading = 'lazy';
                positionPhoto(image, block.photo_settings?.[position]?.focus);
                image.addEventListener('error', () => {
                    image.replaceWith(note);
                    unavailable();
                }, {once: true});
                image.src = src;
                tile.append(image);
            } else {
                if (linkedImage(path)) {
                    note.textContent = 'Linked';
                    tile.setAttribute('aria-description', 'External image hidden in this preview');
                } else unavailable();
                tile.append(note);
            }
            tile.append(node('span', 'photo-number', String(position + 1)));
            const select = () => {
                if (picker.hasAttribute('data-replace-photo')) replaceAt(null);
                if (index !== position) choose(position);
            };
            tile.addEventListener('focus', select);
            tile.addEventListener('click', select);
            tile.addEventListener('keydown', event => {
                if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
                event.preventDefault();
                const to = position + (event.key === 'ArrowLeft' ? -1 : 1);
                if (event.altKey) move(to);
                else buttons[to]?.focus();
            });
            grid.append(tile);
            return tile;
        });
        choose(Math.min(index, Math.max(0, buttons.length - 1)));
    }

    function release() {
        lifetime.abort();
        if (picker.hasAttribute('data-replace-photo')) replaceAt(null);
        replaceBox.remove();
        native.hidden = false;
        panel.remove();
    }
    return {refresh, release};
}

export function connectPhotoTools(dialog, bindings) {
    const fields = dialog.querySelector('.visual-fields');
    const tools = new Map();
    const resize = new ResizeObserver(() => {
        const active = fields.querySelector('.photo-focus[open]:focus-within');
        if (active) reveal(active);
    });
    function sync() {
        for (const [media, row] of tools) {
            if (fields.contains(media)) continue;
            row.release();
            tools.delete(media);
        }
        for (const media of fields.querySelectorAll('.studio-media')) {
            const binding = bindings.get(media);
            if (!binding) continue;
            if (!tools.has(media)) {
                tools.set(media, binding.block.type === 'gallery' ? gallery(media, binding) : singlePhoto(media, binding));
            }
            tools.get(media).refresh();
        }
        if (tools.size) resize.observe(fields.closest('.visual-inspector'));
    }
    function release() {
        resize.disconnect();
        for (const row of tools.values()) row.release();
        tools.clear();
    }
    return {sync, release};
}

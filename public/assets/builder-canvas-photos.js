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

// Keep the editor toolbar in place. A short dock can fit the summary and the
// beginning of a control even when the whole panel would be taller than it.
function reveal(panel) {
    const fields = panel.closest('.visual-fields');
    if (!fields || !panel.open) return;
    const box = panel.getBoundingClientRect();
    const viewport = fields.getBoundingClientRect();
    const top = box.top - viewport.top - 6;
    const bottom = box.bottom - viewport.bottom + 6;
    if (top < 0 || bottom > 0) fields.scrollTop += Math.min(top, bottom > 0 ? bottom : top);
}

function focusControl(src, focus, change) {
    const panel = node('details', 'photo-focus');
    const summary = node('summary', '', 'Image focus');
    const coordinates = node('span');
    summary.append(coordinates);
    const surface = node('button', 'photo-surface');
    surface.type = 'button';
    surface.setAttribute('aria-label', 'Set image focus with the arrow keys');
    const image = node('img');
    image.alt = '';
    image.draggable = false;
    image.loading = 'lazy';
    const marker = node('span', 'photo-marker');
    const readout = node('span', 'visually-hidden');
    readout.setAttribute('role', 'status');
    const reset = button('Reset focus', () => {
        set(null);
        surface.focus();
    });
    const help = node('p', '', 'Choose the detail to keep in view when the layout crops this photo. Click or use the arrow keys.');
    const clamp = value => Math.min(100, Math.max(0, Math.round(value)));
    let point = focus;
    function paint([x, y]) {
        marker.style.left = x + '%';
        marker.style.top = y + '%';
        coordinates.textContent = x + '% · ' + y + '%';
    }
    function update() {
        paint(point ?? [50, 50]);
        if (!point) coordinates.textContent = 'Default';
        reset.disabled = !point;
        readout.textContent = point ? 'Focus at ' + point[0] + '% across and ' + point[1] + '% down.' : 'Using layout focus.';
    }
    function set(next) {
        if (String(next) === String(point)) return update();
        point = next;
        update();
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
    image.addEventListener('load', () => reveal(panel), {once: true});
    surface.append(image, marker);
    panel.append(summary, surface, help, reset, readout);
    panel.addEventListener('toggle', () => {
        if (panel.open && !image.hasAttribute('src')) image.src = src;
        reveal(panel);
    });
    update();
    return panel;
}

function singlePhoto(media, {block, sameOriginImage, sync}) {
    let last;
    let panel;
    function refresh() {
        const path = sameOriginImage(block.image_url);
        if (last === path) return;
        last = path;
        panel?.remove();
        if (!path) return;
        panel = focusControl(path, block.image_focus, point => {
            if (point) block.image_focus = point;
            else delete block.image_focus;
            sync();
        });
        media.append(panel);
    }
    return {refresh, release() { panel?.remove(); }};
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
    const add = button('Add photos', () => openPicker(null));
    head.append(count, add);
    const grid = node('div', 'photo-grid');
    grid.setAttribute('role', 'group');
    grid.setAttribute('aria-label', 'Select a gallery image');
    const settings = node('div', 'photo-settings');
    const status = node('span', 'visually-hidden');
    status.setAttribute('role', 'status');
    native.hidden = true;
    panel.append(head, grid, settings, status);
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
        picker.open = true;
        summary.focus({preventScroll: true});
        reveal(picker);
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
        if (!buttons.length) return;
        const number = index + 1;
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
        const replace = button('Replace', () => openPicker(index));
        replace.setAttribute('aria-label', 'Replace image ' + number);
        tools.append(node('strong', '', 'Image ' + number), earlier, later, replace, remove);
        const caption = field('Caption', current.caption, value => edit('caption', value || null),
            {max: 180, placeholder: 'Optional text below the photo'});
        caption.dataset.photoCaption = '';
        const alt = field('Image description (alt text)', current.alt, value => edit('alt', value.trim() ? value : null),
            {max: 180, placeholder: 'Describe the image for screen readers'});
        const mode = node('label', 'studio-field');
        const select = node('select');
        select.add(new Option('Use library description', 'library'));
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
        if (src) {
            settings.append(focusControl(src, current.focus, point => {
                edit('focus', point);
                sync();
            }));
        }
    }

    function refresh() {
        if (previous === block.items) return;
        previous = block.items;
        count.textContent = 'Photos · ' + block.items.length + ' / 12';
        add.disabled = block.items.length >= 12;
        grid.replaceChildren();
        buttons = block.items.map((path, position) => {
            const src = sameOriginImage(path);
            const tile = node('button', 'photo-tile');
            tile.type = 'button';
            tile.dataset.visualPhoto = String(position);
            const label = 'Image ' + (position + 1);
            tile.setAttribute('aria-label', label);
            tile.title = label;
            const note = node('span', 'photo-missing', 'Linked');
            if (src) {
                const image = node('img');
                image.alt = '';
                image.loading = 'lazy';
                image.addEventListener('error', () => {
                    note.textContent = 'Missing';
                    image.replaceWith(note);
                }, {once: true});
                image.src = src;
                tile.append(image);
            } else tile.append(note);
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
    }
    function release() {
        for (const row of tools.values()) row.release();
        tools.clear();
    }
    return {sync, release};
}

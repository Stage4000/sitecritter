import {photoPalette, toHex} from './builder-photo-palette.js?v=1';

// A failed optional stylesheet must leave the standard editor usable.
let stylesheet;
export function loadPhotoStyles() {
    stylesheet ??= new Promise((resolve, reject) => {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = new URL('./builder-canvas-photo-colors.css?v=2', import.meta.url).href;
        link.onload = () => resolve();
        link.onerror = () => {
            link.remove();
            stylesheet = null;
            reject(new Error('Photo styles unavailable'));
        };
        document.head.append(link);
    });
    return stylesheet;
}

const scopes = {page: 'Page accent', header: 'Header color', footer: 'Footer color', styles: 'Site accent'};

// Inspect only images already present in this editor's active preview. No new
// image requests, including for lazy, external, or broken images.
function photosIn(doc, service, thumbnail) {
    if (!/^[1-9]\d*$/.test(service)) return [];
    const allowed = new RegExp('^/(?:assets/builder-demos|uploads/service-' + service + ')/[a-z0-9_-]+\\.(?:jpe?g|png|gif|webp)$', 'i');
    const photos = new Map();
    const images = Array.from(doc?.querySelectorAll('body > header img, body > main img, body > footer img') || []);
    if (thumbnail) images.unshift(thumbnail);
    for (const image of images) {
        if (!image.complete || !image.naturalWidth || !image.currentSrc || !image.getClientRects().length) continue;
        const url = new URL(image.currentSrc);
        if (url.origin !== location.origin || !allowed.test(url.pathname) || photos.has(url.href)) continue;
        const name = image === thumbnail ? 'Selected photo' : image.alt.trim() || (image.closest('header') ? 'Site logo' : 'Page photo');
        photos.set(url.href, {image, url: url.href, name});
    }
    return [...photos.values()];
}

// Use a bounded snapshot for both the color suggestions and the point picker.
// Freezing the image also keeps the sampled frame stable for animated images.
function snapshot(image) {
    const width = image.naturalWidth || image.width;
    const height = image.naturalHeight || image.height;
    const scale = Math.min(1, 1600 / Math.max(width, height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
    return canvas;
}

function suggestions(canvas) {
    const copy = document.createElement('canvas');
    copy.width = Math.min(96, canvas.width);
    copy.height = Math.min(96, canvas.height);
    const context = copy.getContext('2d');
    context.imageSmoothingEnabled = false;
    context.drawImage(canvas, 0, 0, copy.width, copy.height);
    return photoPalette(context.getImageData(0, 0, copy.width, copy.height).data);
}

async function readPhoto(file) {
    if (!file.size || file.size > 2 * 1024 * 1024) throw new Error('Invalid file size');
    const bytes = new Uint8Array(await file.slice(0, 12).arrayBuffer());
    const signature = String.fromCharCode(...bytes);
    if (!signature.startsWith('\xff\xd8\xff') && !signature.startsWith('\x89PNG\r\n\x1a\n') &&
        !(signature.startsWith('RIFF') && signature.endsWith('WEBP'))) throw new Error('Unsupported image');
    const bitmap = await createImageBitmap(file);
    try {
        return snapshot(bitmap);
    } finally {
        bitmap.close();
    }
}

// Always mix from the sampled pixel, so moving back and forth never accumulates rounding error.
function shadeColor(sample, level) {
    if (!level) return sample;
    const end = level < 0 ? 0 : 255;
    return toHex(sample.slice(1).match(/../g).map(channel => {
        const start = parseInt(channel, 16);
        return Math.round((start * (100 - Math.abs(level)) + end * Math.abs(level)) / 100);
    }));
}

export function openPhotoColors({photo, signal, form, part, previewDocument, foreground, applyColor, current, thumbnail}) {
    const owner = photo.closest('dialog');
    const editor = owner.closest('.visual-editor');
    if (!owner.open || owner.querySelector('dialog[open]')) return;
    const dialog = editor.querySelector('[data-photo-colors]').content.firstElementChild.cloneNode(true);
    const find = selector => dialog.querySelector(selector);
    const canvas = find('.pc-photo canvas');
    const loupe = find('.pc-loupe');
    const lens = loupe.querySelector('canvas').getContext('2d');
    const context = canvas.getContext('2d', {willReadFrequently: true});
    if (!context) throw new Error('Sampling unavailable');
    const source = find('select');
    const previous = find('[data-photo-previous]');
    const next = find('[data-photo-next]');
    const status = find('[data-photo-status]');
    const announce = find('[data-photo-selection]');
    const options = find('.pc-options');
    const point = find('.pc-point');
    const apply = find('[data-photo-use]');
    const shade = find('#photo-shade');
    const restore = find('[data-shade-reset]');
    const file = find('input[type=file]');
    const page = previewDocument();
    const images = photosIn(page, form.dataset.serviceId, thumbnail);
    if (thumbnail && images[0]?.image !== thumbnail) throw new Error('Selected photo unavailable');
    const opening = current();
    if (!window.createImageBitmap) {
        find('.pc-file').hidden = true;
        find('.pc-empty strong').textContent = 'Add a photo to the page to sample its colors.';
    }
    let local;
    let active;
    let sampled;
    let selected;
    let generation = 0;
    let x, y;

    find('[data-photo-scope]').textContent = scopes[part];
    find('[data-photo-before]').textContent = opening;
    dialog.style.setProperty('--pc-before', opening);
    find('[data-photo-effect]').textContent = part === 'page'
        ? form.dataset.siteAccent ? 'Site styles override this page accent until you switch back to page accents.'
            : 'Applies to this page when you save the draft.'
        : part === 'styles' ? 'Save styles to use this accent across your website.'
            : 'Save the ' + part + ' to use this color across your website.';

    function select(value) {
        sampled = value;
        loupe.hidden = point.hidden || !lens;
        apply.disabled = !value;
        find('.pc-shade').hidden = !value;
        for (const button of options.children) button.setAttribute('aria-pressed', String(button.dataset.tone === value));
        shade.min = value === '#000000' ? '0' : '-100';
        shade.max = value === '#ffffff' ? '0' : '100';
        shade.value = '0';
        dialog.style.setProperty('--pc-sampled', value || 'transparent');
        previewShade();
    }

    function previewShade() {
        const level = shade.valueAsNumber;
        const value = sampled && shadeColor(sampled, level);
        selected = value;
        const label = level === 0 ? 'As sampled' : Math.abs(level) + (level < 0 ? '% darker' : '% lighter');
        find('[data-shade-level]').textContent = label;
        shade.setAttribute('aria-valuetext', label);
        restore.disabled = !level;
        const text = value ? value.toUpperCase() : '—';
        find('[data-photo-after]').textContent = text;
        find('.pc-example').hidden = !value;
        dialog.style.setProperty('--pc-after', value || 'transparent');
        if (!value) {
            announce.textContent = '';
            return;
        }
        const {ink, ratio} = foreground(value);
        dialog.style.setProperty('--pc-ink', ink);
        find('[data-photo-ink]').textContent = ink + ' text';
        find('[data-photo-ratio]').textContent = ratio.toFixed(1) + ':1 contrast';
        announce.textContent = text + ' selected. ' + ink + ' text, ' + ratio.toFixed(1) + ':1 contrast.';
    }

    // The parent design controls only receive an edit after Use color.
    shade.addEventListener('input', event => {
        event.stopPropagation();
        previewShade();
    });
    shade.addEventListener('change', event => event.stopPropagation());
    restore.addEventListener('click', () => {
        shade.value = '0';
        shade.focus();
        previewShade();
    });

    function clear(message) {
        generation++;
        active = null;
        point.hidden = true;
        select(null);
        options.replaceChildren();
        canvas.width = 1;
        canvas.height = 1;
        find('.pc-photo').hidden = find('#photo-point-help').hidden = find('.pc-colors').hidden = true;
        find('.pc-empty').hidden = false;
        find('.pc-empty p').textContent = images.length
            ? 'Choose a different photo from the list above.'
            : 'There are no loaded photos to sample from this page.';
        status.textContent = message;
    }

    function currentSource(item) {
        if (!item) return false;
        if (item === local) return true;
        if (!item.image.isConnected || item.image.currentSrc !== item.url) return false;
        return item.image === thumbnail || (page && page === previewDocument() && page.contains(item.image));
    }

    function show(index) {
        clear('');
        const item = images[index];
        source.selectedIndex = index;
        if (!currentSource(item)) return clear('The preview changed. Reopen photo colors to refresh the list.');
        let colors;
        try {
            const shot = item === local ? item.image : snapshot(item.image);
            canvas.width = shot.width;
            canvas.height = shot.height;
            context.drawImage(shot, 0, 0);
            colors = suggestions(canvas);
        } catch {
            clear('This photo cannot be sampled. Try a different one.');
            return;
        }
        active = item;
        x = Math.floor(canvas.width / 2);
        y = Math.floor(canvas.height / 2);
        dialog.style.setProperty('--pc-ratio', String(canvas.width / canvas.height));
        canvas.setAttribute('aria-label', 'Sample a point on ' + item.name);
        find('.pc-photo').hidden = find('#photo-point-help').hidden = find('.pc-colors').hidden = false;
        find('.pc-empty').hidden = true;
        for (const color of colors) {
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.tone = color;
            button.style.setProperty('--tone', color);
            const {ink, ratio} = foreground(color);
            button.style.setProperty('--tone-ink', ink);
            button.textContent = color.toUpperCase();
            button.setAttribute('aria-label', button.textContent + ' · ' + ink + ' text · ' + ratio.toFixed(1) + ':1');
            button.addEventListener('click', () => {
                point.hidden = true;
                status.textContent = '';
                select(color);
            });
            options.append(button);
        }
        if (colors.length) select(colors[0]);
        else status.textContent = 'No solid colors found. Pick an opaque area or choose another photo.';
    }

    function list() {
        source.replaceChildren(...images.map(({name}, i) => new Option((i + 1) + ' · ' + name, String(i))));
        find('.pc-browse').hidden = !images.length;
        previous.hidden = next.hidden = images.length < 2;
    }

    source.addEventListener('change', () => show(source.selectedIndex));
    previous.addEventListener('click', () => show((Math.max(0, source.selectedIndex) - 1 + images.length) % images.length));
    next.addEventListener('click', () => show((source.selectedIndex + 1) % images.length));
    const browse = find('[data-photo-file]');
    browse.addEventListener('click', () => file.click());
    file.addEventListener('change', async () => {
        const input = file.files[0];
        file.value = '';
        if (!input) return;
        clear('Reading photo…');
        const request = generation;
        source.selectedIndex = -1;
        try {
            const image = await readPhoto(input);
            if (request !== generation) return;
            if (local) images.pop();
            local = {image, name: 'Photo from this device'};
            images.push(local);
            list();
            show(images.length - 1);
        } catch {
            if (request === generation) clear('Choose a readable JPG, PNG or WebP image up to 2 MB.');
        }
    });

    function sample(left, top) {
        if (!active) return;
        x = Math.max(0, Math.min(canvas.width - 1, Math.floor(left)));
        y = Math.max(0, Math.min(canvas.height - 1, Math.floor(top)));
        const pixel = context.getImageData(x, y, 1, 1).data;
        if (lens) {
            lens.clearRect(0, 0, 13, 13);
            lens.drawImage(canvas, 6 - x, 6 - y);
            loupe.classList.toggle('pc-left', x >= canvas.width / 2);
            loupe.querySelector('span').textContent = pixel[3] === 255 ? toHex(pixel).toUpperCase() : '—';
        }
        point.hidden = false;
        point.style.left = (x + .5) / canvas.width * 100 + '%';
        point.style.top = (y + .5) / canvas.height * 100 + '%';
        status.textContent = pixel[3] === 255 ? '' : 'This point is transparent. Choose a solid color.';
        select(pixel[3] === 255 ? toHex(pixel) : null);
    }
    function pointer(event) {
        const box = canvas.getBoundingClientRect();
        sample((event.clientX - box.left) * canvas.width / box.width, (event.clientY - box.top) * canvas.height / box.height);
    }
    // A fast drag can start a fling that consumes the next tap, even with
    // touch-action: none. Claim only one-finger movement on the image itself.
    canvas.addEventListener('touchmove', event => {
        if (active && event.touches.length === 1 && event.cancelable) event.preventDefault();
    }, {passive: false});
    canvas.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0) return;
        canvas.setPointerCapture(event.pointerId);
        pointer(event);
    });
    canvas.addEventListener('pointermove', event => {
        if (canvas.hasPointerCapture(event.pointerId)) pointer(event);
    });
    canvas.addEventListener('keydown', event => {
        const directions = {ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0]};
        if (!Object.hasOwn(directions, event.key) || event.metaKey || event.altKey || event.ctrlKey) return;
        event.preventDefault();
        const [dx, dy] = directions[event.key];
        const step = event.shiftKey ? Math.max(1, Math.round((dx ? canvas.width : canvas.height) / 20)) : 1;
        sample(x + step * dx, y + step * dy);
    });

    function close() {
        signal.removeEventListener('abort', close);
        generation++;
        images.length = 0;
        local = active = null;
        dialog.close();
        dialog.remove();
        if (!signal.aborted) photo.focus();
    }
    apply.addEventListener('click', () => {
        if (!selected || !dialog.open || signal.aborted) return;
        if (!currentSource(active) || current() !== opening || !photo.getClientRects().length || photo.matches(':disabled')) {
            clear('The preview or color changed. Reopen photo colors before applying a choice.');
            return;
        }
        close();
        applyColor(selected);
    });
    for (const button of [find('[data-photo-close]'), find('[data-photo-cancel]')]) button.addEventListener('click', close);
    dialog.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
    });
    dialog.addEventListener('cancel', event => { event.preventDefault(); close(); });
    signal.addEventListener('abort', close, {once: true});
    owner.append(dialog);
    dialog.showModal();
    list();
    if (images.length) show(0);
    else clear('');
}

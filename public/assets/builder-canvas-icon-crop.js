// Only the 64px result belongs to the style draft. The original stays
// here until a replacement, save, reload or close disposes of it.
const side = 64;
function supported(bytes) {
    const starts = (...magic) => magic.every((byte, i) => byte === bytes[i]);
    return starts(137, 80, 78, 71, 13, 10, 26, 10) || starts(255, 216, 255)
        || (starts(82, 73, 70, 70) && String.fromCharCode(...bytes.slice(8, 12)) === 'WEBP');
}

export function iconCrop({find, all, choose, signal, active}, {change, loading, reject}) {
    const input = find('[data-icon-file]');
    const region = find('[data-icon-crop]');
    const canvas = region.querySelector('canvas');
    const zoom = find('[data-icon-zoom]');
    const output = document.createElement('canvas');
    output.width = output.height = side;
    let image, drag, generation = 0;
    let x, y, fit;

    function cancel() {
        generation++;
        drag = null;
        input.value = '';
        image?.close();
        image = null;
        region.hidden = true;
    }
    signal.addEventListener('abort', cancel, {once: true});

    function draw() {
        if (!active() || !image) return;
        const size = canvas.width;
        const edge = fit === 'cover' ? Math.min : Math.max;
        const scale = size / edge(image.width, image.height) * Number(zoom.value) / 100;
        const w = image.width * scale, h = image.height * scale;
        function clamp(value, length) {
            const max = Math.abs(length - size) / 2;
            return Math.max(-max, Math.min(max, value));
        }
        x = clamp(x, w);
        y = clamp(y, h);
        const view = canvas.getContext('2d');
        view.imageSmoothingQuality = 'high';
        view.clearRect(0, 0, size, size);
        view.drawImage(image, (size - w) / 2 + x, (size - h) / 2 + y, w, h);
        const result = output.getContext('2d', {willReadFrequently: true});
        result.clearRect(0, 0, side, side);
        result.imageSmoothingQuality = 'high';
        result.drawImage(canvas, 0, 0, side, side);
        const bytes = result.getImageData(0, 0, side, side).data;
        region.querySelector('output').textContent = zoom.value + '%';
        zoom.setAttribute('aria-valuetext', zoom.value + '%');
        if (!bytes.some((value, i) => i % 4 === 3 && value)) {
            reject('This crop is transparent. Move the image or choose another.');
            return;
        }
        change({type: 'picture', value: btoa(String.fromCharCode(...bytes))});
    }

    function reset(mode) {
        fit = mode;
        choose('[data-icon-fit]', 'iconFit', fit);
        zoom.value = '100';
        x = y = 0;
        draw();
    }
    find('[data-icon-browse]').addEventListener('click', () => input.click());
    input.addEventListener('change', async () => {
        const file = input.files[0];
        if (!file) return;
        cancel();
        const ticket = generation;
        const current = () => active() && ticket === generation;
        loading();
        try {
            if (file.size > 5 * 1024 * 1024 || !supported(new Uint8Array(await file.slice(0, 12).arrayBuffer()))) {
                if (current()) reject('Choose a PNG, JPEG or WebP up to 5 MB.');
                return;
            }
            if (!current()) return;
            const bitmap = await createImageBitmap(file);
            if (!current() || bitmap.width * bitmap.height > 24000000) {
                bitmap.close();
                if (current()) reject('Choose a smaller image, up to 24 megapixels.');
                return;
            }
            image = bitmap;
            region.hidden = false;
            reset('cover');
        } catch {
            if (current()) reject('This image could not be opened. Try a different PNG, JPEG or WebP.');
        }
    });
    zoom.addEventListener('input', draw);
    for (const option of all('[data-icon-fit]')) {
        option.addEventListener('click', () => reset(option.dataset.iconFit));
    }
    find('[data-icon-center]').addEventListener('click', () => { x = y = 0; draw(); });
    canvas.addEventListener('keydown', event => {
        const delta = {ArrowUp: [0,-1], ArrowDown: [0,1], ArrowLeft: [-1,0], ArrowRight: [1,0]}[event.key];
        if (!active() || !delta) return;
        event.preventDefault();
        const step = event.shiftKey ? 16 : 2;
        x += delta[0] * step;
        y += delta[1] * step;
        draw();
    });
    canvas.addEventListener('pointerdown', event => {
        if (!active() || !event.isPrimary || event.button !== 0) return;
        canvas.setPointerCapture(event.pointerId);
        drag = {id: event.pointerId, x: event.clientX, y: event.clientY};
    });
    canvas.addEventListener('pointermove', event => {
        if (!active() || event.pointerId !== drag?.id) return;
        const scale = canvas.width / canvas.getBoundingClientRect().width;
        x += (event.clientX - drag.x) * scale;
        y += (event.clientY - drag.y) * scale;
        drag.x = event.clientX;
        drag.y = event.clientY;
        draw();
    });
    canvas.addEventListener('lostpointercapture', () => { drag = null; });
    return {cancel};
}

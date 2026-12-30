// Some protected srcdoc views cannot display a same-site image URL even
// though the editor can display the original. Use the same photo choices
// as the inspector, never an arbitrary URL from the draft. Preserve src,
// alt and object-position for selection, cropping and the saved page.
const fileLimit = 2 * 1024 * 1024;
const previewLimit = 6 * 1024 * 1024;
const types = new Set(['image/webp', 'image/jpeg', 'image/png', 'image/gif']);

async function raster(path, signal, reserve) {
    const response = await fetch(path, {
        mode: 'same-origin', credentials: 'same-origin', redirect: 'error', referrerPolicy: 'no-referrer', signal,
    });
    const type = response.headers.get('Content-Type')?.split(';')[0].trim().toLowerCase();
    if (response.status !== 200 || response.redirected || response.url !== location.origin + path ||
        !types.has(type) || Number(response.headers.get('Content-Length')) > fileLimit || !response.body) {
        await response.body?.cancel();
        return null;
    }

    const reader = response.body.getReader();
    const chunks = [];
    let bytes = 0;
    while (true) {
        const {value, done} = await reader.read();
        if (done) break;
        bytes += value.byteLength;
        if (bytes > fileLimit || !reserve(value.byteLength)) {
            await reader.cancel();
            return null;
        }
        chunks.push(value);
    }
    if (!bytes || signal.aborted) return null;
    return new Promise(resolve => {
        const file = new FileReader();
        file.onload = () => resolve(file.result);
        file.onerror = file.onabort = () => resolve(null);
        file.readAsDataURL(new Blob(chunks, {type}));
    });
}

// One render can be viewed at two widths. Share the bytes only for that
// snapshot. Limit transfers even if every card refers to a different file.
export function previewPhotos(sameOriginImage, signal) {
    const resources = new Map();
    const queue = [];
    let remaining = previewLimit;
    let active = 0;
    function reserve(bytes) {
        if (bytes > remaining) return false;
        remaining -= bytes;
        return true;
    }

    async function next() {
        if (signal.aborted || !queue.length || active >= 2) return;
        const {path, resolve} = queue.shift();
        active++;
        const request = new AbortController();
        const cancel = () => request.abort();
        signal.addEventListener('abort', cancel, {once: true});
        const timeout = setTimeout(cancel, 10000);
        try {
            resolve(remaining ? await raster(path, request.signal, reserve) : null);
        } catch {
            resolve(null);
        } finally {
            clearTimeout(timeout);
            signal.removeEventListener('abort', cancel);
            active--;
            next();
        }
    }

    function read(path) {
        if (!resources.has(path)) {
            resources.set(path, new Promise(resolve => queue.push({path, resolve})));
            next();
        }
        return resources.get(path);
    }

    signal.addEventListener('abort', () => {
        resources.clear();
        for (const task of queue.splice(0)) task.resolve(null);
    }, {once: true});

    return doc => watchPhotos(doc, sameOriginImage, read, signal);
}

function watchPhotos(doc, sameOriginImage, read, signal) {
    const frame = doc.defaultView.frameElement;
    const current = image => !signal.aborted && frame.isConnected && frame.contentDocument === doc && image.isConnected;
    const recovering = new WeakMap();
    function recover(image) {
        if (!recovering.has(image)) recovering.set(image, fill(image));
        return recovering.get(image);
    }

    async function fill(image) {
        if (!current(image) || image.naturalWidth || image.hasAttribute('srcset')) return;
        const url = image.src;
        const path = sameOriginImage(url);
        const data = path && location.origin + path === url ? await read(path) : null;
        if (!current(image) || image.src !== url || image.naturalWidth || image.hasAttribute('srcset')) return;
        if (data) {
            image.srcset = data + ' 1x';
            // The phone and desktop frames select their new sources on
            // independent paint cycles. Until currentSrc changes, decode()
            // can still reject the previous URL. Scriptless frames may not
            // deliver load events, so wait for the actual selected source.
            const deadline = performance.now() + 4000;
            while (current(image) && !image.naturalWidth && image.currentSrc !== data && performance.now() < deadline) {
                await new Promise(resolve => requestAnimationFrame(resolve));
            }
            if (!current(image) || image.src !== url || image.naturalWidth) return;
            try {
                await image.decode();
                return;
            } catch {
                if (!current(image) || image.src !== url || image.naturalWidth) return;
            }
        }
        const hint = doc.createElement('span');
        hint.className = 'canvas-image-note canvas-image-hint';
        hint.textContent = 'Image unavailable in this preview';
        image.after(hint);
        image.addEventListener('load', () => hint.remove(), {once: true});
    }

    // A blocked photo can stay incomplete without dispatching an error. Only
    // ask the browser to decode photos near the visible part of the page.
    const visible = window.IntersectionObserver && new IntersectionObserver(entries => {
        for (const {target, isIntersecting} of entries) {
            if (!isIntersecting) continue;
            visible.unobserve(target);
            if (current(target) && !target.naturalWidth && !recovering.has(target)) {
                target.decode().catch(() => recover(target));
            }
        }
    }, {rootMargin: '160px'});
    function stop() {
        visible?.disconnect();
        signal.removeEventListener('abort', stop);
    }
    signal.addEventListener('abort', stop, {once: true});
    frame.addEventListener('canvas-dispose', stop, {once: true});

    function register(image) {
        if (!image.decode || image.hasAttribute('srcset')) return false;
        if (image.complete) {
            if (!image.naturalWidth) recover(image);
        } else {
            image.addEventListener('error', () => recover(image), {once: true});
            if (image.loading === 'lazy') visible?.observe(image);
            else image.decode().catch(() => recover(image));
        }
        return true;
    }

    // Crop comparisons need actual pixels before calculating the visible area.
    return {register, decode: image => image.decode().catch(() => recover(image))};
}

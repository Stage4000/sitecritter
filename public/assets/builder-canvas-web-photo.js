import {mediaSource} from './builder-canvas-media-source.js?v=1';
import {smallerPhoto, uploadLimit} from './builder-photo-copy.js?v=2';

export function canMakeCopy(path, service) {
    return typeof createImageBitmap === 'function' && typeof HTMLCanvasElement.prototype.toBlob === 'function'
        && typeof ReadableStream === 'function' && /^[1-9]\d*$/.test(service)
        && (/^\/assets\/builder-demos\/[a-z0-9-]+\.webp$/.test(path)
            || (path.startsWith('/uploads/service-' + service + '/')
                && /^\/uploads\/service-\d+\/[a-z0-9_-]+\.(?:jpe?g|webp)$/i.test(path)));
}

// Use decimal KB here and in the release check so owners can compare the two.
const kb = bytes => (bytes / 1000).toFixed(1) + ' KB';

// Read just the selected, already scoped photo. A missing or misleading
// Content-Length must not turn this into an unbounded download.
async function readPhoto(path, signal) {
    const response = await fetch(path, {mode: 'same-origin', credentials: 'same-origin',
        cache: 'no-store', redirect: 'error', signal});
    const type = path.toLowerCase().endsWith('.webp') ? 'image/webp' : 'image/jpeg';
    if (response.status !== 200 || !response.body || response.headers.get('Content-Type')?.split(';')[0] !== type
        || Number(response.headers.get('Content-Length')) > uploadLimit) {
        await response.body?.cancel();
        throw new Error();
    }
    const reader = response.body.getReader();
    const parts = [];
    let length = 0;
    for (;;) {
        const {value, done} = await reader.read();
        if (done) break;
        length += value.byteLength;
        if (length > uploadLimit) {
            await reader.cancel();
            throw new Error();
        }
        parts.push(value);
    }
    return new File(parts, 'photo.' + (type === 'image/webp' ? 'webp' : 'jpg'), {type});
}

export function openWebPhoto({panel, form, path, name, uses, signal, stale, apply}) {
    const media = mediaSource(form);
    if (!media || signal.aborted || !canMakeCopy(path, form.dataset.serviceId)) return;
    const modal = panel.querySelector('[data-images-web-dialog]').content.firstElementChild.cloneNode(true);
    const find = key => modal.querySelector('[data-web-' + key + ']');
    const size = find('size'), save = find('save'), retry = find('retry'), status = find('status');
    const preview = find('preview'), original = find('original'), copy = find('copy'), all = find('all');
    const lifetime = new AbortController();
    const active = lifetime.signal;
    let file, result, originalUrl, copyUrl, pending = false;

    function close() {
        signal.removeEventListener('abort', close);
        lifetime.abort();
        if (originalUrl) URL.revokeObjectURL(originalUrl);
        if (copyUrl) URL.revokeObjectURL(copyUrl);
        modal.close();
        modal.remove();
        if (!signal.aborted) {
            const opener = panel.querySelector('[data-images-web]');
            (opener.hidden ? panel.querySelector('[data-images-restore]') : opener).focus();
        }
    }

    function show(after) {
        original.setAttribute('aria-pressed', String(!after));
        copy.setAttribute('aria-pressed', String(after));
        find('label').textContent = after ? 'JPG copy' : 'Original';
        preview.src = after ? copyUrl : originalUrl;
        preview.hidden = false;
    }

    async function prepare() {
        if (pending || active.aborted) return;
        pending = save.disabled = retry.hidden = copy.disabled = true;
        const requested = size.value;
        if (copyUrl) URL.revokeObjectURL(copyUrl);
        result = copyUrl = null;
        if (originalUrl) show(false);
        find('saving').textContent = find('after').textContent = '';
        status.textContent = 'Preparing a JPG on this device…';
        const request = new AbortController();
        const timer = setTimeout(() => request.abort(), 15000);
        const abort = () => request.abort();
        active.addEventListener('abort', abort, {once: true});
        try {
            file ??= await readPhoto(path, request.signal);
            clearTimeout(timer);
            const prepared = await smallerPhoto(file, Number(requested), active);
            if (active.aborted) return;
            originalUrl ??= URL.createObjectURL(file);
            original.disabled = false;
            find('before').textContent = kb(file.size);
            if (!prepared) {
                show(false);
                status.textContent = size.value === '800' ? 'The original is already smaller. Keep it or choose another photo.'
                    : 'No smaller copy at this size. Try a shorter side or keep the original.';
                return;
            }
            result = prepared;
            const {width, height, originalWidth, originalHeight} = result;
            copyUrl = URL.createObjectURL(result.file);
            copy.disabled = false;
            find('before').textContent += ' · ' + originalWidth + '×' + originalHeight;
            find('after').textContent = kb(result.file.size) + ' · ' + width + '×' + height;
            const percent = Math.floor(100 * (1 - result.file.size / file.size));
            find('saving').textContent = (percent || '<1') + '% smaller · ' + kb(file.size - result.file.size) + ' less';
            show(true);
            const issue = stale();
            save.disabled = Boolean(issue);
            status.textContent = issue || 'Adds a JPG to Media. Your original stays available. Apply and save the draft to keep it.';
        } catch (error) {
            if (active.aborted) return;
            status.textContent = file ? error.message : 'Couldn’t load this photo. Check Site images or try again.';
            retry.hidden = Boolean(file);
        } finally {
            clearTimeout(timer);
            active.removeEventListener('abort', abort);
            pending = false;
            if (!active.aborted && requested !== size.value) prepare();
        }
    }

    save.onclick = async () => {
        if (pending || active.aborted || !result || save.disabled) return;
        const issue = stale();
        if (issue) {
            save.disabled = true;
            status.textContent = issue;
            return;
        }
        pending = size.disabled = save.disabled = all.disabled = true;
        status.textContent = 'Uploading… Closing now may still add a copy to Media.';
        try {
            // Per-use descriptions belong to the page, never the shared file.
            const {asset} = await media.upload(result.file, '', active);
            if (active.aborted) return;
            const problem = stale() || apply(asset, all.checked);
            if (!problem) return close();
            status.textContent = problem;
        } catch (error) {
            if (active.aborted) return;
            status.textContent = error.message;
            pending = size.disabled = save.disabled = all.disabled = false;
        }
    };
    find('name').textContent = name;
    if (uses > 1) {
        find('multiple').hidden = false;
        find('multiple').querySelector('span').textContent = 'Use in all ' + uses + ' visible places on this page';
    }
    original.onclick = () => show(false);
    copy.onclick = () => show(true);
    size.onchange = retry.onclick = prepare;
    find('close').onclick = close;
    modal.oncancel = event => { event.preventDefault(); close(); };
    signal.addEventListener('abort', close, {once: true});
    panel.append(modal);
    modal.showModal();
    prepare();
}

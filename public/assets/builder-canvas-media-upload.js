import {makePhotoCopy, uploadLimit, photoLimit} from './builder-photo-copy.js?v=1';

function copyControls(area) {
    const tools = document.createElement('div');
    tools.className = 'media-copy';
    tools.hidden = true;
    const heading = document.createElement('strong');
    const help = document.createElement('p');
    help.textContent = 'Make a smaller JPG here before uploading. Your original stays on this device.';
    const label = document.createElement('label');
    label.textContent = 'Longest side';
    const size = document.createElement('select');
    size.add(new Option('Up to 2,400 px', '2400'));
    size.add(new Option('Up to 1,600 px', '1600'));
    label.append(size);
    const prepare = document.createElement('button');
    prepare.type = 'button';
    prepare.className = 'studio-button';
    prepare.textContent = 'Prepare copy';
    const status = document.createElement('p');
    status.setAttribute('role', 'status');
    tools.append(heading, help, label, prepare, status);
    area.after(tools);
    return {tools, heading, size, prepare, status};
}

// A file stays in this dialog until Upload is pressed. Uploading writes only
// to Media. Applying it to a page is a separate, undoable editor action.
export function mediaUpload(panel, source, {signal, message, preview, saved, busy}) {
    const area = panel.querySelector('.media-drop');
    const choose = area.querySelector('input');
    const description = panel.querySelector('.media-upload input[type="text"]');
    const apply = panel.querySelector('[data-media-apply]');
    const copy = copyControls(area);
    const canResize = typeof createImageBitmap === 'function' && typeof HTMLCanvasElement.prototype.toBlob === 'function';
    if (canResize) area.querySelector('span').textContent += ' · Resize larger JPGs up to 16 MB here';
    let file, url, original, pending;

    function clearFile() {
        if (url) URL.revokeObjectURL(url);
        file = url = null;
    }

    function release() {
        pending?.abort();
        pending = original = null;
        clearFile();
        copy.tools.hidden = true;
        copy.prepare.disabled = copy.size.disabled = false;
        copy.size.selectedIndex = 0;
        copy.heading.textContent = copy.status.textContent = '';
        choose.value = '';
        description.value = '';
    }
    signal.addEventListener('abort', release, {once: true});
    function paint() {
        apply.textContent = 'Upload image';
        apply.disabled = !file;
        area.querySelector('strong').textContent = file || original ? 'Choose a different file' : 'Choose a file or drop it here';
        preview(url, file?.name, file && Math.ceil(file.size / 1024) + ' KB');
    }

    function change(files) {
        if (!files.length) return;
        const [next, ...extra] = files;
        release();
        message('');
        if (extra.length) message('Choose one image at a time.');
        else if (canResize && next.type === 'image/jpeg' && next.size > uploadLimit && next.size <= photoLimit) {
            original = next;
            copy.tools.hidden = false;
            copy.heading.textContent = next.name + ' · ' + (next.size / 1048576).toFixed(1) + ' MB';
            copy.status.textContent = 'This photo exceeds the 2 MB upload limit.';
            copy.size.focus();
        } else if (!next.size || next.size > uploadLimit || !choose.accept.split(',').includes(next.type)) {
            message('Choose a JPG, PNG, GIF or WebP up to 2 MB.');
        } else {
            file = next;
            url = URL.createObjectURL(next);
        }
        paint();
    }

    copy.size.addEventListener('change', () => {
        clearFile();
        copy.status.textContent = 'Prepare a fresh copy at the new size.';
        paint();
    });
    copy.prepare.addEventListener('click', async () => {
        if (!original || pending || choose.disabled) return;
        pending = new AbortController();
        const active = pending.signal;
        clearFile();
        message('');
        paint();
        copy.prepare.disabled = copy.size.disabled = true;
        copy.status.textContent = 'Preparing a copy on this device…';
        try {
            const result = await makePhotoCopy(original, Number(copy.size.value), active);
            if (active.aborted) return;
            if (!result) {
                copy.status.textContent = copy.size.value === '2400'
                    ? 'Still over 2 MB. Try the 1,600 px option.'
                    : 'Still over 2 MB. Choose a smaller file.';
                return;
            }
            url = URL.createObjectURL(result.file);
            file = result.file;
            const savings = Math.floor((1 - file.size / original.size) * 100);
            copy.status.textContent = 'Copy ready · ' + result.width + ' × ' + result.height + ' px'
                + (savings ? ' · ' + savings + '% smaller' : '') + '. Only this copy will be uploaded.';
        } catch (error) {
            if (!active.aborted) copy.status.textContent = error.message;
        } finally {
            if (!active.aborted) {
                pending = null;
                copy.prepare.disabled = copy.size.disabled = false;
                // A different tab owns the shared preview and action while browsing.
                if (!area.closest('.media-upload').hidden) {
                    paint();
                    // Disabling the preparing button may have moved focus to the body.
                    if (document.activeElement === document.body) (file ? description : copy.size).focus();
                }
            }
        }
    });

    choose.addEventListener('change', () => change(choose.files));
    for (const event of ['dragenter', 'dragover', 'drop']) {
        panel.addEventListener(event, e => {
            e.preventDefault();
            if (choose.disabled || !area.contains(e.target)) return;
            area.classList.toggle('is-dragging', event !== 'drop');
            if (event === 'drop') change(e.dataTransfer.files);
        });
    }
    area.addEventListener('dragleave', event => {
        if (!area.contains(event.relatedTarget)) area.classList.remove('is-dragging');
    });

    async function submit() {
        if (!file || apply.disabled) return;
        if (new TextEncoder().encode(description.value).length > 255) {
            message('Use a shorter library description.');
            description.focus();
            return;
        }
        busy(true);
        apply.disabled = description.disabled = choose.disabled = true;
        copy.prepare.disabled = copy.size.disabled = true;
        apply.textContent = 'Uploading…';
        message('Closing now may still add this file to Site images.');
        let result;
        try {
            result = await source.upload(file, description.value, signal);
        } catch (error) {
            if (!signal.aborted) message(error.message);
        }
        if (signal.aborted) return;
        busy(false);
        description.disabled = choose.disabled = false;
        copy.prepare.disabled = copy.size.disabled = false;
        if (!result) {
            apply.disabled = false;
            apply.textContent = 'Upload image';
            apply.focus();
            return;
        }
        release();
        saved(result);
    }
    return {paint, submit, change, focus: () => choose.focus()};
}

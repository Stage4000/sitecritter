// A file stays in this dialog until Upload is pressed. Uploading writes only
// to Media. Applying it to a page is a separate, undoable editor action.
export function mediaUpload(panel, source, {signal, message, preview, saved, busy}) {
    const area = panel.querySelector('.media-drop');
    const choose = area.querySelector('input');
    const description = panel.querySelector('.media-upload input[type="text"]');
    const apply = panel.querySelector('[data-media-apply]');
    let file, url;

    function release() {
        if (url) URL.revokeObjectURL(url);
        file = url = null;
        choose.value = '';
        description.value = '';
    }
    signal.addEventListener('abort', release, {once: true});
    function paint() {
        apply.textContent = 'Upload image';
        apply.disabled = !file;
        area.querySelector('strong').textContent = file ? 'Choose a different file' : 'Choose a file or drop it here';
        preview(url, file?.name, file && Math.ceil(file.size / 1024) + ' KB');
    }

    function change(files) {
        if (!files.length) return;
        const [next, ...extra] = files;
        release();
        message('');
        if (extra.length) message('Choose one image at a time.');
        else if (!next.size || next.size > 2097152 || !choose.accept.split(',').includes(next.type)) {
            message('Choose a JPG, PNG, GIF or WebP up to 2 MB.');
        } else {
            file = next;
            url = URL.createObjectURL(next);
        }
        paint();
    }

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

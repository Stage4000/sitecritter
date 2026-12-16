import {mediaSource} from './builder-canvas-media-source.js?v=1';
import {mediaGrid} from './builder-canvas-media-grid.js?v=1';
import {mediaUpload} from './builder-canvas-media-upload.js?v=1';

export function openImageLibrary({dialog, form, signal, pick, upload, files, current, refresh}) {
    const source = mediaSource(form);
    if (!source || !pick.limit || dialog.querySelector('.visual-media[open]')) return;
    const panel = dialog.querySelector('[data-media-dialog]').content.firstElementChild.cloneNode(true);
    const find = selector => panel.querySelector(selector);
    const tabs = panel.querySelectorAll('[data-source]');
    const apply = find('[data-media-apply]');
    const previewImage = find('.media-preview img');
    const help = find('[data-media-help]');
    const placement = find('[data-media-description] textarea');
    const order = find('.media-order');
    const lifetime = new AbortController();
    const selected = new Map();
    let uploading = false;
    const message = text => { find('[data-media-message]').textContent = text; };
    const grid = mediaGrid(panel, source, {pick, selected, toggle, chooseSource});
    const uploader = mediaUpload(panel, source, {
        signal: lifetime.signal, preview, message,
        busy(value) {
            for (const tab of tabs) tab.disabled = value;
            panel.setAttribute('aria-busy', String(value));
        },
        saved({asset, reused}) {
            pick.rememberUpload(asset);
            chooseSource('site');
            if (pick.paths.includes(asset.public_path)) {
                message('This image is already in use here.');
                return;
            }
            if (!selected.has(asset.public_path)) toggle(asset);
            message(reused ? 'Already in Site images. No extra storage used.' : 'Uploaded to Site images.');
            apply.focus();
        },
    });

    function preview(path, name, size) {
        previewImage.hidden = !path;
        find('[data-media-name]').textContent = name || (uploading ? 'File preview' : 'Image preview');
        const dimensions = find('[data-media-size]');
        dimensions.textContent = size || '';
        previewImage.onload = () => {
            dimensions.textContent = previewImage.naturalWidth + ' × ' + previewImage.naturalHeight + ' px'
                + (size ? ' · ' + size : '');
        };
        previewImage.onerror = () => {
            previewImage.hidden = true;
            dimensions.textContent = 'Preview unavailable';
        };
        if (path) previewImage.src = path;
        else previewImage.removeAttribute('src');
    }

    function paintSelection() {
        const entries = [...selected.values()];
        const latest = entries.at(-1);
        const count = entries.length;
        grid.paint();
        preview(latest?.public_path, latest?.original_name);
        find('[data-media-description]').hidden = !latest || pick.gallery || pick.logo === true;
        apply.disabled = !count;
        apply.textContent = pick.adding ? (count ? 'Add ' + count + (count === 1 ? ' photo' : ' photos') : 'Add photos')
            : pick.gallery ? 'Replace photo' : 'Use image';
        if (pick.logo) {
            apply.textContent = 'Use logo';
            help.textContent = 'Your brand name will describe the logo. Save the header to use it across the site.';
        } else if (pick.adding) {
            help.textContent = count ? 'Added in selection order. Select a thumbnail below to remove it.'
                : 'Choose up to ' + pick.limit + (pick.limit === 1 ? ' photo.' : ' photos in order.');
        } else if (pick.gallery) {
            help.textContent = 'Replacing this photo clears its caption, description override and focus point.';
        } else {
            help.textContent = latest ? 'Leave blank for a decorative image.' : 'Select an image to preview it and edit its description.';
        }
        order.hidden = !pick.adding || !count;
        order.replaceChildren();
        if (!order.hidden) entries.forEach((item, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('aria-label', 'Remove selection ' + (index + 1) + ', ' + item.original_name);
            const image = document.createElement('img');
            image.src = item.public_path;
            image.alt = '';
            button.append(image);
            button.addEventListener('click', () => {
                toggle(item);
                (order.children[index] || order.lastElementChild || find('input[type="search"]')).focus();
            });
            order.append(button);
        });
        find('[data-source="upload"]').disabled = pick.adding && count === pick.limit;
    }

    function toggle(item) {
        const path = item.public_path;
        if (selected.has(path)) selected.delete(path);
        else {
            if (!pick.adding) selected.clear();
            if (selected.size >= pick.limit || pick.paths.includes(path)) return;
            selected.set(path, item);
            placement.value = item.alt_text;
        }
        message('');
        paintSelection();
    }

    function chooseSource(key) {
        for (const tab of tabs) tab.setAttribute('aria-pressed', String(tab.dataset.source === key));
        uploading = key === 'upload';
        find('.media-browser').hidden = uploading;
        find('.media-upload').hidden = !uploading;
        find('.media-content').scrollTop = 0;
        message('');
        if (uploading) {
            grid.cancel();
            order.hidden = find('[data-media-description]').hidden = true;
            help.textContent = 'Your file stays on this device until you upload it.';
            uploader.paint();
            uploader.focus();
        } else {
            grid.show(key === 'art');
            paintSelection();
        }
    }

    function close(applied = false) {
        lifetime.abort();
        grid.cancel();
        panel.close();
        panel.remove();
        signal.removeEventListener('abort', close);
        if (!signal.aborted) refresh(applied === true);
    }

    for (const tab of tabs) tab.addEventListener('click', () => chooseSource(tab.dataset.source));
    apply.addEventListener('click', () => {
        if (!current()) {
            message('This block changed. Close and reopen the image library.');
            return;
        }
        if (uploading) return uploader.submit();
        const alt = pick.logo ? '' : placement.value.replace(/[\r\n]+/g, ' ').trim();
        if (!pick.gallery && new TextEncoder().encode(alt).length > 400) {
            message('Use a shorter description for this page.');
            placement.focus();
            return;
        }
        if (!pick.apply([...selected.keys()], alt)) {
            message('This image selection changed. Reopen the library and try again.');
            return;
        }
        close(true);
    });
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    });
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    find('[data-media-close]').addEventListener('click', close);
    find('[data-media-cancel]').addEventListener('click', close);
    signal.addEventListener('abort', close, {once: true});
    if (pick.logo) find('[data-source="art"]').hidden = true;
    find('h2').textContent = pick.logo ? 'Choose a logo' : pick.adding ? 'Add gallery photos' : pick.gallery ? 'Replace photo' : 'Choose an image';
    dialog.append(panel);
    panel.showModal();
    chooseSource(upload ? 'upload' : pick.hasUploads ? 'site' : 'art');
    if (files) uploader.change(files);
}

import {mediaSource} from './builder-canvas-media-source.js?v=1';
import {mediaGrid} from './builder-canvas-media-grid.js?v=2';
import {mediaUpload} from './builder-canvas-media-upload.js?v=2';
import {photoQueue} from './media-photo-queue.js?v=photo-stack-release-composed-20261230';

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
    const uploader = pick.adding ? galleryUploads() : mediaUpload(panel, source, {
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

    function galleryUploads() {
        const host = find('[data-gallery-queue]').content.firstElementChild.cloneNode(true);
        find('.media-upload').replaceWith(host);
        let pending = 0;
        const queue = photoQueue(host, {
            source, current, signal: lifetime.signal, button: apply,
            library: '/services/' + form.dataset.serviceId + '/media',
            capacity: () => pick.limit - selected.size,
            changed(state) {
                pending = state.pending;
                for (const tab of tabs) tab.disabled = state.running || pending > 0;
                panel.setAttribute('aria-busy', String(state.running));
                find('[data-media-cancel]').textContent = pending ? 'Discard queue' : 'Cancel';
                message(state.running ? 'Closing may still save the current photo to Media.'
                    : pending ? 'Closing discards unsent files. Confirmed photos stay in Media.' : '');
            },
            saved({asset, reused}) {
                pick.rememberUpload(asset);
                if (pick.paths.includes(asset.public_path)) return pick.match ? 'Already in use' : 'Already in this gallery';
                if (selected.has(asset.public_path)) return 'Already selected';
                selected.set(asset.public_path, asset);
                return reused ? 'Found in Media' : 'Saved to Media';
            },
            complete(receipts, cleared = false, restoreFocus = true) {
                const reused = receipts.filter(item => item.reused).length;
                chooseSource('site', false);
                const result = reused ? reused + ' already in Media. ' : 'Upload complete. ';
                const next = pick.match ? 'Review your selection before matching.' : 'Review your selection before adding it.';
                const used = pick.match ? 'These photos are already in use.' : 'These photos are already in your gallery.';
                message((cleared ? 'Remaining files cleared. ' : result) + (selected.size ? next : used));
                if (restoreFocus) (selected.size ? apply : find('input[type="search"]')).focus();
            },
        });
        return {
            ...queue,
            // Returning to Upload starts another review. Confirmed items stay selected.
            paint() { if (!pending) queue.reset(); },
        };
    }

    function preview(path, name, size) {
        previewImage.hidden = true;
        find('[data-media-name]').textContent = name || (uploading ? 'File preview' : 'Image preview');
        const dimensions = find('[data-media-size]');
        dimensions.textContent = size || '';
        previewImage.onload = previewImage.onerror = null;
        if (!path) {
            previewImage.removeAttribute('src');
            return;
        }
        const expected = new URL(path, document.baseURI).href;
        dimensions.textContent = 'Loading preview…' + (size ? ' · ' + size : '');
        const ready = () => {
            if (previewImage.src !== expected || previewImage.currentSrc !== expected
                || !previewImage.complete || !previewImage.naturalWidth) return;
            previewImage.hidden = false;
            dimensions.textContent = previewImage.naturalWidth + ' × ' + previewImage.naturalHeight + ' px'
                + (size ? ' · ' + size : '');
        };
        const unavailable = () => {
            if (previewImage.src !== expected || !previewImage.complete || previewImage.naturalWidth) return;
            previewImage.hidden = true;
            dimensions.textContent = 'Preview unavailable';
        };
        previewImage.onload = ready;
        previewImage.onerror = unavailable;
        if (previewImage.getAttribute('src') !== path) previewImage.src = path;
        // A cached photo may already be decoded; an earlier request cannot confirm this selection.
        if (previewImage.complete) {
            if (previewImage.naturalWidth) ready();
            else unavailable();
        }
    }

    function paintSelection() {
        const entries = [...selected.values()];
        const latest = entries.at(-1);
        const count = entries.length;
        grid.paint();
        const sorting = pick.adding && count > 1;
        find('.media-selection').classList.toggle('has-gallery-order', sorting);
        if (sorting) preview(null, count + ' of ' + pick.limit + ' photos selected');
        else preview(latest?.public_path, latest?.original_name);
        find('[data-media-description]').hidden = !latest || pick.gallery || pick.logo === true;
        apply.disabled = !count;
        apply.textContent = pick.adding ? (count ? 'Add ' + count + (count === 1 ? ' photo' : ' photos') : 'Add photos')
            : pick.gallery ? 'Replace photo' : 'Use image';
        if (pick.match) {
            apply.textContent = 'Match photos';
            help.textContent = count ? 'Next, choose where each photo goes on the page.'
                : 'Choose up to ' + pick.limit + ' photos. You’ll match them to the page next.';
        } else if (pick.logo) {
            apply.textContent = 'Use logo';
            help.textContent = 'Your brand name will describe the logo. Save the header to use it across the site.';
        } else if (pick.adding) {
            help.textContent = count ? 'Use the arrows to reorder. Select a thumbnail to remove it.'
                : 'Choose up to ' + pick.limit + (pick.limit === 1 ? ' photo.' : ' photos in order.');
        } else if (pick.gallery) {
            help.textContent = 'Replacing this photo clears its caption, description override and focus point.';
        } else {
            help.textContent = latest ? 'Leave blank for a decorative image.' : 'Select an image to preview it and edit its description.';
        }
        order.hidden = !pick.adding || !count;
        order.replaceChildren();
        if (!order.hidden) entries.forEach((item, index) => {
            const row = document.createElement('div');
            row.className = 'gallery-choice';
            const name = document.createElement('bdi');
            name.textContent = (index + 1) + '. ' + item.original_name;
            name.title = item.original_name;
            const button = document.createElement('button');
            button.type = 'button';
            button.setAttribute('aria-label', 'Remove selection ' + (index + 1) + ', ' + item.original_name);
            button.title = 'Remove ' + item.original_name;
            const image = document.createElement('img');
            image.src = item.public_path;
            image.alt = '';
            button.append(image);
            button.addEventListener('click', () => {
                toggle(item);
                ((order.children[index] || order.lastElementChild)?.querySelector('button') || find('input[type="search"]')).focus();
            });
            row.append(button, name);
            for (const step of [-1, 1]) {
                const move = document.createElement('button');
                move.type = 'button';
                move.textContent = step < 0 ? '↑' : '↓';
                const label = step < 0 ? 'earlier' : 'later';
                move.title = 'Move ' + label;
                move.setAttribute('aria-label', 'Move selection ' + (index + 1) + ' ' + label + ', ' + item.original_name);
                move.disabled = !entries[index + step];
                move.addEventListener('click', () => {
                    const target = index + step;
                    entries.splice(index, 1);
                    entries.splice(target, 0, item);
                    selected.clear();
                    for (const entry of entries) selected.set(entry.public_path, entry);
                    paintSelection();
                    const next = order.children[target].querySelectorAll('button');
                    const same = next[step < 0 ? 1 : 2];
                    (same.disabled ? next[0] : same).focus();
                    message(item.original_name + ' moved to position ' + (target + 1) + '.');
                });
                row.append(move);
            }
            order.append(row);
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

    function chooseSource(key, focusSearch = true) {
        for (const tab of tabs) tab.setAttribute('aria-pressed', String(tab.dataset.source === key));
        uploading = key === 'upload';
        find('.media-browser').hidden = uploading;
        find(pick.adding ? '.photo-queue' : '.media-upload').hidden = !uploading;
        find('.media-selection').hidden = uploading && pick.adding;
        find('.media-content').scrollTop = 0;
        message('');
        if (uploading) {
            grid.cancel();
            order.hidden = find('[data-media-description]').hidden = true;
            help.textContent = 'Your file stays on this device until you upload it.';
            uploader.paint();
            uploader.focus();
        } else {
            grid.show(key === 'art', focusSearch);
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

    for (const tab of tabs) tab.addEventListener('click', () => {
        if (tab.getAttribute('aria-pressed') !== 'true') chooseSource(tab.dataset.source);
    });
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
        const accepted = pick.match ? pick.match([...selected.values()]) : pick.apply([...selected.keys()], alt);
        if (!accepted) {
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
    find('h2').textContent = pick.match ? 'Choose replacement photos' : pick.logo ? 'Choose a logo'
        : pick.adding ? 'Add gallery photos' : pick.gallery ? 'Replace photo' : 'Choose an image';
    dialog.append(panel);
    panel.showModal();
    chooseSource(upload ? 'upload' : pick.hasUploads ? 'site' : 'art');
    if (files) uploader.change(files);
}

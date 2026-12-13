(() => {
    'use strict';
    if (window.SiteCritterMediaPicker) return;
    let pending = null;
    const galleryRejection = result => result === 'gallery-duplicate'
        ? 'This image is already in the gallery. Choose a different image. Your draft has not changed.'
        : result === 'gallery-full'
            ? 'This gallery already has 12 images. Remove one in the editor before adding another. Your draft has not changed.'
            : '';
    const validAsset = (asset, service) => asset && Number.isSafeInteger(asset.id) && asset.id > 0
        && typeof asset.original_name === 'string' && asset.original_name.length <= 1020 && [...asset.original_name].length <= 255
        && typeof asset.alt_text === 'string' && asset.alt_text.length <= 1020 && [...asset.alt_text].length <= 255
        && typeof asset.public_path === 'string'
        && new RegExp('^/uploads/service-' + service + '/[A-Za-z0-9_-]+\\.(?:png|jpe?g|gif|webp)$', 'i').test(asset.public_path);
    window.SiteCritterMediaPicker = {
        open(service, apply) {
            if (!Number.isSafeInteger(service) || service < 1 || typeof apply !== 'function') return false;
            const bytes = new Uint8Array(16);
            crypto.getRandomValues(bytes);
            const token = [...bytes].map(byte => byte.toString(16).padStart(2, '0')).join('');
            const popup = window.open('/services/' + service + '/media?pick=1#request=' + token, '_blank');
            if (!popup) return false;
            pending = {service, token, popup, apply};
            return true;
        },
    };
    window.addEventListener('message', event => {
        const message = event.data;
        if (!pending || event.origin !== location.origin || event.source !== pending.popup
            || !message || message.type !== 'sitecritter:media-selected' || message.token !== pending.token
            || message.service !== pending.service || !validAsset(message.asset, pending.service)) return;
        let result = false;
        try { result = pending.apply(message.asset); } catch (_) { /* A replaced editor cannot accept the selection. */ }
        const rejected = galleryRejection(result) !== '';
        const accepted = !rejected && result !== false;
        event.source.postMessage({type: 'sitecritter:media-accepted', token: pending.token, accepted, reason: rejected ? result : null}, location.origin);
        if (accepted) { pending = null; window.focus(); }
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-media-picker]');
        if (!link || !link.dataset.mediaInput || !link.dataset.mediaService) return;
        const service = Number(link.dataset.mediaService);
        const target = document.getElementById(link.dataset.mediaInput);
        if (!target || !['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName)) return;
        const opened = window.SiteCritterMediaPicker.open(service, asset => {
            if (!target.isConnected || target.disabled || target.readOnly) return false;
            if (target.tagName === 'SELECT') {
                let option = [...target.options].find(item => item.value === String(asset.id));
                if (!option) {
                    option = document.createElement('option');
                    option.value = String(asset.id);
                    option.textContent = asset.original_name;
                    target.append(option);
                }
                target.value = String(asset.id);
            } else if (link.dataset.mediaMultiple === 'true') {
                const paths = target.value.split('\n').map(path => path.trim()).filter(Boolean);
                if (!paths.includes(asset.public_path)) paths.push(asset.public_path);
                target.value = paths.join('\n');
            } else target.value = asset.public_path;
            const alt = document.getElementById(link.dataset.mediaAlt || '');
            if (alt && !alt.value.trim()) {
                if (new TextEncoder().encode(asset.alt_text).length <= alt.maxLength && !/[\x00-\x1F\x7F]/.test(asset.alt_text)) alt.value = asset.alt_text;
                else {
                    let note = document.getElementById(target.id + '-media-note');
                    if (!note) { note = document.createElement('span'); note.id = target.id + '-media-note'; note.role = 'status'; link.after(note); }
                    note.textContent = 'Image selected. Write a shorter description for this use, then save the draft.';
                }
            }
            target.dispatchEvent(new Event('input', {bubbles: true}));
            target.dispatchEvent(new Event('change', {bubbles: true}));
            target.focus();
            return true;
        });
        if (opened) event.preventDefault();
    });
    const library = document.querySelector('[data-media-library]');
    if (!library) return;
    const upload = library.querySelector('.media-upload');
    const uploadSummary = upload?.querySelector('summary');
    const uploadForm = upload?.querySelector('[data-media-upload]');
    const fileField = uploadForm?.querySelector('input[type="file"]');
    const preview = uploadForm?.querySelector('[data-media-upload-preview]');
    const previewCanvas = preview?.querySelector('[data-media-upload-image]');
    const previewCaption = preview?.querySelector('[data-media-upload-caption]');
    const uploadFeedback = uploadForm?.querySelector('[data-media-upload-feedback]');
    if (fileField && preview && previewCanvas && previewCaption && uploadFeedback) {
        let selection = 0;
        const clearPreview = () => {
            selection++;
            previewCanvas.width = 0;
            previewCanvas.height = 0;
            preview.hidden = true;
            previewCaption.textContent = '';
        };
        fileField.addEventListener('change', async () => {
            clearPreview();
            const current = selection;
            fileField.setCustomValidity('');
            fileField.removeAttribute('aria-invalid');
            const file = fileField.files?.[0];
            uploadFeedback.textContent = '';
            if (!file) return;
            const type = file.type.toLowerCase();
            // Some browsers leave File.type empty. Let the server inspect those
            // familiar extensions; it remains the authority on actual bytes.
            const supported = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'].includes(type)
                || (type === '' && /\.(?:jpe?g|png|gif|webp)$/i.test(file.name));
            const problem = file.size > 2 * 1024 * 1024
                ? 'This image is over 2 MB. Choose a smaller image before uploading.'
                : file.size === 0 ? 'This image is empty. Choose another image before uploading.'
                : !supported ? 'Choose a JPG, PNG, GIF or WebP image before uploading.' : '';
            if (problem) {
                fileField.setCustomValidity(problem);
                fileField.setAttribute('aria-invalid', 'true');
                uploadFeedback.textContent = problem;
                return;
            }
            previewCaption.textContent = file.name;
            uploadFeedback.textContent = 'Preparing a preview of ' + file.name + '…';
            try {
                if (typeof createImageBitmap !== 'function') throw new Error('Image preview unavailable');
                const bitmap = await createImageBitmap(file);
                try {
                    if (current !== selection) return;
                    const scale = Math.min(1, 960 / bitmap.width, 720 / bitmap.height);
                    if (!Number.isFinite(scale) || scale <= 0) throw new Error('Invalid image dimensions');
                    previewCanvas.width = Math.max(1, Math.round(bitmap.width * scale));
                    previewCanvas.height = Math.max(1, Math.round(bitmap.height * scale));
                    const context = previewCanvas.getContext('2d');
                    if (!context) throw new Error('Image preview unavailable');
                    context.drawImage(bitmap, 0, 0, previewCanvas.width, previewCanvas.height);
                    preview.hidden = false;
                    uploadFeedback.textContent = 'Selected image: ' + file.name + '. Review the preview, then upload when ready.';
                } finally { bitmap.close(); }
            } catch (_) {
                if (current !== selection) return;
                clearPreview();
                uploadFeedback.textContent = 'This image could not be previewed. The upload will be checked after submission.';
            }
        });
        window.addEventListener('pagehide', clearPreview);
    }
    // Keep the first upload and failed-upload recovery visible in the native form.
    // On a populated library, move that same form into a modal when asked to upload.
    if (upload && uploadSummary && uploadForm && !upload.open && typeof HTMLDialogElement !== 'undefined') {
        let dialog;
        uploadSummary.addEventListener('click', event => {
            if (upload.open) return;
            if (!dialog) {
                dialog = document.createElement('dialog');
                dialog.className = 'media-upload-dialog';
                dialog.setAttribute('aria-labelledby', 'media-upload-dialog-title');
                const header = document.createElement('div');
                header.className = 'media-upload-dialog-header';
                const title = document.createElement('h2');
                title.id = 'media-upload-dialog-title';
                title.textContent = 'Upload an image';
                const close = document.createElement('button');
                close.className = 'btn btn-outline-secondary';
                close.type = 'button';
                close.textContent = 'Close upload';
                close.addEventListener('click', () => dialog.close());
                header.append(title, close);
                dialog.append(header, uploadForm);
                upload.after(dialog);
                dialog.addEventListener('close', () => uploadSummary.focus());
            }
            try { dialog.showModal(); }
            catch (_) { upload.append(uploadForm); dialog.remove(); dialog = null; return; }
            event.preventDefault();
            uploadForm.querySelector('input[type="file"]')?.focus();
        });
    }
    // Copy only the displayed address after an explicit action; manual copying remains available.
    for (const address of library.querySelectorAll('.media-address')) {
        const input = address.querySelector('input[readonly]');
        const copy = address.querySelector('[data-media-copy]');
        const feedback = address.querySelector('[data-media-copy-status]');
        if (!input || !copy || !feedback || typeof navigator.clipboard?.writeText !== 'function') continue;
        copy.hidden = false;
        copy.addEventListener('click', async () => {
            if (copy.disabled) return;
            copy.disabled = true;
            feedback.textContent = 'Copying image address...';
            try {
                await navigator.clipboard.writeText(input.value);
                feedback.textContent = 'Image address copied. Your drafts have not changed.';
            } catch (_) {
                if (document.activeElement === copy || document.activeElement === document.body) {
                    input.focus();
                    input.select();
                    feedback.textContent = "Could not copy automatically. The address is selected. Use your browser's Copy command.";
                } else {
                    feedback.textContent = "Could not copy automatically. Select the address above and use your browser's Copy command.";
                }
            } finally {
                copy.disabled = false;
            }
        });
    }
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    const service = Number(library.dataset.serviceId);
    const token = new URLSearchParams(location.hash.slice(1)).get('request');
    const status = library.querySelector('[data-media-picker-status]');
    const connected = window.opener && !window.opener.closed && /^[a-f0-9]{32}$/.test(token || '');
    const choices = [...library.querySelectorAll('[data-media-select]')];
    for (const choice of choices) choice.disabled = !connected;
    if (!connected && status) status.textContent = 'Open the image chooser from your editor to select an image. You can still browse and upload here.';
    if (!connected) return;
    for (const form of library.querySelectorAll('[data-media-upload]')) {
        const url = new URL(form.action); url.hash = 'request=' + token; form.action = url.href;
        const hidden = document.createElement('input');
        hidden.type = 'hidden'; hidden.name = 'picker_token'; hidden.value = token;
        form.append(hidden);
    }
    for (const form of library.querySelectorAll('[data-media-search]')) {
        const url = new URL(form.action); url.hash = 'request=' + token; form.action = url.href;
    }
    for (const link of library.querySelectorAll('[data-media-page-link]')) {
        const url = new URL(link.href); url.hash = 'request=' + token; link.href = url.href;
    }
    let waiting = false;
    let timer;
    let submittedChoice;
    const finish = (accepted, reason = null) => {
        clearTimeout(timer); waiting = false;
        for (const choice of choices) choice.disabled = accepted;
        const rejected = galleryRejection(reason);
        if (status) status.textContent = accepted
            ? 'Image selected. Return to your editor and save the draft to keep this change.'
            : rejected || 'The editor could not accept this image. Open the image chooser again from the editor. Your drafts have not changed.';
        if (!accepted && rejected) submittedChoice?.focus();
        submittedChoice = null;
    };
    window.addEventListener('message', event => {
        if (waiting && event.origin === location.origin && event.source === window.opener && event.data
            && event.data.type === 'sitecritter:media-accepted' && event.data.token === token) finish(event.data.accepted === true, event.data.reason);
    });
    for (const choice of choices) choice.addEventListener('click', () => {
        if (waiting) return;
        if (!window.opener || window.opener.closed) { finish(false); return; }
        const asset = {id: Number(choice.dataset.assetId), public_path: choice.dataset.assetPath,
            original_name: choice.dataset.assetName, alt_text: choice.dataset.assetAlt};
        if (!validAsset(asset, service)) return;
        waiting = true;
        submittedChoice = choice;
        for (const button of choices) button.disabled = true;
        if (status) status.textContent = 'Returning the image to your editor…';
        window.opener.postMessage({type: 'sitecritter:media-selected', service, token, asset}, location.origin);
        timer = setTimeout(() => finish(false), 2500);
    });
})();

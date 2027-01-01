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
    // The description review takes place in another tab. Don't reload on focus
    // or assume a save succeeded while an upload may be in progress here.
    const editDefault = library.querySelector('[data-media-default]');
    const refreshUses = editDefault?.querySelector('[data-media-refresh-uses]');
    if (refreshUses) {
        editDefault.addEventListener('submit', () => { refreshUses.hidden = false; });
        refreshUses.addEventListener('click', () => window.location.reload());
    }
    // Bypass dozens of card controls without replacing the picker request fragment.
    library.querySelector('[data-media-skip]')?.addEventListener('click', event => {
        const link = library.querySelector('#media-pages a');
        if (!link) return;
        event.preventDefault();
        link.focus();
    });
    // Native links provide the same layouts without scripts. Change only presentation
    // in place so comparing crops doesn't lose a search or interrupt an upload.
    const grid = library.querySelector('.media-grid');
    const framing = library.querySelector('.media-framing');
    const gallery = library.querySelector('[data-media-view="gallery"]');
    const galleryInput = library.querySelector('[data-media-search] input[name="gallery"]');
    const layouts = library.querySelectorAll('[data-media-view]');
    const present = (mode, card) => {
        if (!grid || !framing || !gallery || !galleryInput || (grid.dataset.gallery || '') === mode) return;
        if (mode) grid.dataset.gallery = mode;
        else delete grid.dataset.gallery;
        framing.hidden = !mode;
        galleryInput.disabled = !mode;
        galleryInput.value = mode;
        for (const link of layouts) {
            const view = link.dataset.mediaView;
            if (view === mode && mode) framing.querySelector('[role="status"] span').textContent = link.dataset.mediaHint;
            if (view === mode || (link === gallery && mode)) link.setAttribute('aria-current', 'true');
            else link.removeAttribute('aria-current');
        }
        const withLayout = href => {
            const url = new URL(href);
            if (mode) url.searchParams.set('gallery', mode);
            else url.searchParams.delete('gallery');
            return url;
        };
        if (mode) gallery.href = withLayout(gallery.href);
        for (const link of library.querySelectorAll('[data-media-page-link], [data-media-uses-link], .media-uses-close')) {
            link.href = withLayout(link.href);
        }
        // History can be unavailable in embedded contexts. Native links still carry the layout.
        try {
            const current = withLayout(location.href);
            if (card) current.hash = card.id;
            history.replaceState(history.state, '', current);
        } catch (_) {}
    };
    for (const link of library.querySelectorAll('[data-media-view], .media-photo-details')) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey || event.button !== 0) return;
            event.preventDefault();
            const card = link.closest('.media-card');
            present(new URL(link.href).searchParams.get('gallery') || '', card);
            card?.focus();
        });
    }
    // Use the same authorized image route as the thumbnail. The public image
    // address is for placement in a draft, never for inspecting this library.
    const inspector = library.querySelector('[data-media-inspector]');
    if (typeof inspector?.showModal === 'function') {
        const photos = [...library.querySelectorAll('[data-media-preview]')];
        const stage = inspector.querySelector('[data-media-stage]');
        const title = inspector.querySelector('[data-media-title]');
        const caption = inspector.querySelector('[data-media-caption]');
        const position = inspector.querySelector('[data-media-position]');
        const specs = inspector.querySelector('[data-media-specs]');
        const photoStatus = inspector.querySelector('[data-media-photo-status]');
        const close = inspector.querySelector('[data-media-close]');
        const retry = inspector.querySelector('[data-media-retry]');
        const zoom = inspector.querySelector('[data-media-zoom]');
        const use = inspector.querySelector('[data-media-use]');
        const placements = inspector.querySelector('[data-media-inspect-uses]');
        const download = inspector.querySelector('[data-media-inspect-download]');
        let index = 0;
        let returnToPhoto = true;

        const setZoom = actual => {
            stage.classList.toggle('is-actual', actual);
            stage.tabIndex = actual ? 0 : -1;
            zoom.textContent = actual ? 'Fit image' : 'Actual size';
            stage.scrollTop = stage.scrollLeft = 0;
        };
        const show = next => {
            index = (next + photos.length) % photos.length;
            const card = photos[index].closest('.media-card');
            position.textContent = (index + 1) + ' / ' + photos.length;
            // A preview never invents a public URL or an attachment route. Reuse
            // the current authorized card's native link, including its service ID.
            for (const [action, selector] of [[placements, '[data-media-uses-link]'], [download, '[data-media-download-link]']]) {
                if (!action) continue;
                const link = card.querySelector(selector);
                if (!link && document.activeElement === action) close.focus();
                action.hidden = !link;
                if (link) action.href = link.href;
                else action.removeAttribute('href');
            }
            title.textContent = card.querySelector('h2').textContent;
            caption.textContent = card.querySelector('.media-caption').textContent;
            specs.textContent = card.querySelector('.media-specs').textContent.trim();
            // Disabling a focused action would send keyboard users out of the dialog.
            if ([retry, zoom, use].includes(document.activeElement)) close.focus();
            setZoom(false);
            zoom.hidden = use.hidden = false;
            retry.hidden = true;
            zoom.disabled = use.disabled = true;
            photoStatus.textContent = 'Loading preview…';
            inspector.scrollTop = 0;
            const image = new Image();
            image.alt = '';
            image.addEventListener('load', () => {
                // A slow response from a previous image must never enable this one.
                if (image.parentElement !== stage) return;
                zoom.disabled = false;
                use.disabled = card.querySelector('[data-media-select]')?.disabled === true;
                photoStatus.textContent = use.disabled ? 'Return to your editor and open the chooser again to select an image.' : '';
            });
            image.addEventListener('error', () => {
                if (image.parentElement !== stage) return;
                stage.replaceChildren();
                zoom.hidden = use.hidden = true;
                retry.hidden = false;
                photoStatus.textContent = 'Preview unavailable. Try again or reopen Media to check the latest images.';
            });
            stage.replaceChildren(image);
            image.src = photos[index].href;
        };
        inspector.querySelector('[data-media-stepper]').hidden = photos.length < 2;
        close.addEventListener('click', () => inspector.close());
        retry.addEventListener('click', () => show(index));
        inspector.querySelector('[data-media-previous]').addEventListener('click', () => show(index - 1));
        inspector.querySelector('[data-media-next]').addEventListener('click', () => show(index + 1));
        inspector.addEventListener('keydown', event => {
            if (photos.length < 2 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey
                || (event.target === stage && stage.classList.contains('is-actual'))) return;
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                show(index + (event.key === 'ArrowLeft' ? -1 : 1));
            }
        });
        zoom.addEventListener('click', () => {
            const actual = !stage.classList.contains('is-actual');
            setZoom(actual);
            if (actual) stage.focus();
        });
        inspector.addEventListener('close', () => {
            if (inspector.open) return;
            stage.replaceChildren();
            if (returnToPhoto) photos[index].focus();
        });
        placements?.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
            // The report may already be on the page. Let the fragment focus it.
            returnToPhoto = false;
            inspector.close();
        });
        use.addEventListener('click', () => {
            const card = photos[index].closest('.media-card');
            const select = card.querySelector('[data-media-select], [data-media-product] button');
            if (select?.disabled) return;
            returnToPhoto = false;
            inspector.close();
            // Reuse the exact card action, including all existing picker checks.
            if (select) {
                select.focus();
                select.click();
                return;
            }
            present('', card);
            const address = card.querySelector('.media-address');
            address.open = true;
            const field = address.querySelector('input[readonly]');
            field.focus();
            field.select();
        });
        photos.forEach((photo, entry) => {
            photo.setAttribute('aria-haspopup', 'dialog');
            photo.addEventListener('click', event => {
                if (event.ctrlKey || event.metaKey || event.altKey || event.shiftKey || event.button !== 0) return;
                try { inspector.showModal(); } catch (_) { return; }
                event.preventDefault();
                returnToPhoto = true;
                show(entry);
            });
        });
    }
    const upload = library.querySelector('.media-upload');
    const uploadSummary = upload?.querySelector('summary');
    const uploadForm = upload?.querySelector('[data-media-upload]');
    const fileField = uploadForm?.querySelector('input[type="file"]');
    const space = library.querySelector('#image-storage[data-space-left]');
    const room = Number(space?.dataset.spaceLeft);
    if (fileField && Number.isSafeInteger(room) && room >= 0) {
        // Estimates are advisory. The server can reuse an exact match even
        // with zero remaining space, and another tab may change the total.
        let remaining = room;
        const advise = (label, bytes, message) => {
            if (!label) return;
            const show = bytes > 0 && (remaining === null || bytes > remaining);
            const text = !show ? '' : remaining === null
                ? 'Check the latest space in Media before adding new files.' : message;
            if (label.textContent !== text) label.textContent = text;
            label.hidden = !show;
        };
        const reviewSpace = () => {
            const bytes = fileField.files?.[0]?.size;
            advise(uploadForm.querySelector('#media-space-file'), bytes <= 2097152 ? bytes : 0,
                'This image may not fit. Try a smaller file or reuse an existing photo.');
        };
        fileField.addEventListener('change', reviewSpace);
        reviewSpace();
        library.addEventListener('media-queue-space', ({detail}) => {
            // A missing receipt may represent a committed upload. Stop
            // estimating until the customer opens a fresh snapshot.
            if (detail.failed) remaining = null;
            else if (remaining !== null) remaining = Math.max(0, room - detail.addedBytes);
            if (detail.addedBytes || detail.failed) space.querySelector('[data-space-earlier]').hidden = false;
            reviewSpace();
            advise(library.querySelector('[data-queue-space]'), detail.running ? 0 : detail.pendingBytes,
                'These photos may not fit. Remove some or reuse saved photos.');
        });
    }
    const preview = uploadForm?.querySelector('[data-media-upload-preview]');
    const previewCanvas = preview?.querySelector('[data-media-upload-image]');
    const previewCaption = preview?.querySelector('[data-media-upload-caption]');
    const uploadFeedback = uploadForm?.querySelector('[data-media-upload-feedback]');
    if (fileField && preview && previewCanvas && previewCaption && uploadFeedback) {
        let selection = 0;
        const sizes = uploadForm.querySelector('[data-media-size-choice]');
        const prepare = sizes?.querySelector('button');
        const size = sizes?.querySelector('select');
        const canResize = prepare && size && typeof DataTransfer === 'function' && typeof createImageBitmap === 'function'
            && typeof HTMLCanvasElement.prototype.toBlob === 'function' && typeof window.AbortSignal?.prototype.throwIfAborted === 'function';
        const fileHelp = uploadForm.querySelector('#media-file-help');
        if (canResize && fileHelp) fileHelp.textContent += ' You can prepare smaller copies of JPGs up to 16 MB here.';
        let resizing, webCopy;
        const stopResize = () => {
            if (!resizing) return;
            resizing.abort();
            resizing = null;
            prepare.removeAttribute('aria-disabled');
            size.disabled = false;
            uploadFeedback.textContent = fileField.validationMessage;
        };
        const clearPreview = () => {
            stopResize();
            selection++;
            previewCanvas.width = 0;
            previewCanvas.height = 0;
            preview.hidden = true;
            previewCaption.textContent = '';
        };
        const reviewSelection = async () => {
            clearPreview();
            const current = selection;
            fileField.setCustomValidity('');
            fileField.removeAttribute('aria-invalid');
            const file = fileField.files?.[0];
            uploadFeedback.textContent = '';
            if (sizes) sizes.hidden = true;
            if (file !== webCopy?.file) webCopy = null;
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
                if (canResize && type === 'image/jpeg' && file.size > 2 * 1024 * 1024 && file.size <= 16 * 1024 * 1024) {
                    sizes.hidden = false;
                    size.selectedIndex = 0;
                    uploadFeedback.textContent = 'This JPG is over 2 MB. Prepare a copy or choose a smaller file.';
                } else uploadFeedback.textContent = problem;
                return;
            }
            previewCaption.textContent = file === webCopy?.file
                ? file.name + ' · ' + webCopy.width + ' × ' + webCopy.height + ' px · ' + Math.ceil(file.size / 1024) + ' KB'
                : file.name;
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
        };
        prepare?.addEventListener('click', async () => {
            const file = fileField.files?.[0];
            if (!canResize || sizes.hidden || resizing || !file) return;
            const job = resizing = new AbortController();
            const dialog = uploadForm.closest('dialog');
            dialog?.addEventListener('close', stopResize);
            const current = () => !job.signal.aborted && fileField.files?.[0] === file && fileField.isConnected
                && (!dialog || dialog.open);
            size.disabled = true;
            prepare.setAttribute('aria-disabled', 'true');
            uploadFeedback.textContent = 'Preparing a copy on this device…';
            try {
                const {makePhotoCopy} = await import('./builder-photo-copy.js?v=2');
                if (!current()) return;
                const result = await makePhotoCopy(file, Number(size.value), job.signal);
                if (!current()) return;
                if (!result) {
                    uploadFeedback.textContent = size.value === '2400'
                        ? 'Still over 2 MB. Try 1,600 px.' : 'Still over 2 MB. Choose a smaller file.';
                    return;
                }
                // Retain the original native selection and its validity error until
                // a complete, bounded copy is ready. Never submit on this action.
                const replacement = new DataTransfer();
                replacement.items.add(result.file);
                fileField.files = replacement.files;
                webCopy = result;
                const focused = document.activeElement === prepare;
                fileField.dispatchEvent(new Event('change', {bubbles: true}));
                if (focused) uploadForm.elements.alt_text.focus();
            } catch {
                if (current()) uploadFeedback.textContent = 'Could not prepare this JPG. Try again or choose a smaller file.';
            } finally {
                dialog?.removeEventListener('close', stopResize);
                if (resizing === job) {
                    resizing = null;
                    prepare.removeAttribute('aria-disabled');
                    size.disabled = false;
                }
            }
        });
        fileField.addEventListener('change', reviewSelection);
        // A native file choice may precede the deferred enhancement.
        if (fileField.files?.length) reviewSelection();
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
                dialog.addEventListener('close', () => {
                    // The close event is queued. Keep a newer keyboard choice
                    // (such as the batch picker) or a reopened dialog focused.
                    if (!dialog.open && (document.activeElement === document.body || dialog.contains(document.activeElement))) {
                        uploadSummary.focus();
                    }
                });
            }
            try { dialog.showModal(); }
            catch (_) { upload.append(uploadForm); dialog.remove(); dialog = null; return; }
            event.preventDefault();
            uploadForm.querySelector('input[type="file"]')?.focus();
        });
    }
    // Copy only the displayed address after an explicit action; manual copying remains available.
    // A slower copy must not overwrite a newer image address on the single clipboard.
    const mediaAddresses = [...library.querySelectorAll('.media-address')];
    let pendingAddress = null;
    for (const address of mediaAddresses) {
        const input = address.querySelector('input[readonly]');
        const copy = address.querySelector('[data-media-copy]');
        const feedback = address.querySelector('[data-media-copy-status]');
        if (!input || !copy || !feedback || typeof navigator.clipboard?.writeText !== 'function') continue;
        copy.hidden = false;
        copy.addEventListener('click', async () => {
            if (pendingAddress !== null) {
                if (pendingAddress !== address) {
                    feedback.textContent = 'Copy not started because another image address was pending. Choose Copy image address again once it finishes.';
                }
                return;
            }
            pendingAddress = address;
            copy.setAttribute('aria-disabled', 'true');
            for (const other of mediaAddresses) {
                const previous = other.querySelector('[data-media-copy-status]');
                if (other !== address && previous) previous.textContent = '';
            }
            feedback.textContent = 'Copying image address...';
            try {
                await navigator.clipboard.writeText(input.value);
                feedback.textContent = 'Image address copied. Your drafts have not changed.';
            } catch (_) {
                if (address.open && document.activeElement === copy) {
                    input.focus();
                    input.select();
                    feedback.textContent = "Could not copy automatically. The address is selected. Use your browser's Copy command.";
                } else {
                    feedback.textContent = "Could not copy automatically. Select the address above and use your browser's Copy command.";
                }
            } finally {
                pendingAddress = null;
                copy.removeAttribute('aria-disabled');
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
        if (waiting || choice.disabled) return;
        // Keep the result beside the action even far down a page of matches.
        if (status) {
            choice.after(status);
            status.scrollIntoView({block: 'nearest'});
        }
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

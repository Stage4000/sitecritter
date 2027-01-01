// The public library accepts one file at a time. Keep the reviewed order and
// receipts here so retrying a partial batch never resends a confirmed file.
const formats = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
const bytes = new TextEncoder();
const photos = n => n + (n === 1 ? ' photo' : ' photos');

function fileProblem(file) {
    if (!file.size) return 'This file is empty.';
    if (file.size > 2 * 1024 * 1024) return 'This file is over 2 MB.';
    if (!formats.includes(file.type) && (file.type || !/\.(?:jpe?g|png|gif|webp)$/i.test(file.name))) {
        return 'Use a JPG, PNG, GIF or WebP image.';
    }
    return '';
}

function descriptionProblem(field) {
    if (/[\0-\x1f\x7f]/.test(field.value)) return 'Remove control characters from the description.';
    return bytes.encode(field.value).length > 255 ? 'Shorten the description to 255 bytes or fewer.' : '';
}

// Decode one local file at a time. Keep a small bitmap for each row and release
// the original as soon as we have drawn it. Neither filenames nor bytes go to storage here.
async function thumbnail(row, dimensionsKnown = false) {
    if (!row.file || !row.element.isConnected || !window.createImageBitmap) return;
    const file = row.file;
    let image;
    try {
        image = await createImageBitmap(file);
        if (!row.element.isConnected || row.file !== file) return;
        const canvas = row.element.querySelector('canvas');
        const scale = Math.max(canvas.width / image.width, canvas.height / image.height);
        const width = image.width * scale;
        const height = image.height * scale;
        canvas.getContext('2d').drawImage(image, (canvas.width - width) / 2, (canvas.height - height) / 2, width, height);
        if (!dimensionsKnown) row.meta.textContent = image.width + ' × ' + image.height + ' px · ' + row.meta.textContent;
    } catch {
        // The native upload service checks the actual bytes even when this browser cannot decode them.
        if (row.file === file) row.meta.textContent += ' · No local preview';
    } finally {
        image?.close();
    }
}

export function photoQueue(root, {button, source, signal, library, capacity, current, saved, changed, complete}) {
    const find = selector => root.querySelector(selector);
    const choose = find('input[type="file"]');
    const drop = find('.queue-drop');
    const clear = find('[data-queue-clear]');
    const stop = find('[data-queue-stop]');
    const status = find('.queue-notice');
    const progress = find('progress');
    const list = find('ol');
    const template = find('template');
    const copies = find('.queue-copies');
    const size = copies?.querySelector('select');
    const prepare = find('[data-queue-prepare]');
    const cancel = find('[data-queue-cancel]');
    const canResize = copies && typeof createImageBitmap === 'function'
        && typeof HTMLCanvasElement.prototype.toBlob === 'function' && typeof window.AbortSignal?.prototype.throwIfAborted === 'function';
    if (canResize) find('[data-queue-large-hint]').hidden = false;
    let preparing = null;
    const rows = [];
    let running = false;
    let stopping = false;
    let previews = Promise.resolve();

    const pending = () => rows.filter(row => !row.receipt);
    const remaining = () => Math.max(0, Math.min(capacity() - pending().length, 12 - rows.length));
    const report = text => { status.textContent = text; };

    function paint() {
        const queue = pending();
        const count = rows.length - queue.length;
        const room = remaining();
        const failed = queue.find(row => row.fail);
        if (canResize) {
            const large = queue.filter(row => row.large).length;
            copies.hidden = !large && !preparing;
            copies.querySelector('strong').textContent = preparing ? 'Preparing web copies' : (large === 1 ? '1 JPG over 2 MB' : large + ' JPGs over 2 MB');
            size.disabled = Boolean(preparing);
            prepare.hidden = Boolean(preparing);
            prepare.textContent = large === 1 ? 'Prepare 1 copy' : 'Prepare ' + large + ' copies';
            cancel.hidden = !preparing;
        }
        const total = find('[data-queue-total]');
        total.textContent = running ? 'Uploading ' + (count + 1) + ' of ' + rows.length
            : rows.length ? photos(rows.length) + ' · ' + count + ' confirmed' : 'Choose up to ' + photos(room);
        drop.hidden = !room;
        drop.querySelector('strong').textContent = rows.length ? 'Add more photos' : 'Choose photos';
        choose.disabled = running || !room;
        clear.hidden = running || !queue.length;
        clear.textContent = count ? 'Clear remaining' : 'Clear queue';
        stop.hidden = !running;
        if (stopping && running) stop.setAttribute('aria-disabled', 'true');
        else stop.removeAttribute('aria-disabled');
        progress.hidden = !running && !count;
        progress.max = Math.max(rows.length, 1);
        progress.value = count;
        for (const [index, row] of rows.entries()) {
            const {element, name, field, state} = row;
            const problem = row.problem || descriptionProblem(field);
            const saved = Boolean(row.receipt);
            element.querySelector('.queue-number').textContent = String(index + 1);
            element.dataset.state = saved ? 'saved' : problem || row.fail ? 'error' : row.sending ? 'sending' : 'ready';
            state.textContent = row.label || problem || row.fail || (row.sending ? 'Uploading…' : 'Ready');
            row.camera?.toggleAttribute('hidden', !row.large);
            element.toggleAttribute('data-needs-copy', Boolean(row.large && !row.copyFailed));
            field.disabled = saved || running || Boolean(row.problem);
            field.closest('label').hidden = saved;
            row.summary.hidden = !saved || !row.receipt.asset.alt_text;
            row.summary.textContent = saved ? row.receipt.asset.alt_text : '';
            row.check.hidden = !row.fail;
            field.setAttribute('aria-invalid', String(Boolean(descriptionProblem(field))));
            field.setAttribute('aria-label', 'Description for ' + (index + 1) + ', ' + name);
            row.actions.hidden = saved;
            for (const [control, label, disabled] of [
                [row.earlier, 'Move earlier', index <= count],
                [row.later, 'Move later', index === rows.length - 1],
                [row.remove, 'Remove', false],
            ]) {
                control.disabled = running || disabled;
                control.setAttribute('aria-label', label + ' · ' + (index + 1) + ', ' + name);
            }
        }
        button.disabled = running || Boolean(preparing) || !queue.length || queue.some(row => row.problem || descriptionProblem(row.field));
        button.textContent = running ? 'Uploading ' + (count + 1) + ' of ' + rows.length + '…'
            : failed ? 'Retry and continue' : 'Upload ' + (queue.length ? photos(queue.length) : 'photos');
        // A web copy replaces the original in row.file. Never count an
        // unprepared large original or a row that already has a receipt.
        const pendingBytes = queue.some(row => row.problem) ? null
            : queue.reduce((total, row) => total + row.file.size, 0);
        changed({running, pending: queue.length, confirmed: count, pendingBytes, failed: Boolean(failed)});
    }

    // Run large decodes on the same serial chain as thumbnails. Cancelled
    // work can finish decoding, but cannot repopulate a cleared or closed queue.
    async function prepareCopies() {
        const batch = pending().filter(row => row.large);
        if (running || preparing || signal.aborted || !batch.length) return;
        const job = preparing = new AbortController();
        const longest = Number(size.value);
        let prepared = 0;
        paint();
        cancel.focus();
        const first = batch[0];
        for (const [index, row] of batch.entries()) {
            if (job.signal.aborted) return;
            if (!row.file) continue;
            const original = row.file;
            report('Preparing copy ' + (index + 1) + ' of ' + batch.length + ' on this device…');
            previews = previews.then(async () => {
                if (job.signal.aborted || row.file !== original) return;
                try {
                    const {makePhotoCopy} = await import('./builder-photo-copy.js?v=2');
                    if (job.signal.aborted || row.file !== original) return;
                    const result = await makePhotoCopy(original, longest, job.signal);
                    if (job.signal.aborted || row.file !== original) return;
                    if (!result || fileProblem(result.file)) {
                        row.copyFailed = true;
                        row.problem = longest === 2400 ? 'Still over 2 MB. Try 1,600 px.' : 'Still over 2 MB. Remove this photo and choose a smaller one.';
                        return;
                    }
                    row.file = result.file;
                    row.name = result.file.name;
                    row.problem = '';
                    row.large = false;
                    row.element.querySelector('.queue-name').textContent = row.name;
                    // The encoder already measured the finished image. A failed optional preview must not hide this information.
                    row.meta.textContent = result.width + ' × ' + result.height + ' px · Copy · ' + (original.size / 1048576).toFixed(1) + ' MB → '
                        + Math.ceil(row.file.size / 1024) + ' KB';
                    ++prepared;
                    // The verified copy is ready even if its optional thumbnail is still decoding.
                    paint();
                    await thumbnail(row, true);
                } catch {
                    if (!job.signal.aborted && row.file === original) {
                        row.copyFailed = true;
                        row.problem = 'Could not prepare this JPG. Try again or remove it and choose a smaller image.';
                    }
                }
            });
            await previews;
            if (job.signal.aborted) return;
            paint();
        }
        const restore = document.activeElement === cancel;
        preparing = null;
        paint();
        const left = pending().some(row => row.problem);
        report((prepared ? photos(prepared) + ' resized. ' : '') + (left
            ? 'Review the marked files before uploading.' : 'Review the copies and descriptions before uploading.'));
        if (restore) {
            const field = first.element.isConnected && !first.field.disabled ? first.field : null;
            (field || (copies.hidden ? choose : size)).focus();
        }
    }

    function cancelCopies() {
        if (!preparing) return;
        const restore = document.activeElement === cancel;
        preparing.abort();
        preparing = null;
        paint();
        report('Stopped preparing. Completed copies are still here. Nothing was uploaded by this step.');
        if (restore) (copies.hidden ? choose : prepare).focus();
    }
    prepare?.addEventListener('click', prepareCopies);
    cancel?.addEventListener('click', cancelCopies);

    function reviewConfirmed() {
        if (rows.length && !pending().length) {
            complete(rows.map(row => row.receipt), true);
            return true;
        }
        return false;
    }

    function build(file) {
        const element = template.content.firstElementChild.cloneNode(true);
        const one = selector => element.querySelector(selector);
        const row = {
            element, file, name: file.name, problem: fileProblem(file), field: one('input'),
            state: one('.queue-state'), meta: one('.queue-meta'), actions: one('.queue-actions'),
            summary: one('.queue-saved-description'), check: one('.queue-check'),
            earlier: one('[data-queue-earlier]'), later: one('[data-queue-later]'), remove: one('[data-queue-remove]'),
        };
        row.large = canResize && file.type === 'image/jpeg' && file.size > 2 * 1024 * 1024 && file.size <= 16 * 1024 * 1024;
        if (row.large) row.problem = 'Needs a smaller copy';
        row.camera = one('.queue-camera');
        row.check.href = library;
        one('.queue-name').textContent = row.name;
        row.meta.textContent = row.large && file.size >= 2.1 * 1048576
            ? (file.size / 1048576).toFixed(1) + ' MB' : Math.ceil(file.size / 1024) + ' KB';
        row.field.addEventListener('input', () => {
            const problem = descriptionProblem(row.field);
            if (problem || row.field.getAttribute('aria-invalid') === 'true') {
                paint();
                report(problem);
            }
        });
        function move(offset, control) {
            const index = rows.indexOf(row);
            const other = rows[index + offset];
            if (running || row.receipt || !other || other.receipt) return;
            rows.splice(index, 1);
            rows.splice(index + offset, 0, row);
            list.insertBefore(element, offset < 0 ? other.element : other.element.nextSibling);
            paint();
            (control.disabled ? row.remove : control).focus();
            report(row.name + ' is now photo ' + (index + offset + 1) + '.');
        }
        row.earlier.addEventListener('click', () => move(-1, row.earlier));
        row.later.addEventListener('click', () => move(1, row.later));
        row.remove.addEventListener('click', () => {
            if (running || row.receipt) return;
            const index = rows.indexOf(row);
            remove(row);
            paint();
            report('Removed ' + row.name + ' from this queue.');
            if (reviewConfirmed()) return;
            (rows[index]?.remove || pending().at(-1)?.remove || choose).focus();
        });
        return row;
    }

    function remove(row) {
        row.file = null;
        row.element.remove();
        rows.splice(rows.indexOf(row), 1);
        if (preparing && !rows.some(item => item.large)) cancelCopies();
    }

    function reset() {
        if (running) return;
        for (const row of [...rows]) remove(row);
        report('');
        paint();
    }

    function change(files) {
        if (running || signal.aborted || !files?.length) return;
        const room = remaining();
        if (files.length > room) {
            report('Only ' + photos(room) + ' can still fit. Choose fewer files. Nothing was added.');
            return;
        }
        for (const file of files) {
            const row = build(file);
            rows.push(row);
            list.append(row.element);
            if (!row.problem) previews = previews.then(() => thumbnail(row));
        }
        paint();
        report(rows.some(row => row.problem && !row.large) ? 'Remove the unsupported files before uploading.'
            : rows.some(row => row.large) ? 'Only the large JPGs will be resized.' : 'Review descriptions and order before uploading.');
    }

    function pause() {
        cancelCopies();
        if (!running || stopping) return;
        stopping = true;
        stop.setAttribute('aria-disabled', 'true');
        report('Finishing this photo. Remaining files will stay on your device.');
    }

    async function submit() {
        const queue = pending();
        if (running || preparing || button.disabled || signal.aborted || !queue.length) return;
        if (queue.some(row => row.problem || descriptionProblem(row.field))) {
            paint();
            report('Check the marked photos before uploading.');
            return;
        }
        running = true;
        stopping = false;
        report('Uploading to this website’s public Media library.');
        for (const row of queue) {
            if (signal.aborted) return;
            if (stopping || !current() || capacity() < 1) break;
            row.sending = true;
            row.fail = '';
            const focused = document.activeElement;
            paint();
            // A disabled or hidden queue control must yield focus to Stop.
            if ((focused === button || root.contains(focused))
                && (document.activeElement !== focused || focused.disabled || !focused.getClientRects().length)) {
                stop.focus({preventScroll: true});
            }
            row.element.scrollIntoView({block: 'nearest'});
            try {
                const receipt = await source.upload(row.file, row.field.value, signal);
                if (signal.aborted) return;
                row.receipt = receipt;
                const savedBytes = receipt.reused ? 0 : row.file.size;
                row.file = null;
                row.label = saved(receipt, savedBytes);
            } catch (error) {
                if (signal.aborted) return;
                row.fail = error.message || 'Upload not confirmed. Check Media before trying again.';
                break;
            } finally {
                row.sending = false;
            }
        }
        running = false;
        if (signal.aborted) return;
        const restoreFocus = document.activeElement === stop;
        paint();
        const left = pending();
        if (left.length) {
            const reason = left[0].fail || (stopping ? 'Paused.' : 'The destination changed. Reopen it before uploading.');
            report(reason + ' ' + (rows.length - left.length) + ' confirmed. No later files were sent.');
            if (restoreFocus && !button.disabled && button.getClientRects().length) {
                left[0].element.scrollIntoView({block: 'nearest'});
                button.focus({preventScroll: true});
            }
            return;
        }
        report('All photos confirmed in Media.');
        complete(rows.map(row => row.receipt), false, restoreFocus);
    }

    choose.addEventListener('change', () => {
        change(choose.files);
        choose.value = '';
    });
    for (const type of ['dragenter', 'dragover', 'drop']) {
        root.addEventListener(type, event => {
            event.preventDefault();
            if (running) return;
            drop.classList.toggle('is-over', type !== 'drop');
            if (type === 'drop') change(event.dataTransfer.files);
        });
    }
    root.addEventListener('dragleave', event => {
        if (!root.contains(event.relatedTarget)) drop.classList.remove('is-over');
    });
    clear.addEventListener('click', () => {
        for (const row of pending()) remove(row);
        paint();
        report(rows.length ? 'Remaining files cleared. Confirmed photos are still in Media.' : 'Queue cleared.');
        if (!reviewConfirmed()) choose.focus();
    });
    stop.addEventListener('click', pause);
    signal.addEventListener('abort', () => {
        preparing?.abort();
        preparing = null;
        for (const row of [...rows]) remove(row);
    }, {once: true});
    return {change, paint, submit, pause, reset, focus: () => choose.focus()};
}

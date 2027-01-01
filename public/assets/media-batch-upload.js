import {mediaSource} from './builder-canvas-media-source.js?v=1';
import {photoQueue} from './media-photo-queue.js?v=media-space-20261231';

const workspace = document.querySelector('[data-media-library]');
const batch = workspace?.querySelector('.media-batch');
const form = workspace?.querySelector('form[data-media-upload]');
if (batch && form && window.HTMLDialogElement?.prototype.showModal) {
    const source = mediaSource(form);
    if (source && form.dataset.serviceId === workspace.dataset.serviceId) enable(source);
}

function enable(source) {
    const open = batch.querySelector('[data-batch-open]');
    const hint = batch.querySelector('[data-batch-hint]');
    const receipt = batch.querySelector('.media-batch-receipt');
    const pageForm = batch.querySelector('[data-batch-page]');
    const base = '/services/' + form.dataset.serviceId + '/media';
    const lifetime = new AbortController();
    const message = document.createElement('strong');
    const latest = document.createElement('a');
    latest.href = base;
    latest.textContent = 'Show latest images';
    const photos = document.createElement('div');
    photos.className = 'media-batch-thumbs';
    receipt.append(message, latest, photos);
    let dialog, queue, apply, summary, confirmed = [], state = {};
    // Spans multiple queues on the same page. Receipt details stay in Media.
    let addedBytes = 0;
    batch.hidden = false;

    function update(next) {
        state = next;
        workspace.dispatchEvent(new CustomEvent('media-queue-space', {detail: {
            pendingBytes: state.pendingBytes, addedBytes, failed: state.failed, running: state.running,
        }}));
        if (pageForm) pageForm.hidden = state.running || state.pending > 0 || !confirmed.length;
        open.querySelector('span').textContent = state.pending ? 'Review queue' : 'Upload photos';
        hint.hidden = !state.pending;
        hint.textContent = state.pending ? state.pending + (state.pending === 1 ? ' file' : ' files')
            + ' still on this device. Leaving Media clears this queue.' : '';
        summary.textContent = state.running ? 'Close to pause after this photo.'
            : state.pending ? 'You can close and return on this page.' : '';
    }

    function showReceipt() {
        if (!confirmed.length) return;
        const unique = new Map(confirmed.map(({asset}) => [asset.id, asset]));
        const reused = confirmed.filter(photo => photo.reused).length;
        message.textContent = unique.size + (unique.size === 1 ? ' photo confirmed' : ' photos confirmed')
            + (reused ? ' · ' + reused + ' already in Media' : '');
        if (confirmed.length === 1) photos.replaceChildren();
        const {original_name: name, id} = confirmed.at(-1).asset;
        if (photos.childElementCount < unique.size) {
            const link = document.createElement('a');
            link.href = base + '?image=' + id + '#media-image-' + id;
            link.title = name;
            link.setAttribute('aria-label', 'View ' + name + ' in Media');
            const image = document.createElement('img');
            image.src = base + '/' + id + '/image';
            image.alt = '';
            image.loading = 'lazy';
            const title = document.createElement('bdi');
            title.textContent = name;
            link.append(image, title);
            photos.append(link);
        }
        if (pageForm) {
            // Receipts identify confirmed uploads only. The server resolves their
            // current site, file and descriptions again before showing the page.
            pageForm.querySelector('[data-confirmed-photos]').replaceChildren(...Array.from(unique.keys(), assetId => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'photos[]';
                input.value = assetId;
                return input;
            }));
            pageForm.querySelector('button').textContent = unique.size === 1
                ? 'Create a page with this photo' : 'Create a page with these photos';
        }
        receipt.hidden = false;
        // Results still describe the original search or cursor. Never splice new
        // images into a filtered page or claim an old count is the updated total.
        const empty = workspace.querySelector('.media-empty');
        if (empty && !location.search) empty.hidden = true;
        const emptyForm = form.closest('details[data-empty-library]');
        if (emptyForm && !form.elements.asset.files.length && !form.elements.alt_text.value && !form.contains(document.activeElement)) {
            emptyForm.open = false;
        }
        const count = workspace.querySelector('.media-results > p');
        if (count && !location.search) count.textContent = 'Previously loaded images';
    }

    function build() {
        dialog = batch.querySelector('template').content.firstElementChild.cloneNode(true);
        apply = dialog.querySelector('[data-batch-apply]');
        summary = dialog.querySelector('[data-batch-status]');
        batch.append(dialog);
        queue = photoQueue(dialog.querySelector('.photo-queue'), {
            source, button: apply, signal: lifetime.signal, library: base,
            capacity: () => 12 - confirmed.length,
            current: () => dialog.open && form.isConnected && form.dataset.serviceId === workspace.dataset.serviceId,
            changed: update,
            saved(result, bytes) {
                addedBytes += bytes;
                confirmed.push(result);
                showReceipt();
                return result.reused ? 'Already in Media' : 'Saved to Media';
            },
            complete(_receipts, _cleared = false, restoreFocus = true) {
                apply.disabled = false;
                apply.textContent = 'Done';
                summary.textContent = 'Ready to use in Builder, articles and products.';
                if (pageForm && confirmed.length && !state.pending && !state.running) {
                    if (dialog.open) apply.before(pageForm);
                    else photos.before(pageForm);
                    pageForm.hidden = false;
                }
                if (dialog.open && restoreFocus) apply.focus();
            },
        });
        // Cancel local preparation and mark an in-flight upload to pause before
        // the dialog closes. The native close event is delivered asynchronously.
        const close = () => {
            queue.pause();
            dialog.close();
        };
        dialog.querySelector('[data-batch-close]').addEventListener('click', close);
        dialog.addEventListener('cancel', () => queue.pause());
        dialog.addEventListener('close', () => {
            // A queued close notification must not pause a newly reopened retry.
            if (dialog.open) return;
            queue.pause();
            if (pageForm && !pageForm.hidden) photos.before(pageForm);
        });
        apply.addEventListener('click', () => {
            if (state.pending) queue.submit();
            else close();
        });
    }

    open.addEventListener('click', () => {
        if (!dialog) build();
        if (!state.pending && !state.running) {
            confirmed = [];
            queue.reset();
        }
        dialog.showModal();
        if (state.pending) dialog.querySelector('.queue-row:not([data-state="saved"]) input:not(:disabled)')?.focus();
        else queue.focus();
    });
    window.addEventListener('beforeunload', event => {
        if (state.pending || state.running) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    window.addEventListener('pagehide', event => {
        if (event.persisted) queue?.pause();
        else lifetime.abort();
    });
}

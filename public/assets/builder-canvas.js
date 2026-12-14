// The page form owns all edits. The canvas is a disposable view, never a second
// draft, and receives only the current block stack and two presentation fields.
export function openCanvas({form, list, payload, template, read, select, move, restoreHistory, finish}) {
    const dialog = template.content.querySelector('dialog').cloneNode(true);
    const find = selector => dialog.querySelector(selector);
    const picker = find('#visual-section');
    const fields = find('.visual-fields');
    const preview = find('[data-canvas-preview]');
    const status = find('[data-canvas-status]');
    const retry = find('[data-canvas-retry]');
    const save = find('[data-canvas-save]');
    const submit = form.querySelector('#builder-save-button');
    const saving = new MutationObserver(() => { save.disabled = submit.disabled; });
    const undo = find('[data-canvas-undo]');
    const redo = find('[data-canvas-redo]');
    const up = find('[data-canvas-up]');
    const down = find('[data-canvas-down]');
    const add = find('[data-canvas-add]');
    const expand = find('[data-canvas-expand]');
    const inspector = find('.visual-inspector');
    const devices = dialog.querySelectorAll('[data-device]');
    const lifetime = new AbortController();
    const service = form.dataset.serviceId;
    if (!/^[1-9]\d*$/.test(service)) throw new Error('Missing website');

    let index = read().index;
    let card;
    let activeFrame;
    let pendingFrame;
    let pending;
    let delay;
    let generation = 0;
    let size = 'fit';

    function resize() {
        preview.style.maxWidth = size === 'fit' ? 'none' : size + 'px';
        const available = preview.clientWidth;
        if (!available) return;
        const width = size === 'fit' ? available : Number(size);
        const scale = Math.min(1, available / width);
        const height = Math.floor(preview.clientHeight / scale);
        preview.style.setProperty('--frame-width', width + 'px');
        preview.style.setProperty('--frame-height', height + 'px');
        preview.style.setProperty('--frame-scale', String(scale));
        find('[data-canvas-width]').textContent = width + ' px';
    }

    function updateControls() {
        const state = read();
        const option = picker.options[index];
        if (option && option.textContent !== state.labels[index]) option.textContent = state.labels[index];
        undo.disabled = !state.undo;
        redo.disabled = !state.redo;
        up.disabled = index === 0;
        down.disabled = index === state.labels.length - 1;
        add.disabled = state.labels.length >= 30;
    }

    function selectInPreview(scroll) {
        const doc = activeFrame?.contentDocument;
        if (!doc) return;
        doc.querySelector('[data-selected]')?.removeAttribute('data-selected');
        const target = doc.querySelector('[data-canvas-block="' + index + '"]');
        if (target) {
            if (!inspector.hidden) target.setAttribute('data-selected', '');
            if (scroll) doc.defaultView.scrollTo(0, target.offsetTop);
        }
        if (!retry.hidden || preview.getAttribute('aria-busy') === 'true') return;
        if (inspector.hidden) {
            status.textContent = 'Content preview · Links and forms are off.';
            return;
        }
        status.textContent = target ? 'Select a block on the page to edit it.' : 'This block is hidden or has no visible content.';
    }

    function toggleInspector() {
        inspector.hidden = !inspector.hidden;
        dialog.classList.toggle('preview-only', inspector.hidden);
        expand.title = inspector.hidden ? 'Show editing controls' : 'Hide editing controls';
        expand.setAttribute('aria-label', expand.title);
        expand.setAttribute('aria-expanded', String(!inspector.hidden));
        resize();
        selectInPreview(true);
    }

    // Move the existing controls. Copying values would lose composition state,
    // undo grouping, in-flight media choices and the typed block bindings.
    function releaseFields() {
        if (card) card.append(...fields.children);
        card = null;
    }

    function inspect(next, scroll = true) {
        releaseFields();
        index = next;
        select(index);
        picker.value = String(index);
        card = list.children[index];
        fields.append(card.querySelector('.studio-canvas'), card.querySelector('.studio-settings'));
        fields.scrollTop = 0;
        inspector.scrollTop = 0;
        updateControls();
        selectInPreview(scroll);
    }

    function rebuild(next) {
        const {labels} = read();
        if (!labels.length) { close(); return; }
        picker.replaceChildren(...labels.map((label, i) => new Option(label, String(i))));
        inspect(Math.min(next, labels.length - 1));
    }

    function cancelRefresh() {
        generation++;
        clearTimeout(delay);
        pending?.abort();
        pendingFrame?.remove();
        pendingFrame = null;
    }

    function close(insert = false) {
        if (lifetime.signal.aborted) return;
        lifetime.abort();
        cancelRefresh();
        observer.disconnect();
        saving.disconnect();
        releaseFields();
        dialog.close();
        dialog.remove();
        finish(index, insert);
    }

    function saveDraft() {
        if (!submit || submit.disabled) return;
        close();
        // Restore every field before the existing validation and save handlers run.
        submit.click();
    }

    function failed(message, canRetry = true) {
        preview.setAttribute('aria-busy', 'false');
        retry.hidden = !canRetry;
        activeFrame?.remove();
        activeFrame = null;
        status.textContent = message;
    }

    function entryControl(target) {
        // Incomplete items don't render, so the element's visual position is
        // not necessarily its position among the editor's inputs.
        const entry = target.closest('.builder-entry, .builder-price-card, .builder-fact-list li, .builder-faq-entries details');
        if (!entry) return null;
        const marker = entry.matches('[data-canvas-entry]') ? entry : entry.querySelector('[data-canvas-entry]');
        const position = marker?.dataset.canvasEntry;
        if (!position || !/^\d+$/.test(position)) return null;
        const group = fields.querySelector('[data-editor-entry="' + position + '"]');
        if (!group) return null;
        if (target.closest('img, .canvas-image-note')) return group.querySelector('.studio-media-controls summary');
        const properties = [
            ['.builder-entry-action, .builder-price-action', 'button'],
            ['.builder-price-value', 'price'],
            ['.builder-price-unit', 'unit'],
            ['.builder-price-badge', 'badge'],
            ['.builder-price-features', 'features'],
            ['.builder-faq-entries .content-copy', 'answer'],
            ['.content-copy', 'body'],
            ['figcaption span', 'role'],
            ['figcaption', 'name'],
            ['.builder-fact-list span', 'label'],
        ];
        const field = properties.find(([selector]) => target.closest(selector))?.[1];
        return group.querySelector('[data-entry-property="' + field + '"]') ?? group.querySelector('[data-entry-property]');
    }

    function focusProperty(target) {
        let control = entryControl(target);
        if (!control && target.closest('.gallery-card')) {
            const photos = target.closest('.gallery-grid')?.querySelectorAll('.gallery-card');
            if (photos) {
                const position = Array.from(photos).indexOf(target.closest('.gallery-card'));
                control = fields.querySelectorAll('[data-photo-focus]')[position];
            }
        }
        if (!control) {
            if (target.closest('img, .hero-image, .canvas-image-note')) {
                control = fields.querySelector('.studio-media-controls summary');
            } else if (target.closest('.button')) {
                control = fields.querySelector('.studio-link-field input');
            } else if (target.closest('.lead')) {
                control = fields.querySelector('.studio-subheading-field input');
            } else if (target.closest('.content-copy, .feature-list')) {
                control = fields.querySelector('.studio-body-field textarea, .studio-copy > .studio-field textarea');
            }
        }
        control ??= fields.querySelector('.studio-heading-field input');
        if (!control) return;
        for (let node = control.parentElement; node && node !== fields; node = node.parentElement) {
            if (node.tagName === 'DETAILS') node.open = true;
        }
        control.focus({preventScroll: true});
        control.scrollIntoView({block: 'nearest'});
    }

    function display(html, version, scroll) {
        const frame = document.createElement('iframe');
        frame.title = 'Editable block preview';
        // No scripts, form submissions, popups or top-level navigation. The
        // parent needs DOM access to select a block and restore scroll.
        frame.setAttribute('sandbox', 'allow-same-origin');
        frame.setAttribute('referrerpolicy', 'no-referrer');
        frame.tabIndex = -1;
        frame.style.visibility = 'hidden';
        pendingFrame = frame;
        frame.addEventListener('load', () => {
            if (version !== generation) return;
            const doc = frame.contentDocument;
            if (!doc?.querySelector('main')) {
                frame.remove();
                failed('Preview unavailable. Your edits are still in the page.');
                return;
            }
            const style = doc.createElement('style');
            style.textContent = [
                '[data-canvas-block] a { cursor: inherit }',
                '.canvas-image-note { display: grid; place-items:center; text-align:center; padding:1rem; min-height:7rem; background:#f1ecea; color:#372f31; border:1px dashed currentColor; border-radius:1rem; font:600 .95rem/1.4 system-ui }',
                'body:has([data-selected]) [data-canvas-block]:hover { outline: 2px dashed #b51b34; outline-offset: -3px }',
                '[data-canvas-block][data-selected] { outline: 3px solid #c32440; outline-offset: -3px; box-shadow: inset 0 0 0 4px #fff }',
            ].join('\n');
            doc.head.append(style);
            // The preview policy permits local images only. Keep the editing
            // target usable even when a link is external or a local file is gone.
            for (const image of Array.from(doc.images)) {
                const unavailable = message => {
                    const note = doc.createElement('span');
                    note.className = 'canvas-image-note';
                    note.textContent = message;
                    image.replaceWith(note);
                };
                if (new URL(image.src, location.href).origin !== location.origin) {
                    unavailable('External image hidden in this preview');
                } else if (image.complete && !image.naturalWidth) {
                    unavailable('Image unavailable');
                } else {
                    image.addEventListener('error', () => unavailable('Image unavailable'), {once: true});
                }
            }
            doc.querySelectorAll('button, input, textarea, select').forEach(el => { el.inert = true; });
            doc.querySelectorAll('summary').forEach(el => { el.tabIndex = -1; });
            doc.querySelectorAll('a, form').forEach(el => {
                el.removeAttribute('href');
                el.removeAttribute('action');
            });
            doc.addEventListener('click', event => {
                event.preventDefault();
                const target = event.target.closest('[data-canvas-block]');
                if (!target || version !== generation) return;
                const question = event.target.closest('.builder-faq-entries summary');
                if (question) question.parentElement.open = !question.parentElement.open;
                if (inspector.hidden) return;
                const id = Number(target.dataset.canvasBlock);
                if (!Number.isInteger(id) || id < 0 || id >= list.children.length) return;
                inspect(id, false);
                focusProperty(event.target);
            });
            if (!scroll && activeFrame) {
                for (const question of activeFrame.contentDocument.querySelectorAll('details[open] summary[data-canvas-entry]')) {
                    const block = question.closest('[data-canvas-block]').dataset.canvasBlock;
                    const current = doc.querySelector('[data-canvas-block="' + block + '"] summary[data-canvas-entry="' + question.dataset.canvasEntry + '"]');
                    if (current) current.parentElement.open = true;
                }
            }
            const previousY = activeFrame?.contentWindow.scrollY ?? 0;
            activeFrame?.remove();
            activeFrame = frame;
            pendingFrame = null;
            frame.style.visibility = '';
            if (!scroll) frame.contentWindow.scrollTo(0, previousY);
            preview.setAttribute('aria-busy', 'false');
            selectInPreview(scroll);
        }, {once: true});
        frame.srcdoc = html;
        preview.append(frame);
    }

    async function refresh(version, scroll) {
        const abort = new AbortController();
        pending = abort;
        const timeout = setTimeout(() => abort.abort(), 12000);
        try {
            const response = await fetch('/services/' + service + '/builder/canvas', {
                method: 'POST', mode: 'same-origin', credentials: 'same-origin', redirect: 'error',
                headers: {Accept: 'application/json'}, cache: 'no-store', signal: abort.signal,
                body: new URLSearchParams({
                    _csrf: form.elements.namedItem('_csrf').value,
                    page_id: form.dataset.pageId,
                    title: form.elements.namedItem('title').value,
                    accent_color: form.elements.namedItem('accent_color').value,
                    block_stack_json: payload.value,
                }),
            });
            if (version !== generation) return;
            if (response.status === 403 || response.status === 404) {
                failed('Check your session and website access before continuing.', false);
                return;
            }
            if (response.status === 413) {
                failed('Shorten this page to preview it. Your edits are still here.', false);
                return;
            }
            const result = await response.json();
            if (version !== generation) return;
            if (response.status === 422) {
                failed(typeof result.message === 'string' ? result.message : 'Check your block settings to preview this page.', false);
                return;
            }
            if (!response.ok || typeof result.html !== 'string') throw new Error('Preview unavailable');
            display(result.html, version, scroll);
        } catch {
            if (version === generation) failed('Preview unavailable. Your edits are still in the page.');
        } finally {
            clearTimeout(timeout);
        }
    }

    function requestPreview(immediate = false) {
        cancelRefresh();
        retry.hidden = true;
        preview.setAttribute('aria-busy', 'true');
        status.textContent = activeFrame ? 'Updating preview…' : 'Preparing preview…';
        const version = generation;
        if (immediate) refresh(version, true);
        else delay = setTimeout(() => refresh(version, !activeFrame), 420);
    }

    function changeOrder(next) {
        releaseFields();
        move(index, next);
        rebuild(next);
        requestPreview(true);
    }
    function step(direction) {
        releaseFields();
        restoreHistory(direction);
        rebuild(read().index);
        if (dialog.open) requestPreview(true);
    }
    expand.addEventListener('click', toggleInspector);
    picker.addEventListener('change', () => inspect(Number(picker.value)));
    up.addEventListener('click', () => changeOrder(index - 1));
    down.addEventListener('click', () => changeOrder(index + 1));
    undo.addEventListener('click', () => step(-1));
    redo.addEventListener('click', () => step(1));
    add.addEventListener('click', () => close(true));
    retry.addEventListener('click', () => requestPreview(true));
    save.hidden = !submit;
    if (submit) {
        save.textContent = submit.textContent.trim();
        save.disabled = submit.disabled;
        save.addEventListener('click', saveDraft);
    }
    find('[data-canvas-done]').addEventListener('click', () => close());
    dialog.addEventListener('cancel', event => { event.preventDefault(); close(); });
    dialog.addEventListener('keydown', event => {
        if (event.isComposing || event.altKey || !(event.ctrlKey || event.metaKey)) return;
        const key = event.key.toLowerCase();
        if (key === 's') {
            event.preventDefault();
            event.stopPropagation();
            saveDraft();
        } else if (!event.target.closest('input,textarea,select') && (key === 'z' || key === 'y')) {
            event.preventDefault();
            const forward = key === 'y' || event.shiftKey;
            if (!(forward ? redo : undo).disabled) step(forward ? 1 : -1);
        }
    });
    devices.forEach(button => button.addEventListener('click', () => {
        size = button.dataset.device;
        devices.forEach(control => control.setAttribute('aria-pressed', String(control === button)));
        resize();
        selectInPreview(true);
    }));
    const observer = new ResizeObserver(resize);
    document.body.append(dialog);
    try {
        dialog.showModal();
        rebuild(index);
        resize();
        observer.observe(preview);
        if (submit) saving.observe(submit, {attributes: true, attributeFilter: ['disabled']});
        form.addEventListener('builder:block-change', () => {
            updateControls();
            requestPreview();
        }, {signal: lifetime.signal});
        requestPreview(true);
    } catch (error) {
        close();
        throw error;
    }
}

import {createCanvasTextEditor, canvasTextStyles} from './builder-canvas-text.js?v=1';
import {createInspector} from './builder-canvas-inspector.js?v=1';
import {createCanvasTools} from './builder-canvas-tools.js?v=1';
import {connectCanvasSave} from './builder-canvas-save.js?v=1';

// The page form owns all edits. The canvas is a disposable view, never a second
// draft, and receives only the current block stack and two presentation fields.
export function openCanvas({form, list, payload, template, read, select, move, restoreHistory, library, finish}) {
    const dialog = template.content.querySelector('dialog').cloneNode(true);
    const find = selector => dialog.querySelector(selector);
    const picker = find('#visual-section');
    const fields = find('.visual-fields');
    const preview = find('[data-canvas-preview]');
    const status = find('[data-canvas-status]');
    const retry = find('[data-canvas-retry]');
    const undo = find('[data-canvas-undo]');
    const redo = find('[data-canvas-redo]');
    const up = find('[data-canvas-up]');
    const down = find('[data-canvas-down]');
    const add = find('[data-canvas-add]');
    const visibility = find('[data-canvas-visibility]');
    const copy = find('[data-canvas-duplicate]');
    const remove = find('[data-canvas-remove]');
    const devices = dialog.querySelectorAll('[data-device]');
    const lifetime = new AbortController();
    const {signal} = lifetime;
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
    let changingStack = false;
    let refreshAfterTyping = false;
    const inspector = createInspector(dialog, signal);
    const inline = createCanvasTextEditor({
        save: () => saving.save(),
        onActiveChange(active, dirty) {
            saving.editing(active && dirty);
            // A late response must never replace an active caret. An interrupted
            // refresh is still due even if the author cancels inline editing.
            if (active && preview.getAttribute('aria-busy') === 'true') {
                cancelRefresh();
                refreshAfterTyping = true;
                preview.setAttribute('aria-busy', 'false');
            }
            if (!active && refreshAfterTyping) requestPreview();
        },
    });
    const saving = connectCanvasSave({form, dialog, close, commit: inline.commit, signal});
    const tools = createCanvasTools({
        dialog, library, read, signal, commit: inline.commit,
        pick(next) { inspect(next); picker.focus(); },
        reorder(from, to) {
            changeStack(() => move(from, to));
        },
        inserted() {
            rebuild(read().index);
            inspector.show('content');
            requestPreview(true);
            picker.focus();
        },
    });
    function resize() {
        preview.style.maxWidth = size === 'fit' ? 'none' : size + 'px';
        const available = preview.clientWidth;
        if (!available) return;
        const width = size === 'fit' ? Math.max(320, available) : Number(size);
        const scale = Math.min(1, available / width);
        const height = Math.floor(preview.clientHeight / scale);
        preview.style.setProperty('--frame-width', width + 'px');
        preview.style.setProperty('--frame-height', height + 'px');
        preview.style.setProperty('--frame-scale', String(scale));
        find('[data-canvas-width]').textContent = width + ' px';
    }

    function updateControls() {
        const state = read();
        const block = state.blocks[index];
        const count = state.blocks.length;
        const option = picker.options[index];
        if (block && option && option.textContent !== state.labels[index]) option.textContent = state.labels[index];
        find('[data-block-count]').textContent = count ? (index + 1) + ' / ' + count : '0 / 30';
        undo.disabled = !state.undo;
        redo.disabled = !state.redo;
        up.disabled = !index;
        down.disabled = index >= count - 1;
        add.disabled = count >= 30;
        add.title = add.disabled ? 'A page can have up to 30 blocks' : 'Add a block before or after this one';
        find('[data-canvas-layers]').disabled = !count;
        copy.disabled = !card || card.querySelector('[data-block-action="duplicate"]').disabled;
        remove.disabled = !card;
        visibility.disabled = !card?.querySelector('[data-block-action="visibility"]');
        visibility.title = block?.draft ? 'Include selected block in next publish' : 'Keep selected block in draft only';
        visibility.setAttribute('aria-label', visibility.title);
        visibility.setAttribute('aria-pressed', String(Boolean(block?.draft)));
        tools.update();
    }

    // An incomplete section has no public HTML. Mark only the selected gap,
    // in source order, without inventing a sample block or altering the draft.
    function guideFor(doc, block) {
        const help = {
            faq: 'Add a question and its answer.',
            facts: 'Enter a value and a label for the first fact.',
            process: 'Give the first step a heading and a description.',
            cards: 'Give the first card a heading and a description.',
            testimonials: 'Enter a quote and the name of the person who said it.',
            pricing: 'Name the first package and add its price.',
            gallery: 'Choose a photo for this gallery.',
            features: 'Add your highlights, one per line.',
            form: 'Turn on “Show this contact form” in Content.',
        };
        const guide = doc.createElement('button');
        guide.type = 'button';
        guide.tabIndex = -1;
        guide.dataset.canvasGuide = '';
        const title = doc.createElement('strong');
        title.textContent = block.type + ' · ' + (block.draft ? 'Draft only' : 'Set up this block');
        const detail = block.draft ? 'This block stays off the published page. Edit its content or change its visibility.'
            : help[block.kind] || 'Add a heading or text to see your content here.';
        guide.append(title, detail);
        const main = doc.querySelector('main');
        const next = [...main.querySelectorAll(':scope > [data-canvas-block]')]
            .find(node => Number(node.dataset.canvasBlock) > index);
        main.insertBefore(guide, next || null);
        return guide;
    }

    function selectInPreview(scroll) {
        const doc = activeFrame?.contentDocument;
        if (!doc || activeFrame.inert) return;
        doc.querySelector('[data-canvas-guide]')?.remove();
        doc.querySelector('[data-selected]')?.removeAttribute('data-selected');
        const target = doc.querySelector('[data-canvas-block="' + index + '"]');
        const block = read().blocks[index];
        if (!block) return;
        target?.setAttribute('data-selected', '');
        const selected = target || guideFor(doc, block);
        if (scroll) selected.scrollIntoView({block: 'start'});
        alignInsert(doc);
        if (!retry.hidden || preview.getAttribute('aria-busy') === 'true') return;
        status.textContent = target ? 'Click text to edit. Select other elements for settings.'
            : block.draft ? 'Draft only. This block won’t be published.'
            : 'Complete this block in Content.';
    }

    function inspect(next, scroll = true) {
        inline.commit();
        tools.hide();
        index = next;
        select(index);
        picker.value = String(index);
        card = read().blocks.length ? list.children[index] : null;
        inspector.display(card);
        updateControls();
        selectInPreview(scroll);
    }

    function rebuild(next) {
        const {labels} = read();
        picker.replaceChildren(...labels.map((label, i) => new Option(label, String(i))));
        picker.disabled = !labels.length;
        if (picker.disabled) picker.add(new Option('No blocks yet', '0'));
        inspect(Math.max(0, Math.min(next, labels.length - 1)));
    }

    function cancelRefresh() {
        generation++;
        clearTimeout(delay);
        pending?.abort();
        pendingFrame?.remove();
        pendingFrame = null;
    }

    function close() {
        if (signal.aborted) return;
        inline.commit();
        tools.hide();
        lifetime.abort();
        cancelRefresh();
        observer.disconnect();
        disposeFrame();
        inspector.release();
        dialog.close();
        dialog.remove();
        finish(index);
    }

    function failed(message, canRetry = true) {
        preview.setAttribute('aria-busy', 'false');
        retry.hidden = !canRetry;
        disposeFrame();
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

    function propertyFor(target) {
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
        return control;
    }

    function alignInsert(doc) {
        const button = doc.querySelector('[data-visual-add]');
        if (!button) return;
        const target = doc.querySelector('[data-selected]');
        button.hidden = !target || add.disabled;
        if (button.hidden) return;
        const bottom = target.getBoundingClientRect().bottom + doc.defaultView.scrollY;
        button.style.top = Math.max(0, Math.min(bottom - 22, doc.body.offsetHeight - 44)) + 'px';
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
                '[data-canvas-block]:not([data-selected]):hover { outline: 2px dashed #b51b34; outline-offset: -3px }',
                '[data-canvas-block][data-selected] { outline: 2px solid #c32440; outline-offset: -2px; box-shadow: inset 0 0 0 3px #fff }',
                '[data-visual-add] { position: absolute; z-index: 10; margin:0; padding:0; color:#fff; background:#bb1834; border:3px solid white; box-shadow:0 2px 8px #24162035; cursor:pointer; font:400 27px/1 system-ui; border-radius:50%; width:44px; height:44px; left:50%; transform:translateX(-50%) }',
                '[data-canvas-guide] { box-sizing:border-box; display:grid; place-content:center; gap:.4rem; width:calc(100% - 2rem); margin:1rem; min-height:10rem; padding:1rem; border:2px dashed #bb1834; border-radius:.75rem; background:#fff6f7; color:#5a3842; cursor:pointer; font:400 .95rem/1.45 system-ui; text-align:center; overflow-wrap:anywhere }',
                '[data-canvas-guide] strong { color:#a11530; font:650 1rem/1.35 system-ui }',
                '[data-visual-add]:hover { background:#86122a }',
                '[data-visual-add][hidden] { display:none }',
                canvasTextStyles,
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
            // Keep the insertion affordance out of the actual page sections.
            // The same command is always reachable from the main toolbar.
            const insert = doc.createElement('button');
            insert.type = 'button';
            insert.textContent = '+';
            insert.title = 'Add block here';
            insert.dataset.visualAdd = '';
            insert.tabIndex = -1;
            insert.hidden = true;
            doc.body.append(insert);
            const position = new ResizeObserver(() => alignInsert(doc));
            position.observe(doc.body);
            frame.addEventListener('canvas-dispose', () => position.disconnect(), {once: true});
            doc.addEventListener('click', event => {
                if (event.target.closest('[data-canvas-text]')) return;
                event.preventDefault();
                if (frame !== activeFrame || frame.inert) return;
                inline.commit();
                if (event.target === insert) { tools.openLibrary(); return; }
                if (event.target.closest('[data-canvas-guide]')) {
                    tools.hide();
                    inspector.startBlock(read().blocks[index]);
                    return;
                }
                const target = event.target.closest('[data-canvas-block]');
                if (!target) return;
                const question = event.target.closest('.builder-faq-entries summary');
                if (question) question.parentElement.open = !question.parentElement.open;
                const id = Number(target.dataset.canvasBlock);
                if (!Number.isInteger(id) || id < 0 || id >= read().blocks.length) return;
                if (index !== id) inspect(id, false);
                tools.hide();
                const control = propertyFor(event.target);
                inspector.show('content');
                if (!control || !inline.begin(event.target, target, control)) inspector.reveal(control);
            });
            doc.addEventListener('keydown', event => {
                if (event.target.closest('[data-canvas-text]')) return;
                if (event.key === 'Escape') {
                    event.preventDefault();
                    if (tools.open) tools.hide();
                    else close();
                } else shortcuts(event);
            });
            if (!scroll && activeFrame) {
                for (const question of activeFrame.contentDocument.querySelectorAll('details[open] summary[data-canvas-entry]')) {
                    const block = question.closest('[data-canvas-block]').dataset.canvasBlock;
                    const current = doc.querySelector('[data-canvas-block="' + block + '"] summary[data-canvas-entry="' + question.dataset.canvasEntry + '"]');
                    if (current) current.parentElement.open = true;
                }
            }
            const previousY = activeFrame?.contentWindow.scrollY ?? 0;
            disposeFrame();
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

    function disposeFrame() {
        if (!activeFrame) return;
        activeFrame.dispatchEvent(new Event('canvas-dispose'));
        activeFrame.remove();
        activeFrame = null;
    }

    function requestPreview(immediate = false) {
        cancelRefresh();
        if (inline.active) {
            refreshAfterTyping = true;
            return;
        }
        refreshAfterTyping = false;
        retry.hidden = true;
        const empty = !read().blocks.length;
        find('.visual-blank').hidden = !empty;
        preview.hidden = empty;
        if (empty) {
            disposeFrame();
            preview.setAttribute('aria-busy', 'false');
            status.textContent = 'Empty page';
            find('[data-canvas-width]').textContent = '';
            return;
        }
        // After reordering, positions in the old document no longer identify
        // the same blocks. Do not accept selection from that old document.
        if (immediate && activeFrame) activeFrame.inert = true;
        resize();
        preview.setAttribute('aria-busy', 'true');
        status.textContent = activeFrame ? 'Updating preview…' : 'Preparing preview…';
        const version = generation;
        if (immediate) refresh(version, true);
        else delay = setTimeout(() => refresh(version, !activeFrame), 420);
    }

    function changeStack(action) {
        inline.commit();
        tools.hide();
        inspector.release();
        changingStack = true;
        try {
            action();
        } finally {
            changingStack = false;
            rebuild(read().index);
        }
        requestPreview(true);
        if (!card) add.focus();
        else if (dialog.querySelector(':focus')?.disabled || !dialog.querySelector(':focus')) picker.focus();
    }

    function step(direction) {
        if (!(direction > 0 ? redo : undo).disabled) changeStack(() => restoreHistory(direction));
    }

    function shortcuts(event) {
        if (event.defaultPrevented || event.isComposing || event.altKey || !(event.ctrlKey || event.metaKey)) return;
        const key = event.key.toLowerCase();
        if (key === 's') {
            event.preventDefault();
            event.stopPropagation();
            saving.save();
        } else if (!event.target.closest('input,textarea,select,[contenteditable]') && (key === 'z' || key === 'y')) {
            event.preventDefault();
            step(key === 'y' || event.shiftKey ? 1 : -1);
        }
    }

    dialog.classList.toggle('visual-no-links', form.elements.namedItem('access_visibility')?.value === 'members');
    dialog.style.setProperty('--site-accent', form.elements.namedItem('accent_color').value);
    find('[data-canvas-page]').textContent = form.elements.namedItem('title').value.trim() || 'Untitled page';
    find('[data-canvas-setup]').addEventListener('click', () => {
        close();
        form.elements.namedItem('title').focus({preventScroll: true});
        form.querySelector('#builder-page-identity').scrollIntoView({block: 'center'});
    });
    picker.addEventListener('change', () => inspect(Number(picker.value)));
    up.addEventListener('click', () => changeStack(() => move(index, index - 1)));
    down.addEventListener('click', () => changeStack(() => move(index, index + 1)));
    for (const [button, name] of [[copy, 'duplicate'], [visibility, 'visibility'], [remove, 'remove']]) {
        button.addEventListener('click', () => {
            // Reuse the original command with its per-type restrictions, history
            // and focus target instead of implementing a parallel editing model.
            const action = card?.querySelector('[data-block-action="' + name + '"]');
            if (action && !action.disabled) changeStack(() => action.click());
        });
    }
    undo.addEventListener('click', () => step(-1));
    redo.addEventListener('click', () => step(1));
    retry.addEventListener('click', () => requestPreview(true));
    find('[data-canvas-done]').addEventListener('click', close);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (inline.active) inline.cancel();
        else if (tools.open) tools.hide();
        else close();
    });
    dialog.addEventListener('keydown', shortcuts);
    function setDevice(width) {
        size = width;
        devices.forEach(control => control.setAttribute('aria-pressed', String(control.dataset.device === size)));
        resize();
    }
    devices.forEach(button => button.addEventListener('click', () => {
        inline.commit();
        tools.hide();
        setDevice(button.dataset.device);
        selectInPreview(true);
    }));
    const observer = new ResizeObserver(resize);
    document.body.append(dialog);
    try {
        dialog.showModal();
        rebuild(index);
        // On a laptop the inspector consumes enough width to trigger the
        // site's tablet breakpoints. Show desktop at scale when it is legible.
        const available = preview.clientWidth;
        setDevice(available >= 750 && available < 1200 ? '1200' : 'fit');
        observer.observe(preview);
        window.addEventListener('beforeunload', event => {
            if (!inline.dirty) return;
            event.preventDefault();
            event.returnValue = '';
        }, {signal});
        form.addEventListener('builder:block-change', () => {
            // Insertions replace the source cards immediately after this event.
            // The picker owns reselecting the inserted block once those exist.
            if (changingStack || read().blocks.length !== picker.options.length || picker.disabled) return;
            updateControls();
            requestPreview();
        }, {signal});
        requestPreview(true);
        if (picker.disabled) add.focus();
        dialog.scrollTop = 0;
    } catch (error) {
        close();
        throw error;
    }
}

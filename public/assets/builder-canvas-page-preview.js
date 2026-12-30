import {makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {websiteDevices} from './builder-website-devices.js?v=photo-stack-release-composed-20261230';
import {previewBlocks} from './builder-website-blocks.js?v=2';

export function connectPagePreview(options) {
    const {dialog, prepare} = options;
    for (const button of dialog.querySelectorAll('[data-canvas-review]')) {
        button.addEventListener('click', () => {
            prepare();
            openPreview(options);
        });
    }
}

// Every visit gets a fresh set of controls and a single snapshot, even when
// the owner opens two widths. The working canvas keeps its own device.
function openPreview({dialog, render, signal, publish, payload, read, device, canvasFor, select}) {
    const review = dialog.querySelector('[data-draft-review]').content.querySelector('dialog').cloneNode(true);
    const find = selector => review.querySelector(selector);
    const viewport = find('.wpv-viewport');
    const note = find('[data-review-note]');
    const state = find('[data-review-state]');
    const retry = find('[data-review-retry]');
    const back = find('[data-review-back]');
    const next = find('[data-review-next]');
    const devices = websiteDevices(review, device() || 'fit');
    const picker = previewBlocks(review, devices, next, find('#review-disclaimer'));
    const observer = new ResizeObserver(devices.resize);
    let current;
    let timer;
    let pending;

    function stop() {
        clearTimeout(timer);
        current?.abort();
        current = null;
        pending?.disconnect();
        picker.reset();
        devices.reset();
        viewport.replaceChildren();
        next.hidden = true;
    }

    function close() {
        stop();
        observer.disconnect();
        signal.removeEventListener('abort', close);
        review.close();
        review.remove();
        if (signal.aborted) return;
        // Rotation may move the preview command from the header to the rail.
        const buttons = Array.from(dialog.querySelectorAll('[data-canvas-review]'));
        buttons.find(button => button.getClientRects().length)?.focus({preventScroll: true});
    }

    function escape() {
        if (!picker.cancel()) close();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            escape();
        } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    }

    function fail(message, canRetry = true) {
        stop();
        viewport.setAttribute('aria-busy', 'false');
        state.textContent = message;
        retry.hidden = !canRetry;
    }

    // The visitor view deliberately has no editing markers. Take positions
    // from the same stack rendered in the editor, including gaps for draft-only
    // or incomplete blocks. A pending editor render can finish after this one.
    function offerEditing(doc, stack) {
        const canvas = canvasFor(stack);
        if (!canvas) return;
        pending.disconnect();
        const blocks = [...canvas.querySelectorAll('main > section[data-builder-block]')];
        const draft = read().blocks;
        const positions = blocks.map(block => block.dataset.canvasBlock);
        if (positions.some(i => !/^(0|[1-9]\d?)$/.test(i) || !draft[i] || draft[i].draft)) return;
        picker.attach(doc, positions.map(i => Number(i) + 1), {
            edit(index) {
                if (canvasFor(stack) !== canvas) {
                    picker.reset();
                    find('[data-website-note]').textContent = 'The draft changed. Reopen Preview to choose a block.';
                    back.focus();
                    return;
                }
                close();
                select(index);
            },
        });
    }

    function display(html, request, stack, photos) {
        function configure(doc) {
            makeReadOnly(doc, photos);
            doc.addEventListener('keydown', shortcuts);
            doc.addEventListener('click', picker.pick);
            picker.wire(doc);
        }

        const frame = previewFrame('Full page preview');
        frame.style.visibility = 'hidden';
        frame.addEventListener('load', () => {
            if (current !== request) return;
            clearTimeout(timer);
            const doc = frame.contentDocument;
            if (!doc?.querySelector('main') || doc.querySelector('[data-canvas-block]')) {
                fail('Page preview unavailable. Return to the editor or try again.');
                return;
            }
            configure(doc);
            devices.attach(frame, null, null, configure);
            pending = new MutationObserver(() => offerEditing(doc, stack));
            pending.observe(dialog.querySelector('[data-canvas-preview]'), {attributeFilter: ['aria-busy']});
            offerEditing(doc, stack);
            frame.style.visibility = '';
            viewport.setAttribute('aria-busy', 'false');
            note.hidden = true;
            next.hidden = false;
        }, {once: true});
        frame.srcdoc = html;
        viewport.replaceChildren(frame);
    }

    async function load() {
        stop();
        const request = new AbortController();
        const stack = payload.value;
        current = request;
        const message = 'Couldn’t load the page. Your edits are still in the editor.';
        timer = setTimeout(() => fail(message), 12000);
        note.hidden = false;
        viewport.setAttribute('aria-busy', 'true');
        state.textContent = 'Preparing page preview…';
        if (retry === document.activeElement) back.focus();
        retry.hidden = true;
        try {
            const {issue, html, photos} = await render(request.signal, {view: 'page', blocks: stack});
            if (current !== request) return;
            if (issue) fail(issue, false);
            else display(html, request, stack, photos);
        } catch {
            if (current === request) fail(message);
        }
    }

    review.addEventListener('keydown', shortcuts);
    review.addEventListener('cancel', event => {
        event.preventDefault();
        event.stopPropagation();
        escape();
    });
    next.addEventListener('click', () => {
        close();
        publish();
    });
    back.addEventListener('click', close);
    retry.addEventListener('click', load);
    signal.addEventListener('abort', close, {once: true});
    find('[data-review-title]').textContent = dialog.querySelector('[data-canvas-page]').textContent;
    dialog.append(review);
    review.showModal();
    back.focus();
    observer.observe(find('.wpv-surfaces'));
    load();
}

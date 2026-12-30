import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// The same read-only canvas request includes both the unsaved draft and
// the proposed entries. Never post back markup read from the preview.
export function selectionPreview({panel, render, plan, signal, shortcuts, locate}) {
    const find = selector => panel.querySelector(selector);
    const viewport = find('[data-selection-preview]');
    const message = find('[data-selection-message]');
    const width = find('[data-selection-width]');
    const retry = find('[data-selection-retry]');
    const missing = find('.selection-missing');
    const controls = panel.querySelectorAll('[data-selection-size]');
    const observer = new ResizeObserver(resize);
    let size = 'fit';
    let current, frame, timer, target;

    function resize() {
        if (panel.dataset.view !== 'preview') return;
        width.textContent = fitPreview(viewport, size);
        // Rotation or a device switch can change the height of every block
        // above the selection. Measure it in the newly fitted document.
        if (frame) reveal(target);
    }

    function stop() {
        current?.abort();
        clearTimeout(timer);
        frame = null;
        missing.hidden = true;
        viewport.replaceChildren();
        viewport.setAttribute('aria-busy', 'false');
    }

    function notice(text, canRetry = false) {
        message.textContent = text;
        message.parentElement.hidden = !text;
        retry.hidden = !canRetry;
    }

    function reveal(index) {
        target = index;
        const doc = frame?.contentDocument;
        if (!doc) return;
        doc.querySelector('[data-selected-preview]')?.removeAttribute('data-selected-preview');
        const block = doc.querySelector('[data-canvas-block="' + index + '"]');
        missing.hidden = Boolean(block);
        if (!block) return;
        block.setAttribute('data-selected-preview', '');
        const win = doc.defaultView;
        const {top, height} = block.getBoundingClientRect();
        win.scrollTo(0, top + win.scrollY - Math.max(0, (win.innerHeight - height) / 2));
    }

    function failure(text, canRetry = true) {
        stop();
        notice(text, canRetry);
    }

    async function show(index) {
        stop();
        target = index;
        const {issue, blocks, offset, length} = plan();
        if (issue) return failure(issue, false);
        const request = current = new AbortController();
        const active = request.signal;
        viewport.setAttribute('aria-busy', 'true');
        notice('Preparing your page…');
        resize();
        timer = setTimeout(() => failure('The preview took too long. Your selection is still here.'), 15000);
        try {
            const result = await render(active, {view: 'editor', blocks: JSON.stringify(blocks)});
            if (active.aborted) return;
            if (result.issue) return failure(result.issue);
            const next = previewFrame('Preview with selected blocks');
            next.hidden = true;
            const loaded = new Promise(resolve => {
                next.addEventListener('load', resolve, {once: true});
                active.addEventListener('abort', resolve, {once: true});
            });
            next.srcdoc = result.html;
            viewport.replaceChildren(next);
            await loaded;
            if (active.aborted) return;
            const {issue: changed} = plan();
            if (changed) return failure(changed, false);
            const doc = next.contentDocument;
            if (!doc?.querySelector('body > main') || doc.querySelector('script, form')) {
                return failure('The page preview could not be verified.');
            }
            makeReadOnly(doc, result.photos);
            doc.addEventListener('keydown', shortcuts);
            const style = doc.createElement('style');
            style.textContent = '[data-selected-preview]{outline:3px solid #bf1835;outline-offset:-3px;box-shadow:inset 0 0 0 4px white}' +
                '[data-selection-target]{cursor:pointer}';
            doc.head.append(style);
            for (let i = 0; i < length; i++) {
                const block = doc.querySelector('[data-canvas-block="' + (offset + i) + '"]');
                if (!block) continue;
                block.setAttribute('data-selection-target', '');
                block.addEventListener('click', event => {
                    event.preventDefault();
                    locate(i);
                });
            }
            clearTimeout(timer);
            frame = next;
            next.hidden = false;
            viewport.setAttribute('aria-busy', 'false');
            notice('');
            resize();
        } catch {
            if (!active.aborted) failure('Preview unavailable. Your selection is still here.');
        }
    }

    for (const button of controls) {
        button.addEventListener('click', () => {
            size = button.dataset.selectionSize;
            for (const option of controls) option.setAttribute('aria-pressed', String(button === option));
            resize();
        });
    }
    retry.addEventListener('click', () => show(target));
    observer.observe(viewport);
    signal.addEventListener('abort', () => { observer.disconnect(); stop(); }, {once: true});
    return {show, reveal, stop};
}

import {fitPreview, previewFrame, makeReadOnly} from './builder-canvas-preview.js?v=6';

// History uses the editor's renderer with the open page's settings. Old
// images, links and form controls get the usual script-free preview policy.
export function historyPreview({panel, render, signal, shortcuts, select}) {
    const viewport = panel.querySelector('[data-history-preview]');
    const width = panel.querySelector('[data-history-width]');
    const sizes = panel.querySelectorAll('[data-history-size]');
    let size = 'fit';
    let frame;

    function resize() {
        width.textContent = fitPreview(viewport, size);
    }
    const observer = new ResizeObserver(resize);
    observer.observe(viewport);
    signal.addEventListener('abort', () => observer.disconnect(), {once: true});
    for (const button of sizes) {
        button.addEventListener('click', () => {
            size = button.dataset.historySize;
            for (const other of sizes) other.setAttribute('aria-pressed', String(other === button));
            resize();
        });
    }

    function highlight(index, reveal) {
        const doc = frame?.contentDocument;
        const target = doc?.querySelector('[data-canvas-block="' + index + '"]');
        doc?.querySelector('[data-history-chosen]')?.removeAttribute('data-history-chosen');
        if (!target) return false;
        target.setAttribute('data-history-chosen', '');
        if (reveal) {
            const {top, height} = target.getBoundingClientRect();
            const win = doc.defaultView;
            win.scrollTo(0, top + win.scrollY - Math.max(0, (win.innerHeight - height) / 2));
        }
        return true;
    }

    async function show(blocks, view, request, scroll) {
        const result = await render(request, {view: 'editor', blocks: JSON.stringify(blocks)});
        if (request.aborted) return;
        if (result.issue) throw new Error('preview');
        const next = previewFrame({editor: 'Blocks in the editor', saved: 'Saved page blocks', placement: 'Placement preview'}[view]);
        next.hidden = true;
        const loaded = new Promise(resolve => {
            next.addEventListener('load', resolve, {once: true});
            request.addEventListener('abort', resolve, {once: true});
        });
        next.srcdoc = result.html;
        viewport.replaceChildren(next);
        await loaded;
        if (request.aborted) return;
        const doc = next.contentDocument;
        if (!doc?.querySelector('body > main') || doc.querySelector('script, form')) throw new Error('preview');
        makeReadOnly(doc);
        doc.addEventListener('keydown', shortcuts);
        const style = doc.createElement('style');
        style.textContent = '[data-canvas-block]{cursor:' + (view === 'saved' ? 'pointer' : 'auto') + '}' +
            '[data-history-chosen]{outline:3px solid #c01c35;outline-offset:-3px;box-shadow:inset 0 0 0 4px white}';
        doc.head.append(style);
        doc.addEventListener('click', event => {
            const target = event.target.closest('[data-canvas-block]');
            if (target && view === 'saved') {
                event.preventDefault();
                select(Number(target.dataset.canvasBlock));
            }
        });
        frame = next;
        next.hidden = false;
        resize();
        next.contentWindow.scrollTo(0, scroll);
    }

    return {
        show, highlight,
        offset: () => frame?.contentWindow?.scrollY || 0,
        clear() {
            frame = null;
            viewport.replaceChildren();
        },
    };
}

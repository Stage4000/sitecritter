import {matchRange} from './builder-canvas-match-range.js?v=1';
import {fitPreview} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';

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

    function mark(indices) {
        const blocks = frame?.contentDocument?.querySelectorAll('[data-canvas-block]') ?? [];
        let first = null;
        for (const block of blocks) {
            const index = Number(block.dataset.canvasBlock);
            const included = indices.includes(index);
            block.toggleAttribute('data-history-included', included);
            if (included && first === null) first = index;
        }
        return first;
    }

    function highlight(index, reveal, words, emphasize = true) {
        const doc = frame?.contentDocument;
        const target = doc?.querySelector('[data-canvas-block="' + index + '"]');
        doc?.querySelector('[data-history-chosen]')?.removeAttribute('data-history-chosen');
        if (!target) return false;
        if (emphasize) target.setAttribute('data-history-chosen', '');
        if (reveal) {
            const win = doc.defaultView;
            // A selected answer can sit inside a collapsed FAQ, several
            // screens below the top of the block. Never guess among repeats.
            const range = words?.trim() && matchRange(target, {text: words, start: 0, end: words.length});
            const details = range && range.startContainer.parentElement.closest('details');
            if (details) details.open = true;
            const field = range && range.getBoundingClientRect();
            const block = target.getBoundingClientRect();
            const {top, height} = field?.height && block.height > win.innerHeight ? field : block;
            win.scrollTo(0, top + win.scrollY - Math.max(0, (win.innerHeight - height) / 2));
        }
        return true;
    }

    async function show(blocks, view, request, scroll) {
        const preview = await loadBlockFrame({
            render, viewport, signal: request, blocks: JSON.stringify(blocks),
            title: {editor: 'Blocks in the editor', saved: 'Saved page blocks', placement: 'Placement preview', text: 'Proposed text changes'}[view],
        });
        if (request.aborted) return;
        if (preview.issue) throw new Error('preview');
        const {frame: next, doc} = preview;
        doc.addEventListener('keydown', shortcuts);
        const style = doc.createElement('style');
        style.textContent = '[data-canvas-block]{cursor:' + (view === 'saved' ? 'pointer' : 'auto') + '}' +
            '[data-history-included]{outline:3px dashed #c01c35;outline-offset:-5px;box-shadow:inset 0 0 0 6px white}' +
            '[data-history-chosen]{outline:3px solid #c01c35;outline-offset:-3px;box-shadow:inset 0 0 0 4px white}' +
            '[data-history-included][data-history-chosen]{outline-style:solid}';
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
        show, highlight, mark,
        offset: () => frame?.contentWindow?.scrollY || 0,
        clear() {
            frame = null;
            viewport.replaceChildren();
        },
    };
}

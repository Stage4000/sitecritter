import {fitPreview} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';

// Scope validation to the exact serialized stack. Selection, scrolling and
// changing device widths are local and never start a second request.
export function draftPreview({panel, name, title, render, signal, shortcuts, update, decorate, reveal, inspect, verify, retain = false}) {
    const attribute = key => 'data-' + name + '-' + key;
    const find = key => panel.querySelector('[' + attribute(key) + ']');
    const viewport = find('frame');
    const width = find('width');
    const context = find('context');
    const loading = find('loading');
    const sizes = panel.querySelectorAll('[' + attribute('size') + ']');
    let size = 'fit';
    let frame, request, delay, timeout;
    let requested, verified, issue = '';

    function focus() {
        const doc = frame?.contentDocument;
        if (doc && viewport.clientWidth) reveal(doc, context);
    }

    function resize() {
        width.textContent = fitPreview(viewport, size);
        focus();
    }
    const observer = new ResizeObserver(resize);
    observer.observe(viewport);
    for (const button of sizes) {
        button.addEventListener('click', () => {
            size = button.getAttribute(attribute('size'));
            for (const other of sizes) other.setAttribute('aria-pressed', String(other === button));
            resize();
        });
    }

    function stop(keepPrevious = false) {
        clearTimeout(delay);
        clearTimeout(timeout);
        request?.abort();
        verified = frame = null;
        const previous = keepPrevious && viewport.querySelector('iframe:not([hidden])');
        if (previous) previous.inert = true;
        else viewport.replaceChildren();
        context.textContent = '';
        viewport.setAttribute('aria-busy', 'false');
        loading.hidden = true;
    }
    signal.addEventListener('abort', () => { observer.disconnect(); stop(); }, {once: true});

    function fail(message) {
        stop();
        issue = message;
        update();
    }

    async function load(blocks) {
        request = new AbortController();
        const active = request.signal;
        timeout = setTimeout(() => fail('The preview took too long. Your choices are still here.'), 15000);
        try {
            const result = await loadBlockFrame({render, viewport, signal: active, blocks, title, inspect});
            if (active.aborted) return;
            if (result.issue) return fail(result.issue);
            const {doc} = result;
            const problem = verify?.(doc, blocks, result.details);
            if (problem) return fail(problem);
            doc.addEventListener('keydown', shortcuts);
            decorate(doc);
            clearTimeout(timeout);
            frame = result.frame;
            frame.hidden = false;
            resize();
            verified = blocks;
            loading.hidden = true;
            viewport.setAttribute('aria-busy', 'false');
            update();
        } catch {
            if (!active.aborted) fail('Preview unavailable. Check your connection and try again.');
        }
    }

    return {
        get issue() { return issue; },
        get verified() { return verified; },
        focus,
        show(blocks, {retry = false, defer = false} = {}) {
            if (!retry && requested === blocks) return;
            stop(retain && Boolean(blocks));
            requested = blocks;
            issue = '';
            if (!blocks) return;
            viewport.setAttribute('aria-busy', 'true');
            loading.hidden = false;
            if (defer) delay = setTimeout(() => load(blocks), 320);
            else load(blocks);
        },
    };
}

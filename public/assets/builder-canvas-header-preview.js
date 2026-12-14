import {fitPreview, previewFrame, makeReadOnly} from './builder-canvas-preview.js?v=4';

// Render with the current tab's typed blocks. No site changes are written
// while comparing layouts, switching devices or opening the phone menu.
export function headerPreview({panel, render, signal, shortcuts, ready}) {
    const viewport = panel.querySelector('[data-header-preview]');
    const sizes = panel.querySelectorAll('[data-header-size]');
    const width = panel.querySelector('[data-header-width]');
    const busy = panel.querySelector('.header-loading');
    const status = panel.querySelector('[data-header-loading]');
    const retry = panel.querySelector('[data-header-retry]');
    let size = 'fit';
    let request;
    let pending;
    let timeout;
    const resize = () => { width.textContent = fitPreview(viewport, size); };
    const observer = new ResizeObserver(resize);
    observer.observe(viewport);
    for (const button of sizes) {
        button.addEventListener('click', () => {
            size = button.dataset.headerSize;
            for (const option of sizes) option.setAttribute('aria-pressed', String(option === button));
            resize();
        });
    }

    function stop() {
        clearTimeout(pending);
        clearTimeout(timeout);
        request?.abort();
        viewport.querySelectorAll('iframe[hidden]').forEach(frame => frame.remove());
    }

    function failed(message) {
        stop();
        viewport.replaceChildren();
        viewport.setAttribute('aria-busy', 'false');
        status.textContent = message;
        busy.hidden = false;
        retry.hidden = false;
        ready(false);
    }

    async function load(design, current) {
        const unavailable = 'Preview unavailable. Check your connection and try again.';
        timeout = setTimeout(() => failed(unavailable), 15000);
        try {
            const result = await render(current, {view: 'page', header: design});
            if (current.aborted) return;
            if (result.issue) return failed(result.issue);
            const frame = previewFrame('Site header preview');
            frame.hidden = true;
            frame.onload = () => {
                if (current.aborted) return;
                const doc = frame.contentDocument;
                if (!doc?.querySelector('body > header nav') || !doc.querySelector('body > main') ||
                    doc.querySelector('script,form') || (design.layout !== 'original' &&
                        !doc.querySelector('body > header.sc-' + design.layout))) {
                    failed(unavailable);
                    return;
                }
                clearTimeout(timeout);
                makeReadOnly(doc);
                doc.addEventListener('keydown', shortcuts);
                frame.hidden = false;
                for (const old of [...viewport.children]) if (old !== frame) old.remove();
                busy.hidden = true;
                viewport.setAttribute('aria-busy', 'false');
                resize();
                ready(true);
            };
            frame.srcdoc = result.html;
            viewport.append(frame);
        } catch {
            if (!current.aborted) failed(unavailable);
        }
    }

    function update(design, immediate) {
        stop();
        ready(false);
        request = new AbortController();
        viewport.setAttribute('aria-busy', 'true');
        const last = viewport.querySelector('iframe');
        if (last) last.inert = true;
        status.textContent = 'Preparing preview…';
        busy.hidden = !!last;
        retry.hidden = true;
        pending = setTimeout(() => load(design, request.signal), immediate ? 0 : 220);
    }
    signal.addEventListener('abort', () => {
        stop();
        observer.disconnect();
        viewport.replaceChildren();
    }, {once: true});
    return {update, failed};
}

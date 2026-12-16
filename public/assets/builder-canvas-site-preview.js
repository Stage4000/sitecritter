import {fitPreview, previewFrame, makeReadOnly} from './builder-canvas-preview.js?v=6';

// Render with the current tab's typed blocks. No site changes are written
// while comparing layouts, switching devices or opening the phone menu.
export function sitePreview({part, panel, render, blocks, signal, shortcuts, ready}) {
    const viewport = panel.querySelector('[data-design-preview]');
    const sizes = panel.querySelectorAll('[data-design-size]');
    const width = panel.querySelector('[data-design-width]');
    const busy = panel.querySelector('.site-design-loading');
    const status = panel.querySelector('[data-design-loading]');
    const retry = panel.querySelector('[data-design-retry]');
    let size = 'fit';
    let anchor = '';
    const empty = panel.querySelector('[data-design-empty]');
    let request;
    let pending;
    let timeout;
    function resize() {
        width.textContent = fitPreview(viewport, size);
        if (part !== 'footer') return;
        const frame = viewport.querySelector('iframe:not([hidden])');
        const doc = frame?.contentDocument;
        if (!doc?.body) return;
        // Reveal the edited part even when the footer is taller than the phone.
        const footer = doc.querySelector('body > footer');
        const target = anchor && footer?.querySelector(anchor);
        const content = target || footer;
        const top = content ? content.getBoundingClientRect().top + frame.contentWindow.scrollY : doc.body.scrollHeight;
        frame.contentWindow.scrollTo(0, top - (target ? 30 : 0));
    }
    const observer = new ResizeObserver(resize);
    observer.observe(viewport);
    for (const button of sizes) {
        button.addEventListener('click', () => {
            size = button.dataset.designSize;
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
        empty.hidden = true;
        status.textContent = message;
        busy.hidden = false;
        retry.hidden = false;
        ready(false);
    }

    async function load(design, current) {
        const unavailable = 'Preview unavailable. Check your connection and try again.';
        timeout = setTimeout(() => failed(unavailable), 15000);
        try {
            const result = await render(current, {view: 'page', blocks, [part]: design});
            if (current.aborted) return;
            if (result.issue) return failed(result.issue);
            const frame = previewFrame('Site ' + part + ' preview');
            frame.hidden = true;
            frame.onload = () => {
                if (current.aborted) return;
                const doc = frame.contentDocument;
                if (!doc?.querySelector('body > header nav') || !doc.querySelector('body > main') ||
                    doc.querySelector('script,form') || (part !== 'styles' && design.layout !== 'original' &&
                        !doc.querySelector('body > ' + (part === 'footer' ? 'footer.sf-' : 'header.sc-') + design.layout))) {
                    failed(unavailable);
                    return;
                }
                clearTimeout(timeout);
                const previous = viewport.querySelector('iframe:not([hidden])')?.contentWindow;
                const scroll = part === 'styles' && previous?.scrollY;
                makeReadOnly(doc);
                doc.addEventListener('keydown', shortcuts);
                frame.hidden = false;
                for (const old of [...viewport.children]) if (old !== frame) old.remove();
                busy.hidden = true;
                empty.hidden = part !== 'footer' || !!doc.querySelector('body > footer');
                viewport.setAttribute('aria-busy', 'false');
                resize();
                if (scroll) frame.contentWindow.scrollTo(0, scroll);
                if (part === 'styles' && anchor) {
                    const actions = [...doc.querySelectorAll(anchor)];
                    const visible = actions.some(action => {
                        const box = action.getBoundingClientRect();
                        return box.height && box.top >= 0 && box.bottom <= frame.contentWindow.innerHeight;
                    });
                    if (!visible) actions[0]?.scrollIntoView({block: 'center'});
                }
                ready(true);
            };
            frame.srcdoc = result.html;
            viewport.append(frame);
        } catch {
            if (!current.aborted) failed(unavailable);
        }
    }

    function update(design, immediate, focus = '') {
        anchor = focus;
        empty.hidden = true;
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
    function pause() {
        stop();
        ready(false);
        busy.hidden = true;
        viewport.setAttribute('aria-busy', 'false');
    }
    return {update, failed, pause};
}

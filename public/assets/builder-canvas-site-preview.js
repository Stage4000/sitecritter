import {fitPreview, previewFrame, makeReadOnly} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// Keep the open draft independent of the saved pages being used to try a design.
export function sitePreview({part, panel, pages, render, signal, shortcuts, ready, connect}) {
    const viewport = panel.querySelector('[data-design-preview]');
    const sizes = panel.querySelectorAll('[data-design-size]');
    const width = panel.querySelector('[data-design-width]');
    const busy = panel.querySelector('.site-design-loading');
    const status = panel.querySelector('[data-design-loading]');
    const retry = panel.querySelector('[data-design-retry]');
    const back = panel.querySelector('[data-design-return]');
    const positions = new Map();
    let key = '';
    let stale = false;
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

    function failed(message, refresh = false) {
        stop();
        viewport.replaceChildren();
        viewport.setAttribute('aria-busy', 'false');
        empty.hidden = true;
        status.textContent = message;
        stale = refresh;
        retry.textContent = refresh ? 'Refresh pages' : 'Try again';
        back.hidden = !pages.target;
        busy.hidden = false;
        retry.hidden = false;
        ready(false, true);
    }

    async function load(design, current, target) {
        const unavailable = 'Preview unavailable. Check your connection and try again.';
        timeout = setTimeout(() => failed(unavailable), 15000);
        try {
            const result = await render(current, design, target);
            if (current.aborted) return;
            if (result.issue) return failed(result.issue, result.stale);
            const frame = previewFrame('Site ' + part + ' preview');
            frame.hidden = true;
            frame.onload = async () => {
                if (current.aborted) return;
                const doc = frame.contentDocument;
                if (!doc?.querySelector('body > header nav') || !doc.querySelector('body > main') ||
                    doc.querySelector('script,form') || (part !== 'styles' && design.layout !== 'original' &&
                        !doc.querySelector('body > ' + (part === 'footer' ? 'footer.sf-' : 'header.sc-') + design.layout))) {
                    failed(unavailable);
                    return;
                }
                let reveal;
                try {
                    reveal = await connect?.(doc, design, current);
                } catch {
                    if (!current.aborted) failed(unavailable);
                    return;
                }
                if (current.aborted) return;
                if (reveal === false) return failed(unavailable);
                clearTimeout(timeout);
                const previous = viewport.querySelector('iframe:not([hidden])')?.contentWindow;
                const scroll = part === 'styles' && (previous?.scrollY ?? positions.get(key));
                pages.connect(doc);
                makeReadOnly(doc, result.photos);
                doc.addEventListener('keydown', shortcuts);
                frame.hidden = false;
                for (const old of [...viewport.children]) if (old !== frame) old.remove();
                busy.hidden = true;
                empty.hidden = part !== 'footer' || !!doc.querySelector('body > footer');
                viewport.setAttribute('aria-busy', 'false');
                resize();
                if (anchor) reveal?.(anchor);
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
                pages.afterLayout(doc);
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
        const target = pages.target;
        const next = target ? target.id + '/' + target.revision : '';
        if (next !== key) {
            const previous = viewport.querySelector('iframe')?.contentWindow;
            if (part === 'styles' && previous) positions.set(key, previous.scrollY);
            // Never show a previous document under another page's name.
            viewport.replaceChildren();
            key = next;
        }
        request = new AbortController();
        viewport.setAttribute('aria-busy', 'true');
        const last = viewport.querySelector('iframe');
        if (last) last.inert = true;
        status.textContent = 'Preparing preview…';
        busy.hidden = !!last;
        retry.hidden = true;
        stale = false;
        back.hidden = true;
        pending = setTimeout(() => load(design, request.signal, target), immediate ? 0 : 220);
    }
    signal.addEventListener('abort', () => {
        stop();
        observer.disconnect();
        viewport.replaceChildren();
    }, {once: true});
    function pause() {
        stop();
        ready(false);
        viewport.replaceChildren();
        status.textContent = 'Check your settings to preview this design.';
        busy.hidden = false;
        back.hidden = retry.hidden = true;
        viewport.setAttribute('aria-busy', 'false');
    }
    return {update, failed, pause, get stale() { return stale; }};
}

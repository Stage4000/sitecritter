import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// A shared sample and the layout editor both require the requested document,
// in the expected order, before offering actions for it.
export function readLayout(frame, url, layouts, publicTitle = null) {
    const doc = frame.contentDocument;
    const blocks = [...(doc?.querySelectorAll('body > main > [data-builder-block]') || [])];
    const banner = doc?.querySelector('body > .preview-banner');
    if (doc?.URL !== url.href || banner?.dataset.designStyle !== (url.searchParams.get('design_style') ?? '')
        || (publicTitle !== null && doc.querySelector('.brand')?.textContent !== publicTitle)
        || doc.querySelector('form,script,iframe,object,embed')
        || blocks.length !== layouts.length || blocks.some((block, i) => block.dataset.layout !== layouts[i])) return null;
    banner.remove();
    makeReadOnly(doc);
    return {blocks, siteAccent: banner.dataset.siteAccent ?? ''};
}

// Only the current, verified render can enable an action. Keeping the old
// frame behind the loading indicator avoids a blank flash on a slow link.
export function layoutPreview({dialog, choices, sample, available, select, shortcuts}) {
    const screen = dialog.querySelector('[data-screen]');
    const message = dialog.querySelector('.layout-message');
    const retry = message.querySelector('button');
    const sizes = dialog.querySelectorAll('[data-size]');
    const expand = dialog.querySelector('[data-expand]');
    let width = 'fit';
    let pending, timer, request;
    let sections = [];
    let active = 0;
    let styling = false;
    let readingPlace = null;

    function highlight(position, scroll) {
        active = position;
        const block = sections[position];
        if (!block) return;
        for (const section of sections) section.toggleAttribute('data-current-layout', section === block);
        if (scroll) {
            const view = block.ownerDocument.defaultView;
            view.scrollTo({top: position ? block.getBoundingClientRect().top + view.scrollY - 10 : 0, behavior: 'instant'});
        }
    }

    // A style can reflow every section above the one in view. Anchor a
    // point a quarter down the viewport to the same fraction of that block.
    function place() {
        if (!styling || !sections.length) return null;
        const view = sections[0].ownerDocument.defaultView;
        if (view.scrollY === 0) return {top: true};
        const y = view.innerHeight / 4;
        for (const block of sections) {
            const rect = block.getBoundingClientRect();
            if (rect.height && rect.bottom > y) {
                return {layout: block.dataset.layout, fraction: (y - rect.top) / rect.height};
            }
        }
        return null;
    }

    function fit(anchor = place()) {
        fitPreview(screen, width);
        const block = anchor?.top ? sections[0] : sections.find(el => el.dataset.layout === anchor?.layout);
        highlight(active, !block);
        if (block) {
            const view = block.ownerDocument.defaultView;
            const rect = block.getBoundingClientRect();
            const top = anchor.top ? 0 : view.scrollY + rect.top + anchor.fraction * rect.height - view.innerHeight / 4;
            view.scrollTo({top, behavior: 'instant'});
        }
    }
    const resize = new ResizeObserver(() => fit());

    for (const button of sizes) {
        button.addEventListener('click', () => {
            width = button.dataset.size;
            for (const item of sizes) item.setAttribute('aria-pressed', String(item === button));
            fit();
        });
    }

    function expanded(value) {
        dialog.toggleAttribute('data-expanded', value);
        sections[0]?.ownerDocument.body.toggleAttribute('data-reading', value);
        const name = !value ? 'Expand preview' : styling ? 'Show styles' : 'Show sections';
        expand.setAttribute('aria-label', name);
        expand.title = name;
        expand.setAttribute('aria-pressed', String(value));
        fit();
    }
    expand.addEventListener('click', () => expanded(!dialog.hasAttribute('data-expanded')));

    function clear() {
        clearTimeout(timer);
        pending?.remove();
        pending = null;
        sections = [];
    }

    function render(url, ids, index, title) {
        // Multiple quick choices and a failed request can outlive the old frame.
        if (sections.length || !styling) readingPlace = place();
        clear();
        request = () => render(url, ids, active, title);
        available(false);
        active = index;
        screen.setAttribute('aria-busy', 'true');
        screen.inert = true;
        message.hidden = false;
        retry.hidden = true;
        message.querySelector('span').textContent = 'Preparing preview…';
        const frame = previewFrame(title + ' · Layout preview');
        pending = frame;
        frame.style.visibility = 'hidden';

        function fail() {
            if (frame !== pending) return;
            clear();
            screen.replaceChildren();
            screen.setAttribute('aria-busy', 'false');
            message.querySelector('span').textContent = 'We couldn’t load this layout. Your choices are still here.';
            retry.hidden = false;
        }

        frame.addEventListener('load', () => {
            if (frame !== pending || !frame.isConnected) return;
            const doc = frame.contentDocument;
            const verified = readLayout(frame, url, ids.map(id => choices[id].layout), sample ? title : null);
            if (!verified) {
                fail();
                return;
            }
            const {blocks, siteAccent} = verified;
            clearTimeout(timer);
            pending = null;
            const style = doc.createElement('style');
            style.textContent = `
                body:not([data-reading], [data-styling]) [data-builder-block] { cursor: pointer; }
                body:not([data-reading], [data-styling]) [data-builder-block]:hover { outline: 1px solid #c11b32; outline-offset: -1px; }
                body:not([data-reading], [data-styling]) [data-current-layout] { outline: 2px solid #c11b32 !important; outline-offset: -2px !important; }
                @media (forced-colors: active) { [data-current-layout] { outline-color: Highlight !important; } }
            `;
            doc.head.append(style);
            doc.body.toggleAttribute('data-reading', dialog.hasAttribute('data-expanded'));
            doc.body.toggleAttribute('data-styling', styling);
            doc.addEventListener('keydown', shortcuts);
            doc.addEventListener('click', event => {
                const block = event.target.closest('[data-builder-block]');
                if (block && !styling && sections === blocks) select(blocks.indexOf(block));
            });
            for (const old of [...screen.children]) if (old !== frame) old.remove();
            sections = blocks;
            message.hidden = true;
            frame.style.visibility = '';
            screen.inert = false;
            screen.setAttribute('aria-busy', 'false');
            fit(styling ? readingPlace : null);
            readingPlace = null;
            available(true, siteAccent);
        }, {once: true});
        timer = setTimeout(fail, 15000);
        frame.src = url.href;
        screen.append(frame);
    }

    retry.addEventListener('click', () => request());
    resize.observe(screen);
    return {
        render, highlight, expanded,
        styling(value) {
            styling = value;
            sections[0]?.ownerDocument.body.toggleAttribute('data-styling', value);
        },
        close() {
            resize.disconnect();
            clear();
            screen.replaceChildren();
        },
    };
}

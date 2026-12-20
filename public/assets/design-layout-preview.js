import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=3';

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

    function fit() {
        fitPreview(screen, width);
        highlight(active, true);
    }
    const resize = new ResizeObserver(fit);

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
        const name = value ? 'Show sections' : 'Expand preview';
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
            const blocks = [...(doc?.querySelectorAll('body > main > [data-builder-block]') || [])];
            if (doc?.URL !== url.href || !doc.querySelector('body > .preview-banner')
                || (sample && doc.querySelector('.brand')?.textContent !== title)
                || doc.querySelector('form,script,iframe,object,embed')
                || blocks.length !== ids.length || blocks.some((block, i) => block.dataset.layout !== choices[ids[i]].layout)) {
                fail();
                return;
            }
            clearTimeout(timer);
            pending = null;
            doc.querySelector('.preview-banner').remove();
            makeReadOnly(doc);
            const style = doc.createElement('style');
            style.textContent = `
                body:not([data-reading]) [data-builder-block] { cursor: pointer; }
                body:not([data-reading]) [data-builder-block]:hover { outline: 1px solid #c11b32; outline-offset: -1px; }
                body:not([data-reading]) [data-current-layout] { outline: 2px solid #c11b32 !important; outline-offset: -2px !important; }
                @media (forced-colors: active) { [data-current-layout] { outline-color: Highlight !important; } }
            `;
            doc.head.append(style);
            doc.body.toggleAttribute('data-reading', dialog.hasAttribute('data-expanded'));
            doc.addEventListener('keydown', shortcuts);
            doc.addEventListener('click', event => {
                const block = event.target.closest('[data-builder-block]');
                if (block && sections === blocks) select(blocks.indexOf(block));
            });
            for (const old of [...screen.children]) if (old !== frame) old.remove();
            sections = blocks;
            message.hidden = true;
            frame.style.visibility = '';
            screen.inert = false;
            screen.setAttribute('aria-busy', 'false');
            fit();
            available(true);
        }, {once: true});
        timer = setTimeout(fail, 15000);
        frame.src = url.href;
        screen.append(frame);
    }

    retry.addEventListener('click', () => request());
    resize.observe(screen);
    return {
        render, highlight, expanded,
        close() {
            resize.disconnect();
            clear();
            screen.replaceChildren();
        },
    };
}

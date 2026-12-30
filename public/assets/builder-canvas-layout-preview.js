import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';
import {fitPreview} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// Each side owns its request, scroll position and verification. Closing a side
// aborts an in-flight render without touching the layout the author kept.
export function layoutPreview({element, option, blocks, index, render, shortcuts, select, update, rejected}) {
    const viewport = element.querySelector('.visual-preview');
    const notice = element.querySelector('[data-layout-notice]');
    const message = notice.querySelector('p');
    const retry = element.querySelector('[data-layout-retry]');
    let controller, timer, target, dimensions;

    function stop() {
        clearTimeout(timer);
        controller?.abort();
        viewport.replaceChildren();
        viewport.setAttribute('aria-busy', 'false');
        target = dimensions = null;
    }

    function fail(issue, canRetry = false) {
        stop();
        notice.hidden = false;
        message.textContent = issue;
        retry.hidden = !canRetry;
        update();
    }

    async function show() {
        stop();
        if (document.activeElement === retry) select(true);
        retry.hidden = true;
        viewport.setAttribute('aria-busy', 'true');
        notice.hidden = false;
        message.textContent = 'Preparing layout…';
        controller = new AbortController();
        const {signal} = controller;
        timer = setTimeout(() => fail('The preview timed out. Your block is unchanged.', true), 12000);
        update();
        try {
            const page = blocks.slice();
            page[index] = option.block;
            // Only cache a response after the selected block and layout have
            // been verified. Switching sides and resizing need no new render.
            let response;
            const result = await loadBlockFrame({
                signal, viewport, title: 'Page with ' + option.title, blocks: JSON.stringify(page),
                render: async (signal, {blocks}) => {
                    response = option.result ?? await render(signal, {blocks});
                    return response;
                },
            });
            if (signal.aborted) return;
            if (response.issue) return rejected(response.issue);
            if (result.issue) return fail(result.issue);
            const {doc, frame} = result;
            const matches = doc.querySelectorAll('main [data-canvas-block="' + index + '"]');
            if (!matches.length) return fail('Complete this block in Content to preview its layouts.');
            if (matches.length !== 1 || matches[0].dataset.layout !== option.id) {
                return fail('This layout is unavailable for this block.');
            }
            clearTimeout(timer);
            doc.addEventListener('keydown', shortcuts);
            doc.addEventListener('click', event => {
                event.preventDefault();
                select(false);
            });
            target = matches[0];
            option.result = response;
            frame.hidden = false;
            viewport.setAttribute('aria-busy', 'false');
            notice.hidden = true;
            update();
        } catch {
            if (!signal.aborted) fail('Couldn’t preview this layout. Your block is unchanged.', true);
        }
    }

    function fit(width) {
        if (!viewport.clientWidth || !viewport.clientHeight) return;
        fitPreview(viewport, width);
        const next = [width, viewport.clientWidth, viewport.clientHeight].join('/');
        if (!target || dimensions === next) return;
        dimensions = next;
        const view = target.ownerDocument.defaultView;
        view.scrollTo({top: view.scrollY + target.getBoundingClientRect().top, behavior: 'instant'});
    }

    retry.addEventListener('click', show);
    return {
        element, option, show, fit, fail,
        get ready() { return Boolean(target); },
        get failed() { return !target && controller.signal.aborted; },
        remove() { stop(); element.remove(); },
    };
}

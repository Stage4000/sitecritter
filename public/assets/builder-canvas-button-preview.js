import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';
import {fitPreview} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {verifyButtons} from './builder-canvas-button-targets.js?v=2';

export function buttonPreview({panel, render, rows, changes, choose, shortcuts, ready, failed}) {
    const find = name => panel.querySelector('[data-links-' + name + ']');
    const viewport = find('frame');
    const overlay = find('overlay');
    const sizes = panel.querySelectorAll('[data-links-size]');
    let controller, timeout, buttons, selected, highlighted, destination;
    let size = 'fit';

    function stop() {
        clearTimeout(timeout);
        controller?.abort();
        buttons = highlighted = null;
        viewport.replaceChildren();
        viewport.setAttribute('aria-busy', 'false');
    }

    function fail(reason, retry = true) {
        stop();
        find('message').textContent = reason;
        find('retry').hidden = !retry;
        overlay.hidden = false;
        failed(reason);
    }

    function locate() {
        if (!highlighted || !viewport.clientWidth) return;
        const view = highlighted.ownerDocument.defaultView;
        const box = highlighted.getBoundingClientRect();
        const margin = destination ? 16 : Math.max(0, (view.innerHeight - box.height) / 2);
        view.scrollTo({top: view.scrollY + box.top - margin, behavior: 'instant'});
    }

    function fit() {
        if (!viewport.clientWidth) return;
        find('width').textContent = fitPreview(viewport, size);
        locate();
    }

    function highlight(row, target) {
        selected = row;
        destination = target;
        find('locate').setAttribute('aria-pressed', String(Boolean(row && !target)));
        find('target').setAttribute('aria-pressed', String(Boolean(target)));
        highlighted?.removeAttribute('data-link-current');
        const button = buttons?.get(row);
        highlighted = destination ? button?.ownerDocument.getElementById(destination.url.slice(1)) : button;
        highlighted?.setAttribute('data-link-current', destination ? 'section' : 'button');
        locate();
    }

    function show(serialized, delay = 0) {
        stop();
        controller = new AbortController();
        const {signal} = controller;
        find('message').textContent = 'Checking the preview…';
        find('retry').hidden = true;
        overlay.hidden = false;
        viewport.setAttribute('aria-busy', 'true');
        if (delay) timeout = setTimeout(() => load(serialized, signal), delay);
        else load(serialized, signal);
    }

    async function load(serialized, signal) {
        timeout = setTimeout(() => fail('The preview took too long. Your draft is unchanged.'), 15000);
        try {
            const result = await loadBlockFrame({
                render, signal, viewport, blocks: serialized, title: 'Button links on this page',
                inspect: doc => verifyButtons(doc, rows, changes),
            });
            if (signal.aborted) return;
            if (result.issue) return fail(result.issue);
            const {frame, doc, details} = result;
            if (!details) return fail('These buttons didn’t match your draft. Try the preview again.');
            clearTimeout(timeout);
            buttons = details;
            const style = doc.createElement('style');
            style.textContent = '[data-link-option]{cursor:pointer;scroll-margin:8rem}' +
                '[data-link-option]:hover{outline:2px dashed #b91b33;outline-offset:3px}' +
                '[data-link-current]{outline:3px solid #c8193d!important;outline-offset:-3px!important}' +
                '[data-link-current=button]{outline-offset:4px!important;box-shadow:0 0 0 4px white!important}' +
                '@media(forced-colors:active){[data-link-current]{outline-color:Highlight!important}}';
            doc.head.append(style);
            for (const [row, button] of buttons) {
                button.setAttribute('data-link-option', '');
                button.addEventListener('click', event => {
                    event.preventDefault();
                    choose(row);
                });
            }
            doc.addEventListener('keydown', shortcuts);
            viewport.setAttribute('aria-busy', 'false');
            frame.hidden = false;
            overlay.hidden = true;
            fit();
            ready(serialized, doc);
        } catch {
            if (!signal.aborted) fail('Preview unavailable. Check your connection and try again.');
        }
    }

    for (const option of sizes) option.addEventListener('click', () => {
        size = option.dataset.linksSize;
        for (const peer of sizes) peer.setAttribute('aria-pressed', String(option === peer));
        fit();
    });
    find('locate').addEventListener('click', () => highlight(selected));
    const observer = new ResizeObserver(fit);
    observer.observe(viewport.parentElement);
    return {show, highlight, fit, fail, close() { observer.disconnect(); stop(); }};
}

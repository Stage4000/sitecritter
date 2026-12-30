import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';
import {fitPreview} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {imageProposal, placementImage, renderedDescriptions} from './builder-canvas-image-placements.js?v=2';

// Compare two snapshots of the open page. Never load the public site or use
// a cached image as proof of the block, order or description in a draft.
export function previewPhotos({panel, signal, render, original, images, matches, current, edits, blocked, done}) {
    const modal = panel.querySelector('[data-images-preview]').content.firstElementChild.cloneNode(true);
    const find = key => modal.querySelector('[data-photo-' + key + ']');
    const paper = find('paper');
    const state = find('state');
    const retry = find('retry');
    const compare = find('compare');
    const sizes = modal.querySelectorAll('[data-photo-size]');
    let index = matches.indexOf(current);
    let before = false;
    let width = panel.clientWidth < 650 ? '390' : '1200';
    let request, frame, marked, timer;

    function stop() {
        clearTimeout(timer);
        request?.abort();
        paper.replaceChildren();
        frame = marked = undefined;
    }

    function close() {
        stop();
        observer.disconnect();
        signal.removeEventListener('abort', close);
        modal.close();
        modal.remove();
        if (!signal.aborted) done(matches[index]);
    }

    function locate() {
        const row = matches[index];
        find('source').textContent = (before ? 'Original' : 'Draft') + ' · ' + row.source;
        find('name').textContent = row.name;
        find('prev').disabled = index === 0;
        find('next').disabled = index === matches.length - 1;
        if (!frame) return;
        const doc = frame.contentDocument;
        if (marked) {
            marked.style.removeProperty('outline');
            marked.style.removeProperty('outline-offset');
        }
        const image = placementImage(doc, row);
        marked = image || doc.querySelector('[data-canvas-block="' + row.index + '"]');
        if (marked) {
            marked.style.outline = '3px solid #d41836';
            marked.style.outlineOffset = '-3px';
            marked.scrollIntoView({block: 'center'});
        }
    }

    function resize() {
        for (const button of sizes) button.setAttribute('aria-pressed', String(button.dataset.photoSize === width));
        fitPreview(paper, width);
        locate();
    }
    const observer = new ResizeObserver(resize);

    function failed(message) {
        stop();
        find('message').textContent = message;
        retry.hidden = Boolean(blocked());
        state.hidden = false;
    }

    async function show() {
        stop();
        if (blocked()) return failed(blocked());
        const changed = before ? new Map() : edits;
        compare.textContent = before ? 'Show changes' : 'Show original';
        compare.toggleAttribute('data-original', before);
        retry.hidden = true;
        state.hidden = false;
        find('message').textContent = 'Preparing preview…';
        locate();
        const controller = new AbortController();
        request = controller;
        timer = setTimeout(() => failed('The preview took too long. Try again.'), 15000);
        const result = await loadBlockFrame({
            render, signal: controller.signal, viewport: paper, title: 'Page photos',
            blocks: before ? original : JSON.stringify(imageProposal(original, changed)),
            inspect: doc => renderedDescriptions(doc, images, changed),
        }).catch(() => null);
        if (controller.signal.aborted || !modal.open) return;
        clearTimeout(timer);
        if (blocked() || !result?.details) {
            return failed(blocked() || result?.issue || 'The preview didn’t match these photos. Try again.');
        }
        frame = result.frame;
        frame.hidden = false;
        state.hidden = true;
        result.doc.addEventListener('keydown', shortcuts);
        // Recenter while the initial photos acquire their heights, then
        // leave the reader in control of scrolling through the full page.
        let follow = true;
        for (const type of ['wheel', 'touchstart', 'pointerdown', 'keydown']) {
            result.doc.addEventListener(type, () => { follow = false; }, {once: true, passive: true});
        }
        result.doc.addEventListener('load', event => {
            if (follow && event.target.tagName === 'IMG' && !controller.signal.aborted) locate();
        }, true);
        resize();
    }

    function step(delta) {
        if (!matches[index + delta]) return;
        index += delta;
        locate();
        const button = find(delta > 0 ? 'next' : 'prev');
        if (button.disabled) find(delta > 0 ? 'prev' : 'next').focus();
    }

    function shortcuts(event) {
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            step(event.key === 'ArrowLeft' ? -1 : 1);
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    }

    signal.addEventListener('abort', close, {once: true});
    modal.addEventListener('cancel', event => { event.preventDefault(); close(); });
    modal.addEventListener('keydown', shortcuts);
    find('back').onclick = close;
    find('prev').onclick = () => step(-1);
    find('next').onclick = () => step(1);
    retry.onclick = show;
    compare.hidden = !edits.size;
    compare.onclick = () => { before = !before; show(); };
    for (const button of sizes) {
        button.onclick = () => { width = button.dataset.photoSize; resize(); };
    }
    panel.append(modal);
    modal.showModal();
    // Set the initial device width before observing the paper. Otherwise a
    // slow render makes the first observer callback resize its own target.
    resize();
    observer.observe(paper);
    show();
}

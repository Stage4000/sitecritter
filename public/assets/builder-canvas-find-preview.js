import {fitPreview} from './builder-canvas-preview.js?v=6';
import {loadBlockFrame} from './builder-canvas-block-preview.js?v=1';

// A layout may split copy across elements, omit it or repeat it. Only mark
// a range when a single text node represents the entire field unambiguously.
function highlight(doc, block, match) {
    if (!match) return;
    const win = doc.defaultView;
    const walker = doc.createTreeWalker(block, NodeFilter.SHOW_TEXT);
    const text = match.text.trim();
    let found;
    while (walker.nextNode()) {
        if (walker.currentNode.data.trim() !== text) continue;
        if (found) return;
        found = walker.currentNode;
    }
    if (!found) return;
    const shift = found.data.indexOf(text) - match.text.indexOf(text);
    if (match.start + shift < 0 || match.end + shift > found.length) return;
    const answer = found.parentElement.closest('details');
    if (answer && !found.parentElement.closest('summary')) answer.open = true;
    const range = doc.createRange();
    range.setStart(found, match.start + shift);
    range.setEnd(found, match.end + shift);
    const box = range.getBoundingClientRect();
    if (!box.height) return;
    if (win.CSS?.highlights && win.Highlight) {
        win.CSS.highlights.set(match.changed ? 'replacement' : 'original', new win.Highlight(range));
    }
    return box;
}

export function findPreview({panel, render, signal, shortcuts, update}) {
    const viewport = panel.querySelector('[data-find-frame]');
    const width = panel.querySelector('[data-find-width]');
    const context = panel.querySelector('[data-find-context]');
    const loading = panel.querySelector('[data-find-loading]');
    const sizes = panel.querySelectorAll('[data-find-size]');
    let size = 'fit';
    let target, title, match, frame, request, delay, timeout;
    let requested, verified, issue = '';

    function reveal() {
        const doc = frame?.contentDocument;
        if (!doc || !viewport.clientWidth) return;
        const win = doc.defaultView;
        win.CSS?.highlights?.clear();
        doc.querySelector('[data-find-focus]')?.removeAttribute('data-find-focus');
        context.textContent = title || '';
        if (target === undefined) return;
        const block = doc.querySelector('[data-canvas-block="' + target + '"]');
        if (!block) {
            context.textContent += ' · This block is hidden in the preview.';
            return;
        }
        block.setAttribute('data-find-focus', '');
        const mark = highlight(doc, block, match);
        const box = block.getBoundingClientRect();
        const focus = mark && box.height > win.innerHeight ? mark : box;
        win.scrollTo(0, win.scrollY + focus.top - Math.max(0, (win.innerHeight - focus.height) / 2));
    }

    function resize() {
        width.textContent = fitPreview(viewport, size);
        reveal();
    }
    const observer = new ResizeObserver(resize);
    observer.observe(viewport);
    for (const button of sizes) {
        button.addEventListener('click', () => {
            size = button.dataset.findSize;
            for (const other of sizes) other.setAttribute('aria-pressed', String(other === button));
            resize();
        });
    }

    function stop() {
        clearTimeout(delay);
        clearTimeout(timeout);
        request?.abort();
        verified = frame = null;
        viewport.replaceChildren();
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
            const result = await loadBlockFrame({render, viewport, signal: active, blocks, title: 'Page text preview'});
            if (active.aborted) return;
            if (result.issue) return fail(result.issue);
            const {doc} = result;
            doc.addEventListener('keydown', shortcuts);
            const style = doc.createElement('style');
            style.textContent = '[data-canvas-block]{cursor:auto}' +
                '[data-find-focus]{outline:3px solid #c01c35;outline-offset:-3px;box-shadow:inset 0 0 0 4px white}' +
                '::highlight(original){color:#483409;background-color:#ffe194}' +
                '::highlight(replacement){color:#094736;background-color:#bcf1da}';
            doc.head.append(style);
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
        focus(index, label, occurrence) {
            target = index;
            title = label;
            match = occurrence;
            reveal();
        },
        show(blocks, {retry = false, defer = false} = {}) {
            if (!retry && requested === blocks) return;
            stop();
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

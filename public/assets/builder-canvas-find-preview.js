import {draftPreview} from './builder-canvas-draft-preview.js?v=1';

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
    let target, title, match;

    function reveal(doc, context) {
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

    function decorate(doc) {
        const style = doc.createElement('style');
        style.textContent = '[data-canvas-block]{cursor:auto}' +
            '[data-find-focus]{outline:3px solid #c01c35;outline-offset:-3px;box-shadow:inset 0 0 0 4px white}' +
            '::highlight(original){color:#483409;background-color:#ffe194}' +
            '::highlight(replacement){color:#094736;background-color:#bcf1da}';
        doc.head.append(style);
    }

    const preview = draftPreview({panel, render, signal, shortcuts, update, decorate, reveal, name: 'find', title: 'Page text preview'});
    return {
        get issue() { return preview.issue; },
        get verified() { return preview.verified; },
        show: preview.show,
        focus(index, label, occurrence) {
            target = index;
            title = label;
            match = occurrence;
            preview.focus();
        },
    };
}

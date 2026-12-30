import {draftPreview} from './builder-canvas-draft-preview.js?v=photo-stack-release-composed-20261230';
import {previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {matchRange} from './builder-canvas-match-range.js?v=1';

export function samplePreview({panel, render, signal, shortcuts, update, fields, edits, pick}) {
    let field, text;
    const clean = value => value.replace(/\s+/g, ' ').trim();

    // Use the renderer's item coordinates. Sibling plans often share the
    // same units, prices and button text. Missing rows have no rendered slot.
    function scope(block, item) {
        const [group, row] = item.path;
        if (!Number.isInteger(row)) return block;
        if (group === 'photo_settings') return block.querySelectorAll('.gallery-card')[row];
        if (group === 'items' && item.path.length === 2) return block.querySelectorAll('.feature-list li')[row];
        const marker = block.querySelector('[data-canvas-entry="' + row + '"]');
        return marker?.closest('.builder-entry, .builder-price-card, .builder-fact-list li, .builder-faq-entries details');
    }

    // Hidden or incomplete sections may be omitted by the real renderer.
    // Check the edited sections against their original positions and layouts,
    // never a compacted NodeList index. The confirmation is visible after submit.
    function verify(doc, value) {
        const blocks = JSON.parse(value);
        const seen = new Set();
        const problem = 'The preview did not match this page. Try again or check the block in the editor.';
        if (doc.querySelector('iframe, object, embed')) return problem;
        for (const block of doc.querySelectorAll('main [data-canvas-block]')) {
            const i = Number(block.dataset.canvasBlock);
            const source = blocks[i];
            if (!source || String(i) !== block.dataset.canvasBlock || seen.has(i) || source.draft_only
                || (source.style?.layout && source.style.layout !== block.dataset.layout)) return problem;
            seen.add(i);
        }
        if (seen.size === 0) return problem;
        for (const item of fields) {
            if (!edits.has(item.id)) continue;
            if (!seen.has(item.index)) return problem;
            const block = doc.querySelector('[data-canvas-block="' + item.index + '"]');
            const target = scope(block, item);
            if (!target) return problem;
            if (item.path[0] === 'success_message') continue;
            const expected = clean(item.path.reduce((node, key) => node[key], blocks[item.index]));
            if (item.path[0] === 'heading' || item.price) {
                const copy = target.querySelector(item.price ? '.builder-price-value' : 'h1,h2');
                if (!copy || clean(copy.textContent) !== expected) return problem;
            } else if (!clean(target.textContent).includes(expected)) return problem;
        }
        return '';
    }

    function decorate(doc) {
        const style = doc.createElement('style');
        style.textContent = '[data-sample-current]{outline:2px solid #b61c36;outline-offset:-2px;box-shadow:inset 0 0 0 3px #fff}' +
            '[data-sample-target]{cursor:pointer} [data-sample-target]:hover{outline:2px dashed #b61c36;outline-offset:-2px}' +
            '::highlight(sample){color:#3b2803;background:#ffe195}' +
            '@media(forced-colors:active){[data-sample-current]{outline-color:Highlight}}';
        doc.head.append(style);
        const choices = new Set(fields.map(item => item.index));
        for (const block of doc.querySelectorAll('main [data-canvas-block]')) {
            const index = Number(block.dataset.canvasBlock);
            if (!choices.has(index)) continue;
            block.setAttribute('data-sample-target', '');
            block.addEventListener('click', () => pick(index));
        }
    }

    // A confirmation is never part of the page itself. Reuse the read-only
    // receipt from Form settings, placing the proposed message as plain text.
    function showReceipt(page) {
        const container = page.parentElement;
        let frame = container.querySelector('[data-sample-receipt]');
        if (field.path[0] !== 'success_message') {
            frame?.remove();
            page.hidden = false;
            return false;
        }
        if (frame) return true;
        const source = panel.closest('.visual-editor').querySelector('[data-contact-tools]').content;
        const message = text;
        frame = previewFrame('Confirmation preview');
        frame.setAttribute('data-sample-receipt', '');
        frame.addEventListener('load', () => {
            const doc = frame.contentDocument;
            const note = doc?.querySelector('.site-note');
            if (!note) return;
            doc.addEventListener('keydown', shortcuts);
            note.textContent = message;
            note.scrollIntoView({block: 'center', behavior: 'instant'});
        }, {once: true});
        frame.srcdoc = source.querySelector('[data-receipt-html]').dataset.receiptHtml;
        page.hidden = true;
        container.append(frame);
        return true;
    }

    function reveal(doc, context) {
        const win = doc.defaultView;
        win.CSS?.highlights?.clear();
        doc.querySelector('[data-sample-current]')?.removeAttribute('data-sample-current');
        if (!field) return;
        if (showReceipt(win.frameElement)) {
            context.textContent = 'Confirmation preview · No message sent';
            return;
        }
        const block = doc.querySelector('[data-canvas-block="' + field.index + '"]');
        context.textContent = 'Block ' + (field.index + 1) + ' · ' + field.label;
        if (!block) {
            context.textContent += ' · Hidden in preview';
            return;
        }
        block.setAttribute('data-sample-current', '');
        const target = scope(block, field);
        const range = target && matchRange(target, {text, start: 0, end: text.length});
        if (range) {
            const parent = range.startContainer.parentElement;
            const answer = parent.closest('details');
            if (answer && !parent.closest('summary')) answer.open = true;
            if (win.CSS?.highlights && win.Highlight) win.CSS.highlights.set('sample', new win.Highlight(range));
        }
        const mark = range?.getBoundingClientRect();
        const rect = block.getBoundingClientRect();
        const box = mark?.height && rect.height > win.innerHeight ? mark : rect;
        win.scrollTo({top: win.scrollY + box.top - Math.max(0, (win.innerHeight - box.height) / 2), behavior: 'instant'});
    }

    const preview = draftPreview({
        name: 'sample', title: 'Starter text preview', retain: true,
        panel, render, signal, shortcuts, update, decorate, reveal, verify,
    });
    return {
        get issue() { return preview.issue; },
        get verified() { return preview.verified; },
        show: preview.show,
        select(item, value) {
            field = item;
            text = value;
            preview.focus();
        },
    };
}

import {textFields} from './builder-canvas-find-text.js?v=6';
import {revealMatch} from './builder-canvas-match.js?v=3';

// Supplement the server's rejection. Use the editor's typed paths and values,
// never a selector inferred from a translated message or matching text alone.
export function offerWritingCorrections({form, errors, submitted, revealControl, signal}) {
    const input = form.querySelector('[data-stack-input]');
    const live = () => !signal.aborted && !errors.hidden && input?.value === submitted;
    if (!submitted || !live()) return;
    const blocks = JSON.parse(submitted);
    const cards = form.querySelectorAll('#block-studio:not([hidden]) [data-stack-list] > .studio-card');
    if (!Array.isArray(blocks) || cards.length !== blocks.length || cards.length > 30) return;
    const encoder = new TextEncoder();
    const length = value => encoder.encode(value).length;
    let next = 0;
    for (const field of textFields(blocks)) {
        if (field.value.length * 3 <= field.bytes || length(field.value) <= field.bytes) continue;
        const card = cards[field.index];
        const hintId = 'builder-inline-error-writing-' + (++next);
        const item = document.createElement('li');
        const link = document.createElement('button');
        link.type = 'button';
        link.className = 'btn btn-outline-secondary btn-sm text-wrap mt-2';
        link.style.minHeight = '44px';
        link.textContent = 'Go to block ' + (field.index + 1) + ' · ' + field.label;
        link.addEventListener('click', () => {
            if (!live() || !card.isConnected) return;
            const fallback = card.querySelector('[data-card-focus]');
            // Photo controls can be in a different inspector. Open the block
            // without switching a selected photo or guessing a text target.
            const end = field.value.length;
            let target;
            const inspector = {reveal(control) { target = control; revealControl(control); }};
            if (field.description || field.path[0] === 'photo_settings'
                || !revealMatch(card, inspector, {field, start:end, end})) {
                if (fallback) revealControl(fallback);
                return;
            }
            // Repeated controls may share a single multiline field. A guide
            // for one row must never count all lines as that row's text.
            if (target?.value === field.value && !Number.isInteger(field.path.at(-1))) {
                watchSize(target, length, field.bytes, hintId, signal);
            }
        });
        item.append(link);
        errors.append(item);
    }
}

function watchSize(control, length, limit, hintId, signal) {
    const label = control.closest('label');
    if (!label || control.hasAttribute('data-draft-size-watch')) return;
    const hint = document.createElement('p');
    hint.id = hintId;
    hint.className = 'small fw-semibold mt-1 mb-0';
    hint.setAttribute('role', 'status');
    label.after(hint);
    control.setAttribute('data-draft-size-watch', '');
    control.setAttribute('aria-describedby', [control.getAttribute('aria-describedby'), hint.id].filter(Boolean).join(' '));
    const update = () => {
        const used = length(control.value);
        control.setAttribute('aria-invalid', String(used > limit));
        hint.textContent = (used > limit ? 'Shorten this text. ' : 'This length fits. ') + used + ' of ' + limit + ' bytes.';
    };
    control.addEventListener('input', update, {signal});
    signal.addEventListener('abort', () => {
        control.removeAttribute('data-draft-size-watch');
        hint.remove();
    }, {once:true});
    update();
}

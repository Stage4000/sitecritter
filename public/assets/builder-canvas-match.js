// Resolve the typed source path after the inspector has mounted the block.
// Identical text in another question, caption or package is not a substitute.
function target(fields, [group, index, key]) {
    if (group === 'choice') {
        return fields.querySelector(index === 'label' ? '[data-choice-label]' : '[data-choice-option="' + key + '"]');
    }
    if (group === 'photo_settings') {
        const tile = fields.querySelector('[data-visual-photo="' + index + '"]');
        if (!tile) return;
        tile.click();
        return fields.querySelector('[data-photo-caption] input');
    }
    if (key) {
        const entry = fields.querySelector('[data-editor-entry="' + index + '"]');
        return entry?.querySelector('[data-entry-property="' + key + '"]');
    }
    const controls = {
        heading: '.studio-heading-field input',
        subheading: '.studio-subheading-field input',
        body: '.studio-copy > .studio-field > textarea',
        items: '.studio-copy > .studio-field > textarea',
        button: '.studio-link-field input',
        intro: '.studio-contact-intro textarea',
        message_label: '[data-contact-setting=message_label] input',
        message_hint: '[data-contact-setting=message_hint] input',
        success_message: '[data-contact-setting=receipt] textarea',
        submit_label: '[data-contact-setting=submit] input',
    };
    return controls[group] && fields.querySelector(controls[group]);
}

// Empty lines are absent from the structured list. Use the same nonempty
// line order as the form and preserve any intentional indentation.
function lineOffset(text, index, value) {
    let position = 0;
    for (const line of text.split('\n')) {
        if (line.trim() && index-- === 0) {
            const offset = line.indexOf(value);
            return offset < 0 ? -1 : position + offset;
        }
        position += line.length + 1;
    }
    return -1;
}

// Setting a selection does not scroll the input's own viewport. Measure the
// prefix in an inert, equally wrapped field. Never rewrite the owner's value
// or lose native undo just to bring the caret into view.
export function scrollSelection(control) {
    const vertical = control.tagName === 'TEXTAREA';
    const extent = vertical ? 'scrollHeight' : 'scrollWidth';
    const viewport = vertical ? control.clientHeight : control.clientWidth;
    if (control[extent] <= viewport) return;
    const measure = control.cloneNode(false);
    measure.inert = true;
    measure.removeAttribute('id');
    measure.removeAttribute('name');
    Object.assign(measure.style, {
        position: 'fixed', inset: '0 auto auto 0', visibility: 'hidden',
        width: vertical ? control.offsetWidth + 'px' : '1px',
        minWidth: '0', minHeight: '0', height: '1px',
        overflowY: vertical ? 'scroll' : 'hidden',
    });
    measure.value = control.value.slice(0, control.selectionEnd);
    control.after(measure);
    const offset = measure[extent] - viewport * .75;
    measure.remove();
    if (vertical) control.scrollTop = offset;
    else control.scrollLeft = offset;
}

export function revealMatch(fields, inspector, {field, start, end}) {
    if (field.description) return false;
    const control = target(fields, field.path);
    if (!control) return false;
    const line = field.path.at(-1);
    const offset = Number.isInteger(line) && field.path[0] !== 'choice' ? lineOffset(control.value, line, field.value)
        : control.value === field.value ? 0 : -1;
    if (offset < 0) return false;
    inspector.reveal(control);
    if (!control.matches(':focus')) return false;
    control.setSelectionRange(offset + start, offset + end);
    scrollSelection(control);
    return true;
}

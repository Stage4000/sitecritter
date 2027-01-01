import {canvasItem} from './builder-canvas-selection.js?v=4';

// Resolve against the actual, sanitized canvas markup. A missing field never
// matches a neighbouring row or another block with the same words.
const properties = {
    question: 'summary',
    answer: '.content-copy',
    value: 'strong',
    label: 'span',
    heading: 'h3',
    body: '.content-copy',
    quote: 'blockquote p',
    name: 'figcaption strong',
    role: 'figcaption span',
    button: '.builder-entry-action, .builder-price-action',
    price: '.builder-price-value',
    unit: '.builder-price-unit',
    badge: '.builder-price-badge',
    features: '.builder-price-features',
};

const settings = [
    ['.studio-heading-field', 'h1, h2'],
    ['.studio-subheading-field', '.builder-block-copy > .lead'],
    ['.studio-body-field', '.builder-block-copy > .content-copy'],
    ['.studio-contact-intro', '.contact-shell .content-copy'],
    ['.studio-link-field, .studio-destination', 'a.button'],
    ['[data-contact-setting="submit"]', '.contact-form button'],
    ['[data-contact-setting="message_label"]', '.contact-form label:has([name="message"]) > span > span:first-child'],
    ['[data-contact-setting="message_hint"]', '.contact-form #contact-message-hint'],
    ['[data-contact-setting="phone"]', '.contact-form label:has([name="phone"])'],
    ['[data-contact-setting="enabled"]', '.contact-form'],
    ['.studio-media-controls', '.hero-image, .canvas-image-note'],
];

function entryTarget(block, entry, control) {
    const item = canvasItem(block, entry);
    if (!item) return null;
    if (control.closest('.studio-destination')) return item.querySelector(properties.button);
    if (control.closest('.studio-media-controls')) return item.querySelector('.builder-entry-image, .canvas-image-note');
    const selector = properties[control.dataset.entryProperty];
    return selector ? item.querySelector(selector) : null;
}

// The text picker can look ahead to another item in this block. The
// inspector still has to reveal it before locateContent can activate it.
export function fieldTarget(block, control, content) {
    if (control.hasAttribute('data-choice-option')) {
        return block.querySelectorAll('.contact-choice label')[Number(control.dataset.choiceOption)];
    }
    if (control.closest('[data-contact-setting="choice"]')) return block.querySelector('.contact-choice legend');
    const entry = control.closest('[data-editor-entry]');
    if (entry) return entryTarget(block, entry, control);
    const photo = control.closest('[data-visual-photo]');
    if (photo) return canvasItem(block, photo);
    if (control.closest('[data-photo-caption]')) {
        const selected = content.querySelector('[data-visual-photo][aria-pressed="true"]');
        return canvasItem(block, selected)?.querySelector('.gallery-caption');
    }
    for (const [owner, selector] of settings) {
        if (control.closest(owner)) return block.querySelector(selector);
    }
    if (control.matches('.studio-copy > .studio-field > textarea')) {
        return block.querySelector('.feature-list, .builder-pricing > .shell > .content-copy');
    }
    return null;
}

export function locateContent(block, control, content) {
    if (!control || !content.contains(control) || !control.getClientRects().length) return null;
    const target = fieldTarget(block, control, content);
    if (!target) return null;
    const details = target.closest('.builder-faq-entries details');
    const answer = details && !target.matches('summary');
    // Opening an FAQ is reserved for the explicit Locate action. Other hidden
    // elements have no visible counterpart and fall back to the selected block.
    if (!target.getClientRects().length && !(answer && !details.open)) return null;
    // An image picker's action name may contain a filename. Describe the
    // rendered image instead of echoing that command as another button.
    const title = control.closest('.studio-field')?.querySelector('.studio-label')?.textContent.trim()
        || (control.matches('[data-visual-photo]') && control.getAttribute('aria-label'))
        || (control.closest('.studio-media-controls') && 'Image')
        || (control.closest('.studio-destination') && 'Button link')
        || (control.closest('[data-contact-setting="phone"]') && 'Phone field')
        || (control.closest('[data-contact-setting]') && 'Contact form')
        || 'Selected item';
    return {target, title, answer: answer ? details : null};
}

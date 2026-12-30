// The same typed path works in both directions. Never search for words in
// the preview. Two packages may have the same name or price.
const rows = {
    plans: '.builder-price-card', facts: '.builder-fact-list > li', entries: '.builder-faq-entries details',
    items: '.builder-entry, .feature-list > li', steps: '.builder-entry',
};
const parts = {
    heading: 'h3', body: '.content-copy', question: 'summary', answer: '.content-copy',
    price: '.builder-price-value', unit: '.builder-price-unit', badge: '.builder-price-badge',
    button: '.builder-price-action, .builder-entry-action', value: 'strong', label: 'span',
};
const fixed = {
    hero_heading: '.hero h1', hero_subheading: '.hero .lead', hero_body: '.hero .content-copy',
    button_label: '.hero .button', form_heading: '#contact h2', form_intro: '#contact .content-copy',
};

function target(block, key) {
    const [, group, row, part, item] = key.split('.');
    if (group === 'heading') return block.querySelector('h2');
    if (group === 'body') return block.querySelector('.content-copy');
    if (group === 'message_label') return block.querySelector('#contact-message-label');
    if (group === 'message_hint') return block.querySelector('#contact-message-hint');
    if (group === 'choice') return row === 'label' ? block.querySelector('.contact-choice legend')
        : block.querySelectorAll('.contact-choice label > span')[Number(part)];
    if (!Object.hasOwn(rows, group)) return null;
    const entry = block.querySelectorAll(rows[group])[Number(row)];
    if (!entry || !part) return entry;
    if (part === 'features') return entry.querySelectorAll('.builder-price-features li')[Number(item)];
    return Object.hasOwn(parts, part) ? entry.querySelector(parts[part]) : null;
}

// Bind only to the current inert, scriptless frame. The page itself gets no
// editing privileges. Native summary toggles and text selection still work.
export function setupTargets(doc, draft, controls, choose) {
    // Some engines suppress even parent listeners in a sandboxed frame.
    // Detect that here and keep the field picker outside the frame.
    let interactive = false;
    doc.addEventListener('setup-check', () => { interactive = true; }, {once: true});
    doc.dispatchEvent(new Event('setup-check'));
    const targets = new Map();
    function connect(node, field) {
        if (!node || !field) return;
        targets.set(field, node);
        if (!interactive || node.matches('summary')) return;
        node.setAttribute('data-setup-copy', '');
        node.addEventListener('click', event => {
            if (!event.button && doc.getSelection()?.isCollapsed && doc.documentElement.hasAttribute('data-setup-active')) {
                choose(field);
            }
        });
    }
    for (const [key, selector] of Object.entries(fixed)) connect(doc.querySelector(selector), controls(key));
    const blocks = doc.querySelectorAll('[data-builder-block]');
    let omitted = 0;
    for (const section of draft.sections) {
        if (draft.copy['s' + section.index + '.later']) {
            omitted++;
            continue;
        }
        const block = blocks[section.index - omitted];
        if (!block) continue;
        for (const field of section.fields) connect(target(block, field.key), controls(field.key));
    }
    const style = doc.createElement('style');
    style.textContent = `
        [data-setup-active] [data-setup-copy] { cursor: pointer; }
        @media (hover: hover) {
            [data-setup-active] [data-setup-copy]:hover {
                outline: 2px solid #c01f38; outline-offset: 3px; box-shadow: 0 0 0 3px #fff;
            }
        }`;
    doc.head.append(style);
    return {
        interactive,
        active(value) { doc.documentElement.toggleAttribute('data-setup-active', interactive && value); },
        follow(input, index) {
            const node = targets.get(input);
            const anchor = node || blocks[index];
            if (!anchor) return;
            if (node?.closest('details')) node.closest('details').open = true;
            const center = node && node.offsetHeight < doc.defaultView.innerHeight;
            anchor.scrollIntoView({block: center ? 'center' : 'start', behavior: 'instant'});
        },
    };
}

// Use the same native fields as the standard editor, including its revision and undo handling.
const targets = new Map([
    ['Heading style', 'h1, h2'],
    ['Subheading style', '.builder-block-copy > .lead'],
    ['Body style', '.builder-block-copy > .content-copy'],
    ['Introduction style', '.contact-shell > div > .content-copy, .builder-pricing > .shell > .content-copy'],
]);

// CSS variables and viewport units must resolve inside the page at its unscaled width.
// These empty spans never enter the editable block or its saved markup.
function measure(doc, template) {
    const sample = doc.createElement('div');
    sample.hidden = true;
    sample.append(template.content.cloneNode(true));
    doc.body.append(sample);
    try {
        const result = new Map();
        for (const span of sample.querySelectorAll('[data-measure]')) {
            const {fontSize, fontFamily} = doc.defaultView.getComputedStyle(span);
            result.set(span.dataset.measure, {fontSize, fontFamily});
        }
        return result;
    } finally {
        sample.remove();
    }
}

export function mountTypePalette(dialog, tools) {
    const details = dialog.querySelector('[data-panel-body="design"] [data-design-type]');
    const template = dialog.querySelector('[data-type-palette]');
    if (!details || !template?.content.querySelector('[data-type-all]')) return;
    const labels = [...details.querySelectorAll(':scope > .studio-field')];
    const fields = labels.map(label => label.querySelector('select'));
    const names = fields.map(field => field.getAttribute('aria-label'));
    if (!fields.length || names.some(name => !targets.has(name))) return;

    const palette = template.content.firstElementChild.cloneNode(true);
    const tabs = palette.querySelector('[data-type-fields]');
    const choices = palette.querySelector('[data-type-choices]');
    const buttons = [...choices.querySelectorAll('[data-type-role]')];
    const locate = palette.querySelector('[data-type-locate]');
    const excerpt = palette.querySelector('[data-type-excerpt]');
    const note = palette.querySelector('[data-type-note]');
    const stage = dialog.querySelector('[data-canvas-preview]');
    const original = document.createComment('Text styles');
    const lifetime = new AbortController();
    const {signal} = lifetime;
    let section;
    let frame;
    let current = 0;
    let animation;

    function target() {
        if (!section?.isConnected || !frame?.isConnected || frame.inert || !frame.clientWidth
            || !section.hasAttribute('data-selected') || stage.getAttribute('aria-busy') !== 'false') return;
        const node = section.querySelector(targets.get(names[current]));
        if (!node || node.closest('[data-canvas-entry]') || !node.textContent.trim()) return;
        return node;
    }

    function paint() {
        if (signal.aborted || !details.open || !palette.getClientRects().length) return;
        const name = names[current].replace(/ style$/, '');
        const value = fields[current].value;
        const node = target();
        const doc = node?.ownerDocument;
        const live = node && doc.defaultView.getComputedStyle(node);
        const samples = doc && measure(doc, palette.querySelector('[data-type-measures]'));
        const matching = node && (node.dataset.textStyle || '') === value;
        const updating = stage.getAttribute('aria-busy') === 'true';
        choices.setAttribute('aria-label', name + ' text style');
        for (const [index, tab] of [...tabs.children].entries()) tab.setAttribute('aria-pressed', String(index === current));
        for (const button of buttons) {
            const role = button.dataset.typeRole;
            const active = role === value;
            const style = active && matching ? live : samples?.get(role);
            const size = parseFloat(style?.fontSize);
            const art = button.querySelector('.visual-type-specimen');
            art.style.fontFamily = style?.fontFamily || '';
            art.style.fontSize = size && role ? Math.min(2, .65 + size / 45) + 'rem' : '';
            button.querySelector('small').textContent = size ? Math.round(size * 10) / 10 + ' px' : role ? '' : 'Inherit';
            button.setAttribute('aria-pressed', String(active));
        }
        excerpt.textContent = node?.textContent.trim().replace(/\s+/g, ' ') || name;
        excerpt.style.fontFamily = live?.fontFamily || '';
        excerpt.style.fontWeight = live?.fontWeight || '';
        locate.hidden = !node;
        const chosen = fields[current].selectedOptions[0].label;
        note.textContent = updating ? 'Updating preview…' : matching
            ? chosen + ' · Sizes at ' + doc.defaultView.innerWidth + ' px wide'
            : chosen + ' · ' + name + ' isn’t visible in this preview.';
    }

    function schedule() {
        cancelAnimationFrame(animation);
        if (details.open) animation = requestAnimationFrame(paint);
    }

    names.forEach((name, index) => {
        const tab = document.createElement('button');
        tab.type = 'button';
        tab.textContent = name.replace(/ style$/, '');
        const activate = () => {
            current = index;
            paint();
        };
        tab.addEventListener('click', activate);
        fields[index].addEventListener('focus', activate, {signal});
        fields[index].addEventListener('change', activate, {signal});
        tabs.append(tab);
    });
    for (const button of buttons) {
        button.addEventListener('click', () => {
            const field = fields[current];
            const role = button.dataset.typeRole;
            if (field.value === role || field.disabled || !field.isConnected) return;
            field.value = role;
            field.dispatchEvent(new Event('change', {bubbles: true}));
        });
    }
    locate.addEventListener('click', () => {
        const node = target();
        if (!node) return;
        const {top, height} = node.getBoundingClientRect();
        const view = node.ownerDocument.defaultView;
        view.scrollBy({top: top - Math.max(0, (view.innerHeight - height) / 2), behavior: 'instant'});
    });
    const resize = new ResizeObserver(schedule);
    const busy = new MutationObserver(schedule);
    const detach = () => sync(null);
    function sync(next) {
        if (next !== undefined && next !== section) {
            if (frame) {
                resize.unobserve(frame);
                frame.removeEventListener('canvas-dispose', detach);
            }
            section = next;
            frame = next?.ownerDocument.defaultView.frameElement;
            if (frame) {
                frame.addEventListener('canvas-dispose', detach);
                resize.observe(frame);
            }
        }
        schedule();
    }

    details.before(original);
    tools.after(details);
    // Setting search opens ancestor disclosures and focuses the original select.
    // Keep those controls indexed without duplicating the form or its events.
    palette.querySelector('[data-type-all]').append(...labels);
    details.append(palette);
    details.addEventListener('toggle', schedule, {signal});
    resize.observe(palette);
    busy.observe(stage, {attributes: true, attributeFilter: ['aria-busy']});
    return {sync, remove() {
        lifetime.abort();
        resize.disconnect();
        busy.disconnect();
        cancelAnimationFrame(animation);
        frame?.removeEventListener('canvas-dispose', detach);
        palette.replaceWith(...labels);
        original.replaceWith(details);
    }};
}

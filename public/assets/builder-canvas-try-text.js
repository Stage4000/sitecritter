import {textFields} from './builder-canvas-find-text.js?v=4';
import {sampleError} from './builder-canvas-sample-text.js?v=2';

const types = {
    hero: 'Hero', content: 'Content', cta: 'Call to action', features: 'Features',
    pricing: 'Pricing', gallery: 'Gallery', form: 'Contact form', faq: 'FAQ',
    cards: 'Cards', facts: 'Facts', testimonials: 'Testimonials', process: 'Process',
};

// Share only the lead fields of the same block type. Product names, prices,
// alt text, repeated entries and links belong to their specific designs.
const selectors = new Map([
    ['heading', 'h1,h2'], ['subheading', '.lead'], ['body', '.content-copy'],
    ['intro', '.content-copy'], ['button.label', 'a.button'], ['submit_label', '.contact-form button'],
]);
const clean = value => value.trim().replace(/\s+/g, ' ');
const fields = entry => textFields([entry.content]).filter(field => selectors.has(field.path.join('.')));

export function tryText({panel, find, changed}) {
    const toggle = find('text');
    const pane = find('words');
    const form = find('fields');
    const edits = new Map();
    let active, values;

    function refresh() {
        const count = values.size;
        toggle.toggleAttribute('data-custom', count > 0);
        toggle.querySelector('span').textContent = count ? 'Your text' : 'Edit text';
        find('reset').disabled = !count;
        find('summary').textContent = count
            ? count + (count === 1 ? ' field changed' : ' fields changed') : 'Sample text';
    }

    function row(field) {
        const key = field.path.join('.');
        const root = find('field').content.firstElementChild.cloneNode(true);
        const long = key === 'body' || key === 'intro';
        const control = document.createElement(long ? 'textarea' : 'input');
        control.autocomplete = 'off';
        if (!long) control.addEventListener('keydown', event => {
            if (event.key === 'Enter' && !event.isComposing) event.preventDefault();
        });
        if (long) control.rows = 5;
        const status = root.querySelector('[aria-live]');
        const count = root.querySelector('[data-try-length]');
        count.before(control);
        const reset = root.querySelector('button');
        const label = field.label === 'Button' ? 'Button text' : field.label;
        root.querySelector('label').textContent = label;
        reset.setAttribute('aria-label', 'Restore sample ' + label.toLowerCase());
        control.id = 'try-' + field.path.join('-');
        root.querySelector('label').htmlFor = control.id;
        status.id = control.id + '-status';
        control.setAttribute('aria-describedby', status.id);
        control.value = values.get(key) ?? field.value;

        function paint() {
            const issue = values.has(key) ? sampleError(field, control.value) : '';
            reset.hidden = !values.has(key);
            control.setAttribute('aria-invalid', String(Boolean(issue)));
            if (status.textContent !== issue) status.textContent = issue;
            count.hidden = Boolean(issue);
            count.textContent = control.value.length + ' / ' + field.max;
        }
        control.addEventListener('input', () => {
            values.set(key, control.value);
            paint();
            refresh();
            changed(active.content.type);
        });
        reset.addEventListener('click', () => {
            values.delete(key);
            control.value = field.value;
            paint();
            refresh();
            changed(active.content.type);
            control.focus();
        });
        paint();
        return root;
    }

    function populate() {
        find('kind').textContent = types[active.content.type];
        form.replaceChildren(...fields(active).map(row));
        form.parentElement.scrollTop = 0;
    }

    function open(show) {
        panel.toggleAttribute('data-editing', show);
        pane.hidden = !show;
        toggle.setAttribute('aria-expanded', String(show));
        if (show) {
            populate();
            form.querySelector('input')?.focus();
        } else {
            toggle.focus();
        }
    }
    toggle.addEventListener('click', () => open(pane.hidden));
    find('done').addEventListener('click', () => open(false));
    find('reset').addEventListener('click', () => {
        values.clear();
        refresh();
        populate();
        changed(active.content.type);
        form.querySelector('input')?.focus();
    });

    return {
        close() {
            if (pane.hidden) return false;
            open(false);
            return true;
        },
        sync(entry) {
            if (active === entry) return;
            active = entry;
            const type = entry.content.type;
            if (!edits.has(type)) edits.set(type, new Map());
            values = edits.get(type);
            if (!pane.hidden) populate();
            refresh();
        },
        // The library supplies a fresh proposed block. Never mutate entry.content.
        apply(entry, block) {
            const changes = edits.get(entry.content.type);
            if (!changes?.size) return '';
            for (const field of fields(entry)) {
                const value = changes.get(field.path.join('.'));
                if (value === undefined) continue;
                const issue = sampleError(field, value);
                if (issue) return field.label + ' · ' + issue;
                const [key, child] = field.path;
                if (child) block[key][child] = value.trim();
                else block[key] = value.trim();
            }
            return '';
        },
        matches(entry, section) {
            const changes = edits.get(entry.content.type);
            if (!changes?.size) return true;
            return fields(entry).every(field => {
                const key = field.path.join('.');
                if (!changes.has(key)) return true;
                const node = section.querySelector(selectors.get(key));
                return node && clean(node.textContent) === clean(changes.get(key));
            });
        },
    };
}

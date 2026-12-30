import {paletteFields} from './builder-canvas-palette.js?v=1';
import {styleHistory} from './builder-style-history.js?v=photo-stack-release-composed-20261230';
import {sameDesign} from './builder-canvas-site-store.js?v=photo-stack-release-composed-20261230';
import {iconFields} from './builder-canvas-icon.js?v=1';

// The controls edit a copy owned by the site dialog. No block or form
// mutations, even when we preview an example on an empty page.
export function styleFields(context) {
    const {find, all, choose, edit} = context;
    const icon = iconFields(context);
    const looks = new Map([...all('[data-style-look]')].map(button => [button, JSON.parse(button.dataset.lookValues)]));
    const keys = ['palette', 'source', 'font', 'buttons', 'width'];
    const original = {palette: 'original', font: 'original', source: 'page', buttons: 'original', width: 'standard'};
    let draft, savedColor, pendingColor, current;
    const palette = paletteFields(context);
    const history = styleHistory(context, (values, previousColor) => {
        const sameIcon = sameDesign({icon: draft.icon}, {icon: values.icon});
        if (!values.icon) delete draft.icon;
        Object.assign(draft, values);
        pendingColor = previousColor;
        if (!sameIcon) icon.install(current, draft);
        edit();
    });

    for (const [button, values] of looks) {
        button.addEventListener('click', () => {
            Object.assign(draft, values);
            edit();
        });
    }

    function options(key) {
        return ['[data-style-' + key + ']', 'style' + key[0].toUpperCase() + key.slice(1)];
    }

    for (const key of keys) {
        const [selector, attr] = options(key);
        for (const button of all(selector)) {
            button.addEventListener('click', () => {
                const value = button.dataset[attr];
                if (draft[key] === value) return;
                // Trying individual accents shouldn't lose a custom color or
                // quietly change the site default while its control is hidden.
                if (key === 'source') {
                    if (value === 'page') pendingColor = draft.color;
                    draft.color = value === 'page' ? savedColor : pendingColor;
                }
                draft[key] = value;
                edit(true, false, key === 'buttons' ? 'main :is(a.button, a.builder-price-action, .contact-form button)' : '');
            });
        }
    }
    const reset = find('[data-style-reset]');
    reset.addEventListener('click', () => {
        if (reset.getAttribute('aria-disabled') === 'true') return;
        pendingColor = savedColor;
        Object.assign(draft, original, {color: savedColor});
        edit();
    });

    return {
        connect: icon.connect,
        ready(visible, failed, comparing, paused) {
            icon.ready(visible, failed);
            palette.ready(visible, comparing, paused && !icon.validation());
        },
        busy: icon.busy,
        validation: () => icon.validation() || palette.validation(),
        record: immediate => history.record(draft, pendingColor, immediate),
        shortcut: history.shortcut,
        lock: busy => history.controls(busy || icon.busy() || !!icon.validation()),
        install(snapshot, copy) {
            current = snapshot;
            icon.install(snapshot, copy);
            draft = copy;
            savedColor = pendingColor = snapshot.design.color;
            history.reset(draft, pendingColor);
        },
        sync() {
            icon.sync();
            palette.sync(draft);
            for (const key of keys) choose(...options(key), draft[key]);
            for (const [button, values] of looks) {
                const matches = Object.keys(values).every(key => values[key] === draft[key]);
                button.setAttribute('aria-pressed', String(matches));
            }
            find('.visual-page-accent').hidden = draft.source === 'page';
            find('[data-style-source-note]').textContent = draft.source === 'page'
                ? 'Each page uses the accent in its page settings.'
                : 'One accent replaces page colors across the site. Switch back at any time to use your saved page colors.';
            reset.setAttribute('aria-disabled', String(Object.keys(original).every(key => draft[key] === original[key])));
        },
    };
}

// This is a preview payload only. It cannot enter the page history or a save.
export const exampleBlocks = JSON.stringify([
    {type: 'hero', heading: 'A place to make things.', body: 'Join a workshop or spend an afternoon in the studio.',
        image_url: '/assets/builder-demos/studio-hero.webp', image_alt: 'Sunlit studio with plants',
        button: {label: 'Explore the studio', url: '/'}, style: {layout: 'split', tone: 'light'}},
    {type: 'content', heading: 'Open studio', body: 'Drop in on Saturdays to meet our makers and see what’s on the workbench.',
        style: {tone: 'tint'}},
    {type: 'cta', heading: 'Plan your visit', button: {label: 'Get directions', url: '/'}, style: {tone: 'dark'}},
]);

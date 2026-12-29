import {colorsFromAccent, readableColors, roles, weakestPair} from './builder-palette.js?v=1';

export function paletteFields(context) {
    const {find, all, form, edit, selectTab} = context;
    const box = find('.style-palette');
    const expand = find('[data-palette-edit]');
    const fields = find('#style-palette-fields');
    const issue = find('#palette-issue');
    const adjust = find('[data-palette-repair]');
    const suggestion = find('[data-palette-suggestion]');
    const generate = find('[data-palette-build]');
    const announce = find('[data-palette-announce]');
    const help = find('[data-palette-help]');
    const guidance = help.textContent;
    const labels = {paper: 'light background', tint: 'tinted background', ink: 'headings', muted: 'body text'};
    const presets = new Map();
    for (const button of all('[data-style-palette]')) {
        const values = JSON.parse(button.dataset.styleColors);
        presets.set(button.dataset.stylePalette, Object.fromEntries(roles.map((role, i) => [role, values[i]])));
    }

    let draft, seed, colors, warning = '';
    const controls = new Map();
    const photos = find('.palette-photos');
    const notice = find('[data-palette-empty]');
    let refreshPhotos, loading = false, available = false;
    function fromPhoto(palette, accent) {
        if (accent) Object.assign(draft, {source: 'site', color: accent});
        apply(palette, true);
        announce.textContent = accent ? 'Applied a photo palette and site accent.' : 'Applied a photo palette. Accent unchanged.';
    }
    photos.addEventListener('toggle', async () => {
        if (!photos.open || refreshPhotos || loading) return;
        loading = true;
        notice.textContent = 'Finding colors…';
        try {
            const {photoPalettes} = await import('./builder-canvas-palette-photos.js?v=1');
            if (context.signal.aborted) return;
            refreshPhotos = photoPalettes(context, fromPhoto);
            refreshPhotos(available, draft);
        } catch {
            notice.textContent = 'Photo palettes did not load. Use your accent or save your edits and reload.';
        } finally {
            loading = false;
        }
    });

    function reveal(value) {
        expand.setAttribute('aria-expanded', String(value));
        expand.textContent = value ? 'Close colors' : 'Edit colors';
        fields.hidden = !value;
    }
    expand.addEventListener('click', () => {
        reveal(fields.hidden);
        if (!fields.hidden) {
            const input = controls.get('paper').hex;
            input.focus();
            input.scrollIntoView({block: 'center'});
        }
    });

    function apply(palette, immediate) {
        draft.palette = palette;
        edit(immediate);
    }
    for (const field of all('[data-palette-field]')) {
        const role = field.dataset.paletteField;
        const picker = field.querySelector('input[type=color]');
        const hex = field.querySelector('input[type=text]');
        controls.set(role, {hex, picker});
        const parse = () => /^#?([a-f0-9]{6})$/i.exec(hex.value.trim())?.[1];
        function change(value) {
            if (value !== colors[role]) apply({...colors, [role]: value}, false);
        }
        function reset() {
            hex.value = colors[role].toUpperCase();
            hex.removeAttribute('aria-invalid');
            issue.textContent = warning;
        }
        picker.addEventListener('input', () => change(picker.value));
        hex.addEventListener('input', () => {
            const digits = parse();
            if (!digits) {
                hex.setAttribute('aria-invalid', 'true');
                issue.textContent = 'Enter six hex digits. Still using ' + colors[role].toUpperCase() + '.';
                return;
            }
            hex.removeAttribute('aria-invalid');
            issue.textContent = warning;
            change('#' + digits.toLowerCase());
        });
        hex.addEventListener('blur', reset);
        hex.addEventListener('keydown', event => {
            if (event.isComposing || !(event.key === 'Enter' || (event.key === 'Escape' && !parse()))) return;
            event.preventDefault();
            reset();
            hex.select();
        });
    }
    generate.addEventListener('click', () => {
        apply(colorsFromAccent(seed), true);
        announce.textContent = 'Created a custom palette from ' + seed.toUpperCase() + '. Use Edit colors to refine it.';
    });
    function repair() {
        const next = readableColors(colors);
        const changed = roles.filter(role => colors[role] !== next[role]);
        if (!changed.length) return;
        selectTab('colors');
        reveal(true);
        apply(next, true);
        const input = controls.get(changed[0]).hex;
        input.focus();
        input.scrollIntoView({block: 'center'});
        announce.textContent = 'Adjusted ' + changed.map(role => labels[role]).join(', ') + '. Undo restores your colors.';
    }
    adjust.addEventListener('click', repair);
    find('[data-palette-apply]').addEventListener('click', repair);

    function sync(value) {
        draft = value;
        const page = draft.source === 'page';
        const accent = form.elements.namedItem('accent_color').value;
        seed = page && /^#[a-f0-9]{6}$/i.test(accent) ? accent : draft.color;
        box.style.setProperty('--palette-seed', seed);
        generate.querySelector('span').textContent = page ? 'Build from page accent' : 'Build from site accent';
        generate.title = 'Copy shades of ' + seed.toUpperCase() + ' to the shared palette';
        const custom = typeof draft.palette !== 'string';
        colors = custom ? draft.palette : presets.get(draft.palette);
        const name = custom ? 'Custom' : draft.palette[0].toUpperCase() + draft.palette.slice(1);
        find('[data-palette-name]').textContent = name;
        find('.palette-proof text').dataset.typeface = draft.font;
        for (const [role, {picker, hex}] of controls) {
            picker.value = colors[role];
            if (!hex.matches(':focus')) {
                hex.value = colors[role].toUpperCase();
                hex.removeAttribute('aria-invalid');
            }
            box.style.setProperty('--' + role, colors[role]);
        }
        const {text, surface, ratio} = weakestPair(colors);
        warning = ratio < 4.5 ? 'Increase contrast between ' + labels[text] + ' and the ' + labels[surface] + '.' : '';
        adjust.hidden = !warning;
        if (warning) reveal(true);
        issue.textContent = warning;
        const result = find('[data-palette-ratio]');
        result.textContent = ratio < 1 ? 'Use lighter backgrounds than text.' :
            'Lowest text contrast ' + (Math.floor(ratio * 100) / 100).toFixed(2) + ' to 1. Minimum 4.5.';
        result.classList.toggle('palette-low', !!warning);
    }

    // Scroll just the preview. The controls and keyboard focus stay in place.
    const review = find('.palette-review');
    const jump = find('[data-palette-show]');
    const position = find('#palette-position');
    let matches = [], cursor = 0;
    jump.addEventListener('click', () => {
        const block = matches[cursor];
        const view = block?.ownerDocument.defaultView;
        if (!view || !block.isConnected) return;
        const target = block.getBoundingClientRect();
        const offset = Math.max(0, (view.innerHeight - target.height) / 2);
        view.scrollTo(0, view.scrollY + target.top - offset);
        const name = {light: 'Light', tint: 'Tinted', dark: 'Dark'}[block.dataset.tone];
        position.textContent = name + ' · ' + (cursor + 1) + ' of ' + matches.length;
        if (matches.length > 1) jump.querySelector('span').textContent = 'Next block';
        cursor = (cursor + 1) % matches.length;
    });

    // Some authored layouts intentionally keep paired colors. Measure the
    // actual backgrounds after the frame is shown, including on saved pages.
    function ready(visible, comparing, paused) {
        suggestion.hidden = !(paused && warning);
        find('[data-design-loading]').hidden = !suggestion.hidden;
        if (!suggestion.hidden) {
            const {surface, text} = weakestPair(colors);
            const next = readableColors(colors);
            const patches = suggestion.querySelectorAll('.palette-pairs span');
            for (const [index, sample] of [colors, next].entries()) {
                patches[index].style.backgroundColor = sample[surface];
                patches[index].style.color = sample[text];
            }
            const changed = roles.filter(role => colors[role] !== next[role]);
            suggestion.querySelector('p').textContent = 'Suggested ' +
                changed.map(role => labels[role] + ' ' + next[role].toUpperCase()).join(', ') + '.';
        }
        available = visible && !comparing;
        refreshPhotos?.(available, draft);
        matches = [];
        cursor = 0;
        review.hidden = true;
        position.textContent = '';
        jump.querySelector('span').textContent = 'Show on page';
        help.textContent = guidance;
        if (!visible || comparing || draft.palette === 'original') return;
        const doc = find('[data-design-preview] iframe:not([hidden])')?.contentDocument;
        const sections = doc?.querySelectorAll('main [data-builder-block][data-tone]');
        if (!sections?.length) return;
        const swatch = document.createElement('span');
        const expected = new Map();
        for (const [tone, color] of [['light', colors.paper], ['tint', colors.tint], ['dark', colors.ink]]) {
            swatch.style.backgroundColor = color;
            expected.set(tone, swatch.style.backgroundColor);
        }
        matches = [...sections].filter(section => {
            const style = doc.defaultView.getComputedStyle(section);
            return section.getClientRects().length && style.visibility === 'visible' &&
                style.backgroundColor === expected.get(section.dataset.tone);
        });
        const matched = matches.length;
        review.hidden = matched === 0;
        help.textContent = matched === sections.length
            ? 'All block backgrounds in this preview match your palette.'
            : matched + ' of ' + sections.length + ' block backgrounds match here. Some designs keep their own color pairs.';
    }
    return {sync, ready, validation: () => warning ? 'Check the palette in Colors. ' + warning : ''};
}

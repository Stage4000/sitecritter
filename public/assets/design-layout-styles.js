// One tab stop per toolbar. Browsing choices should not trigger network
// requests or fill the undo stack until the owner presses Enter or Space.
function toolbar(buttons) {
    function stopAt(item) {
        for (const button of buttons) button.tabIndex = button === item ? 0 : -1;
    }
    buttons.forEach((button, index) => {
        button.addEventListener('focus', () => stopAt(button));
        button.addEventListener('keydown', event => {
            if (event.altKey || event.ctrlKey || event.metaKey) return;
            const last = buttons.length - 1;
            let next;
            switch (event.key) {
                case 'Home': next = 0; break;
                case 'End': next = last; break;
                case 'ArrowLeft': next = index ? index - 1 : last; break;
                case 'ArrowRight': next = index === last ? 0 : index + 1; break;
                case 'ArrowUp':
                case 'ArrowDown': {
                    const columns = buttons.findIndex(item => item.offsetTop !== buttons[0].offsetTop);
                    if (columns < 0) return;
                    next = index + (event.key === 'ArrowUp' ? -columns : columns);
                    break;
                }
                default: return;
            }
            event.preventDefault();
            buttons[next]?.focus();
        });
    });
    return () => stopAt(buttons.find(button => button.getAttribute('aria-pressed') === 'true') || buttons[0]);
}

// Keep a single history in the layout editor. The controls only translate
// between the catalog keys and the current buttons, labels and selects.
export function styleControls({panel, choose}) {
    const presets = [...panel.querySelectorAll('[data-preset]')];
    const colors = [...panel.querySelectorAll('[data-color]')];
    const presetStop = toolbar(presets);
    const colorStop = toolbar(colors);
    const fields = [...panel.querySelectorAll('[data-style-field]')];
    const reset = panel.querySelector('[data-reset-style]');
    const color = panel.querySelector('[data-style-color]');
    const site = panel.querySelector('[data-site-ink]');

    function tune(accent) {
        const keys = [accent, ...fields.map(field => field.value)];
        choose(keys.every(key => key === 'base') ? null : keys.join('.'));
    }
    for (const preset of presets) {
        preset.addEventListener('click', () => choose(preset.dataset.preset, preset.dataset.look));
    }
    for (const button of colors) button.addEventListener('click', () => tune(button.dataset.color));
    for (const field of fields) {
        field.addEventListener('change', () => tune(panel.querySelector('[data-color][aria-pressed=true]').dataset.color));
    }
    reset.addEventListener('click', () => choose(null));

    return {
        update(style, original) {
            const [accent, ...values] = style?.split('.') ?? ['base'];
            panel.style.setProperty('--original-ink', original);
            for (const preset of presets) preset.setAttribute('aria-pressed', String(preset.dataset.preset === style));
            for (const button of colors) {
                const selected = button.dataset.color === accent;
                button.setAttribute('aria-pressed', String(selected));
                if (selected) {
                    const hex = accent === 'base' ? original : button.style.getPropertyValue('--pigment');
                    color.textContent = button.getAttribute('aria-label') + ' · ' + hex.toUpperCase();
                }
            }
            fields.forEach((field, index) => { field.value = values[index] ?? 'base'; });
            presetStop();
            colorStop();
            reset.disabled = !style;
        },
        siteColor(hex) {
            site.hidden = !hex;
            site.textContent = hex ? 'Site styles use ' + hex.toUpperCase()
                + ' across this website. Your accent is kept as the page fallback.' : '';
        },
    };
}

// Only the current editor owns the copied style and transient slider positions.
// The page form still owns all persisted values and the block undo history.
export function connectDesign(dialog, {spacingSteps, paint, current, paste}) {
    const tools = dialog.querySelector('.visual-style-tools');
    const copy = tools.querySelector('[data-style-copy]');
    const apply = tools.querySelector('[data-style-paste]');
    const note = tools.querySelector('[role=status]');
    const spacing = dialog.querySelector('.visual-spacing');
    const link = spacing.querySelector('[data-space-link]');
    const ranges = Array.from(spacing.querySelectorAll('input'));
    const tokens = Object.keys(spacingSteps);
    const fallback = {compact: 's32', normal: 's64', roomy: 's112'};
    let sample;
    let inputs;
    let preview;

    function reusable({style = {}}) {
        return {
            tone: style.tone || 'light', spacing: style.spacing || 'normal',
            space_top: style.space_top, space_bottom: style.space_bottom,
            animation: style.animation === 'none' ? undefined : style.animation,
        };
    }

    copy.addEventListener('click', () => {
        const source = current();
        if (!source) return;
        sample = reusable(source);
        note.textContent = 'Copied from ' + source.label;
        apply.disabled = false;
    });
    apply.addEventListener('click', () => {
        const destination = current();
        if (!sample || !destination) return;
        const existing = reusable(destination);
        if (Object.keys(existing).every(key => existing[key] === sample[key])) {
            note.textContent = 'This block already uses the copied style.';
            return;
        }
        paste(sample);
        note.textContent = 'Style applied. You can undo this change.';
        apply.focus({preventScroll: true});
    });

    function showStep(input, token, automatic = false) {
        // The original layout can set its own padding at each breakpoint.
        // Only a user override has a definite desktop measurement.
        const label = automatic ? 'Auto' : spacingSteps[token] + ' px';
        input.value = String(tokens.indexOf(token));
        input.parentElement.querySelector('[data-size]').textContent = label;
        input.setAttribute('aria-valuetext', automatic ? 'From spacing preset' : label + ' at desktop width');
    }
    function paintSelection() {
        if (preview) paint(preview);
    }
    function restore() {
        if (!inputs) return;
        const {edges, preset, group} = inputs;
        const custom = edges.some(edge => edge.value);
        for (const button of group.querySelectorAll('button')) {
            button.setAttribute('aria-pressed', String(!custom && button.dataset.value === preset.value));
        }
        edges.forEach((edge, index) => showStep(ranges[index], edge.value || fallback[preset.value], !edge.value));
    }

    function cancel() {
        if (!preview) return;
        preview = null;
        restore();
        paint(inputs.edges.map(edge => edge.value));
    }

    link.addEventListener('click', () => {
        const linked = link.getAttribute('aria-pressed') === 'true';
        link.setAttribute('aria-pressed', String(!linked));
        link.title = linked ? 'Adjust both edges together' : 'Adjust each edge separately';
    });
    ranges.forEach((input, index) => {
        input.min = '0';
        input.max = String(tokens.length - 1);
        input.addEventListener('input', () => {
            const token = tokens[input.valueAsNumber];
            const both = link.getAttribute('aria-pressed') === 'true';
            preview = inputs.edges.map((edge, i) => {
                if (i !== index && !both) return edge.value;
                showStep(ranges[i], token);
                return token;
            });
            paintSelection();
        });
        input.addEventListener('pointercancel', cancel);
        input.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || !preview) return;
            event.preventDefault();
            cancel();
        });
        input.addEventListener('change', () => {
            if (!preview) return;
            const {edges} = inputs;
            edges.forEach((edge, i) => { edge.value = preview[i]; });
            preview = null;
            // This one change commits both edges and triggers a verified server render.
            edges[index].dispatchEvent(new Event('change', {bubbles: true}));
            restore();
        });
    });

    function mount(settings) {
        const native = settings.querySelector('[data-space-edges]');
        const preset = settings.querySelector('[data-design-choices=spacing] select');
        const group = settings.querySelector('[data-kind=spacing]');
        inputs = {preset, group, edges: Array.from(native.querySelectorAll('select'))};
        tools.hidden = spacing.hidden = false;
        native.hidden = true;
        native.before(spacing);
        link.setAttribute('aria-pressed', 'false');
        link.title = 'Adjust both edges together';
        restore();
        const reset = () => {
            preview = null;
            restore();
            paint(['', '']);
        };
        preset.addEventListener('change', reset);
        return () => {
            cancel();
            preset.removeEventListener('change', reset);
            tools.hidden = spacing.hidden = true;
            spacing.remove();
            native.hidden = false;
            inputs = null;
        };
    }

    return {mount, paintSelection};
}

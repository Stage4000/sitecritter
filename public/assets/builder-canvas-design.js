import {mountSpacingGuides} from './builder-canvas-spacing.js?v=1';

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
    const resets = Array.from(spacing.querySelectorAll('[data-space-reset]'));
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

    function nearest(size) {
        return tokens.reduce((best, step) =>
            Math.abs(spacingSteps[step] - size) < Math.abs(spacingSteps[best] - size) ? step : best);
    }

    // Only the slider's position is snapped. A layout can have padding that
    // falls between steps, or changes independently at a breakpoint.
    function showSizes(sizes, ratio) {
        const {edges, preset} = inputs;
        ranges.forEach((input, i) => {
            const custom = preview ? preview[i] : edges[i].value;
            const step = custom || (sizes ? nearest(sizes[i] / ratio) : fallback[preset.value]);
            const label = sizes ? Math.round(sizes[i]) + ' px' : custom ? spacingSteps[custom] + ' px' : 'Auto';
            const source = custom ? spacingSteps[custom] + ' px on desktop' : 'From spacing preset';
            const description = sizes ? label + ' in preview. ' + source : source;
            input.value = String(tokens.indexOf(step));
            input.parentElement.querySelector('[data-size]').textContent = label;
            input.setAttribute('aria-valuetext', description);
            input.title = description;
            resets[i].disabled = !edges[i].value;
        });
    }

    function paintSelection(target) {
        if (preview) paint(preview);
        if (target === undefined) inputs?.guides.sync();
        else inputs?.guides.select(target);
    }

    function restore() {
        if (!inputs) return;
        const {edges, preset, group, guides} = inputs;
        const custom = edges.some(edge => edge.value);
        for (const button of group.querySelectorAll('button')) {
            button.setAttribute('aria-pressed', String(!custom && button.dataset.value === preset.value));
        }
        guides.sync();
    }

    function cancel() {
        if (!preview) return;
        preview = null;
        paint(inputs.edges.map(edge => edge.value));
        restore();
    }

    function adjust(index, token) {
        const both = link.getAttribute('aria-pressed') === 'true';
        if (preview?.[index] === token && (!both || preview.every(value => value === token))) return;
        preview = inputs.edges.map((edge, i) => i === index || both ? token : edge.value);
        paintSelection();
    }

    function commit(index) {
        if (!preview) return;
        const {edges} = inputs;
        const changed = edges.some((edge, i) => edge.value !== preview[i]);
        edges.forEach((edge, i) => { edge.value = preview[i]; });
        preview = null;
        // Commit the pair as one edit, using the page form's existing history.
        if (changed) edges[index].dispatchEvent(new Event('change', {bubbles: true}));
        restore();
    }

    link.addEventListener('click', () => {
        const linked = link.getAttribute('aria-pressed') === 'true';
        link.setAttribute('aria-pressed', String(!linked));
        link.title = linked ? 'Adjust both edges together' : 'Adjust each edge separately';
    });
    ranges.forEach((input, index) => {
        input.min = '0';
        input.max = String(tokens.length - 1);
        input.addEventListener('input', () => adjust(index, tokens[input.valueAsNumber]));
        input.addEventListener('pointercancel', cancel);
        input.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || !preview) return;
            event.preventDefault();
            cancel();
        });
        input.addEventListener('change', () => commit(index));
        resets[index].addEventListener('click', () => {
            // Reset just the named edge, even when both sliders are linked.
            preview = inputs.edges.map((edge, i) => i === index ? '' : edge.value);
            paintSelection();
            commit(index);
            input.focus({preventScroll: true});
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
        inputs.guides = mountSpacingGuides(dialog, spacing, ranges, {
            showSizes, cancel, commit, adjust: (index, size) => adjust(index, nearest(size)),
        });
        restore();
        const reset = () => {
            preview = null;
            paint(['', '']);
            restore();
        };
        preset.addEventListener('change', reset);
        return () => {
            inputs.guides.remove();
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

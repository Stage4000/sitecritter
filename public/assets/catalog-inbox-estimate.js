(() => {
    'use strict';

    const usd = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });
    document.querySelectorAll('input[data-inbox-unit-cents]').forEach((input) => {
        const estimate = input.form?.querySelector('[data-inbox-monthly-estimate]');
        const unitCents = Number(input.dataset.inboxUnitCents);
        if (!estimate || input.disabled || !Number.isSafeInteger(unitCents) || unitCents < 1) return;

        const update = () => {
            const quantity = Number(input.value);
            const totalCents = unitCents * quantity;
            const valid = input.validity.valid && /^[1-9][0-9]*$/.test(input.value)
                && Number.isSafeInteger(quantity) && Number.isSafeInteger(totalCents);
            const text = valid ? `Estimated monthly total: ${usd.format(totalCents / 100)}` : '';
            if (estimate.textContent !== text) estimate.textContent = text;
        };

        estimate.hidden = false;
        input.addEventListener('input', update);
        window.addEventListener('pageshow', update);
        update();

        // A native select keeps its full accessible option, but its visible
        // selected text can be clipped at narrow widths or enlarged text.
        const parent = input.form.querySelector('select[name="parent_service_id"]');
        const selected = input.form.querySelector('[data-inbox-selected-parent]');
        const selectedText = selected?.querySelector('[data-inbox-selected-parent-text]');
        const initialHelp = input.form.querySelector('[data-inbox-initial-help]');
        if (!parent || !selectedText || parent.disabled) return;
        const initialValue = parent.querySelector('option[selected]')?.value;
        const initialMessage = initialHelp?.textContent.trim();
        const canvas = document.createElement('canvas').getContext('2d');
        const updateParent = () => {
            const option = parent.selectedOptions[0];
            const label = option?.value ? option.text.trim() : '';
            const style = getComputedStyle(parent);
            const available = parent.clientWidth - parseFloat(style.paddingInlineStart)
                - parseFloat(style.paddingInlineEnd);
            if (canvas) canvas.font = [style.fontStyle, style.fontWeight, style.fontSize, style.fontFamily].join(' ');
            const spacing = parseFloat(style.letterSpacing) || 0;
            const measured = canvas ? canvas.measureText(label).width
                + spacing * Math.max(0, [...label].length - 1) : Infinity;
            if (selectedText.textContent !== label) selectedText.textContent = label;
            selected.hidden = !label || available <= 0 || measured <= available;
            if (initialHelp && initialMessage) {
                const generic = parent.options.length === 1 ? 'This is your only active hosting service.'
                    : 'Choose the website that should use this email add-on.';
                const help = parent.value === initialValue && selected.hidden ? initialMessage : generic;
                if (initialHelp.textContent.trim() !== help) initialHelp.textContent = help;
            }
        };
        parent.addEventListener('change', updateParent);
        window.addEventListener('pageshow', updateParent);
        window.addEventListener('resize', updateParent);
        if (typeof ResizeObserver === 'function') new ResizeObserver(updateParent).observe(parent);
        document.fonts?.ready.then(updateParent);
        updateParent();
    });
})();

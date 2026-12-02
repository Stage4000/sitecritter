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
    });
})();

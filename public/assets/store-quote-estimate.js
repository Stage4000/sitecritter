(() => {
    'use strict';
    if (typeof BigInt !== 'function') return;
    for (const form of document.querySelectorAll('[data-quote-estimate]')) {
        if (form.dataset.quoteEstimateReady) continue;
        const quantity = form.querySelector('[name="quantity"]');
        const output = form.querySelector('[data-quote-subtotal]');
        const price = form.dataset.quoteUnitPrice || '';
        if (!quantity || !output || !/^[0-9]+\.[0-9]{2}$/.test(price) || price.length > 64) continue;
        let unit, maximumQuantity, maximumMinor, recordedStock;
        try {
            unit = BigInt(price.replace('.', ''));
            maximumQuantity = BigInt(form.dataset.quoteMaxQuantity);
            maximumMinor = BigInt(form.dataset.quoteMaxMinor);
            recordedStock = form.dataset.quoteRecordedStock === '' ? null : BigInt(form.dataset.quoteRecordedStock);
            if (maximumQuantity < 1n || maximumMinor < 0n || (recordedStock !== null && recordedStock < 0n)) continue;
        } catch (_) { continue; }
        form.dataset.quoteEstimateReady = 'true';
        const show = text => {
            output.hidden = false;
            if (output.textContent !== text) output.textContent = text;
        };
        const update = () => {
            const raw = quantity.value;
            if (!/^[0-9]{1,10}$/.test(raw) || BigInt(raw) < 1n || BigInt(raw) > maximumQuantity) {
                show('Enter a positive whole number within the quantity limit to preview the subtotal.');
                return;
            }
            const count = BigInt(raw);
            if (recordedStock !== null && count > recordedStock) {
                show('Choose a quantity within the recorded stock to preview the subtotal.');
                return;
            }
            const subtotal = count * unit;
            if (unit > maximumMinor || subtotal > maximumMinor) {
                show('This amount is too large to preview. Review the quantity before saving.');
                return;
            }
            const digits = subtotal.toString().padStart(3, '0');
            show('Unsaved item subtotal: ' + digits.slice(0, -2) + '.' + digits.slice(-2) + ' USD.');
        };
        quantity.addEventListener('input', update);
        // History can restore a quantity after the initial script runs.
        window.addEventListener('pageshow', update);
        update();
    }
})();

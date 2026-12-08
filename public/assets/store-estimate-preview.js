(() => {
    'use strict';
    const form = document.querySelector('[data-estimate-preview]');
    const result = document.getElementById('estimate-quantity-preview');
    if (!form || !result || typeof BigInt !== 'function') return;

    const inputs = Array.from(form.querySelectorAll('[data-estimate-unit-minor]'));
    if (!inputs.length) return;
    const zero = BigInt(0);
    const hundred = BigInt(100);
    const maximumQuantity = BigInt(form.dataset.maximumQuantity);
    const maximumTotal = BigInt(form.dataset.maximumTotal);
    const money = cents => (cents / hundred).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',')
        + '.' + (cents % hundred).toString().padStart(2, '0') + ' USD';

    const update = () => {
        const changed = inputs.some(input => input.value !== input.dataset.savedQuantity);
        result.hidden = !changed;
        if (!changed) { result.textContent = ''; return; }
        const show = text => { if (result.textContent !== text) result.textContent = text; };
        if (inputs.some(input => input.dataset.estimateSource !== 'current')) {
            show('Review changed or unavailable item terms before previewing a new total.');
            return;
        }
        let total = zero;
        for (const input of inputs) {
            if (!/^[0-9]{1,10}$/.test(input.value)) {
                show('Enter a positive whole quantity for each item to preview the total.');
                return;
            }
            const quantity = BigInt(input.value);
            if (quantity <= zero || quantity > maximumQuantity) {
                show('Enter a positive whole quantity within the supported limits to preview the total.');
                return;
            }
            const unit = BigInt(input.dataset.estimateUnitMinor);
            total += unit * quantity;
            if (total > maximumTotal) {
                show('The entered total is too large. Reduce a quantity to preview the total.');
                return;
            }
        }
        show('Unsaved quantity preview: ' + money(total) + '. Uses saved unit prices; saving rechecks current terms and availability.');
    };
    for (const input of inputs) input.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
})();

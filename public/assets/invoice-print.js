(() => {
    'use strict';

    // Keep only the configured brand text from the account sidebar on paper.
    const brand = document.querySelector('.site-sidebar .site-brand > span:not([aria-hidden])');
    const imprint = document.querySelector('.site-invoice-imprint');
    if (brand && imprint) imprint.textContent = brand.textContent;

    const button = document.getElementById('print-invoice');
    if (!button || typeof window.print !== 'function') return;
    button.addEventListener('click', () => window.print());
    button.hidden = false;
})();

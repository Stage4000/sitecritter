(() => {
    'use strict';

    const button = document.getElementById('print-invoice');
    if (!button || typeof window.print !== 'function') return;
    button.addEventListener('click', () => window.print());
    button.hidden = false;
})();

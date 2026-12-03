(() => {
    'use strict';
    for (const region of document.querySelectorAll('[data-quote-reference]')) {
        const input = region.querySelector('input[readonly]');
        const copy = region.querySelector('[data-quote-reference-copy]');
        const feedback = region.querySelector('[data-quote-reference-status]');
        if (!input || !copy || !feedback || typeof navigator.clipboard?.writeText !== 'function') continue;
        copy.hidden = false;
        copy.addEventListener('click', async () => {
            if (copy.disabled) return;
            copy.disabled = true;
            feedback.textContent = 'Copying quote reference...';
            try {
                await navigator.clipboard.writeText(input.value);
                feedback.textContent = 'Quote reference copied. The saved estimate has not changed.';
            } catch (_) {
                if (document.activeElement === copy || document.activeElement === document.body) {
                    input.focus();
                    input.select();
                    feedback.textContent = "Could not copy automatically. The reference is selected. Use your browser's Copy command.";
                } else {
                    feedback.textContent = "Could not copy automatically. Select the reference above and use your browser's Copy command.";
                }
            } finally {
                copy.disabled = false;
            }
        });
    }
})();

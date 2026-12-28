(() => {
    'use strict';
    for (const region of document.querySelectorAll('[data-quote-reference]')) {
        const input = region.querySelector('input[readonly]');
        const copy = region.querySelector('[data-quote-reference-copy]');
        const feedback = region.querySelector('[data-quote-reference-status]');
        if (!input || !copy || !feedback || typeof navigator.clipboard?.writeText !== 'function') continue;
        copy.hidden = false;
        let pending = false;
        copy.addEventListener('click', async () => {
            if (pending) return;
            pending = true;
            const startedWithoutFocus = document.activeElement === document.body;
            let newerFocus = false;
            const noteFocus = () => { newerFocus = true; };
            document.addEventListener('focusin', noteFocus);
            window.addEventListener('blur', noteFocus);
            copy.setAttribute('aria-disabled', 'true');
            copy.classList.add('disabled');
            feedback.textContent = 'Copying quote reference...';
            try {
                await navigator.clipboard.writeText(input.value);
                feedback.textContent = 'Quote reference copied. The saved estimate has not changed.';
            } catch (_) {
                const untouchedPointer = startedWithoutFocus && !newerFocus && document.activeElement === document.body;
                if (document.hasFocus() && (document.activeElement === copy || untouchedPointer)) {
                    input.focus();
                    input.select();
                    feedback.textContent = "Could not copy automatically. The reference is selected. Use your browser's Copy command.";
                } else {
                    feedback.textContent = "Could not copy automatically. Select the reference above and use your browser's Copy command.";
                }
            } finally {
                document.removeEventListener('focusin', noteFocus);
                window.removeEventListener('blur', noteFocus);
                pending = false;
                copy.removeAttribute('aria-disabled');
                copy.classList.remove('disabled');
            }
        });
    }
})();

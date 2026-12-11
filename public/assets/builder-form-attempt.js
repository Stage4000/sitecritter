(() => {
    if (!window.crypto?.getRandomValues) return;
    for (const form of document.querySelectorAll('form.contact-form')) {
        const attempt = form.elements.namedItem('form_attempt');
        if (!(attempt instanceof HTMLInputElement)) continue;
        form.addEventListener('input', event => {
            if (event.target !== attempt) attempt.value = '';
        });
        form.addEventListener('submit', () => {
            if (!attempt.value) attempt.value = Array.from(crypto.getRandomValues(new Uint8Array(16)),
                byte => byte.toString(16).padStart(2, '0')).join('');
        });
    }
})();

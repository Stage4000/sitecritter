(() => {
    'use strict';
    const form = document.querySelector('[data-description-edit]');
    if (!form || !window.TextEncoder) return;
    const encoder = new TextEncoder();
    for (const field of form.querySelectorAll('[data-description-value]')) {
        const card = field.closest('.description-card');
        const before = card?.querySelector('[data-description-before]');
        const meter = card?.querySelector('[data-description-limit]');
        if (!before || !meter) continue;
        const update = () => {
            const bytes = encoder.encode(field.value).length;
            const tooLong = bytes > 255 && field.value !== before.value;
            const next = bytes <= 255 ? bytes + ' of 255 UTF-8 bytes.'
                : tooLong ? bytes + ' bytes — shorten by ' + (bytes - 255) + (bytes === 256 ? ' byte' : ' bytes') + ' before review.'
                    : bytes + ' bytes — this captured default can stay unchanged.';
            if (meter.textContent !== next) meter.textContent = next;
            if (tooLong) field.setAttribute('aria-invalid', 'true');
            else field.removeAttribute('aria-invalid');
        };
        field.addEventListener('input', update);
        field.addEventListener('change', update);
        update();
    }
})();

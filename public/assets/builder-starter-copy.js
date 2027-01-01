(() => {
    const root = document.querySelector('[data-starter-import]');
    if (!root || typeof TextEncoder !== 'function') return;
    const encoder = new TextEncoder();
    const selector = 'textarea[data-measure]';
    function show(field) {
        // Match the server's LF normalization and plain whitespace trim.
        const text = field.value.replace(/^[ \t\n\r\v]+|[ \t\n\r\v]+$/g, '');
        const count = field.dataset.measure === 'bytes' ? encoder.encode(text).length : [...text].length;
        const amount = field.parentElement.querySelector('[data-size-used]');
        amount.textContent = (count > field.maxLength ? 'Too long · ' : '') + count + ' of';
        amount.classList.toggle('si-error', count > field.maxLength);
    }
    root.addEventListener('input', event => {
        if (event.target.matches(selector)) show(event.target);
    });
    const refresh = () => root.querySelectorAll(selector).forEach(show);
    window.addEventListener('pageshow', refresh);
    refresh();
})();

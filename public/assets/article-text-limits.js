(() => {
    'use strict';
    const form = document.querySelector('form[data-article-draft]');
    if (!form || !window.TextEncoder || !window.MutationObserver) return;
    const encoder = new TextEncoder();
    const counters = new WeakMap();
    const collect = () => [...form.querySelectorAll('input[maxlength], textarea[maxlength]')].map(field => {
        const limit = field.maxLength;
        if (!field.id || limit < 1) return null;
        const retained = counters.get(field);
        if (retained) return retained;
        const counter = document.createElement('small');
        counter.id = field.id + '-text-size';
        counter.dataset.articleTextSize = field.name;
        field.insertAdjacentElement('afterend', counter);
        field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), counter.id].filter(Boolean).join(' '));
        const label = form.querySelector('label[for="' + field.id + '"]');
        const item = {field, limit, counter, label, message: null};
        counters.set(field, item);
        return item;
    }).filter(Boolean);
    let fields = collect();
    const number = value => value.toLocaleString('en-US');
    const update = item => {
        // Native form submission converts line breaks to CRLF; inline URLSearchParams keeps LF.
        const text = form.dataset.inlineActive === 'true' ? item.field.value : item.field.value.replace(/\r\n|\r|\n/g, '\r\n');
        const used = encoder.encode(text).length;
        const excess = used - item.limit;
        item.counter.dataset.articleTextSize = item.field.name;
        item.counter.hidden = item.field.name !== 'body' && used < Math.ceil(item.limit * 0.8);
        const counterText = number(used) + ' of ' + number(item.limit) + ' bytes'
            + (excess > 0 ? ' — ' + number(excess) + ' bytes over the limit.' : '.');
        if (item.counter.textContent !== counterText) item.counter.textContent = counterText;
        item.counter.className = excess > 0 ? 'text-danger' : '';
        if (excess > 0) {
            if (!item.field.validity.customError || item.field.validationMessage === item.message) {
                item.message = (item.label?.textContent.trim() || 'This text') + ' exceeds its text limit (' + number(used) + ' of ' + number(item.limit) + ' bytes). Shorten it before saving.';
                item.field.setCustomValidity(item.message);
            }
        } else {
            if (item.message && item.field.validationMessage === item.message) item.field.setCustomValidity('');
            item.message = null;
        }
    };
    const updateAll = () => fields.forEach(update);
    form.addEventListener('input', event => { const item = fields.find(item => item.field === event.target); if (item) update(item); });
    form.addEventListener('change', updateAll);
    // Moving a section keeps its field and counter. Newly added sections and
    // an undone removal need to participate in native validation immediately.
    form.addEventListener('article:sections', () => { fields = collect(); updateAll(); });
    form.addEventListener('invalid', event => {
        if (!fields.some(item => item.field === event.target)) return;
        // Reveal an optional field before the browser focuses its validation message.
        for (let parent = event.target.parentElement; parent && parent !== form; parent = parent.parentElement) {
            if (parent instanceof HTMLDetailsElement) parent.open = true;
        }
    }, true);
    // Inline receipts and discard actions can replace values without input events.
    // The editor updates this existing state attribute after either operation.
    new MutationObserver(updateAll).observe(form, { attributes: true, attributeFilter: ['data-unsaved', 'data-inline-active'] });
    // A browser history traversal may restore form controls after deferred scripts run.
    window.addEventListener('pageshow', updateAll);
    updateAll();
})();

(() => {
    const root = document.querySelector('[data-starter-import]');
    if (!root) return;
    const choices = [...root.querySelectorAll('[data-pick]')];
    const count = root.querySelector('[data-count]');
    const all = root.querySelector('[data-select-all]');
    const connections = root.querySelector('[data-connect]');
    if (all && count) {
        const update = () => {
            const total = choices.filter(choice => choice.checked).length;
            if (connections) {
                connections.hidden = total === choices.length;
                for (const row of connections.querySelectorAll('[data-destination]')) {
                    row.hidden = document.getElementById(row.dataset.destination).checked;
                }
            }
            count.textContent = total + ' of ' + choices.length + ' selected';
            all.textContent = total === choices.length ? 'Clear selection' : 'Select all';
        };
        all.addEventListener('click', () => {
            const select = choices.some(choice => !choice.checked);
            for (const choice of choices) choice.checked = select;
            update();
        });
        for (const choice of choices) choice.addEventListener('change', update);
        window.addEventListener('pageshow', update);
        update();
        all.hidden = count.hidden = false;
    }

    // Keep the original new-tab links on small screens and without JS.
    const preview = root.querySelector('#si-preview');
    let frame = preview.querySelector('iframe');
    const loading = preview.querySelector('[data-loading]');
    const full = preview.querySelector('[data-full]');
    const title = preview.querySelector('[data-sample-title]');
    const buttons = [...root.querySelectorAll('[data-show]')];
    const load = url => {
        if (frame.src === url) return;
        // Navigating the existing frame adds a history entry per sample.
        // A fresh sandbox also prevents a slow previous sample replacing the latest pick.
        const next = frame.cloneNode(false);
        next.src = url;
        loading.hidden = false;
        next.addEventListener('load', () => {
            if (frame === next) loading.hidden = true;
        }, {once: true});
        frame.replaceWith(next);
        frame = next;
    };
    const show = button => {
        const sample = button.closest('.si-row').querySelector('[data-sample]');
        title.textContent = sample.dataset.sample;
        full.href = sample.href;
        load(sample.href);
        for (const control of buttons) control.setAttribute('aria-pressed', String(button === control));
    };
    for (const button of buttons) {
        button.hidden = false;
        button.addEventListener('click', () => show(button));
    }
    preview.hidden = false;
    const loadIfVisible = () => {
        if (preview.clientWidth && !frame.hasAttribute('src')) load(full.href);
    };
    loadIfVisible();
    if ('ResizeObserver' in window) new ResizeObserver(loadIfVisible).observe(preview);
})();

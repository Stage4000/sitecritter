(() => {
    'use strict';
    const editor = document.querySelector('[data-article-body-editor]');
    const budget = editor?.querySelector('[data-body-budget]');
    if (!editor || !budget || !window.TextEncoder) return;
    // Composition and saving use the same native forms with or without this
    // optional counter. No hidden JSON editor or background save owns the body.
    const encoder = new TextEncoder();
    const update = () => {
        const blocks = [...editor.querySelectorAll('[data-body-section]')].map(section => {
            const read = suffix => section.querySelector(`[name$="[${suffix}]"]`)?.value ?? '';
            const type = read('type');
            const nativeText = value => value.replace(/\r\n|\r|\n/g, '\r\n');
            if (type === 'image') return { type, asset_id: Number(read('asset_id')), alt_text: read('alt_text'), caption: nativeText(read('caption')) };
            if (type === 'h2' || type === 'h3') return { type: 'heading', level: type === 'h2' ? 2 : 3, text: read('text') };
            if (type === 'ul' || type === 'ol') return { type: 'list', ordered: type === 'ol', items: read('text') === '' ? [] : read('text').replace(/\r\n?|\n/g, '\n').split('\n') };
            return { type: 'paragraph', text: nativeText(read('text')) };
        });
        const used = encoder.encode(JSON.stringify({ format: 1, blocks })).length;
        budget.dataset.over = String(used > 50000);
        const text = `${used.toLocaleString('en-US')} of 50,000 document bytes across all sections${used > 50000 ? ' — shorten the body before saving.' : '.'}`;
        if (budget.textContent !== text) budget.textContent = text;
    };
    editor.addEventListener('input', update);
    editor.addEventListener('change', update);
    // Native history restoration can populate fields after the first count.
    window.addEventListener('pageshow', update);
    update();
})();

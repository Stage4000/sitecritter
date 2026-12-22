(() => {
    'use strict';
    const form = document.querySelector('[data-store-product-form]');
    const card = form?.querySelector('[data-product-card]');
    if (!card) return;

    const summary = card.querySelector('summary');
    const review = form.querySelector('[data-review-product]');
    const amount = card.querySelector('[data-card-amount]');
    const more = card.querySelector('[data-card-expand]');
    const media = form.querySelector('[data-store-product-media]');
    const image = media.querySelector('[data-product-photo-preview]');
    const status = media.querySelector('[data-product-photo-status]');
    const photoHint = card.querySelector('[data-card-photo-hint]');
    const field = key => form.elements.namedItem(key);
    const display = key => card.querySelector('[data-card-field="' + key + '"]');
    const art = display('image_asset_id');
    const alt = display('image_alt_text');
    const description = display('description');

    // Match UsdAmount::decimal without rounding, accepting an exponent or
    // treating an incomplete entry as a free item.
    function usd(value) {
        const parts = /^(0|[1-9][0-9]{0,7})(?:\.([0-9]{1,2}))?$/.exec(value.replace(/^[ \t\n\r\v\0]+|[ \t\n\r\v\0]+$/g, ''));
        return parts ? '$' + parts[1] + '.' + (parts[2] || '').padEnd(2, '0') : '';
    }

    function photo() {
        const selected = field('image_asset_id').value !== '';
        const ready = selected && !image.hidden && image.complete && image.naturalWidth > 0;
        art.classList.toggle('has-photo', ready);
        photoHint.textContent = ready ? 'Edit photo' : selected ? 'Review photo' : 'Add a photo';
        alt.hidden = !ready;
        alt.textContent = field('image_alt_text').value.trim() ? 'Edit photo description' : 'Add a photo description';
    }

    // Keep one authenticated image and its existing load/error handlers.
    // When the card closes the original field gets its thumbnail back.
    function positionImage() {
        if (card.open && !art.contains(image)) art.prepend(image);
        if (!card.open && !media.contains(image)) status.before(image);
        photo();
    }

    function fitDescription() {
        if (!card.open || more.getAttribute('aria-expanded') === 'true') return;
        more.hidden = description.scrollHeight <= description.clientHeight + 1;
    }

    function render() {
        const price = field('price').value;
        const formatted = usd(price);
        const available = field('available').value === '1';
        display('name').textContent = field('name').value.trim() || 'Add a product name';
        display('price').textContent = formatted ? formatted + ' USD' : price.trim() ? 'Check price' : 'Add a price';
        amount.textContent = formatted;
        display('available').textContent = available ? 'Available' : 'Unavailable';
        display('available').classList.toggle('is-available', available);
        const copy = field('description').value.trim() || 'Add a description';
        if (description.textContent !== copy) {
            description.textContent = copy;
            description.classList.remove('is-expanded');
            more.setAttribute('aria-expanded', 'false');
            more.textContent = 'Show full description';
        }
        photo();
        fitDescription();
    }

    for (const button of card.querySelectorAll('[data-card-field]')) {
        const input = field(button.dataset.cardField);
        button.title = 'Edit ' + input.labels[0].textContent.trim().toLowerCase();
        button.addEventListener('click', () => {
            if (media.contains(input)) media.open = true;
            const target = button === art && !input.value ? media.querySelector('[data-media-picker]') || input : input;
            target.focus({preventScroll: true});
            target.scrollIntoView({block: 'center'});
        });
    }
    more.addEventListener('click', () => {
        const expand = more.getAttribute('aria-expanded') !== 'true';
        more.setAttribute('aria-expanded', String(expand));
        more.textContent = expand ? 'Show less' : 'Show full description';
        description.classList.toggle('is-expanded', expand);
        if (!expand) more.scrollIntoView({block: 'nearest'});
    });
    review.addEventListener('click', () => {
        card.open = true;
        summary.focus({preventScroll: true});
        summary.scrollIntoView({block: 'start'});
    });
    card.addEventListener('toggle', () => { positionImage(); fitDescription(); });
    image.addEventListener('load', photo);
    image.addEventListener('error', photo);
    form.addEventListener('input', render);
    form.addEventListener('change', render);
    form.addEventListener('store:product-saved', render);
    window.addEventListener('pageshow', render);
    if (window.ResizeObserver) new ResizeObserver(fitDescription).observe(description);
    // The starting layout follows the actual workspace, including the
    // dashboard rails. Keep the author's choice on rotation or resize.
    card.open = form.clientWidth >= 800;
    render();
    card.hidden = review.hidden = false;
})();

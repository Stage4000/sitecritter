(() => {
    'use strict';
    for (const group of document.querySelectorAll('[data-store-product-media]')) {
        const select = group.querySelector('select[name="image_asset_id"]');
        const description = group.querySelector('input[name="image_alt_text"]');
        const image = group.querySelector('[data-product-photo-preview]');
        const status = group.querySelector('[data-product-photo-status]');
        if (!select || !description || !image || !status) continue;
        image.addEventListener('load', () => { image.hidden = false; status.textContent = ''; });
        image.addEventListener('error', () => {
            image.hidden = true;
            status.textContent = 'Photo preview unavailable. Choose another image in Media or select No photo.';
        });
        select.addEventListener('change', () => {
            image.hidden = true;
            image.alt = description.value;
            const id = Number(select.value);
            if (select.value === '') { image.removeAttribute('src'); status.textContent = 'No photo selected. Save the draft to keep this change.'; return; }
            if (!Number.isSafeInteger(id) || id < 1) { status.textContent = 'Choose a photo from this website’s Media library.'; return; }
            status.textContent = 'Loading the selected photo…';
            image.src = group.dataset.mediaBase + id + '/image';
        });
        description.addEventListener('input', () => { image.alt = description.value; });
    }
})();

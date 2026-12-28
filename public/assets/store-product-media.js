(() => {
    'use strict';
    for (const group of document.querySelectorAll('[data-store-product-media]')) {
        const select = group.querySelector('select[name="image_asset_id"]');
        const description = group.querySelector('input[name="image_alt_text"]');
        const image = group.querySelector('[data-product-photo-preview]');
        const status = group.querySelector('[data-product-photo-status]');
        if (!select || !description || !image || !status) continue;
        const selectedSource = () => {
            const id = Number(select.value);
            return Number.isSafeInteger(id) && id > 0 ? group.dataset.mediaBase + id + '/image' : null;
        };
        function reconcilePreview() {
            const source = selectedSource();
            if (!source || image.getAttribute('src') !== source) return;
            if (!image.complete) {
                image.hidden = true;
                status.textContent = 'Loading the selected photo…';
                return;
            }
            if (!image.naturalWidth) {
                image.hidden = true;
                status.textContent = 'Photo preview unavailable. Choose another image in Media or select No photo.';
            } else if (image.currentSrc === new URL(source, document.baseURI).href) {
                image.hidden = false;
                status.textContent = '';
            }
        }
        function updateSelection() {
            image.hidden = true;
            image.alt = description.value;
            const source = selectedSource();
            if (!source) {
                image.removeAttribute('src');
                status.textContent = select.value === '' ? 'No photo selected. Save the draft to keep this change.'
                    : 'Choose a photo from this website’s Media library.';
                return;
            }
            status.textContent = 'Loading the selected photo…';
            if (image.getAttribute('src') !== source) image.src = source;
            reconcilePreview();
        }
        image.addEventListener('load', reconcilePreview);
        image.addEventListener('error', reconcilePreview);
        select.addEventListener('change', updateSelection);
        description.addEventListener('input', () => { image.alt = description.value; });
        // Native image events and edits can happen before this deferred script
        // arrives. Reconcile the live fields and completed image once at startup.
        const initial = Array.from(select.options).find(option => option.defaultSelected)?.value ?? '';
        image.alt = description.value;
        if (select.value !== initial) updateSelection();
        else reconcilePreview();
    }
})();

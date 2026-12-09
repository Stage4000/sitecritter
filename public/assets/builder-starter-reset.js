(() => {
    'use strict';
    const palette = document.querySelector('#block-studio [data-palette]');
    const reset = palette?.querySelector('[data-palette-reset]');
    const search = palette?.querySelector('[data-palette-search]');
    const category = palette?.querySelector('[data-palette-category]');
    if (!reset || !search || !category) return;
    // Reuse the picker's existing filter controls. Never touch draft data,
    // the saved favorites list, or the recent-block history.
    const toggles = '[data-palette-favorites], [data-palette-recent], [data-palette-fit]';
    reset.addEventListener('click', () => {
        search.value = '';
        category.value = '';
        for (const toggle of palette.querySelectorAll(toggles)) {
            if (toggle.getAttribute('aria-pressed') === 'true') toggle.click();
        }
        search.dispatchEvent(new Event('input', {bubbles:true}));
        search.focus();
    });
    reset.hidden = false;
})();

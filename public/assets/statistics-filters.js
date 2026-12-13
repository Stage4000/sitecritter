(() => {
    const form = document.querySelector('[data-statistics-filters]');
    const period = form?.querySelector('select[name="period"]');
    const customDates = form?.querySelector('[data-statistics-custom-dates]');
    if (!period || !customDates) return;

    const dates = customDates.querySelectorAll('input[type="date"]');
    const sync = () => {
        const custom = period.value === 'custom';
        customDates.hidden = !custom;
        for (const date of dates) date.disabled = !custom;
    };
    period.addEventListener('change', sync);
    window.addEventListener('pageshow', sync);
    sync();
})();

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

    // The server leaves date editing available if this script never loads.
    const toggle = document.querySelector('[data-statistics-toggle]');
    if (toggle) {
        const showDates = open => {
            form.hidden = !open;
            toggle.setAttribute('aria-expanded', String(open));
            toggle.textContent = open ? 'Close filters' : 'Change dates';
        };
        toggle.addEventListener('click', () => {
            const opening = form.hidden;
            showDates(opening);
            if (opening) period.focus();
        });
        form.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing) return;
            showDates(false);
            toggle.focus();
        });
        toggle.hidden = false;
        showDates(!form.hasAttribute('data-has-report') || form.contains(document.activeElement));
    }
})();

(() => {
    const controls = document.querySelector('[data-day-controls]');
    const picker = controls?.querySelector('select');
    const reader = document.querySelector('[data-day-caption]');
    const legend = document.querySelector('[data-day-legend]');
    const chart = document.querySelector('.stats-chart-wrap');
    if (!picker || !chart || !reader || !legend) return;

    const days = Array.from(chart.querySelectorAll('.stats-chart:not(.stats-chart-prior) .stats-day'));
    const paired = reader.querySelector('[data-day-reference]');
    if (days.length !== picker.options.length || !days.length) return;
    if (paired && chart.querySelectorAll('.stats-chart-prior .stats-day').length !== days.length) return;

    const stepButtons = controls.querySelectorAll('[data-step]');
    const single = reader.querySelector('[data-day-report]');
    const field = name => reader.querySelector('[data-day-' + name + ']');
    function inspect(index) {
        const option = picker.options[index];
        if (!option) return;
        picker.selectedIndex = index;
        const data = option.dataset;
        field('label').textContent = option.text;
        field('views').textContent = data.views;
        field('visitors').textContent = data.visitors;
        if (paired) {
            paired.textContent = data.reference;
            field('previous').textContent = data.previous;
            field('unit').textContent = data.previous === '1' ? 'view' : 'views';
            field('change').textContent = data.change;
        }
        if (data.report) single.setAttribute('href', data.report);
        else single.removeAttribute('href');
        single.hidden = !data.report;
        days.forEach((day, i) => day.classList.toggle('is-inspected', i === index));
        // Keep focus on the arrow that reached the edge of this period.
        for (const button of stepButtons) {
            button.setAttribute('aria-disabled', String(!days[index + Number(button.dataset.step)]));
        }
    }

    picker.addEventListener('change', () => inspect(picker.selectedIndex));
    for (const button of stepButtons) {
        button.addEventListener('click', () => inspect(picker.selectedIndex + Number(button.dataset.step)));
    }
    days.forEach((day, index) => day.addEventListener('click', () => inspect(index)));
    window.addEventListener('pageshow', () => inspect(picker.selectedIndex));
    inspect(picker.selectedIndex);
    chart.classList.add('is-interactive');
    if (paired) chart.classList.add('is-paired');
    controls.hidden = legend.hidden = reader.hidden = false;

    // The exact table remains the primary source without scripting. When using
    // the interactive chart the visitor chart's shortcut must still reveal it.
    const table = document.getElementById('statistics-traffic-table');
    if (table) {
        const reveal = () => { table.open = true; };
        // The native table may already be in use when this enhancement
        // arrives. Do not close a disclosure containing the current focus.
        if (location.hash !== '#' + table.id && !table.contains(document.activeElement)) table.open = false;
        for (const link of document.querySelectorAll('a[href="#statistics-traffic-table"]')) {
            link.addEventListener('click', reveal);
        }
        window.addEventListener('hashchange', () => {
            if (location.hash === '#' + table.id) reveal();
        });
    }
})();

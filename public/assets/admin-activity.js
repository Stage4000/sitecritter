// Only search the redacted records on this page. No queue requests or persisted searches.
(() => {
    const root = document.querySelector('[data-admin-activity]');
    if (!root) return;
    const rows = [...root.querySelectorAll('[data-record]')];
    if (!rows.length) return;

    const tools = root.querySelector('.admin-activity-tools');
    const filters = tools.querySelector('.admin-activity-filters');
    const modes = [...filters.querySelectorAll('[data-filter]')];
    const search = filters.querySelector('input');
    const clear = filters.querySelector('[data-clear]');
    const trace = tools.querySelector('.admin-activity-trace');
    const back = trace.querySelector('[data-back]');
    const report = tools.querySelector('[role="status"]');
    const notice = root.querySelector('.admin-job-notice');
    const hasAlerts = !!root.querySelector('#admin-operator-alerts .admin-activity-list');
    const hasJobs = !!root.querySelector('#admin-recent-jobs .admin-activity-list');
    const review = new Set(['open', 'acknowledged', 'failed']);
    const records = rows.map(row => {
        const {id, record, job, state} = row.dataset;
        const title = row.querySelector('h3').textContent;
        const severity = row.querySelector('.admin-activity-severity')?.textContent || '';
        return {row, id, record, job, state, text: [title, state, severity, record].join(' ').toLowerCase()};
    });
    // Same task names or coincidentally identical job and alert numbers are not a relationship.
    const jobs = new Set(records.filter(item => item.record === 'job').map(item => item.id));
    const links = new Map();
    for (const {job, record} of records) {
        if (record === 'alert' && job && jobs.has(job)) links.set(job, (links.get(job) || 0) + 1);
    }

    let mode = 'all';
    let selected = null;
    let returnTo = null;
    const count = (n, noun) => n + ' ' + noun + (n === 1 ? '' : 's');

    function matches(item, terms) {
        if (selected) return item.job === selected;
        if (mode === 'attention' && !review.has(item.state)) return false;
        if (mode === 'linked' && !links.has(item.job)) return false;
        return terms.every(term => {
            if (!/^#?\d+$/.test(term)) return item.text.includes(term);
            const number = term.replace(/^#?0*/, '');
            return !!number && (item.id === number || item.job === number);
        });
    }

    function render() {
        const value = search.value.trim().toLowerCase();
        const terms = value ? value.split(/\s+/) : [];
        const counts = {alert: 0, job: 0};
        for (const item of records) {
            const visible = matches(item, terms);
            item.row.hidden = !visible;
            if (visible) counts[item.record]++;
        }
        for (const list of root.querySelectorAll('.admin-activity-list')) {
            const empty = !list.querySelector('[data-record]:not([hidden])');
            list.hidden = empty;
            list.parentElement.querySelector('.admin-activity-no-match').hidden = !empty;
        }
        for (const button of modes) button.setAttribute('aria-pressed', String(mode === button.dataset.filter));
        filters.hidden = !!selected;
        trace.hidden = !selected;
        clear.hidden = mode === 'all' && !search.value;
        if (notice) notice.hidden = !!selected || !clear.hidden;
        for (const button of root.querySelectorAll('[data-related]')) button.hidden = !!selected;
        const totals = [];
        if (hasAlerts) totals.push(count(counts.alert, 'alert'));
        if (hasJobs) totals.push(count(counts.job, 'job'));
        let hint = '';
        if (!selected && mode === 'attention') hint = 'Open or acknowledged alerts and failed jobs.';
        if (!selected && mode === 'linked') hint = 'Alerts and jobs that share a job number in these lists.';
        report.textContent = 'Showing ' + totals.join(' and ') + '.' + (hint ? ' ' + hint : '');
    }

    for (const {row, job, record, id} of records) {
        if (!links.has(job)) continue;
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.related = job;
        const label = record === 'job' ? 'See ' + count(links.get(job), 'related alert') : 'Show together';
        button.append(root.querySelector('[data-related-icon]').content.cloneNode(true), label);
        const context = record === 'job' ? ' for job #' : ' with job #' + job + ' for alert #';
        button.setAttribute('aria-label', label + context + id);
        button.addEventListener('click', () => {
            selected = job;
            returnTo = button;
            trace.querySelector('strong').textContent = 'Job #' + job + ' and related alerts';
            render();
            back.focus({preventScroll: true});
            tools.scrollIntoView({block: 'start'});
        });
        const actions = row.querySelector('.admin-alert-context') ?? row;
        actions.append(button);
    }

    function restore() {
        selected = null;
        render();
        returnTo.focus({preventScroll: true});
        returnTo.scrollIntoView({block: 'nearest'});
        returnTo = null;
    }
    function reset() {
        search.value = '';
        mode = 'all';
        render();
        search.focus();
    }

    filters.querySelector('[data-filter="linked"]').hidden = !links.size;
    for (const button of modes) {
        button.addEventListener('click', () => {
            mode = button.dataset.filter;
            render();
        });
    }
    search.addEventListener('input', render);
    clear.addEventListener('click', reset);
    back.addEventListener('click', restore);
    root.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented || event.isComposing) return;
        if (selected) {
            event.preventDefault();
            restore();
        } else if (filters.contains(event.target) && !clear.hidden) {
            event.preventDefault();
            reset();
        }
    });
    render();
    tools.hidden = false;
})();

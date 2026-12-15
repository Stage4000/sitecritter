// Use only queue choices and record numbers for navigation. Worker names,
// task names and diagnostics never need to leave the rendered page.
(() => {
    'use strict';

    const record = document.querySelector('[data-job-record]');
    if (record) {
        const from = location.search.match(/^\?from=(all|queued|running|completed|failed)(-number)?(-task)?$/);
        if (!from) return;
        const [, status, number, task] = from;
        const id = record.dataset.jobRecord;
        const params = new URLSearchParams();
        if (number) params.set('job', id);
        if (status !== 'all') params.set('job_status', status);
        const query = params.toString();
        const fragment = (task ? '#task-job-' : '#job-') + id;
        record.querySelector('[data-job-back]').href = '/admin/jobs' + (query ? '?' + query : '') + fragment;
        return;
    }

    const queue = document.querySelector('[data-job-queue]');
    if (!queue || queue.querySelector('[role="alert"]')) return;
    const source = queue.dataset.jobQueue + (queue.dataset.jobReference ? '-number' : '');
    const count = queue.querySelector('[data-job-count]');
    const total = count.textContent;
    const choice = queue.querySelector('#job-type');
    const missing = queue.querySelector('.site-job-return');
    const rows = Array.from(queue.querySelectorAll('[data-job-row]'));
    const groups = new Map();

    for (const row of rows) {
        const key = row.dataset.task;
        if (!key) continue;
        if (!groups.has(key)) {
            const label = row.querySelector('strong').textContent;
            groups.set(key, {label, count: 0});
        }
        groups.get(key).count++;
    }
    if (groups.size > 1) {
        const sorted = [...groups.entries()].sort((a, b) => a[1].label.localeCompare(b[1].label));
        for (const [key, group] of sorted) {
            choice.add(new Option(group.label + ' (' + group.count + ')', key));
        }
        choice.parentElement.hidden = false;
    }

    function show(task) {
        choice.value = task;
        missing.hidden = true;
        const group = task && groups.get(task);
        const context = source === 'all' && !group ? '' : '?from=' + source + (group ? '-task' : '');
        count.textContent = group ? group.label + ' · ' + group.count + ' of ' + rows.length + ' shown' : total;
        for (const row of rows) {
            row.hidden = !!group && row.dataset.task !== task;
            row.querySelector('a').href = '/admin/jobs/' + row.dataset.jobRow + context;
        }
    }

    choice.addEventListener('change', () => {
        show(choice.value);
        // A row from the selected task is enough to restore the filter on
        // browser Back, even when the private page cannot be cached.
        const first = rows.find(row => !row.hidden);
        const fragment = choice.value ? '#task-' + first.dataset.jobRow : '';
        history.replaceState(history.state, '', location.pathname + location.search + fragment);
    });

    function restore() {
        const match = location.hash.match(/^#(job|task|task-job)-([1-9][0-9]{0,18})$/);
        const target = match && rows.find(row => row.dataset.jobRow === match[2]);
        show(target && match[1] !== 'job' && groups.size > 1 ? target.dataset.task : '');
        if (!match) return;
        if (target) {
            if (match[1] !== 'task') {
                target.querySelector('a').focus({preventScroll: true});
                target.scrollIntoView({block: 'center', behavior: 'instant'});
            }
            return;
        }
        // A job may have changed status or fallen outside the latest 50.
        // Never silently highlight a different record in its old position.
        if (!queue.dataset.jobReference) {
            const lookup = missing.querySelector('a');
            lookup.href = '/admin/jobs?job=' + match[2];
            lookup.textContent = 'Find #' + match[2] + ' in any status';
            missing.hidden = false;
            lookup.focus();
        } else {
            queue.querySelector('#site-job-results-title').focus();
        }
    }

    restore();
    window.addEventListener('hashchange', restore);
})();

(() => {
    'use strict';
    const panel = document.getElementById('release-page-choices');
    if (!panel) return;
    const tools = panel.querySelector('.choice-tools');
    const search = tools.querySelector('input');
    const filter = tools.querySelector('select');
    const clear = tools.querySelector('[data-choice-clear]');
    const undo = panel.querySelector('[data-choice-reset]');
    const count = panel.querySelector('[data-choice-count]');
    const empty = panel.querySelector('[data-choice-empty]');
    const report = panel.querySelector('.choice-report');
    const rules = document.getElementById('redirect-rules');
    const rows = Array.from(panel.querySelectorAll('li[data-saved]'), item => ({
        item,
        box: item.querySelector('input'),
        saved: item.dataset.saved === '1',
        unlisted: item.hasAttribute('data-unlisted'),
        title: item.querySelector('strong').textContent.toLowerCase(),
        path: item.querySelector('code').textContent.toLowerCase(),
    }));

    function render() {
        const term = search.value.trim().toLowerCase();
        let leftOut = 0, changes = 0, shown = 0;
        const active = document.activeElement;
        let lostFocus = -1;
        rows.forEach(({item, box, saved, unlisted, title, path}, index) => {
            const changed = box.checked !== saved;
            if (changed) changes++;
            if (box.checked) leftOut++;
            const match = {all: true, in: !box.checked, out: box.checked, hidden: unlisted, changes: changed};
            item.hidden = !match[filter.value] || !(title.includes(term) || path.includes(term));
            if (!item.hidden) shown++;
            else if (box === active) lostFocus = index;
        });
        empty.hidden = shown !== 0;
        count.textContent = (shown === rows.length ? '' : shown + ' shown · ') +
            (rows.length - leftOut) + ' remaining · ' + leftOut + ' left out · ' + changes + ' unsaved';
        if (undo) undo.hidden = changes === 0;
        if (report) {
            const outdated = rules.value !== rules.defaultValue || rows.some(({box}) => box.defaultChecked !== box.checked);
            report.hidden = outdated;
            panel.querySelector('[data-choice-outdated]').hidden = !outdated;
        }
        if (lostFocus >= 0) {
            const next = rows.slice(lostFocus + 1).find(visible) || rows.find(visible);
            (next?.box || clear).focus();
        }
    }

    const visible = ({item, box}) => !item.hidden && !box.matches(':disabled');
    function resetFilters() {
        filter.value = 'all';
        search.value = '';
        render();
    }

    search.addEventListener('input', render);
    search.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (['Enter', 'ArrowDown'].includes(event.key)) {
            event.preventDefault();
            (rows.find(visible)?.box || clear).focus();
        }
    });
    filter.addEventListener('change', render);
    clear.addEventListener('click', () => {
        resetFilters();
        search.focus();
    });
    panel.addEventListener('change', event => {
        if (event.target.type === 'checkbox') render();
    });
    rules.addEventListener('input', render);
    undo?.addEventListener('click', () => {
        const first = rows.find(({box, saved}) => box.checked !== saved);
        if (!first) return;
        for (const {box, saved} of rows) box.checked = saved;
        resetFilters();
        // Notify the existing approval guard once, after restoring the entire set.
        first.box.dispatchEvent(new Event('change', {bubbles: true}));
        first.box.focus();
    });

    // A page link can land inside the closed redirect editor or outside the current filter.
    function reveal(hash) {
        if (!/^#(?:release-page-(?:choices|review)|release-check-choices|release-choice-page-\d+|redirect-rules)$/.test(hash)) return;
        const target = document.getElementById(hash.slice(1));
        if (!target || target.hidden) return;
        const editor = target.closest('details');
        if (editor) editor.open = true;
        if (target.closest('li[hidden]')) resetFilters();
        target.focus({preventScroll: true});
        target.scrollIntoView({block: target.type === 'checkbox' ? 'center' : 'start'});
    }

    tools.hidden = count.hidden = false;
    render();
    window.addEventListener('pageshow', render);
    // Open the destination before native fragment navigation. A late hashchange
    // must not steal a keystroke from an owner who already moved to a checkbox.
    window.addEventListener('hashchange', () => {
        if (document.activeElement === document.body) reveal(location.hash);
    });
    document.addEventListener('click', event => {
        const a = event.target.closest('a[href^="#"]');
        if (a && !event.defaultPrevented && !event.ctrlKey && !event.metaKey &&
            !event.shiftKey && !event.altKey && event.button === 0) reveal(a.hash);
    });
    // A user can start working while this script or another module loads.
    // Resolve the initial fragment once all deferred scripts have run, before
    // the browser can move focus again between Space keydown and keyup.
    function enterFromLink() {
        const active = document.activeElement;
        if (active === document.body) {
            reveal(location.hash);
        } else if (panel.contains(active) && /^#release-(?:page-choices|choice-page-\d+|page-review)$/.test(location.hash)
            && active.id !== location.hash.slice(1)) {
            // Drop only the superseded jump, preserving the open editor and history entry.
            history.replaceState(history.state, '', location.pathname + location.search);
        }
    }
    if (document.readyState === 'complete') enterFromLink();
    else document.addEventListener('DOMContentLoaded', enterFromLink, {once: true});
})();

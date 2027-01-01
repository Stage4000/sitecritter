import {createInspector, fit, loadFrame} from './saved-page-preview.js?v=review-painted-section-20261231';

const root = document.querySelector('.dashboard-recent');
const dialog = document.querySelector('.directory-dialog');
// A delayed enhancement must not replace a native list that a customer
// is already using. Keep its original links and disclosure for this visit.
if (root && dialog?.showModal && window.IntersectionObserver && window.ResizeObserver && !navigator.connection?.saveData
    && !root.contains(document.activeElement) && !root.querySelector('details[open]')) {
    enableRecentPages(root, dialog);
}

function enableRecentPages(root, dialog) {
    const board = root.querySelector('.dashboard-recent-board');
    const rows = [...root.querySelectorAll('.dashboard-recent-row')];
    const cover = board.querySelector('.dashboard-recent-cover');
    const image = cover.querySelector('.dashboard-recent-image');
    const expand = cover.querySelector('.dashboard-recent-expand');
    const state = cover.querySelector('.dashboard-recent-state');
    const refresh = state.querySelector('button');
    const select = board.querySelector('select');
    const failure = 'Preview unavailable. Refresh your dashboard to check for changes.';
    const inspect = createInspector(dialog, 'Saved page', failure);
    let current = 0;
    let stop;
    let savedFrame;
    let visible = false;

    function clearCover() {
        stop?.();
        savedFrame = null;
        expand.hidden = true;
        expand.onclick = null;
        refresh.hidden = true;
        state.hidden = false;
        state.querySelector('span').textContent = 'Loading saved page…';
    }

    function unavailable() {
        clearCover();
        state.querySelector('span').textContent = 'Saved preview unavailable';
        refresh.hidden = false;
        return refresh;
    }

    function resize() {
        if (savedFrame) fit(savedFrame, 1200, image.clientWidth);
    }
    new ResizeObserver(resize).observe(image);

    function showCover() {
        const row = rows[current];
        const target = row.dataset.preview;
        const match = /^(\/services\/[1-9]\d*\/builder\/pages\/[1-9]\d*)\/preview\?embedded=1&reviewed_revision=[1-9]\d*&preview_from=dashboard$/.exec(target);
        const editor = row.querySelector('.btn-primary').getAttribute('href');
        if (!match || editor !== match[1] + '#design') {
            unavailable();
            return;
        }
        const url = location.origin + target;
        const title = row.querySelector('h3').textContent + ' · ' + row.querySelector('.dashboard-recent-copy p bdi').textContent;
        stop = loadFrame(image, url, frame => {
            if (!frame) {
                unavailable();
                return;
            }
            savedFrame = frame;
            resize();
            state.hidden = true;
            expand.setAttribute('aria-label', 'Inspect saved page ' + title);
            expand.onclick = () => inspect(expand, url, match[1], title, unavailable);
            expand.hidden = false;
        }, 'Saved page');
    }

    function choose(index) {
        clearCover();
        current = index;
        rows.forEach((row, i) => row.hidden = i !== index);
        const row = rows[index];
        if (select) {
            select.selectedIndex = index;
            const position = (index + 1) + ' of ' + rows.length;
            board.querySelector('[data-position]').textContent = position;
            board.querySelector('[data-selection]').textContent = position + '. ' + row.querySelector('h3').textContent + ' · ' + row.querySelector('p').textContent;
        }
        cover.querySelector('bdi').textContent = row.dataset.path || 'Saved page';
        if (visible) showCover();
    }

    // After a failed preview, an explicit refresh should find the same page
    // even when another edit has changed the order of the list. Match only
    // links in this fresh owner response. Never load a URL from history.
    function pageKey(row) {
        const path = row.querySelector('.btn-primary').getAttribute('href');
        const match = /^\/services\/([1-9]\d*)\/builder\/pages\/([1-9]\d*)#design$/.exec(path);
        return match ? match[1] + '/' + match[2] : null;
    }

    function resume() {
        try {
            const state = history.state;
            if (typeof state?.scRecentRefresh !== 'string') return 0;
            const {scRecentRefresh: selected, ...rest} = state;
            history.replaceState(rest, '');
            return Math.max(0, rows.findIndex(row => pageKey(row) === selected));
        } catch {
            return 0;
        }
    }

    refresh.addEventListener('click', () => {
        try {
            const selected = pageKey(rows[current]);
            const state = history.state;
            if (selected && (state === null || Object.getPrototypeOf(state) === Object.prototype)) {
                history.replaceState({...state, scRecentRefresh: selected}, '');
            }
        } catch {
            // A browser may restrict history updates. Refresh still works.
        }
        location.reload();
    });
    for (const control of board.querySelectorAll('[data-move]')) {
        control.addEventListener('click', () => choose((current + Number(control.dataset.move) + rows.length) % rows.length));
    }
    select?.addEventListener('change', () => choose(select.selectedIndex));

    // Reuse the server links, labels and timestamps. The native list stays intact
    // until the inspector and browser controls are available.
    board.querySelector('.dashboard-recent-header').prepend(root.querySelector('h2'));
    for (const row of rows) {
        row.querySelector('a').classList.replace('btn-outline-secondary', 'btn-primary');
        row.querySelector('.dashboard-recent-tools').hidden = false;
        board.append(row);
    }
    root.querySelector('details')?.remove();
    choose(resume());
    board.hidden = false;
    const observer = new IntersectionObserver(entries => {
        visible = entries[entries.length - 1].isIntersecting;
        if (visible && !savedFrame && refresh.hidden && !image.firstElementChild) showCover();
    });
    observer.observe(cover);

    // A dashboard restored from back/forward cache must recheck the saved revision.
    window.addEventListener('pagehide', () => {
        observer.disconnect();
        visible = false;
        if (dialog.open) dialog.close();
        clearCover();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            choose(current);
            observer.observe(cover);
        }
    });
}

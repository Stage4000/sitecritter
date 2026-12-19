import {fitPreview, previewFrame} from './builder-canvas-preview.js?v=5';
import {fetchWebsitePreview, openWebsitePreview} from './builder-website-preview.js?v=2';

function setupReview(launch) {
    const root = launch.closest('.release-pages');
    const find = selector => root.querySelector(selector);
    const list = find('#release-page-list');
    if (!list) return;
    const status = find('.release-view-status');
    const views = find('[data-release-views]');
    const search = find('input[type=search]');
    const changed = find('.release-filter input');
    const empty = find('.release-filter-empty');
    const tiles = [...root.querySelectorAll('.release-tile')];
    const screens = [...root.querySelectorAll('[data-release-page] .release-screen')];
    const source = {
        base: '/services/' + launch.dataset.service + '/builder/releases',
        candidate: launch.dataset.previewCandidate,
        paths: new Map(tiles.filter(tile => tile.dataset.releasePage).map(({dataset}) => [dataset.releasePage, dataset.path])),
    };
    const count = find('.release-view-count');
    const visited = new Set();
    let viewer;
    let size = 'list';
    let request, site, pages, notice = '';

    function clearVisits() {
        visited.clear();
        count.hidden = true;
        for (const mark of root.querySelectorAll('.release-viewed')) mark.hidden = true;
    }

    function preview(trigger, page) {
        viewer = new AbortController();
        openWebsitePreview({
            root, trigger, ...source, visited, signal: viewer.signal, startId: page, startWidth: page ? size : 'fit',
            onView(id) {
                find('#release-page-' + id + ' .release-viewed').hidden = false;
                count.hidden = false;
                count.textContent = visited.size + ' of ' + source.paths.size + ' viewed';
            },
            onReview() {
                const checks = document.getElementById('saved-link-checks');
                checks.focus({preventScroll: true});
                checks.scrollIntoView({block: 'start'});
            },
            onUnavailable(code) {
                if (size === 'list') return clearVisits();
                unavailable(code);
                return page ? find('[data-release-view=list]') : trigger;
            },
        });
    }
    launch.hidden = false;
    launch.addEventListener('click', () => preview(launch));
    window.addEventListener('pagehide', () => {
        viewer?.abort();
        clearVisits();
        if (size !== 'list') reset();
    });

    // Keep the ordinary page links and the native changed-only filter usable
    // without script. Index the old and new paths for moved pages.
    const rows = [...list.children].map(row => ({
        row, text: [...row.querySelectorAll('strong, .release-page-copy code')].map(el => el.textContent.toLowerCase()),
    }));
    function filter() {
        const term = search?.value.trim().toLowerCase() || '';
        let count = 0;
        for (const {row, text} of rows) {
            row.hidden = term !== '' && !text.some(value => value.includes(term));
            if (!row.hidden && (!changed?.checked || row.hasAttribute('data-page-change'))) count++;
        }
        empty.hidden = count > 0;
        list.hidden = !count;
        const result = count < rows.length ? count + ' of ' + rows.length + ' saved pages' : '';
        status.textContent = [result, notice].filter(Boolean).join(' · ');
    }
    if (search) {
        search.parentElement.hidden = false;
        search.addEventListener('input', filter);
        search.addEventListener('keydown', event => {
            if (event.isComposing) return;
            if (event.key === 'Escape' && search.value) {
                event.preventDefault();
                search.value = '';
                filter();
            } else if (event.key === 'Enter') {
                event.preventDefault();
                const row = rows.find(({row}) => row.getClientRects().length)?.row;
                (row?.querySelector('[data-release-page]:not([hidden]) button, .release-preview') ?? row)?.focus();
            }
        });
        empty.querySelector('button').addEventListener('click', () => {
            search.value = '';
            if (changed) changed.checked = false;
            filter();
            search.focus();
        });
    }
    changed?.addEventListener('change', filter);
    filter();
    if (!screens.length || typeof IntersectionObserver !== 'function') return;

    // Render only visible pages and their immediate neighbours. Resizing the
    // actual layout viewport keeps CSS breakpoints true to the selected device.
    const resize = new ResizeObserver(entries => {
        for (const {target} of entries) if (target.firstChild) fitPreview(target, size);
    });
    const visible = new IntersectionObserver(entries => {
        for (const {target, isIntersecting} of entries) {
            if (!site) return;
            if (!isIntersecting) {
                resize.unobserve(target);
                target.replaceChildren();
            } else if (!target.firstChild) {
                const page = pages.get(target.parentElement.dataset.releasePage);
                try {
                    const frame = previewFrame(page.title);
                    frame.tabIndex = -1;
                    frame.srcdoc = site.documentFor(page).html;
                    target.append(frame);
                    fitPreview(target, size);
                    resize.observe(target);
                } catch {
                    return unavailable();
                }
            }
        }
    }, {rootMargin: '160px 0px'});

    function display(view) {
        size = view;
        for (const button of views.querySelectorAll('button')) {
            button.setAttribute('aria-pressed', String(button.dataset.releaseView === view));
        }
        list.dataset.view = view;
        for (const tile of tiles) tile.hidden = view === 'list' || !site;
        for (const screen of screens) if (screen.firstChild) fitPreview(screen, size);
        filter();
    }

    function reset() {
        request?.abort();
        request = null;
        visible.disconnect();
        resize.disconnect();
        for (const screen of screens) screen.replaceChildren();
        site?.dispose();
        site = null;
        pages = null;
        notice = '';
        list.removeAttribute('aria-busy');
        display('list');
    }

    function unavailable(code) {
        clearVisits();
        reset();
        notice = code === 409 ? 'This website changed. Recheck saved pages to see the latest version.'
            : code === 403 || code === 404 ? 'Check your session and website access to preview these pages.'
                : 'The previews couldn’t load. Choose a view to try again.';
        filter();
    }

    async function choose(view) {
        if (view === 'list') return reset();
        if (site || request) return display(view);
        notice = 'Loading saved page previews…';
        list.setAttribute('aria-busy', 'true');
        display(view);
        const pending = new AbortController();
        request = pending;
        try {
            const snapshot = await fetchWebsitePreview(source, pending);
            if (pending !== request) return snapshot.dispose();
            site = snapshot;
            pages = new Map(site.pages.map(page => [page.id, page]));
            request = null;
            notice = '';
            list.setAttribute('aria-busy', 'false');
            display(size);
            for (const screen of screens) visible.observe(screen);
        } catch (error) {
            if (pending === request) unavailable(error.status);
        }
    }
    for (const screen of screens) {
        const tile = screen.parentElement;
        const button = tile.querySelector('button');
        button.addEventListener('click', () => preview(button, tile.dataset.releasePage));
    }
    for (const button of views.querySelectorAll('button')) {
        button.addEventListener('click', () => choose(button.dataset.releaseView));
    }
    views.hidden = false;
    root.closest('.publication-workspace').querySelector('[data-preview-pages]')?.addEventListener('click', event => {
        // Preserve fragment navigation, heading focus and opening in another tab.
        if (size === 'list' && !event.defaultPrevented && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            choose(root.clientWidth < 600 ? '390' : '1200');
        }
    });
}

const launch = document.querySelector('.publication-workspace [data-preview-candidate]');
if (launch && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal
    && typeof ResizeObserver === 'function') setupReview(launch);

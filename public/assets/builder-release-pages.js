import {fitPreview, previewFrame} from './builder-canvas-preview.js?v=6';
import {fetchWebsitePreview, openWebsitePreview} from './builder-website-preview.js?v=5';

// Read only fixed area names and current page IDs. Keep this walk-through
// local to the checked release. The editor uses the same viewer without it.
function changeTour(template, pages, visit, startId) {
    const controls = template.content.firstElementChild.cloneNode(true);
    const menu = controls.querySelector('select');
    const metadata = controls.querySelector('.wpv-metadata');
    const back = controls.querySelector('[data-change-back]');
    const next = controls.querySelector('[data-change-next]');
    const steps = [];
    const count = pages.reduce((sum, page) => sum + page.steps.length, 0);
    if (!count) throw Object.assign(new Error('Changes unavailable'), {status: 409});
    for (const page of pages) {
        if (!page.steps.length) continue;
        const group = document.createElement('optgroup');
        group.label = page.title + ' · ' + page.path;
        for (const {area, section, label} of page.steps) {
            const step = steps.length + 1;
            steps.push({page, area, section, step});
            group.append(new Option(step + ' of ' + count + ' · ' + label, String(step)));
        }
        menu.append(group);
    }
    // The first option lets reviewers return to the tour after following a link.
    menu.addEventListener('change', () => visit(steps[menu.selectedIndex - 1]));
    back.hidden = next.hidden = steps.length === 1;
    back.addEventListener('click', () => visit(steps[menu.selectedIndex > 1 ? menu.selectedIndex - 2 : steps.length - 1]));
    next.addEventListener('click', () => visit(steps[menu.selectedIndex % steps.length]));

    function show({page, area, section, step}, doc) {
        menu.selectedIndex = step || 0;
        metadata.hidden = area !== 'details';
        if (!step) return;
        const selector = {header: 'body > header', content: 'body > main', footer: 'body > footer'}[area];
        let target = selector ? doc.querySelector(selector) : null;
        let detail = page.title;
        if (area === 'content' && section) {
            target = target.querySelectorAll(':scope > section[data-builder-block]')[section - 1] || target;
            const heading = target.querySelector('h1,h2')?.textContent.trim();
            if (heading) detail = heading + ' · ' + page.title;
        }
        if (area === 'details') {
            // This information is normally invisible. Use the checked document,
            // without contacting a search provider.
            const robots = doc.querySelector('meta[name="robots"]')?.content;
            const indexing = robots === 'noindex' ? 'Indexing discouraged' : 'Indexing allowed';
            metadata.querySelector('small').textContent = indexing + ' · ' + doc.documentElement.lang;
            metadata.querySelector('h3').textContent = doc.title || page.title;
            metadata.querySelector('p').textContent = doc.querySelector('meta[name="description"]')?.content
                || 'No search description set.';
            metadata.scrollTop = 0;
        }
        if (area === 'extras') detail = 'Interactive tools are off in preview.';
        if (area === 'footer' && !target) detail = 'No footer on this page.';
        if (target) {
            // An inset outline keeps the original geometry and never crosses into the release.
            target.dataset.reviewChange = '';
            target.style.outline = '3px dashed #b41e33';
            target.style.outlineOffset = '-4px';
        }
        return {
            target,
            description: menu.options[step].textContent + ' · ' + detail,
            reveal() {
                if (target) target.scrollIntoView({block: 'start'});
                else if (area === 'footer') doc.defaultView.scrollTo(0, doc.body.scrollHeight);
                else doc.defaultView.scrollTo(0, 0);
            },
        };
    }
    const first = startId ? steps.find(step => step.page.id === startId) : steps[0];
    if (!first) throw Object.assign(new Error('Page changed'), {status: 409});
    return {controls, first, show};
}

function setupReview(launch) {
    const root = launch.closest('.release-pages');
    const find = selector => root.querySelector(selector);
    const list = find('#release-page-list');
    if (!list) return;
    const status = find('.release-view-status');
    const views = find('[data-release-views]');
    const compare = find('[data-release-compare]');
    const search = find('input[type=search]');
    const changed = find('.release-filter input');
    const empty = find('.release-filter-empty');
    const tiles = [...root.querySelectorAll('.release-tile')];
    const screens = [...root.querySelectorAll('[data-release-page] .release-screen')];
    const source = {
        base: '/services/' + launch.dataset.service + '/builder/releases',
        candidate: launch.dataset.previewCandidate,
        comparison: launch.dataset.comparison || null,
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

    function preview(trigger, page, createTour) {
        viewer = new AbortController();
        openWebsitePreview({
            root, trigger, ...source, createTour, visited, signal: viewer.signal,
            startId: page, startWidth: page && size !== 'list' ? size : 'fit', startCompared: trigger === compare,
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
                return page && !createTour ? find('[data-release-view=list]') : trigger;
            },
        });
    }
    launch.hidden = false;
    launch.addEventListener('click', () => preview(launch));
    compare.hidden = false;
    compare.addEventListener('click', () => preview(compare));
    const changes = find('[data-review-changes]');
    if (changes) {
        const template = find('[data-review-tour]');
        for (const trigger of [changes, ...list.querySelectorAll('[data-review-page]')]) {
            const id = trigger.dataset.reviewPage;
            trigger.hidden = false;
            trigger.addEventListener('click', () => preview(trigger, id, (pages, visit) => changeTour(template, pages, visit, id)));
        }
    }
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

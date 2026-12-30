import {fitPreview, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {fetchWebsitePreview, openWebsitePreview} from './builder-website-preview.js?v=photo-stack-release-composed-20261230';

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

    function show({page, area, section, step}, doc, iconUrl) {
        menu.selectedIndex = step || 0;
        metadata.hidden = area !== 'details' && area !== 'icon';
        metadata.querySelector('img')?.remove();
        if (!step) return;
        const selector = {header: 'body > header', content: 'body > main', footer: 'body > footer'}[area];
        let target = selector ? doc.querySelector(selector) : null;
        let detail = page.title;
        if (area === 'content' && section) {
            target = target.querySelectorAll(':scope > section[data-builder-block]')[section - 1] || target;
            const heading = target.querySelector('h1,h2')?.textContent.trim();
            if (heading) detail = heading + ' · ' + page.title;
        }
        if (area === 'icon') {
            detail = iconUrl === null ? 'Icon preview unavailable' : 'Site icon removed';
            if (iconUrl) {
                const icon = new Image(48, 48);
                icon.alt = 'Site icon in the checked release';
                icon.src = iconUrl;
                metadata.prepend(icon);
                detail = 'Updated site icon';
            }
            metadata.querySelector('small').textContent = detail;
            metadata.querySelector('h3').textContent = doc.title || page.title;
            metadata.querySelector('p').textContent = 'Shown in browser tabs and bookmarks.';
            metadata.scrollTop = 0;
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

// Selection posts the editor too, so the server can make the same check
// without JavaScript. Never carry approval past a change to the review.
function guardApproval(workspace) {
    const form = workspace.querySelector('#release-edit');
    const rules = form.querySelector('#redirect-rules');
    const exclusions = [...form.querySelectorAll('[name="omitted[]"]')];
    const confirm = form.elements.namedItem('confirm');
    const publish = workspace.querySelector('[value=publish]');
    const summary = workspace.querySelector('.site-builder-release-summary');
    const next = summary.querySelector('.release-next');
    const hold = summary.querySelector('[data-review-hold]');
    const notice = workspace.querySelector('[data-approval-hold]');
    const message = form.querySelector('.release-edit-state');
    const cover = workspace.querySelector('.release-cover');
    let recheck = false;
    let previousState;

    function update() {
        const dirty = rules.value !== rules.defaultValue || exclusions.some(box => box.checked !== box.defaultChecked);
        const paused = dirty || recheck;
        if (paused) confirm.checked = false;
        publish.disabled = confirm.disabled = paused;
        const state = dirty ? 'edited' : recheck ? 'stale' : 'saved';
        if (state === previousState) return;
        previousState = state;
        next.hidden = paused;
        summary.toggleAttribute('data-paused', paused);
        notice.hidden = hold.hidden = !paused;
        summary.setAttribute('aria-labelledby', paused ? 'release-hold-state' : 'builder-release-state');
        const reminder = dirty ? 'Save this draft to include your changes in the review.' : '';
        if (message.textContent !== reminder) message.textContent = reminder;
        if (!paused) return;
        hold.querySelector('h2').textContent = dirty ? 'Unsaved redirects or page exclusions' : 'Check the latest saved version';
        notice.querySelector('strong').textContent = dirty ? 'Save your redirects and page exclusions before approving.'
            : 'Recheck the saved website before you approve it.';
        for (const link of [hold.querySelector('a'), notice.querySelector('a')]) {
            link.href = dirty ? '#redirect-draft' : '#saved-link-checks';
            link.textContent = dirty ? 'Review unsaved edits' : 'Go to link checks';
        }
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
    return code => {
        if ([403, 404, 409].includes(code)) {
            recheck = true;
            if (cover) cover.hidden = true;
            update();
        }
    };
}

function setupReview(launch) {
    const root = launch.closest('.release-pages');
    const find = selector => root.querySelector(selector);
    const list = find('#release-page-list');
    if (!list) return;
    const workspace = root.closest('.publication-workspace');
    const holdReview = guardApproval(workspace);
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
    const walk = workspace.querySelector('[data-review-walk]');
    const progress = workspace.querySelector('.release-cover-progress');
    const gallery = workspace.querySelector('[data-preview-pages]');
    const continueReview = workspace.querySelector('[data-review-next]');
    const heading = workspace.querySelector('#builder-release-state');
    const finish = workspace.querySelector('[data-finish-review]');
    let viewer;
    let size = 'list';
    let request, site, pages, notice = '';

    function updateProgress() {
        const text = visited.size + ' of ' + source.paths.size + ' viewed';
        count.hidden = !visited.size;
        count.textContent = text;
        const complete = visited.size > 0 && visited.size === source.paths.size;
        if (continueReview) {
            heading.textContent = complete ? 'All pages viewed' : visited.size ? 'Preview in progress' : 'Ready for your review';
            continueReview.hidden = !complete;
            gallery.textContent = visited.size ? 'Saved pages' : 'Preview pages first';
        }
        if (finish) {
            finish.hidden = !visited.size;
            finish.textContent = text;
        }
        if (!walk) return;
        progress.hidden = !visited.size;
        progress.textContent = text;
        walk.querySelector('span').textContent = !visited.size ? 'Open site preview'
            : visited.size < source.paths.size ? 'Resume preview' : 'Preview again';
    }

    function clearVisits() {
        visited.clear();
        updateProgress();
        for (const mark of root.querySelectorAll('.release-viewed')) mark.hidden = true;
    }

    function preview(trigger, page, createTour) {
        viewer = new AbortController();
        openWebsitePreview({
            root, trigger, ...source, createTour, visited, signal: viewer.signal,
            startId: page, startWidth: page && size !== 'list' ? size : 'fit', startCompared: trigger === compare,
            onView(id) {
                find('#release-page-' + id + ' .release-viewed').hidden = false;
                updateProgress();
            },
            onReview() {
                const checks = document.getElementById('saved-link-checks');
                checks.focus({preventScroll: true});
                checks.scrollIntoView({block: 'start'});
            },
            onUnavailable(code) {
                if (size === 'list') {
                    holdReview(code);
                    clearVisits();
                } else unavailable(code);
                if (trigger === walk && walk.closest('[hidden]')) return workspace.querySelector('[data-review-hold] a');
                return page && !createTour && trigger !== walk ? find('[data-release-view=list]') : trigger;
            },
        });
    }
    if (walk) {
        walk.hidden = false;
        walk.addEventListener('click', () => {
            // Begin on the homepage. On return, skip viewed pages regardless
            // of the list filter, and revalidate the whole snapshot every time.
            const next = visited.size ? [...source.paths.keys()].find(id => !visited.has(id)) : undefined;
            preview(walk, next);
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
        holdReview(code);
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
    gallery?.addEventListener('click', event => {
        // Preserve fragment navigation, heading focus and opening in another tab.
        if (size === 'list' && !event.defaultPrevented && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            choose(root.clientWidth < 600 ? '390' : '1200');
        }
    });
}

const launch = document.querySelector('.publication-workspace [data-preview-candidate]');
if (launch && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal
    && typeof ResizeObserver === 'function') setupReview(launch);

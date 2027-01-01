import {previewFrame} from './builder-canvas-preview.js?v=photo-contact-checked-20261231';
import {websiteLinks} from './builder-website-links.js?v=photo-compare-composed-20270101';
import {websiteBlocks} from './builder-website-blocks.js?v=2';
import {websiteDevices} from './builder-website-devices.js?v=photo-contact-checked-20261231';
import {websiteSnapshot} from './builder-website-document.js?v=gallery-3';

// The editor pins a saved revision. The release gallery and its full-screen
// reader each recheck the exact candidate, including when a page is reopened.
export async function fetchWebsitePreview({base, pageId, revision, candidate, paths, comparison}, request) {
    const query = new URLSearchParams(candidate ? {candidate} : {page_id: pageId, revision});
    const timeout = setTimeout(() => request.abort(), 20000);
    try {
        const response = await fetch(base + '/preview?' + query, {
            method: 'GET', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
            referrerPolicy: 'no-referrer', headers: {Accept: 'application/json'}, signal: request.signal,
        });
        if (!response.ok) throw Object.assign(new Error('Website unavailable'), {status: response.status});
        const data = await response.json();
        // The selected release can change independently of the next version.
        if ((candidate && candidate !== data.id)
            || (comparison !== undefined && comparison !== (data.comparison ?? null))
            || (paths && (data.pages.length !== paths.size || data.pages.some(page => paths.get(page.id) !== page.path)))) {
            throw Object.assign(new Error('Website changed'), {status: 409});
        }
        return websiteSnapshot(data);
    } finally {
        clearTimeout(timeout);
    }
}

export function openWebsitePreview(options) {
    const {
        root, trigger, base, pageId, candidate, signal, onReview, startId = pageId,
        startWidth = 'fit', visited = new Set(), onView, onUnavailable,
    } = options;
    const dialog = root.querySelector('[data-website-preview-template]').content.querySelector('dialog').cloneNode(true);
    const find = selector => dialog.querySelector(selector);
    const close = find('[data-website-close]');
    const finish = find('[data-website-continue]');
    const message = find('[data-website-state]');
    const retry = find('[data-website-retry]');
    const checks = find('[data-website-checks]');
    const cancel = find('[data-website-return]');
    if (pageId) cancel.textContent = 'Back to editor';
    const workspace = find('.wpv-workspace');
    const viewport = find('.wpv-viewport');
    const rail = find('.wpv-rail');
    const list = find('[data-website-pages]');
    const toggle = find('[data-website-toggle]');
    const search = find('input[type=search]');
    const previous = find('[data-website-back]');
    const forward = find('[data-website-forward]');
    const next = find('[data-website-next]');
    const note = find('[data-website-note]');
    const edit = find('[data-website-edit]');
    const devices = websiteDevices(dialog, startWidth, options.startCompared);
    const blocks = websiteBlocks(dialog, devices, options, leave);
    const destinations = websiteLinks(dialog, visit);
    const observer = new ResizeObserver(resize);
    const rows = new Map();
    const history = [];
    let position = -1;
    let returnTo = trigger;
    let site, request, frame, timer, tour;

    function resize() {
        if (!dialog.open || workspace.hidden) return;
        devices.resize();
        if (workspace.hasAttribute('data-list-open') && !toggle.getClientRects().length) showPages(false);
    }
    function showPages(open) {
        workspace.toggleAttribute('data-list-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Return to page preview' : 'Show saved pages');
        if (open) (rail.querySelector('li:not([hidden]) [aria-current]') || search).focus();
    }
    function reset() {
        clearTimeout(timer);
        request?.abort();
        observer.disconnect();
        destinations.reset();
        blocks.reset();
        showPages(false);
        edit.removeAttribute('href');
        edit.hidden = true;
        tour?.controls.remove();
        tour = null;
        devices.reset();
        viewport.replaceChildren();
        frame = null;
        site?.dispose();
        site = null;
        position = -1;
        history.length = 0;
        rows.clear();
        list.replaceChildren();
    }
    function leave() {
        reset();
        signal?.removeEventListener('abort', leave);
        dialog.close();
        dialog.remove();
        if (!signal?.aborted && !returnTo.hidden) returnTo.focus({preventScroll: returnTo === trigger});
    }
    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (blocks.cancel()) return;
            if (event.target === search && search.value) {
                search.value = '';
                filter();
            } else if (workspace.hasAttribute('data-list-open')) {
                showPages(false);
                toggle.focus();
            } else leave();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    }

    function filter() {
        const term = search.value.trim().toLowerCase();
        let count = 0;
        for (const [page, button] of rows) {
            const matches = (page.title + ' ' + page.path).toLowerCase().includes(term);
            button.parentNode.hidden = !matches;
            if (matches) count++;
        }
        find('[data-website-empty]').hidden = count > 0;
    }
    function drawPages() {
        search.value = '';
        search.parentElement.hidden = site.pages.length <= 5;
        for (const page of site.pages) {
            const row = find('[data-website-row]').content.firstElementChild.cloneNode(true);
            const button = row.querySelector('button');
            const cover = site.thumbnail(page);
            if (cover) {
                const image = document.createElement('img');
                image.alt = '';
                image.loading = 'lazy';
                image.decoding = 'async';
                image.src = cover;
                button.querySelector('.wpv-cover').replaceChildren(image);
            }
            button.querySelector('strong').textContent = page.title;
            button.querySelector('bdi').textContent = page.path;
            const change = button.querySelector('small');
            change.hidden = !page.change;
            change.textContent = page.change;
            button.addEventListener('click', () => visit({page}, true));
            rows.set(page, button);
            list.append(row);
        }
        filter();
    }
    function update(page, icon) {
        const address = find('.wpv-address');
        address.querySelector('img')?.remove();
        if (icon) {
            const mark = new Image(16, 16);
            mark.alt = 'Site icon';
            mark.src = icon;
            address.prepend(mark);
        }
        const count = site.pages.length;
        visited.add(page.id);
        onView?.(page.id);
        find('[data-website-count]').textContent = visited.size + ' of ' + count + ' viewed';
        const progress = find('progress');
        progress.max = count;
        progress.value = visited.size;
        if (visited.size === count && next === document.activeElement) finish.focus();
        next.hidden = count === visited.size;
        for (const [item, button] of rows) {
            if (item === page) button.setAttribute('aria-current', 'page');
            else button.removeAttribute('aria-current');
            button.querySelector('.wpv-seen').hidden = !visited.has(item.id);
        }
        const active = rows.get(page);
        if (active.parentNode.hidden) {
            search.value = '';
            filter();
        }
        if (active.getClientRects().length) active.scrollIntoView({block: 'nearest'});
        previous.disabled = position <= 0;
        forward.disabled = position >= history.length - 1;
        find('[data-website-path]').textContent = page.path;
        if (candidate) {
            edit.hidden = false;
            edit.href = base.replace(/\/releases$/, '/pages/') + page.id + '#design';
        }
    }

    function wire(doc, links) {
        blocks.wire(doc);
        function follow(event) {
            if (blocks.pick(event)) return;
            const anchor = event.target.closest?.('[data-preview-link]');
            if (!anchor) return;
            event.preventDefault();
            const target = links[Number(anchor.dataset.previewLink)];
            if (target) visit(target, true, doc === find('.wpv-phone iframe')?.contentDocument);
            else note.textContent = 'This destination is outside the preview.';
        }
        doc.addEventListener('click', follow);
        if (doc.querySelector('main .gallery-grid[data-compare-photos]')) {
            // Only attach parent-owned controls when the frame actually delivers
            // events. In stricter browsers Try comparison remains in the editor.
            let receives = false;
            doc.addEventListener('comparison-probe', () => { receives = true; }, {once: true});
            doc.dispatchEvent(new Event('comparison-probe'));
            if (receives) import('./builder-gallery-comparison.js?v=comparison-focus-20270101').then(({connectPhotoComparisons}) => {
                if (doc.defaultView) connectPhotoComparisons(doc);
            }).catch(() => { note.textContent = 'Comparison unavailable. View each photo in the gallery.'; });
        }
        if (doc.querySelector('main .gallery-grid button.gallery-zoom:not([inert])')) {
            import('./builder-gallery-view.js?v=1').then(({connectGalleryViews}) => {
                if (doc.defaultView) connectGalleryViews(doc);
            }).catch(() => { note.textContent = 'Open a photo individually. Previous and next controls could not load.'; });
        }
        doc.addEventListener('keydown', event => {
            if (doc.querySelector('.gallery-reader[open], .sc-compare[open]') || doc.activeElement?.closest('[data-gallery-view]')) return;
            if (event.key === 'Enter') follow(event);
            shortcuts(event);
        });
    }
    function display(entry, focus, fromPhone = false) {
        const {page, fragment, redirected, mark} = entry;
        destinations.reset();
        blocks.reset();
        devices.reset();
        clearTimeout(timer);
        edit.hidden = true;
        viewport.setAttribute('aria-busy', 'true');
        const incoming = previewFrame('Website preview · ' + page.title);
        try {
            const {html, links, icon} = site.documentFor(page);
            incoming.addEventListener('load', () => {
                if (frame !== incoming || !dialog.open) return;
                clearTimeout(timer);
                const doc = incoming.contentDocument;
                const main = doc?.querySelector('main');
                if (!main) return fail();
                wire(doc, links);
                destinations.attach(doc, links);
                viewport.setAttribute('aria-busy', 'false');
                finish.hidden = false;
                update(page, icon);
                const anchor = fragment && doc.getElementById(fragment);
                const change = tour?.show(entry, doc, icon);
                const target = change?.target || anchor || main;
                let focusPhone = focus && devices.focusPhone(fromPhone);
                if (focus && !focusPhone) {
                    target.tabIndex = -1;
                    target.focus({preventScroll: true});
                    // Firefox can leave focus on the new document body when
                    // Previous view disables itself as the frame loads. Only
                    // restore a lost focus, never take it back from a control.
                    requestAnimationFrame(() => {
                        if (frame === incoming && dialog.open && document.activeElement === incoming
                            && doc.activeElement === doc.body) target.focus({preventScroll: true});
                    });
                }
                if (change) change.reveal();
                else if (anchor) anchor.scrollIntoView({block: 'start'});
                devices.attach(incoming, mark, change?.target || anchor, (other, visible) => {
                    wire(other, links);
                    destinations.attach(other, links, true);
                    const highlight = tour?.show(entry, other, icon);
                    if (focusPhone && visible) {
                        const mirror = highlight?.target || (fragment && other.getElementById(fragment)) || other.querySelector('main');
                        mirror.tabIndex = -1;
                        mirror.focus({preventScroll: true});
                    }
                    focusPhone = false;
                });
                blocks.attach(page, doc);
                note.textContent = change ? change.description
                    : fragment && !anchor ? 'This section could not be found on ' + page.title + '.'
                    : redirected ? 'Redirected to ' + page.title : page.title;
            }, {once: true});
            timer = setTimeout(() => fail(), 12000);
            incoming.srcdoc = html;
            frame = incoming;
            viewport.replaceChildren(incoming);
            resize();
        } catch {
            fail();
        }
    }
    function remember() {
        if (position >= 0 && viewport.getAttribute('aria-busy') === 'false') {
            history[position].mark = devices.position();
        }
    }
    function visit(target, focus = false, fromPhone = false) {
        showPages(false);
        remember();
        history.splice(position + 1);
        history.push({...target});
        if (history.length > 100) history.shift();
        position = history.length - 1;
        display(history[position], focus, fromPhone);
    }
    function move(offset) {
        const to = position + offset;
        if (!history[to]) return;
        showPages(false);
        remember();
        position = to;
        display(history[to], true);
    }

    function fail(code) {
        reset();
        visited.clear();
        returnTo = onUnavailable?.(code) ?? returnTo;
        message.hidden = false;
        workspace.hidden = true;
        finish.hidden = true;
        const changed = code === 409;
        const denied = code === 403 || code === 404;
        message.querySelector('h3').textContent = changed ? 'Check the saved version'
            : denied ? 'Website preview unavailable' : 'The preview couldn’t load';
        message.querySelector('p').textContent = changed ? (candidate
            ? 'The website changed or needs attention. Reopen the review to check the latest saved version.'
            : 'The site needs attention or this page has changed. Review the saved pages and link checks to see what needs fixing.')
            : denied ? 'Check your session and website access before continuing.'
                : 'Your saved work is unchanged. Try again or return to the review.';
        retry.hidden = changed || denied;
        checks.hidden = !changed || !pageId;
        cancel.hidden = false;
        message.querySelector('h3').focus();
    }
    async function load() {
        const pending = new AbortController();
        request = pending;
        close.focus();
        retry.hidden = true;
        cancel.hidden = true;
        message.querySelector('h3').textContent = 'Preparing your saved pages…';
        message.querySelector('p').textContent = 'Checking links and gathering images.';
        try {
            const result = await fetchWebsitePreview(options, pending);
            if (!dialog.open || pending !== request) return result.dispose();
            site = result;
            const start = startId ? site.pages.find(page => page.id === startId) : site.home;
            if (!start) return fail(409);
            tour = options.createTour?.(site.pages, visit);
            if (tour) find('.wpv-surfaces').before(tour.controls);
            drawPages();
            find('[data-website-host]').textContent = site.host;
            message.hidden = true;
            workspace.hidden = false;
            observer.observe(find('.wpv-surfaces'));
            visit(tour?.first ?? {page: start});
        } catch (error) {
            if (dialog.open && pending === request) fail(error.status);
        }
    }

    close.addEventListener('click', leave);
    cancel.addEventListener('click', leave);
    checks.addEventListener('click', () => {
        leave();
        onReview(null);
    });
    retry.addEventListener('click', load);
    finish.addEventListener('click', () => {
        if (!site) return;
        const id = site.id;
        leave();
        onReview(id);
    });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.isComposing || !['Enter', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const results = list.querySelectorAll('li:not([hidden]) button');
        if (event.key === 'Enter' && results.length === 1) results[0].click();
        else results[0]?.focus();
    });
    list.addEventListener('keydown', event => {
        if (event.isComposing || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
        const results = [...list.querySelectorAll('li:not([hidden]) button')];
        const index = results.indexOf(event.target);
        if (index < 0) return;
        event.preventDefault();
        if (event.key === 'Home') results[0].focus();
        else if (event.key === 'End') results.at(-1).focus();
        else if (event.key === 'ArrowDown') results[index + 1]?.focus();
        else if (index > 0) results[index - 1].focus();
        else if (!search.parentElement.hidden) search.focus();
    });
    toggle.addEventListener('click', () => showPages(!workspace.hasAttribute('data-list-open')));
    previous.addEventListener('click', () => move(-1));
    forward.addEventListener('click', () => move(1));
    find('[data-website-home]').addEventListener('click', () => visit({page: site.home}, true));
    next.addEventListener('click', () => {
        const page = site.pages.find(item => !visited.has(item.id));
        if (page) visit({page}, true);
    });
    dialog.addEventListener('keydown', shortcuts);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        if (!blocks.cancel()) leave();
    });
    signal?.addEventListener('abort', leave, {once: true});
    document.body.append(dialog);
    dialog.showModal();
    load();
}

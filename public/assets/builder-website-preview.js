import {fitPreview, previewFrame} from './builder-canvas-preview.js?v=5';
import {websiteSnapshot} from './builder-website-document.js?v=1';

// Both the saved page in the editor and the release review can open this
// reader. Its only request is a scoped GET. It never selects a release.
export function openWebsitePreview({root, trigger, base, pageId, revision, candidate, signal, onReview}) {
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
    const sizes = [...dialog.querySelectorAll('[data-website-size]')];
    const observer = new ResizeObserver(resize);
    const visited = new Set();
    const rows = new Map();
    const history = [];
    let position = -1;
    let width = 'fit';
    let site, request, frame, timer;

    function resize() {
        if (!dialog.open || workspace.hidden) return;
        find('[data-website-width]').textContent = fitPreview(viewport, width);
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
        showPages(false);
        edit.removeAttribute('href');
        edit.hidden = true;
        viewport.replaceChildren();
        frame = null;
        site?.dispose();
        site = null;
        position = -1;
        history.length = 0;
        visited.clear();
        rows.clear();
        list.replaceChildren();
    }
    function leave() {
        reset();
        signal?.removeEventListener('abort', leave);
        dialog.close();
        dialog.remove();
        if (!signal?.aborted && !trigger.hidden) trigger.focus({preventScroll: true});
    }
    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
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
    function update(page) {
        const count = site.pages.length;
        visited.add(page);
        find('[data-website-count]').textContent = visited.size + ' of ' + count + ' viewed';
        const progress = find('progress');
        progress.max = count;
        progress.value = visited.size;
        if (visited.size === count && next === document.activeElement) finish.focus();
        next.hidden = count === visited.size;
        for (const [item, button] of rows) {
            if (item === page) button.setAttribute('aria-current', 'page');
            else button.removeAttribute('aria-current');
            button.querySelector('.wpv-seen').hidden = !visited.has(item);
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
        function follow(event) {
            const anchor = event.target.closest?.('[data-preview-link]');
            if (!anchor) return;
            event.preventDefault();
            const target = links[Number(anchor.dataset.previewLink)];
            if (target) visit(target, true);
            else note.textContent = 'This destination is outside the preview.';
        }
        doc.addEventListener('click', follow);
        doc.addEventListener('keydown', event => {
            if (event.key === 'Enter') follow(event);
            shortcuts(event);
        });
    }
    function display(entry, focus) {
        const {page, fragment, redirected, top} = entry;
        clearTimeout(timer);
        edit.hidden = true;
        viewport.setAttribute('aria-busy', 'true');
        const incoming = previewFrame('Website preview · ' + page.title);
        try {
            const {html, links} = site.documentFor(page);
            incoming.addEventListener('load', () => {
                if (frame !== incoming || !dialog.open) return;
                clearTimeout(timer);
                const doc = incoming.contentDocument;
                const main = doc?.querySelector('main');
                if (!main) return fail();
                wire(doc, links);
                viewport.setAttribute('aria-busy', 'false');
                finish.hidden = false;
                update(page);
                const anchor = fragment && doc.getElementById(fragment);
                const target = anchor || main;
                if (focus) {
                    target.tabIndex = -1;
                    target.focus({preventScroll: true});
                }
                if (top !== undefined) doc.defaultView.scrollTo(0, top);
                else if (anchor) anchor.scrollIntoView({block: 'start'});
                note.textContent = fragment && !anchor ? 'This section could not be found on ' + page.title + '.'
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
            history[position].top = frame.contentWindow.scrollY;
        }
    }
    function visit(target, focus = false) {
        showPages(false);
        remember();
        history.splice(position + 1);
        history.push({...target});
        if (history.length > 100) history.shift();
        position = history.length - 1;
        display(history[position], focus);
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
        const query = new URLSearchParams(candidate ? {candidate} : {page_id: pageId, revision});
        const timeout = setTimeout(() => pending.abort(), 20000);
        try {
            const response = await fetch(base + '/preview?' + query, {
                method: 'GET', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                referrerPolicy: 'no-referrer', headers: {Accept: 'application/json'}, signal: pending.signal,
            });
            if (!dialog.open || pending !== request) return;
            if (!response.ok) return fail(response.status);
            const data = await response.json();
            if (!dialog.open || pending !== request) return;
            if (candidate && candidate !== data.id) return fail(409);
            site = websiteSnapshot(data);
            const start = pageId ? site.pages.find(page => page.id === pageId) : site.home;
            if (!start) return fail(409);
            drawPages();
            find('[data-website-host]').textContent = site.host;
            message.hidden = true;
            workspace.hidden = false;
            observer.observe(viewport);
            visit({page: start});
        } catch {
            if (dialog.open && pending === request) fail();
        } finally {
            clearTimeout(timeout);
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
        const page = site.pages.find(item => !visited.has(item));
        if (page) visit({page}, true);
    });
    for (const button of sizes) button.addEventListener('click', () => {
        width = button.dataset.websiteSize;
        for (const item of sizes) item.setAttribute('aria-pressed', String(button === item));
        resize();
    });
    dialog.addEventListener('keydown', shortcuts);
    dialog.addEventListener('cancel', event => { event.preventDefault(); leave(); });
    signal?.addEventListener('abort', leave, {once: true});
    document.body.append(dialog);
    dialog.showModal();
    load();
}

// Without script support the individual saved-page links remain available.
const launch = document.querySelector('.publication-workspace [data-preview-candidate]');
if (launch && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal
    && typeof ResizeObserver === 'function') {
    launch.hidden = false;
    launch.addEventListener('click', () => openWebsitePreview({
        root: launch.parentElement, trigger: launch,
        base: '/services/' + launch.dataset.service + '/builder/releases',
        candidate: launch.dataset.previewCandidate,
        onReview() {
            const checks = document.getElementById('saved-link-checks');
            checks.focus({preventScroll: true});
            checks.scrollIntoView({block: 'start'});
        },
    }));
}

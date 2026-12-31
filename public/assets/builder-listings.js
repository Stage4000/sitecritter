(() => {
    const section = document.getElementById('builder-search-listings');
    if (!section) return;
    const drawer = section.closest('details');
    const tools = section.querySelector('.listing-tools');
    const input = tools.querySelector('[data-listing-search]');
    const status = section.querySelector('[data-listing-status]');
    const empty = section.querySelector('.listing-empty');
    const buttons = [...tools.querySelectorAll('[data-listing-filter]')];
    const rows = [...section.querySelectorAll('[data-listing-row]')].map(element => ({
        element,
        name: element.querySelector('[data-listing-name]').textContent.trim(),
        get path() { return element.querySelector('[data-listing-path]').textContent; },
        quick: element.querySelector('[data-listing-quick]'),
        title: element.querySelector('[data-listing-title]'),
        description: element.querySelector('[data-listing-description]'),
        skip: element.hasAttribute('data-skip'),
    }));
    let scope = 'all';

    function filter() {
        const term = input.value.trim().toLowerCase();
        const counts = {all: 0, review: 0, excluded: 0};
        let shown = 0;
        for (const row of rows) {
            const matches = [row.name, row.path, row.title.textContent, row.description?.textContent || '']
                .some(text => text.toLowerCase().includes(term));
            const review = !row.skip && row.element.querySelector('[data-listing-duplicate]:not([hidden]), [data-listing-missing]:not([hidden])');
            if (matches) {
                counts.all++;
                if (row.skip) counts.excluded++;
                if (review) counts.review++;
            }
            row.element.hidden = !(matches && (scope === 'all' || (scope === 'review' ? review : row.skip)));
            if (!row.element.hidden) shown++;
        }
        for (const button of buttons) {
            const key = button.dataset.listingFilter;
            button.querySelector('span').textContent = counts[key];
            button.setAttribute('aria-pressed', String(scope === key));
        }
        empty.hidden = shown > 0;
        status.textContent = shown ? shown + ' of ' + rows.length + ' listings shown' : 'No matching listings';
    }

    // Use only the confirmed snapshot. Typing into the settings form,
    // rejected saves and later edits do not change the saved examples.
    document.getElementById('builder-site-settings')?.addEventListener('builder:listing-defaults', event => {
        const {suffix, description} = event.detail;
        for (const row of rows) {
            if (row.title.hasAttribute('data-use-default')) {
                row.title.textContent = [row.name, suffix].filter(Boolean).join(' | ');
            }
            if (row.skip) continue;
            if (row.description.hasAttribute('data-use-default')) {
                row.description.textContent = description;
            }
        }
        refresh();
    });

    function refresh() {
        const titles = new Map();
        for (const row of rows) {
            if (row.skip) continue;
            const description = row.description.textContent;
            row.element.querySelector('[data-listing-inherited]').hidden = !description || !row.description.hasAttribute('data-use-default');
            row.element.querySelector('[data-listing-missing]').hidden = !!description;
            const title = row.title.textContent;
            titles.set(title, (titles.get(title) || 0) + 1);
        }
        for (const row of rows) {
            if (!row.skip) row.element.querySelector('[data-listing-duplicate]').hidden = titles.get(row.title.textContent) < 2;
        }
        filter();
    }

    function reveal() {
        if (location.hash === '#' + section.id) {
            drawer.open = true;
            // The browser can focus the fragment before hashchange arrives.
            // Keep a later keyboard choice inside the open listings.
            if (!section.contains(document.activeElement)) section.focus();
        }
    }
    window.addEventListener('hashchange', reveal);
    document.querySelector('[data-open-listings]')?.addEventListener('click', () => { drawer.open = true; });
    section.querySelector('[data-listing-defaults]').addEventListener('click', () => {
        const settings = document.querySelector('.builder-tools-panel');
        if (settings) settings.open = true;
    });
    for (const button of buttons) {
        button.addEventListener('click', () => {
            scope = button.dataset.listingFilter;
            filter();
        });
    }
    input.addEventListener('input', filter);
    section.querySelector('[data-listing-clear]').addEventListener('click', () => {
        input.value = '';
        scope = 'all';
        filter();
        input.focus();
    });
    filter();
    tools.hidden = false;
    reveal();

    // Keep the regular page links available when dialog or fetch is unavailable.
    const desk = section.querySelector('.listing-desk');
    if (!desk?.showModal || !window.fetch || !window.AbortController || !window.crypto?.getRandomValues) return;
    const select = selector => desk.querySelector(selector);
    const form = select('form');
    const heading = select('h2');
    const error = select('[data-desk-error]');
    const retry = select('[data-desk-retry]');
    const progress = select('[data-desk-status]');
    const discard = select('[data-desk-discard]');
    const next = select('[data-desk-next]');
    const save = select('[data-desk-save]');
    const receipt = section.querySelector('.listing-confirmation');
    const fields = Array.from(form.querySelectorAll('[data-field]'), element => ({
        key: element.dataset.field,
        control: element.querySelector('input,textarea'),
        source: element.querySelector('[data-source]'),
        count: element.querySelector('[data-count]'),
        inherit: element.querySelector('[data-inherit]'),
        difference: element.querySelector('.desk-difference'),
    }));
    const compare = select('[data-compare]');
    const comparison = select('#listing-selected');
    const changeStatus = select('[data-compare-status]');
    const published = select('.desk-selected');
    let row, snapshot, pending, queue, comparisonRequest, released;
    const undo = new Map();
    const nonce = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
    const visible = () => rows.filter(item => item.quick && !item.element.hidden);
    const following = () => queue.slice(queue.indexOf(row) + 1).find(item => !item.element.hidden);
    const plain = value => value.replace(/^[ \n\r\t]+|[ \n\r\t]+$/g, '');
    // The page renderer falls back to the page name for the PHP-false title “0”.
    const display = (key, value, saved) => {
        const text = value || (key === 'title' ? saved.defaultTitle : saved.defaultDescription);
        return key === 'title' && (!text || text === '0') ? saved.name : text;
    };
    const defaultFor = key => key === 'title' ? snapshot.defaultTitle : snapshot.defaultDescription;
    const dirty = () => snapshot && fields.some(({control, key}) => plain(control.value) !== snapshot[key]);
    const unresolved = () => snapshot && fields.some(field => !field.difference.hidden);

    function render() {
        if (!snapshot) return;
        const [title, description] = fields.map(({control, source, count, inherit, key}) => {
            const value = plain(control.value);
            const inherited = defaultFor(key);
            control.placeholder = inherited || 'Write a short summary of this page';
            inherit.hidden = !value;
            inherit.disabled = !!pending;
            source.textContent = value ? 'This page only' : key === 'title' ? 'Using the default title'
                : inherited ? 'Using the site description' : 'No site description set';
            const text = display(key, value, snapshot);
            const length = Array.from(text).length;
            count.textContent = length + (length === 1 ? ' character' : ' characters');
            return text;
        });
        select('[data-desk-title]').textContent = title;
        select('[data-desk-description]').textContent = description;
        const repeated = rows.some(item => item !== row && !item.skip && item.title.textContent === title);
        select('[data-desk-hint]').textContent = repeated ? 'Another page uses this title. Try adding a detail unique to this page.'
            : !description ? 'Add a short summary to help people decide whether to visit.'
            : 'Search engines may shorten or rewrite this text.';
        next.hidden = !following();
        save.classList.toggle('desk-primary', next.hidden);
        save.disabled = next.disabled = !!pending || unresolved() || !discard.hidden;
        for (const field of fields) field.control.readOnly = !!pending;
        compare.disabled = !!pending;
        if (released) renderComparison();
    }

    function resetComparison() {
        comparisonRequest?.abort();
        comparisonRequest = null;
        released = null;
        undo.clear();
        compare.setAttribute('aria-expanded', 'false');
        compare.textContent = 'Compare with published';
        published.hidden = comparison.hidden = true;
        changeStatus.textContent = '';
    }

    function renderComparison() {
        for (const {key, control} of fields) {
            const box = select('[data-published="' + key + '"]');
            const button = box.querySelector('button');
            const text = released[key];
            const matches = text === display(key, plain(control.value), snapshot);
            const canCopy = text && (key === 'title' ? Array.from(text).length <= 255 && !/[\r\n]/.test(text)
                : new TextEncoder().encode(text).length <= 65535);
            box.querySelector('p').textContent = text || 'No description';
            box.querySelector('span').textContent = matches ? 'Matches the preview' : !text
                ? 'No published text to copy' : canCopy ? '' : 'Too long for this field';
            button.hidden = !undo.has(key) && (matches || !canCopy);
            button.disabled = !!pending;
            button.textContent = undo.has(key) ? 'Undo ' + key + ' copy' : 'Use published ' + key;
        }
    }

    async function toggleComparison() {
        if (!snapshot || pending) return;
        if (!comparison.hidden) {
            resetComparison();
            return;
        }
        const controller = new AbortController();
        comparisonRequest = controller;
        const attempt = nonce();
        const timer = setTimeout(() => controller.abort(), 15000);
        comparison.hidden = false;
        compare.textContent = 'Close comparison';
        compare.setAttribute('aria-expanded', 'true');
        changeStatus.textContent = 'Checking the selected release…';
        try {
            const response = await fetch(desk.dataset.endpoint + row.element.dataset.page, {
                method: 'POST', mode: 'same-origin', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                signal: controller.signal, headers: {Accept: 'application/json'},
                body: new URLSearchParams({
                    _csrf: form.elements._csrf.value, site: desk.dataset.site, identity: desk.dataset.identity,
                    operation: 'compare', attempt, version: snapshot.version,
                }),
            });
            if (response.status !== 200 || !response.headers.get('content-type')?.startsWith('application/json')) throw new Error();
            const data = await response.json();
            if (comparisonRequest !== controller) return;
            if (data?.attempt !== attempt || data.identity !== desk.dataset.identity || data.outcome !== 'compared'
                || data.page !== snapshot.page || data.previous !== snapshot.version
                || !/^[1-9]\d*$/.test(snapshot.selected) || data.published?.revision !== snapshot.selected
                || !['title', 'description', 'path'].every(key => typeof data.published[key] === 'string')) throw new Error();
            released = data.published;
            select('[data-published-path]').textContent = released.path;
            renderComparison();
            published.hidden = false;
            changeStatus.textContent = '';
        } catch {
            if (comparisonRequest === controller) {
                changeStatus.textContent = 'Couldn’t verify a published listing for this page. Your draft is unchanged.';
            }
        } finally {
            clearTimeout(timer);
            if (comparisonRequest === controller) comparisonRequest = null;
        }
    }

    function notice(message, again = false) {
        error.hidden = !message;
        retry.hidden = !again;
        error.querySelector('p').textContent = message;
        if (message) error.focus();
    }

    function present(listing, conflict) {
        const old = snapshot;
        snapshot = listing;
        resetComparison();
        compare.hidden = !listing.selected;
        heading.textContent = listing.name;
        select('[data-desk-path]').textContent = listing.path;
        form.hidden = false;
        for (const {control, key, difference} of fields) {
            control.removeAttribute('aria-invalid');
            // An untouched field can safely follow the latest server version.
            // Require a decision whenever both writers changed the same text.
            const local = plain(control.value);
            const edited = conflict && local !== old[key];
            if (!edited) control.value = listing[key];
            difference.hidden = !edited || local === listing[key] || old[key] === listing[key];
            difference.querySelector('p').textContent = listing[key] || ('Default · ' + (defaultFor(key) || 'No description'));
        }
        render();
        if (conflict) {
            notice(unresolved() ? 'This draft changed elsewhere. Compare the saved text below and choose which version to keep.'
                : 'This draft changed elsewhere. Review the latest preview, then save again to confirm.');
        } else {
            heading.focus();
            desk.scrollTop = 0;
        }
    }

    function confirmed(data, operation, attempt, previous, response) {
        const item = data?.listing;
        if (data?.attempt !== attempt || data.identity !== desk.dataset.identity || data.previous !== previous
            || item?.page !== row.element.dataset.page || typeof item.revision !== 'string' || !/^[1-9]\d*$/.test(item.revision)
            || typeof item.version !== 'string' || !/^[0-9a-f]{64}$/.test(item.version)
            || !['name', 'path', 'title', 'description', 'defaultTitle', 'defaultDescription'].every(k => typeof item[k] === 'string')) return false;
        if (operation === 'read') return response.status === 200 && data.outcome === 'read';
        if (response.status === 409) return data.outcome === 'conflict' && item.version !== previous;
        return response.status === 200 && fields.every(({key, control}) => plain(control.value) === item[key])
            && item.path === snapshot.path && item.name === snapshot.name
            && item.defaultTitle === snapshot.defaultTitle && item.defaultDescription === snapshot.defaultDescription
            && (dirty() ? data.outcome === 'saved' && item.version !== previous && item.revision !== snapshot.revision
                : data.outcome === 'unchanged' && item.version === previous && item.revision === snapshot.revision);
    }

    function updateRow(item) {
        row.name = item.name;
        row.element.querySelector('[data-listing-name]').textContent = item.name;
        row.element.querySelector('[data-listing-path]').textContent = item.path;
        for (const label of row.element.querySelectorAll('.listing-actions .visually-hidden')) label.textContent = ' for ' + item.name;
        row.title.textContent = display('title', item.title, item);
        row.description.textContent = item.description || item.defaultDescription;
        row.title.toggleAttribute('data-use-default', !item.title);
        row.description.toggleAttribute('data-use-default', !item.description);
        refresh();
    }

    function start(item, message = '') {
        row = item;
        snapshot = null;
        discard.hidden = form.hidden = true;
        notice('');
        form.reset();
        heading.textContent = row.name;
        select('[data-desk-position]').textContent = (queue.indexOf(row) + 1) + ' of ' + queue.length;
        resetComparison();
        if (!desk.open) desk.showModal();
        heading.focus();
        desk.scrollTop = 0;
        request('read', false, message);
    }

    function finish() {
        const target = !row.element.hidden ? row.quick : following()?.quick || visible()[0]?.quick || input;
        snapshot = null;
        resetComparison();
        form.reset();
        desk.close();
        target.focus();
    }

    function close() {
        if (pending && snapshot) {
            progress.textContent = 'Finishing your save. Keep this window open for confirmation.';
        } else if (dirty() || unresolved()) {
            discard.hidden = false;
            render();
            select('[data-desk-stay]').focus();
        } else {
            pending?.abort();
            pending = null;
            finish();
        }
    }

    async function request(operation, advance, lead = '') {
        if (pending) return;
        const reading = operation === 'read';
        const controller = new AbortController();
        pending = controller;
        const attempt = nonce();
        const previous = snapshot?.version || '';
        const body = new URLSearchParams({
            _csrf: form.elements._csrf.value, site: desk.dataset.site, identity: desk.dataset.identity,
            operation, attempt, version: previous,
        });
        if (!reading) {
            for (const {control} of fields) {
                control.removeAttribute('aria-invalid');
                body.set(control.name, control.value);
            }
        }
        render();
        notice('');
        progress.textContent = lead + (reading ? 'Loading saved listing…' : 'Saving draft…');
        const timer = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(desk.dataset.endpoint + row.element.dataset.page, {
                method: 'POST', cache: 'no-store', credentials: 'same-origin', mode: 'same-origin',
                redirect: 'error', signal: controller.signal, headers: {Accept: 'application/json'}, body,
            });
            if (!response.headers.get('content-type')?.startsWith('application/json')) throw new Error();
            const result = await response.json();
            if (pending !== controller) return;
            progress.textContent = lead;
            if ([403, 404, 422].includes(response.status) && typeof result?.message === 'string') {
                const invalid = fields.find(field => field.control.name === result.field);
                notice(result.message);
                if (invalid) {
                    invalid.control.setAttribute('aria-invalid', 'true');
                    invalid.control.focus();
                }
                return;
            }
            if (!confirmed(result, operation, attempt, previous, response)) throw new Error();
            if (reading || result.outcome === 'conflict') {
                present(result.listing, !reading);
                return;
            }

            updateRow(result.listing);
            const message = row.name + (result.outcome === 'saved' ? ' · Listing draft saved.' : ' · Listing already up to date.');
            receipt.hidden = false;
            receipt.querySelector('p').textContent = message + ' Refresh Builder to update page checks before publishing.';
            const later = advance && following();
            if (later) {
                pending = null;
                start(later, message + ' ');
            } else {
                finish();
            }
        } catch {
            if (pending !== controller) return;
            progress.textContent = lead;
            notice(reading ? 'We couldn’t load this listing. Try again or use Edit listing.'
                : 'Save unconfirmed. Your text is still here. Save again to check the current draft.', reading);
        } finally {
            clearTimeout(timer);
            if (pending === controller) {
                pending = null;
                render();
            }
        }
    }

    for (const field of fields) {
        const {control, inherit, difference, key} = field;
        select('[data-published="' + key + '"] button').addEventListener('click', () => {
            if (!released || pending) return;
            if (undo.has(key)) {
                control.value = undo.get(key);
                undo.delete(key);
            } else {
                undo.set(key, control.value);
                control.value = released[key];
            }
            render();
            control.focus();
        });
        const edited = () => {
            undo.delete(key);
            if (control.hasAttribute('aria-invalid')) {
                control.removeAttribute('aria-invalid');
                notice('');
            }
            render();
        };
        control.addEventListener('input', edited);
        inherit.addEventListener('click', () => {
            control.value = '';
            edited();
            control.focus();
        });
        for (const choice of difference.querySelectorAll('button')) {
            choice.addEventListener('click', () => {
                if (choice.hasAttribute('data-latest')) {
                    undo.delete(key);
                    control.value = snapshot[key];
                }
                difference.hidden = true;
                if (!unresolved()) notice('');
                render();
                control.focus();
            });
        }
    }
    compare.addEventListener('click', toggleComparison);
    retry.addEventListener('click', () => request('read', false));
    select('[data-desk-close]').addEventListener('click', close);
    select('[data-desk-cancel]').addEventListener('click', close);
    select('[data-desk-leave]').addEventListener('click', finish);
    select('[data-desk-stay]').addEventListener('click', () => {
        discard.hidden = true;
        render();
        fields[0].control.focus();
    });
    desk.addEventListener('cancel', event => {
        event.preventDefault();
        close();
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!snapshot || pending || unresolved() || !discard.hidden) return;
        request('save', event.submitter === next);
    });
    window.addEventListener('beforeunload', event => {
        if (dirty() || unresolved()) {
            event.preventDefault();
            event.returnValue = true;
        }
    });
    for (const item of rows) {
        if (!item.quick) continue;
        item.quick.addEventListener('click', () => {
            queue = visible();
            start(item);
        });
        item.quick.hidden = false;
    }
})();

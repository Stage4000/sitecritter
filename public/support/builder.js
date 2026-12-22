const root = document.getElementById('builder-support-widget');
if (root) {
    const field = name => document.getElementById('builder-support-' + name);
    const site = field('site');
    const password = field('password');
    const key = 'sc-builder-support-retry:' + root.dataset.endpoint;
    let state = null;
    let retry = null;
    let busy = false;
    let needsReload = false;
    let disposed = false;

    const changed = () => state !== null && site.value !== String(state.selected);
    const choice = id => state.choices.find(row => row.id === Number(id));
    const label = row => row.workspace + ' · ' + row.name + (row.enabled ? '' : ' · Support site disabled');
    const permitted = id => id === 0 || Boolean(choice(id));

    function say(text, error = false) {
        const status = field('status');
        status.setAttribute('role', error ? 'alert' : 'status');
        status.setAttribute('aria-live', error ? 'assertive' : 'polite');
        status.textContent = text;
    }

    function controls() {
        const editable = state && (state.configured || state.choices.length > 0);
        const canConfirm = editable && (retry || changed()) && permitted(Number(site.value))
            && (!retry || retry.site === Number(site.value));
        field('options').hidden = !editable;
        site.disabled = !editable || busy || Boolean(retry);
        field('confirm').hidden = field('save').hidden = !canConfirm;
        password.disabled = field('save').disabled = busy || !canConfirm;
        field('revert').hidden = !changed() || Boolean(retry);
        field('clear').hidden = !retry;
        field('clear').disabled = field('revert').disabled = field('reload').disabled = busy;
        field('form').setAttribute('aria-busy', String(busy));
    }

    function preview() {
        const row = choice(site.value);
        const removing = site.value === '0' && state.configured;
        root.dataset.preview = row?.enabled ? 'enabled' : 'off';
        let title = 'No contact button';
        let detail = 'Select a site to send visitor messages to your own support inbox. SiteCritter staff do not receive them.';
        if (row?.enabled) {
            title = 'Contact button on every page';
            detail = 'Visitor messages go to ' + row.workspace + ' through ' + row.name + '.';
        } else if (row) {
            title = 'Support is disabled';
            detail = 'You can save this choice. Enable both ' + row.workspace + ' and ' + row.name
                + ' before publishing to show the button.';
        } else if (removing) {
            title = 'Remove the contact button';
            detail = 'Save Off and publish to remove the button from all pages. Existing conversations stay in your inbox.';
        } else if (site.value === '-1') {
            title = 'Widget unavailable';
            detail = 'You can choose Off to remove a saved widget even if you no longer manage the workspace.';
        } else if (!state.origin) {
            detail = 'Connect a primary HTTPS domain to your website, then reload these settings.';
        } else if (!state.choices.length) {
            detail = 'Add this exact website address to a support workspace you manage, then reload these settings.';
        }
        field('outcome').textContent = title;
        field('detail').textContent = detail;
        controls();
    }

    function show(value, preferred) {
        state = value;
        const selected = value.selected;
        const saved = selected === -1 ? 'Configured widget — manager access required'
            : selected === 0 ? 'Off' : label(choice(selected));
        field('saved').textContent = saved;
        field('origin').textContent = state.origin || 'No primary domain';
        field('more').hidden = !state.has_more;
        site.replaceChildren(new Option('Off', '0'), ...value.choices.map(row => new Option(label(row), String(row.id))));
        if (selected === -1) site.add(new Option(saved, '-1'));
        const wanted = preferred ?? selected;
        site.value = String(permitted(wanted) ? wanted : selected);
        preview();
        return Number(site.value) === wanted;
    }

    function reset() {
        state = retry = null;
        password.value = '';
        site.replaceChildren(new Option('Off', '0'));
        for (const name of ['origin', 'outcome', 'detail', 'saved', 'status']) field(name).textContent = '';
        delete root.dataset.preview;
        controls();
    }

    const id = value => Number.isSafeInteger(value) && value > 0;
    const version = value => Number.isSafeInteger(value) && value >= 0;
    function valid(value) {
        return id(value?.user_id) && id(value.website_id) && id(value.service_id)
            && '/services/' + value.service_id + '/builder/support' === root.dataset.endpoint
            && version(value.version) && typeof value.csrf === 'string' && value.csrf.length > 0
            && (value.origin === null || typeof value.origin === 'string')
            && typeof value.has_more === 'boolean' && value.configured === (value.selected !== 0)
            && Array.isArray(value.choices) && value.choices.length <= 100
            && value.choices.every(row => id(row?.id) && typeof row.name === 'string'
                && typeof row.workspace === 'string' && typeof row.enabled === 'boolean')
            && new Set(value.choices.map(row => row.id)).size === value.choices.length
            && (value.selected === 0 || value.selected === -1 || value.choices.some(row => row.id === value.selected));
    }

    async function api(data) {
        const response = await fetch(root.dataset.endpoint, {
            cache: 'no-store', credentials: 'same-origin', mode: 'same-origin',
            ...(data && {
                method: 'POST',
                headers: {'Content-Type': 'application/json', 'X-Support-User': String(state.user_id)},
                body: JSON.stringify({...data, _csrf: state.csrf}),
            }),
        });
        const value = await response.json().catch(() => null);
        if (!response.ok || response.redirected) {
            const error = new Error(response.redirected ? 'Sign in again and reload Builder.'
                : value?.error || 'Widget settings unavailable. Reload and try again.');
            error.status = response.redirected ? 401 : response.status;
            throw error;
        }
        if (state && (id(value?.user_id) && value.user_id !== state.user_id
            || id(value?.website_id) && value.website_id !== state.website_id
            || id(value?.service_id) && value.service_id !== state.service_id)) {
            throw Object.assign(new Error('Account or website changed. Reload Builder.'), {status: 401});
        }
        if (!valid(value)) throw new Error('Widget settings could not be verified. Reload and try again.');
        return value;
    }

    function forgetRetry() {
        sessionStorage.removeItem(key);
        retry = null;
    }

    function denied(error) {
        if (![401, 403, 404].includes(error.status)) return false;
        reset();
        try { forgetRetry(); } catch { /* The form is already locked. */ }
        say(error.message, true);
        return true;
    }

    function readRetry(user) {
        const stored = sessionStorage.getItem(key);
        let record;
        try { record = JSON.parse(stored || 'null'); }
        catch { forgetRetry(); return null; }
        if (!record) return null;
        if (record.user !== user || !version(record.version) || !version(record.site)
            || typeof record.operation !== 'string' || !/^[a-zA-Z0-9_-]{16,64}$/.test(record.operation)) {
            forgetRetry();
            return null;
        }
        return record;
    }

    async function load() {
        if (busy || disposed) return;
        const keep = changed() && !retry && site.value !== '-1' ? Number(site.value) : null;
        password.value = '';
        busy = true;
        controls();
        try {
            const value = await api();
            if (disposed) return;
            try { retry = readRetry(value.user_id); }
            catch {
                reset();
                say('Temporary retry storage is unavailable. Enable session storage and reload.', true);
                return;
            }
            needsReload = false;
            const kept = show(value, retry?.site ?? keep);
            if (retry) {
                say('A previous change was not confirmed. ' + (kept
                    ? 'Re-enter your password to retry the same choice, or review the saved setting before clearing the retry record.'
                    : 'The site is no longer available. Review the saved setting before clearing the retry record.'), true);
            } else if (!kept) {
                say('Your unsaved choice is no longer available. Review the current setting.', true);
            } else if (keep !== null && changed()) {
                say('Current widget settings loaded. Your unsaved choice is kept.');
            } else {
                say('Current widget setting loaded. Publishing applies the saved setting to your website.');
            }
        } catch (error) {
            if (!disposed && !denied(error)) {
                needsReload = true;
                say('Could not load widget settings. Check your connection and reload.', true);
            }
        } finally {
            busy = false;
            controls();
        }
    }

    function selectionChanged() {
        if (!state || busy || retry) return;
        password.value = '';
        preview();
        if (needsReload) say('Reload current widget settings before saving. Your choice is kept.', true);
        else say(changed() ? 'Unsaved widget choice. Save it before publishing.' : 'Using the saved setting.');
    }

    site.addEventListener('change', selectionChanged);
    field('revert').addEventListener('click', () => {
        if (!state || busy || retry) return;
        site.value = String(state.selected);
        selectionChanged();
        site.focus();
    });

    field('form').addEventListener('submit', async event => {
        event.preventDefault();
        if (!state || busy || disposed || !password.reportValidity()) return;
        const selected = Number(site.value);
        const secret = password.value;
        password.value = '';
        if (needsReload) {
            say('Reload current widget settings before saving. Your choice is kept.', true);
            return;
        }
        if (!navigator.onLine) {
            say('You are offline. Reconnect before saving widget settings.', true);
            return;
        }
        if (!permitted(selected) || (!retry && !changed()) || (retry && selected !== retry.site)) return;

        const replay = Boolean(retry);
        let record;
        try {
            record = retry || {user: state.user_id, site: selected, version: state.version, operation: crypto.randomUUID()};
            sessionStorage.setItem(key, JSON.stringify(record));
        } catch {
            say('Temporary retry storage is unavailable. No change was sent.', true);
            return;
        }
        busy = true;
        controls();
        say('Saving widget setting…');
        try {
            const value = await api({site: selected, version: record.version, operation: record.operation, password: secret});
            if (disposed) return;
            forgetRetry();
            show(value);
            if (value.selected !== selected || value.version !== record.version + 1) {
                say('The saved setting changed again. Review the latest setting before publishing.', true);
            } else {
                say('Widget setting saved. Publish your website to apply it.');
            }
        } catch (error) {
            if (disposed || denied(error)) return;
            if (error.status >= 400 && error.status < 500) {
                // A rejected password on a retry says nothing about the first attempt.
                if (!replay || error.status === 409) {
                    try { forgetRetry(); } catch { needsReload = true; }
                }
                if (error.status === 409) needsReload = true;
                say(error.message, true);
            } else {
                retry = record;
                say('The save could not be confirmed. Re-enter your password to retry the same choice, or reload to review the saved setting.', true);
            }
        } finally {
            busy = false;
            controls();
            if (!disposed && document.activeElement === document.body) {
                const next = needsReload ? field('reload') : !password.disabled ? password : !site.disabled ? site : field('reload');
                next.focus({preventScroll: true});
            }
        }
    });

    field('reload').addEventListener('click', load);
    field('clear').addEventListener('click', () => {
        if (!retry || busy || !confirm('The change may already be saved. Clear the retry record and reload the saved setting?')) return;
        try { forgetRetry(); } catch {
            say('Temporary retry storage is unavailable. Reload before saving.', true);
            return;
        }
        reset();
        needsReload = true;
        field('reload').focus();
        load();
    });

    window.addEventListener('pagehide', () => { disposed = true; reset(); });
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    window.addEventListener('beforeunload', event => {
        if (changed()) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    load();
}

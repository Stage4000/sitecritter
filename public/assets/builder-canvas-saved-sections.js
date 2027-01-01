// Keep saved content in this dialog only. Search returns labels and diagrams.
// Read the actual block on selection and pin that exact version until Add.
export function savedSections({panel, form, library, entries, toggle, read, check, confirming, signal, pin, review}) {
    const root = panel.querySelector('.selection-saved');
    if (!root) return null;
    const find = name => root.querySelector('[data-saved-' + name + ']');
    const list = find('list');
    const search = find('search');
    const status = find('status');
    const retry = find('retry');
    const older = find('older');
    const newer = find('newer');
    const clear = find('clear');
    const picker = root.dataset.identity;
    const endpoint = find('manage').href;
    const marks = new Map([...root.querySelectorAll('[data-saved-mark]')].map(template =>
        [template.dataset.savedMark, template.content.querySelector('svg')]));
    const copies = new WeakMap();
    const privatePage = () => form.elements.namedItem('access_visibility')?.value === 'members';
    const selected = id => entries.find(entry => copies.get(entry)?.summary.id === id);
    // A library handoff starts with one exact result, even if several entries
    // have the same name. Never substitute a title search for a missing pin.
    const destination = pin && pin.destination !== '0' ? form.dataset.pageId + ':' + pin.destination : null;
    let opening = pin;
    const history = [];
    let choices = [];
    let next, request, pending, timer;

    function failure(error) {
        switch (error.message) {
            case 'access': return 'Check your session and access to this site. Your draft is unchanged.';
            case 'private': return 'Choose a public draft to mix saved sections.';
            case 'stale':
                if (pin) return 'The section or page changed. Open Manage library and choose the page again. Your draft is unchanged.';
                return 'A saved section changed or was removed. Remove the old copy from your selection and refresh My sections.';
            case 'invalid': return 'Check the sections and their photos in Manage library, then try again.';
            default: return 'Could not load saved sections. Check your connection and try again.';
        }
    }

    async function get(params, active) {
        if (privatePage()) throw new Error('private');
        const query = new URLSearchParams({format: 'json', picker, ...params});
        if (destination && params.picks) query.set('destination', destination);
        const response = await fetch(endpoint + '?' + query, {
            mode: 'same-origin', credentials: 'same-origin', redirect: 'error', cache: 'no-store',
            headers: {Accept: 'application/json'}, signal: active,
        });
        if (response.status === 403) throw new Error('access');
        if (response.status === 409 || response.status === 404) throw new Error(params.picks ? 'stale' : 'access');
        if (response.status === 422) throw new Error('invalid');
        if (!response.ok || !response.headers.get('content-type')?.startsWith('application/json')) throw new Error();
        const data = await response.json();
        active.throwIfAborted();
        if (data.ok !== true || data.picker !== picker || String(data.websiteId) !== picker.split(':')[3]
            || (destination && params.picks && data.destination !== destination)
            || !Array.isArray(data.sections)) throw new Error('access');
        if (privatePage()) throw new Error('private');
        return data;
    }

    async function readCopies(summaries, active) {
        const picks = summaries.map(item => item.id + ':' + item.revision).join(',');
        const {sections} = await get({picks}, active);
        if (sections.length !== summaries.length) throw new Error('stale');
        return sections.map((result, i) => copyFor(result, summaries[i]));
    }

    function copyFor(result, expected) {
        if (result.id !== expected.id || result.revision !== expected.revision || result.name !== expected.name
            || result.blockHash !== expected.blockHash || result.block?.type !== expected.type
            || result.block.heading !== expected.heading) throw new Error('stale');
        if (result.sourcePageId !== expected.sourcePageId) throw new Error('stale');
        // Only paths from public pages available when this editor opened
        // can be used. The server checks the target again on Add.
        const source = panel.querySelector('[data-source-picker] option[value="' + result.sourcePageId + '"]');
        const targets = {};
        if (source) {
            const path = source.dataset.path.replace(/\/?$/, '/');
            for (const [fragment, url] of Object.entries(result.targets ?? {})) {
                if (url === path + fragment && fragment.startsWith('#')) targets[fragment] = url;
            }
        }
        return {block: result.block, targets};
    }

    // Resolve only on a fresh plan. Adding or removing a form or a named
    // section must immediately update both the preview and the final links.
    function resolveLinks(blocks, offset) {
        const local = new Set();
        for (const block of blocks) {
            if (block.draft_only) continue;
            if (block.type === 'form' && block.enabled) local.add('#contact');
            if (block.anchor) local.add('#' + block.anchor);
        }
        const links = new Set();
        let missing = '';
        for (const [i, entry] of entries.entries()) {
            const pin = copies.get(entry);
            const block = blocks[offset + i];
            if (!pin || block.draft_only) continue;
            const buttons = [block, ...(block.items || []), ...(block.plans || [])].map(item => item?.button);
            for (const item of [...buttons, ...(block.body_marks || [])]) {
                const url = item?.url ?? item?.href;
                if (!url?.startsWith('#') || local.has(url)) continue;
                const target = pin.targets[url];
                if (!target) {
                    const source = item.href ? 'text link' : 'button';
                    missing ||= '“' + entry.title + '” needs ' + url + '. Include its destination or edit the ' + source + ' after adding.';
                    continue;
                }
                if (item.href) item.href = target;
                else item.url = target;
                links.add(target);
            }
        }
        if (missing || !links.size) return missing;
        if (links.size > 1) return links.size + ' links keep their original destinations. Include the target blocks to link here instead.';
        const [link] = links;
        return 'This selection links to ' + link + '. Include the ' + (link.endsWith('#contact') ? 'contact form' : 'target section') + ' to link here instead.';
    }

    async function verify(active) {
        const pins = entries.map(entry => copies.get(entry)).filter(Boolean);
        try {
            const blocks = await readCopies(pins.map(pin => pin.summary), active);
            if (blocks.some((block, i) => JSON.stringify(block) !== pins[i].stamp)) throw new Error('stale');
            return '';
        } catch (error) {
            return failure(error);
        }
    }

    function update() {
        for (const {button, summary, detail, caption, number} of choices) {
            const entry = selected(summary.id);
            const stale = entry && copies.get(entry).summary.revision !== summary.revision;
            const issue = entry ? '' : library.choiceProblem({type: summary.type, content: {}});
            button.disabled = !!issue;
            button.setAttribute('aria-pressed', String(!!entry));
            button.setAttribute('aria-disabled', String(!!issue || !!pending));
            button.setAttribute('aria-busy', String(pending === button));
            number.textContent = pending === button ? '…' : entry ? entries.indexOf(entry) + 1 : '+';
            detail.textContent = issue || (stale ? 'Changed · remove old copy' : caption);
        }
    }

    function cancel() {
        clearTimeout(timer);
        request?.abort();
        request = null;
        if (pending) {
            pending = null;
            check();
        }
        list.setAttribute('aria-busy', 'false');
    }

    async function choose(button, summary) {
        if (pending || confirming() || button.disabled) return;
        const current = selected(summary.id);
        if (current) return toggle(current);
        const controller = request = new AbortController();
        pending = button;
        update();
        check();
        status.textContent = 'Opening ' + summary.name + '…';
        retry.hidden = true;
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const [copy] = await readCopies([summary], controller.signal);
            controller.signal.throwIfAborted();
            include(copy, summary);
        } catch (error) {
            if (request !== controller) return;
            status.textContent = failure(error);
            retry.hidden = false;
            status.scrollIntoView({block: 'nearest'});
        } finally {
            clearTimeout(timeout);
            if (request === controller) {
                pending = null;
                update();
                check();
            }
        }
    }

    function include(copy, summary) {
        const stamp = JSON.stringify(copy);
        const {block, targets} = copy;
        // As with single insert, preserve a link name only when available.
        const duplicate = block.anchor && (read().blocks.some(other => other.anchor === block.anchor)
            || entries.some(entry => entry.content.anchor === block.anchor));
        if (duplicate) delete block.anchor;
        const entry = library.pageCopy(block, 'My sections');
        entry.title = summary.name;
        if (duplicate) entry.kind += ' · Duplicate section link omitted';
        const issue = library.choiceProblem(entry);
        if (issue) {
            status.textContent = issue;
            return false;
        }
        copies.set(entry, {summary, stamp, targets});
        toggle(entry);
        status.textContent = duplicate ? 'The existing section keeps its link name.' : countLabel();
        return true;
    }

    function card(summary, cue) {
        const {id, name, heading, type, revision, sourceTitle} = summary;
        if (!Number.isSafeInteger(id) || id < 1 || !Number.isSafeInteger(summary.sourcePageId)
            || !marks.has(type) || typeof revision !== 'string' || !/^[1-9]\d*$/.test(revision)
            || ![name, heading, sourceTitle, summary.blockHash].every(value => typeof value === 'string')) throw new Error();
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.savedId = id;
        const number = document.createElement('span');
        number.setAttribute('aria-hidden', 'true');
        const title = document.createElement('strong');
        title.textContent = name;
        const kind = document.createElement('small');
        kind.textContent = library.names[type] + (cue?.items ? ' · ' + cue.items : '');
        const detail = document.createElement('small');
        const caption = 'From ' + sourceTitle + (cue?.remoteImages ? ' · External media hidden in preview' : '');
        button.append(marks.get(type).cloneNode(true), kind, number, title);
        if (heading && heading !== name) {
            const line = document.createElement('span');
            line.textContent = heading;
            button.append(line);
        }
        button.append(detail);
        button.addEventListener('click', () => choose(button, summary));
        return {button, summary, detail, number, caption};
    }

    function countLabel() {
        const n = choices.length;
        return n ? n + (n === 1 ? ' section' : ' sections') + (history.length || next ? ' · Page ' + (history.length + 1) : '')
            : search.value.trim() ? 'No matches. Try another name or page.' : history.length ? 'No older sections.' : 'No saved sections yet.';
    }

    async function openSelection(controller) {
        const {section, revision} = opening;
        const {sections} = await get({picks: section + ':' + revision}, controller.signal);
        controller.signal.throwIfAborted();
        if (sections.length !== 1 || String(sections[0].id) !== section || sections[0].revision !== revision) {
            throw new Error('stale');
        }
        const {block, targets, ...summary} = sections[0];
        const copy = copyFor(sections[0], summary);
        const choice = card(summary);
        choices = [choice];
        list.append(choice.button);
        opening = null;
        update();
        if (!include(copy, summary)) return;
        // Only the initial shortcut enters Preview. A later tab switch,
        // search or removal must never silently reselect the saved copy.
        if (document.activeElement?.matches('[data-selection-view=saved], [data-saved-retry]')) review();
    }

    function load(delay = 0, focus = false) {
        cancel();
        list.replaceChildren();
        choices = [];
        retry.hidden = newer.hidden = older.hidden = find('empty').hidden = true;
        const q = search.value.trim();
        clear.hidden = !q && !opening;
        clear.textContent = opening ? 'Show all sections' : 'Clear search';
        status.textContent = opening ? 'Opening the selected section…' : 'Looking for sections…';
        list.setAttribute('aria-busy', 'true');
        timer = setTimeout(async () => {
            const controller = request = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 15000);
            try {
                if (opening) {
                    await openSelection(controller);
                    return;
                }
                const before = history.at(-1);
                const data = await get(before ? {q, before} : {q}, controller.signal);
                controller.signal.throwIfAborted();
                next = data.nextBefore;
                const rows = data.sections;
                if (rows.length > 25 || (next !== null && (!Number.isSafeInteger(next) || next !== rows.at(-1)?.id))
                    || rows.some((row, i) => row.id >= (i ? rows[i - 1].id : before ?? Infinity))) throw new Error();
                choices = rows.map(row => card(row, data.cues?.[row.id]));
                update();
                list.append(...choices.map(choice => choice.button));
                status.textContent = countLabel();
                newer.hidden = !history.length;
                older.hidden = !next;
                find('empty').hidden = !!(choices.length || q || history.length);
                if (focus) (list.querySelector('button:enabled') ?? search).focus();
            } catch (error) {
                if (request !== controller) return;
                status.textContent = failure(error);
                retry.hidden = false;
                newer.hidden = !history.length;
            } finally {
                clearTimeout(timeout);
                if (request === controller) list.setAttribute('aria-busy', 'false');
            }
        }, delay);
    }

    search.addEventListener('input', () => {
        opening = null;
        history.length = 0;
        load(220);
    });
    search.addEventListener('keydown', event => {
        if (event.isComposing || event.ctrlKey || event.metaKey || !['Enter', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const first = list.querySelector('button:enabled');
        if (first) first.focus();
        else load(0, true);
    });
    clear.addEventListener('click', () => {
        opening = null;
        search.value = '';
        search.focus();
        history.length = 0;
        load();
    });
    older.addEventListener('click', () => { history.push(next); load(0, true); });
    newer.addEventListener('click', () => { history.pop(); load(0, true); });
    retry.addEventListener('click', () => load(0, true));
    find('refresh').addEventListener('click', () => {
        opening = null;
        load();
    });
    signal.addEventListener('abort', cancel, {once: true});
    return {
        search, update, verify, resolveLinks,
        pending: () => !!pending,
        hasCopies: () => entries.some(entry => copies.has(entry)),
        thumbnail(entry) {
            if (copies.has(entry)) return marks.get(entry.type).cloneNode(true);
        },
        show(visible) {
            if (visible === !root.hidden) return;
            root.hidden = !visible;
            if (visible) load();
            else {
                // Leaving while the initial request is pending abandons the
                // shortcut. A later visit should open the ordinary library.
                opening = null;
                cancel();
            }
        },
    };
}

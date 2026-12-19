import {historyReader} from './builder-canvas-history-reader.js?v=2';
import {pageBlockPreview} from './builder-canvas-page-blocks-preview.js?v=1';

// A local section name belongs to the original page. Reusing a block must
// neither claim a name in the destination nor redirect its links by accident.
function copyOf(block, path) {
    const copy = structuredClone(block);
    delete copy.anchor;
    for (const item of [copy, ...(copy.items || []), ...(copy.plans || [])]) {
        const button = item?.button;
        if (button?.url?.startsWith('#')) button.url = path.replace(/\/?$/, '/') + button.url;
    }
    return copy;
}

const unavailable = 'Could not load these blocks. Check your connection and try again.';
function failure(error, title) {
    switch (error.message) {
        case 'access': return 'Check your session and website access, then try again.';
        case 'unavailable': return '“' + title + '” is unavailable or no longer supports copying. Choose another page.';
        case 'stale': return '“' + title + '” changed. Save your draft and reopen the editor for the latest blocks.';
        default: return unavailable;
    }
}

export function pageBlocks({panel, form, library, entries, toggle, render, signal, shortcuts}) {
    const root = panel.querySelector('.selection-sources');
    if (!root) return null;
    const find = name => root.querySelector('[data-source-' + name + ']');
    const picker = find('picker');
    const search = find('search');
    const list = find('list');
    const retry = find('retry');
    const mode = find('switch');
    const preview = pageBlockPreview({viewport: find('preview'), signal, shortcuts});
    const copies = new WeakMap();
    const searches = new WeakMap();
    const privatePage = () => form.elements.namedItem('access_visibility')?.value === 'members';
    let request;
    let choices = [];

    function source(option) {
        const {path, title, revision} = option.dataset;
        const reader = historyReader(form, root.dataset.identity, revision, library.names, option.value);
        return {option, title, path, read: active => reader.blocks(active, revision)};
    }

    function message(text, again = false) {
        find('message').textContent = text;
        retry.hidden = !again;
        retry.parentElement.hidden = !text;
        search.disabled = !!text;
        mode.disabled = !!text;
    }

    function update() {
        for (const {entry, row, button} of choices) {
            const index = entries.indexOf(entry);
            const issue = library.choiceProblem(entry);
            const selected = index >= 0;
            const name = entry.title + ' · ' + library.names[entry.type];
            for (const control of [row, button]) {
                control.disabled = !!issue;
                control.title = issue || (selected ? 'Remove ' : 'Select ') + name;
                control.setAttribute('aria-pressed', String(selected));
                control.setAttribute('aria-label', issue ? name + '. ' + issue : name);
            }
            row.querySelector('small').textContent = issue || library.names[entry.type];
            row.querySelector('span').textContent = selected ? index + 1 : '+';
            button.firstChild.textContent = issue || (selected ? index + 1 : '+');
        }
    }

    function filter() {
        const term = search.value.trim().toLocaleLowerCase();
        let shown = 0;
        for (const {row, entry} of choices) {
            row.hidden = ![entry.title, library.names[entry.type]].some(text => text.toLocaleLowerCase().includes(term));
            if (!row.hidden) shown++;
        }
        find('empty').hidden = shown !== 0;
    }

    function connect(page, blocks, {i, button, photo}) {
        const existing = entries.find(item => {
            const pin = copies.get(item);
            return pin?.page.option === page.option && pin.i === i;
        });
        const stamp = JSON.stringify(blocks[i]);
        if (existing && copies.get(existing).stamp !== stamp) throw new Error('stale');
        const entry = existing || library.pageCopy(copyOf(blocks[i], page.path), page.title);
        copies.set(entry, {page, i, stamp, photo});
        const row = document.createElement('button');
        button.dataset.type = library.names[entry.type];
        row.type = 'button';
        const title = document.createElement('strong');
        title.textContent = entry.title;
        row.append(title, document.createElement('small'), document.createElement('span'));
        list.append(row);
        row.addEventListener('click', () => {
            toggle(entry);
            button.scrollIntoView({block: 'center'});
        });
        button.addEventListener('click', () => {
            toggle(entry);
            if (row.clientWidth) row.scrollIntoView({block: 'nearest'});
        });
        return {entry, row, button};
    }

    // A catalog tile depicts sample content. Use the local photograph the
    // owner actually saw, or the neutral block diagram for non-photo blocks.
    function thumbnail(entry) {
        const photo = copies.get(entry)?.photo;
        if (!copies.has(entry)) return library.thumbnail(entry);
        const diagram = library.thumbnail({content: {}, preview: entry.type});
        if (photo) {
            const url = new URL(photo, location.href);
            if (url.origin === location.origin && (url.pathname.startsWith('/assets/') ||
                url.pathname.startsWith('/uploads/service-' + form.dataset.serviceId + '/'))) {
                const image = document.createElement('img');
                image.alt = '';
                image.referrerPolicy = 'no-referrer';
                image.className = 'source-thumbnail';
                image.src = url.href;
                image.addEventListener('error', () => image.remove(), {once: true});
                diagram.append(image);
            }
        }
        return diagram;
    }

    function clear() {
        request?.abort();
        choices = [];
        list.replaceChildren();
        find('count').textContent = '';
        preview.clear();
    }

    async function load() {
        clear();
        const page = source(picker.selectedOptions[0]);
        if (privatePage()) return message('Copying from other pages is available on public drafts only.');
        const controller = request = new AbortController();
        const active = controller.signal;
        search.value = searches.get(page.option) || '';
        message('Opening ' + page.title + '…');
        root.setAttribute('aria-busy', 'true');
        const timer = setTimeout(() => {
            clear();
            message(unavailable, true);
            root.setAttribute('aria-busy', 'false');
        }, 18000);
        try {
            const blocks = await page.read(active);
            if (active.aborted) return;
            const result = await render(active, {blocks: JSON.stringify(blocks)});
            if (active.aborted) return;
            if (result.issue) return message(result.issue, true);
            const visible = await preview.show(result.html, blocks, active);
            if (active.aborted) return;
            if (!visible.length) return message('No visible blocks to copy. Try another saved page.');
            choices = visible.map(choice => connect(page, blocks, choice));
            const n = choices.length;
            find('count').textContent = n + (n === 1 ? ' visible block' : ' visible blocks');
            update();
            filter();
            message('');
        } catch (error) {
            if (!active.aborted) {
                list.replaceChildren();
                preview.clear();
                message(failure(error, page.title), !['stale', 'unavailable'].includes(error.message));
            }
        } finally {
            clearTimeout(timer);
            if (request === controller) root.setAttribute('aria-busy', 'false');
        }
    }

    // Check all referenced source pages again, once per page, before the
    // editor applies the group. Nothing from the preview DOM is persisted.
    async function verify(cancel, candidate) {
        const groups = new Map();
        for (const entry of entries) {
            const pin = copies.get(entry);
            if (!pin) continue;
            const key = pin.page.option;
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(pin);
        }
        const controller = new AbortController();
        const abort = () => controller.abort();
        cancel.addEventListener('abort', abort, {once: true});
        const timer = setTimeout(abort, 20000);
        const active = controller.signal;
        let title;
        try {
            if (privatePage()) return 'Only public drafts can receive these copies.';
            for (const pins of groups.values()) {
                const page = pins[0].page;
                title = page.title;
                const blocks = await page.read(active);
                if (pins.some(pin => JSON.stringify(blocks[pin.i]) !== pin.stamp)) throw new Error('stale');
            }
            // Apply the destination's own media and typed block rules as well.
            const result = await render(active, {blocks: JSON.stringify(candidate)});
            active.throwIfAborted();
            return result.issue || '';
        } catch (error) {
            return failure(error, title);
        } finally {
            clearTimeout(timer);
            cancel.removeEventListener('abort', abort);
        }
    }

    retry.addEventListener('click', load);
    picker.addEventListener('change', load);
    search.addEventListener('input', () => {
        searches.set(picker.selectedOptions[0], search.value);
        filter();
    });
    search.addEventListener('keydown', event => {
        if (event.isComposing || !['Enter','ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const first = list.querySelector('button:enabled:not([hidden])');
        if (event.key === 'Enter') first?.click();
        else first?.focus();
    });
    mode.addEventListener('click', () => {
        const outline = root.toggleAttribute('data-outline');
        mode.textContent = outline ? 'Visual' : 'List';
        mode.setAttribute('aria-pressed', String(outline));
    });
    signal.addEventListener('abort', clear, {once: true});
    return {
        picker, search, thumbnail, update, verify,
        hasCopies: () => entries.some(entry => copies.has(entry)),
        show(visible) {
            if (visible === !root.hidden) return;
            root.hidden = !visible;
            if (visible) load();
            else clear();
        },
    };
}

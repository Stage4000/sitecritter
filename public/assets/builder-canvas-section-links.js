import {bodyPhrases} from './builder-body-text.js?v=1';

// Section addresses belong to blocks, never to their positions. No identifier
// is written until an owner applies a link or explicitly sets an address.
export function sectionPath(slug) {
    return slug === '/' || (/^(\/[a-z0-9_-]+)+\/?$/.test(slug) && slug.replace(/\/$/, '').length <= 255)
        ? slug.replace(/\/?$/, '/') : '';
}

export function localLinks(blocks, path) {
    return blocks.flatMap((block, source) => {
        const entries = block.type === 'pricing' ? block.plans : block.type === 'cards' ? block.items : [block];
        const links = [];
        function record(url, label, entry, update) {
            const hash = url.indexOf('#section-');
            if (hash < 0) return;
            // A copied site path can also point back to this page. Leave other
            // pages, external URLs and query-bearing links exactly as written.
            const prefix = url.slice(0, hash);
            if (prefix && prefix !== path && prefix + '/' !== path) return;
            links.push({source, label, entry, update, prefix, name: url.slice(hash + 1)});
        }
        (entries || []).forEach((item, entry) => {
            const button = item.button;
            if (button?.url) record(button.url.trim(), button.label, entry, url => { button.url = url; });
        });
        for (const {start, end, text, href, parts} of bodyPhrases(block)) {
            if (!href) continue;
            record(href, text, {start, end}, url => {
                for (const {source} of parts) source.href = url;
            });
        }
        return links;
    });
}

function suggestions(blocks, links) {
    const taken = new Set(blocks.map(block => block.anchor));
    // Don't accidentally retarget a broken link after its block was removed.
    for (const link of links) taken.add(link.name);
    return blocks.map(block => {
        if (block.type === 'form') return 'contact';
        if (block.anchor) return block.anchor;
        const title = (block.heading || '').normalize('NFKD').replace(/\p{Mark}/gu, '').toLowerCase();
        const slug = title.replace(/[^a-z0-9]+/g, '-').slice(0, 42).replace(/^-|-$/g, '') || block.type;
        const stem = 'section-' + slug;
        let name = stem;
        for (let n = 2; taken.has(name); n++) name = stem + '-' + n;
        taken.add(name);
        return name;
    });
}

export function sectionLinks({form, dialog, signal, payload, read, render, state, problem, apply, showButton}) {
    const open = dialog.querySelector('[data-address-open]');
    const field = key => form.elements.namedItem(key)?.value;
    const privatePage = () => field('access_visibility') === 'members';
    const identity = () => JSON.stringify([form.dataset.serviceId, form.dataset.pageId, field('access_revision'),
        field('access_visibility'), field('title'), field('slug'), payload.value]);

    function start() {
        const key = identity();
        const {index, blocks, labels} = read();
        const json = payload.value;
        const original = JSON.parse(json);
        const slug = field('slug')?.trim() || '';
        const path = sectionPath(slug);
        const links = localLinks(original, path);
        const names = suggestions(original, links);

        function issue() {
            const {paused, busy} = state();
            if (busy) return 'A save is in progress. Try again when it finishes.';
            if (signal.aborted || paused || privatePage() || key !== identity() || read().index !== index) {
                return 'The page changed. Cancel and reopen the section link.';
            }
            return '';
        }

        function commit(next, close, entry) {
            const error = issue() || problem(next);
            if (error) return error;
            close();
            apply(next, index, entry);
            return '';
        }

        function link(to, picker, close) {
            const next = JSON.parse(json);
            const block = next[index];
            const target = next[to];
            if (index === to || !target || target.draft_only || (target.type === 'form' && !target.enabled)) {
                return 'Choose a visible section on this page.';
            }
            const entry = Number(picker.dataset.linkEntry ?? 0);
            const owner = block.type === 'cards' ? block.items?.[entry]
                : block.type === 'pricing' ? block.plans?.[entry] : block;
            if (!owner) return 'This button changed. Cancel and choose the link again.';
            if (target.type !== 'form') target.anchor = names[to];
            owner.button = {...owner.button, url: '#' + names[to]};
            return commit(next, close, entry);
        }

        return {index, blocks, labels, original, names, json, issue, link, commit, links, path};
    }

    open.addEventListener('click', () => {
        if (open.hidden || privatePage()) return;
        manageAddress({dialog, signal, showButton, ...start()});
    }, {signal});

    function sync(block) {
        open.hidden = !block || block.kind === 'form' || privatePage();
        if (open.hidden) return;
        const value = block.anchor ? '#' + block.anchor : 'Create a link to this block';
        const hint = open.querySelector('small');
        if (hint.textContent !== value) hint.textContent = value;
    }

    function describe(url) {
        if (!url.startsWith('#section-')) return '';
        const {blocks, labels} = read();
        const i = blocks.findIndex(block => '#' + block.anchor === url);
        if (i === -1) return 'Section missing. Choose a new destination.';
        if (blocks[i].draft) return 'This section is draft only. Include it or choose a different link.';
        return 'On this page · ' + labels[i];
    }

    return {start, sync, describe, render, signal};
}

function manageAddress({dialog, signal, path, index, labels, names, original, json, issue, commit, links, showButton}) {
    const panel = dialog.querySelector('[data-address-template]').content.firstElementChild.cloneNode(true);
    const find = selector => panel.querySelector(selector);
    const input = find('[data-address-name]');
    const status = find('#address-status');
    const save = find('[data-address-save]');
    const remove = find('[data-address-remove]');
    const copy = find('[data-address-copy]');
    const output = find('[data-address-path]');
    const previous = original[index].anchor;
    const sources = find('[data-address-sources]');
    const incoming = links.filter(link => link.name === previous);
    const count = incoming.length;
    const hasText = incoming.some(link => !Number.isInteger(link.entry));
    if (hasText) sources.querySelector('summary').textContent = 'Find linked buttons and text';
    const hidden = original[index].draft_only === true;
    let deleting = false;

    function close() {
        signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }

    function update() {
        const name = 'section-' + input.value;
        const invalid = !/^[a-z0-9]+(-[a-z0-9]+)*$/.test(input.value) || input.value.length > 48;
        const taken = original.some((block, i) => i !== index && block.anchor === name);
        const error = issue() || (invalid ? 'Use letters a–z, numbers and single hyphens.'
            : taken ? 'Another section already uses this link. Choose a different name.' : '');
        input.setAttribute('aria-invalid', String(invalid || taken));
        output.textContent = error ? '—' : path + '#' + name;
        copy.hidden = !path || !!error || hidden || deleting;
        sources.hidden = !count || deleting || name !== previous;
        save.disabled = !!error || (!deleting && name === previous);
        save.textContent = deleting ? 'Confirm removal' : previous ? 'Update link' : 'Set link';
        remove.hidden = !previous || count > 0 || deleting;
        find('[data-address-warning]').hidden = !previous || (!deleting && previous === name);
        status.textContent = error || (deleting ? 'Visitors using the old link will land at the top of the page.'
            : hasText ? count + (count === 1 ? ' link points here.' : ' links point here.') + ' Renaming updates all of them on this page.'
            : count ? count + (count === 1 ? ' button on this page uses' : ' buttons on this page use')
                + ' this link. Renaming it updates ' + (count === 1 ? 'the button.' : 'them together.')
            : hidden ? 'Include this block in your next publish to make its link available.'
            : 'The address works once the block has visible content and the page is published.');
        return !error;
    }

    function submit() {
        if (!update() || save.disabled) return;
        const next = JSON.parse(json);
        if (deleting) {
            if (!previous || count) return;
            delete next[index].anchor;
        } else {
            const name = 'section-' + input.value;
            next[index].anchor = name;
            for (const link of localLinks(next, path)) {
                if (link.name === previous) link.update(link.prefix + '#' + name);
            }
        }
        const error = commit(next, close);
        if (error) status.textContent = error;
    }

    find('[data-address-title]').textContent = labels[index];
    for (const {label, source, entry} of incoming) {
        const row = find('[data-address-source]').content.firstElementChild.cloneNode(true);
        const block = original[source];
        const item = block.type === 'pricing' ? ' · Package ' + (entry + 1)
            : block.type === 'cards' ? ' · Card ' + (entry + 1) : '';
        row.querySelector('strong').textContent = label || 'Untitled button';
        row.querySelector('small').textContent = labels[source] + item + (block.draft_only ? ' · Draft only' : '');
        row.addEventListener('click', () => {
            if (!update() || sources.hidden) return;
            close();
            showButton(source, entry);
        });
        sources.append(row);
    }
    input.value = names[index].slice('section-'.length);
    input.addEventListener('input', () => { deleting = false; update(); });
    find('[data-address-cancel]').addEventListener('click', close);
    save.addEventListener('click', submit);
    remove.addEventListener('click', () => {
        deleting = true;
        input.value = previous.slice('section-'.length);
        update();
        save.focus();
    });
    copy.addEventListener('click', async () => {
        if (!update() || copy.hidden) return;
        const address = output.textContent;
        try {
            await navigator.clipboard.writeText(address);
            if (address === output.textContent) status.textContent = 'Page path copied.';
        } catch {
            if (address !== output.textContent || !panel.open) return;
            window.getSelection()?.selectAllChildren(output);
            status.textContent = 'Copy the selected path with Ctrl+C or ⌘+C.';
        }
    });
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing) return;
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
        if (event.key === 'Enter' && event.target === input) {
            event.preventDefault();
            submit();
        }
    });
    signal.addEventListener('abort', close, {once: true});
    dialog.append(panel);
    update();
    panel.showModal();
    input.select();
}

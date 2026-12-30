import {findMatches, proposeChanges, textFields} from './builder-canvas-find-text.js?v=6';
import {findScope} from './builder-canvas-find-scope.js?v=1';
import {findPreview} from './builder-canvas-find-preview.js?v=photo-stack-release-composed-20261230';

function node(tag, text = '') {
    const element = document.createElement(tag);
    element.textContent = text;
    return element;
}

export function connectPageFind(options) {
    const {dialog, signal} = options;
    const source = dialog.querySelector('[data-page-find]');
    const settings = dialog.querySelector('[data-find-open]');
    const search = dialog.querySelector('[data-layer-search]');
    if (!settings || !source || !search) return;
    const layers = settings.cloneNode(true);
    search.closest('label').after(layers);
    function open(term, scope) {
        const panel = source.content.querySelector('dialog').cloneNode(true);
        dialog.append(panel);
        openFind(options, panel, term, scope);
    }
    for (const opener of [layers, settings]) {
        opener.hidden = false;
        opener.addEventListener('click', () => {
            // Both drawers commit inline typing on entry. Keep the drawer
            // and its current filter in place if the author cancels.
            open(opener === layers ? search.value : '');
        }, {signal});
    }
    return open;
}

function openFind({form, payload, signal, render, recovery, read, saving, apply, select}, panel, term, initial) {
    const find = name => panel.querySelector('[data-find-' + name + ']');
    const field = name => form.elements.namedItem(name)?.value;
    const query = find('query');
    const replacement = find('replacement');
    const site = find('site');
    site?.addEventListener('click', () => {
        // Open results separately. Never submit the page form, the proposed
        // replacement or unsaved block content to the site search.
        const phrase = query.value.trim();
        if (!phrase || [...phrase].length > 120) return;
        const request = node('form');
        request.method = 'post';
        request.action = site.dataset.action;
        request.target = '_blank';
        request.rel = 'noopener noreferrer';
        const data = {
            _csrf: field('_csrf'), identity: site.dataset.identity, phrase,
            whole: Number(find('whole').checked), sensitive: Number(find('sensitive').checked),
        };
        for (const [name, value] of Object.entries(data)) {
            const input = node('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            request.append(input);
        }
        document.body.append(request);
        try { request.submit(); }
        finally { request.remove(); }
    });
    const results = find('results');
    const all = find('all');
    const note = find('note');
    const commit = find('apply');
    const edit = find('edit');
    const modes = panel.querySelectorAll('[data-find-mode]');
    const original = payload.value;
    const blocks = JSON.parse(original);
    const fields = textFields(blocks);
    const {blocks: summary} = read();
    const lifetime = new AbortController();
    const preview = findPreview({panel, render, shortcuts, update, signal: lifetime.signal});
    const pageSize = 20;
    const skipped = new Set();
    const scope = findScope({find, fields, summary, blocks, refresh: () => search(true)});
    let selection;
    let hits = [], current = 0, page = 0, mode = 'before', proposal = {};

    function identity() {
        return JSON.stringify([form.dataset.pageId, field('access_revision'), field('title'), field('slug'),
            field('access_visibility'), field('accent_color'), form.querySelector('#builder-page-hide-navigation')?.checked]);
    }
    const opening = identity();

    function blocked() {
        const state = saving.snapshot();
        if (state.busy) return 'Wait for the page to finish saving.';
        if (state.paused || payload.value !== original || identity() !== opening) {
            return 'The page changed. Close and reopen Find & replace to check the latest draft.';
        }
        return '';
    }

    function plan() {
        const issue = blocked();
        if (issue) return {issue};
        if (!replacement.value.trim()) return {};
        const next = proposeChanges(blocks, hits.filter(hit => !skipped.has(hit)), replacement.value);
        if (!next.blocks) return next;
        const problem = recovery.problem(next.blocks);
        if (problem) return {issue: problem};
        return {...next, value: JSON.stringify(next.blocks)};
    }

    function update() {
        const issue = blocked() || proposal.issue || preview.issue;
        const valid = !issue && proposal.value && preview.verified === proposal.value;
        commit.disabled = !valid;
        commit.textContent = proposal.count ? 'Apply ' + proposal.count + (proposal.count === 1 ? ' change' : ' changes') : 'Apply changes';
        edit.disabled = !hits.length || Boolean(blocked());
        edit.hidden = Boolean(replacement.value.trim());
        find('retry').hidden = !preview.issue || Boolean(blocked());
        note.classList.toggle('has-issue', Boolean(issue));
        if (issue) note.textContent = issue;
        else if (proposal.value && mode === 'before') note.textContent = 'Choose With changes to review the new text before applying it.';
        else if (proposal.value && !valid) note.textContent = 'Checking your changes…';
        else if (valid) {
            const count = proposal.changed.size;
            note.textContent = count === 1 ? 'One block will change. You can undo this edit.'
                : count + ' blocks will change. Undo restores them together.';
        } else if (hits.length && skipped.size === hits.length) note.textContent = 'Select the matches you want to change.';
        else if (hits.length && replacement.value.trim()) note.textContent = 'The selected text already matches the replacement.';
        else note.textContent = 'Changes stay in the editor until you save.';
    }

    function display(retry = false) {
        for (const button of modes) {
            button.disabled = button.dataset.findMode === 'after' && !proposal.value;
            button.setAttribute('aria-pressed', String(button.dataset.findMode === mode));
        }
        const value = mode === 'after' ? proposal.value : original;
        preview.show(blocked() ? null : value, {retry, defer: mode === 'after' && !retry});
        focusHit();
        update();
    }

    function describe(hit) {
        const {index, label, draft} = hit.field;
        return (index + 1) + '. ' + summary[index].type + ' · ' + label + (draft ? ' · Draft only' : '');
    }

    function snippet(hit) {
        const {start, end, field: {value}} = hit;
        const text = node('span');
        const before = Array.from(value.slice(Math.max(0, start - 70), start));
        const after = Array.from(value.slice(end, end + 100));
        text.append((start > 32 ? '…' : '') + before.slice(-32).join(''));
        const match = value.slice(start, end);
        const replacing = !skipped.has(hit) && replacement.value.trim() && replacement.value !== match;
        if (replacing) {
            if (match === value) text.className = 'find-full-change';
            const to = node('span', ' becomes ');
            to.className = 'visually-hidden';
            text.append(node('del', match), to, ' ', node('ins', replacement.value));
        } else text.append(node('mark', match));
        text.append(after.slice(0, 46).join('') + (value.length - end > 46 ? '…' : ''));
        return text;
    }

    // Only checked edits earlier in the same field shift this match.
    function location(hit) {
        const {field, start, end} = hit;
        if (field.description || field.path[0] === 'success_message') return;
        if (mode === 'before') return {text: field.value, start, end};
        const text = field.path.reduce((source, key) => source[key], proposal.blocks[field.index]);
        let offset = start;
        for (let i = current - 1; i >= 0 && hits[i].field === field; i--) {
            if (!skipped.has(hits[i])) offset += replacement.value.length - (hits[i].end - hits[i].start);
        }
        const length = skipped.has(hit) ? end - start : replacement.value.length;
        const changed = !skipped.has(hit) && field.value.slice(start, end) !== replacement.value;
        return {text, start: offset, end: offset + length, changed};
    }

    function focusHit(scroll = false) {
        const hit = hits[current];
        const count = hits.length;
        find('count').textContent = count === 1 ? '1 match' : hit ? (current + 1) + ' of ' + count + ' matches'
            : query.value.trim() ? 'No matches' : results.childElementCount ? 'Start with a heading' : 'Search this page';
        find('prev').disabled = find('next').disabled = count < 2;
        all.parentElement.hidden = !hit;
        all.checked = Boolean(count) && !skipped.size;
        all.indeterminate = skipped.size > 0 && skipped.size < count;
        for (const row of results.querySelectorAll('[data-hit]')) {
            const active = Number(row.dataset.hit) === current;
            row.querySelector('button').setAttribute('aria-current', String(active));
            if (active && scroll) row.scrollIntoView({block: 'nearest'});
        }
        preview.focus(hit?.field.index, hit && describe(hit), hit && location(hit));
    }

    function choose(index) {
        if (!hits.length) return;
        current = (index + hits.length) % hits.length;
        const next = Math.floor(current / pageSize);
        if (page !== next) {
            page = next;
            rows();
        }
        focusHit(true);
    }

    function drawSnippet(row, hit) {
        const button = row.querySelector('button');
        button.replaceChildren(node('strong', describe(hit)), snippet(hit));
        row.classList.toggle('is-skipped', skipped.has(hit));
    }

    function rows() {
        const start = page * pageSize;
        const guide = find('guide');
        results.replaceChildren();
        guide.hidden = Boolean(hits.length);
        if (!hits.length) {
            const hint = scope.hint();
            if (hint) {
                guide.textContent = hint;
            } else if (query.value.trim()) {
                guide.textContent = 'Try another phrase or change the search options. Links and page settings are outside this search.';
            } else if (!fields.length) {
                guide.textContent = 'Add text to a block to find it here.';
            } else {
                guide.textContent = 'Search block text, buttons and captions. Link addresses and page settings stay unchanged.';
                for (const field of fields) {
                    if (field.path[0] !== 'heading' || !scope.includes(field)) continue;
                    const i = field.index, block = blocks[i];
                    if (block.draft_only && !find('drafts').checked) continue;
                    const button = node('button');
                    button.type = 'button';
                    button.className = 'find-heading-choice';
                    button.append(node('span', String(i + 1)), node('strong', block.heading), node('small', summary[i].type));
                    button.addEventListener('click', () => {
                        query.value = block.heading;
                        search();
                        query.focus();
                        query.select();
                    });
                    results.append(button);
                }
            }
        }
        for (const [i, hit] of hits.slice(start, start + pageSize).entries()) {
            const index = start + i;
            const row = node('div');
            row.dataset.hit = index;
            const label = node('label');
            const input = node('input');
            input.type = 'checkbox';
            input.checked = !skipped.has(hit);
            input.setAttribute('aria-label', 'Include match ' + (index + 1) + ' in ' + describe(hit));
            label.append(input);
            const button = node('button');
            button.type = 'button';
            button.addEventListener('click', () => choose(index));
            input.addEventListener('change', () => {
                if (input.checked) skipped.delete(hit);
                else skipped.add(hit);
                current = index;
                drawSnippet(row, hit);
                refresh();
            });
            row.append(label, button);
            drawSnippet(row, hit);
            results.append(row);
        }
        panel.querySelector('.find-paging').hidden = hits.length <= pageSize;
        find('earlier').disabled = page === 0;
        find('later').disabled = start + pageSize >= hits.length;
        find('range').textContent = (start + 1) + '–' + Math.min(start + pageSize, hits.length);
    }

    function refresh() {
        proposal = plan();
        mode = proposal.value ? 'after' : 'before';
        display();
    }

    function search(keepSelection = false) {
        if (site) {
            const length = [...query.value.trim()].length;
            site.disabled = length === 0 || length > 120;
            find('length').hidden = length <= 120;
        }
        // Narrowing or expanding the search options must not silently
        // recheck matches after the author picked specific occurrences.
        if (!keepSelection) selection = null;
        else if (skipped.size || selection) {
            selection ??= new Map();
            for (const hit of hits) {
                if (!selection.has(hit.field)) selection.set(hit.field, new Set());
                const positions = selection.get(hit.field);
                if (skipped.has(hit)) positions.delete(hit.start);
                else positions.add(hit.start);
            }
        }
        const options = {
            sensitive: find('sensitive').checked, whole: find('whole').checked,
            descriptions: find('descriptions').checked, drafts: find('drafts').checked,
        };
        hits = scope.filter(findMatches(fields, query.value, options), options);
        skipped.clear();
        if (selection) {
            for (const hit of hits) if (!selection.get(hit.field)?.has(hit.start)) skipped.add(hit);
        }
        page = current = 0;
        rows();
        results.parentElement.scrollTop = 0;
        refresh();
    }

    function close() {
        lifetime.abort();
        signal.removeEventListener('abort', close);
        state.disconnect();
        panel.close();
        panel.remove();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        } else if ((event.target === query || event.target === replacement) && event.key === 'Enter') {
            event.preventDefault();
            choose(current + (event.shiftKey ? -1 : 1));
        }
    }

    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    // These are temporary review controls inside the page form.
    panel.addEventListener('input', event => event.stopPropagation());
    panel.addEventListener('change', event => event.stopPropagation());
    query.addEventListener('input', () => search());
    replacement.addEventListener('input', () => { rows(); refresh(); });
    for (const toggle of panel.querySelectorAll('.find-options input')) toggle.addEventListener('change', () => search(true));
    find('descriptions').parentElement.hidden = !fields.some(field => field.description);
    find('drafts').parentElement.hidden = !fields.some(field => field.draft);
    all.addEventListener('change', () => {
        skipped.clear();
        if (!all.checked) for (const match of hits) skipped.add(match);
        rows();
        refresh();
    });
    find('prev').addEventListener('click', () => choose(current - 1));
    find('next').addEventListener('click', () => choose(current + 1));
    find('earlier').addEventListener('click', () => choose((page - 1) * pageSize));
    find('later').addEventListener('click', () => choose((page + 1) * pageSize));
    for (const button of modes) button.addEventListener('click', () => {
        mode = button.dataset.findMode;
        display();
    });
    find('view').addEventListener('click', event => {
        const show = panel.dataset.view === 'matches';
        panel.dataset.view = show ? 'preview' : 'matches';
        event.currentTarget.textContent = show ? 'Matches' : 'Preview';
        event.currentTarget.setAttribute('aria-expanded', String(show));
    });
    find('retry').addEventListener('click', () => display(true));
    find('close').addEventListener('click', close);
    edit.addEventListener('click', () => {
        if (blocked()) return update();
        close();
        select(hits[current].field.index, hits[current]);
    });
    commit.addEventListener('click', () => {
        // Recheck the live receipt, page budget and exact previewed stack.
        const next = plan();
        if (!next.value || next.value !== preview.verified || mode !== 'after') return refresh();
        const active = hits[current].field.index;
        close();
        apply(next.blocks, next.changed.has(active) ? active : next.changed.values().next().value);
    });
    const state = new MutationObserver(refresh);
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    signal.addEventListener('abort', close, {once: true});
    find('page').textContent = field('title') || 'Untitled page';
    query.value = term;
    if (initial) {
        find('sensitive').checked = initial.sensitive;
        find('whole').checked = initial.whole;
    }
    panel.showModal();
    query.select();
    search();
}

import {historyReader} from './builder-canvas-history-reader.js?v=2';
import {historyPreview} from './builder-canvas-history-preview.js?v=photo-stack-release-composed-20261230';
import {historyText} from './builder-canvas-history-text.js?v=3';

// Blocks have no stable identity across revisions. Match by all editable
// values, counting repeated blocks separately and ignoring object key order.
const fingerprint = block => JSON.stringify(block, (_, value) =>
    value && typeof value === 'object' && !Array.isArray(value)
        ? Object.fromEntries(Object.keys(value).sort().map(key => [key, value[key]])) : value);

function compareBlocks(saved, editor) {
    const keys = saved.map(fingerprint);
    const current = editor.map(fingerprint);
    const remaining = current.slice();
    const matches = keys.map(key => {
        const at = remaining.indexOf(key);
        if (at >= 0) remaining[at] = null;
        return at;
    });
    // Suggest an insertion only when a single gap is unambiguous. A repeated
    // block can count as a match without being a safe placement reference.
    function anchor(i) {
        const key = keys[i];
        if (matches[i] < 0 || keys.indexOf(key) !== keys.lastIndexOf(key)
            || current.indexOf(key) !== current.lastIndexOf(key)) return null;
        return matches[i];
    }
    return matches.map((match, i) => {
        const left = i === 0 ? -1 : anchor(i - 1);
        const right = i === saved.length - 1 ? editor.length : anchor(i + 1);
        const gap = match < 0 && left !== null && right !== null && left + 1 === right;
        return {match, insertion: gap ? right : null};
    });
}

export function connectPageHistory({dialog, form, render, read, payload, signal, saving, prepare, recovery, apply}) {
    const template = dialog.querySelector('[data-page-history]');
    if (!template) return;
    for (const opener of dialog.querySelectorAll('[data-history-open]')) {
        opener.addEventListener('click', () => {
            if (dialog.querySelector('.page-history[open]')) return;
            prepare();
            const panel = template.content.querySelector('dialog').cloneNode(true);
            dialog.append(panel);
            openHistory({panel, form, render, read, payload, signal, saving, recovery, apply, opener, dialog});
        });
    }
}

function openHistory({panel, form, render, read, payload, signal, saving, recovery, apply, opener, dialog}) {
    const find = selector => panel.querySelector(selector);
    const field = name => form.elements.namedItem(name)?.value;
    const revision = field('access_revision');
    const original = payload.value;
    const editorBlocks = JSON.parse(original);
    const current = read();
    const reader = historyReader(form, panel.dataset.identity, revision, recovery.names);
    const versions = [];
    const picker = find('#history-version');
    const older = find('[data-history-older]');
    const newer = find('[data-history-newer]');
    const list = find('[data-history-list]');
    const summary = find('[data-history-summary]');
    const filter = find('[data-history-filter]');
    const several = find('[data-history-several]');
    const differences = find('[data-history-differences]');
    const clearPicked = find('[data-history-clear]');
    const selection = find('[data-history-selection]');
    const picked = new Set();
    const position = find('#history-position');
    const single = find('[data-history-apply]');
    const tryHere = find('[data-history-try]');
    const returnToVersion = find('[data-history-return]');
    const all = find('[data-history-all]');
    const confirm = find('[data-history-confirm]');
    const outcome = find('[data-history-outcome]');
    const expand = find('[data-history-expand]');
    const retry = find('[data-history-retry]');
    const fresh = find('[data-history-fresh]');
    const compare = panel.querySelectorAll('[data-history-view]');
    const lifetime = new AbortController();
    // The short layout scrolls as one panel instead of scrolling just the
    // comparison. A focused control can move outside its new scrollport.
    const recoverySection = find('.history-text');
    const keepFocusVisible = new ResizeObserver(() => {
        const active = document.activeElement;
        if (!recoverySection.contains(active) || !active.matches(':focus-visible') || !active.getClientRects().length) return;
        const bounds = active.getBoundingClientRect();
        const pane = recoverySection.parentElement.getBoundingClientRect();
        if (bounds.top < Math.max(0, pane.top) || bounds.bottom > Math.min(innerHeight, pane.bottom)) {
            active.scrollIntoView({block: 'nearest', inline: 'nearest', behavior: 'instant'});
        }
    });
    keepFocusVisible.observe(recoverySection.parentElement);
    keepFocusVisible.observe(recoverySection);
    lifetime.signal.addEventListener('abort', () => keepFocusVisible.disconnect(), {once: true});

    const preview = historyPreview({panel, render, signal: lifetime.signal, shortcuts, select: i => pick(i, true)});
    let request, timeout, selected, saved, pending, index = -1;
    let more = false;
    let comparison, manualPlacement = false;
    let view = 'saved';
    const text = historyText({
        panel, blocks: editorBlocks, labels: current.labels, problem: recovery.problem,
        apply: recover, back: () => returnToBlocks(),
        preview(blocks, focus, proposed, words, done) {
            run('Preparing preview…', async active => {
                await preview.show(blocks, proposed ? 'text' : 'editor', active, preview.offset());
                if (active.aborted) return;
                loading('');
                done(focus !== null && preview.highlight(focus, true, words));
            }, () => loadVersion(index));
        },
    });

    function returnToBlocks(message = '') {
        text.clear();
        run('Preparing preview…', async active => {
            await display('saved', active, 0);
            if (active.aborted) return;
            preview.highlight(selected, true);
            outcome.textContent = message;
            find('[data-history-text]').focus();
        }, () => loadVersion(index));
    }

    function close(returnFocus = true) {
        lifetime.abort();
        signal.removeEventListener('abort', dispose);
        stop();
        panel.close();
        panel.remove();
        if (!returnFocus || signal.aborted) return;
        (opener.getClientRects().length ? opener : dialog.querySelector('[data-canvas-pages]')).focus({preventScroll: true});
    }
    const dispose = () => close(false);
    signal.addEventListener('abort', dispose, {once: true});

    function expandPreview(expanded) {
        panel.toggleAttribute('data-expanded', expanded);
        expand.setAttribute('aria-pressed', String(expanded));
        expand.setAttribute('aria-label', expand.title = expanded ? 'Show history controls' : 'Expand preview');
        find('[data-history-expand] path').setAttribute('d', expanded
            ? 'M9 4v5H4m0 6h5v5m6 0v-5h5m0-6h-5V4'
            : 'M4 9V4h5M4 15v5h5m6 0h5v-5m0-6V4h-5');
        expand.focus();
    }

    function back() {
        if (panel.hasAttribute('data-expanded')) return expandPreview(false);
        if (text.active()) return returnToBlocks();
        if (!pending && view === 'placement' && !request?.signal.aborted) return switchView('saved', true);
        if (!pending && several.checked && !several.disabled) {
            setSeveral(false);
            several.focus();
            return;
        }
        if (!pending) return close();
        const button = pending.whole ? all : single;
        cancel();
        button.focus();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            back();
        } else if ((event.ctrlKey || event.metaKey) && ['z', 'y', 's'].includes(event.key.toLowerCase())) {
            event.preventDefault();
        }
    }

    function stop() {
        clearTimeout(timeout);
        request?.abort();
    }

    function blocked() {
        const state = saving.snapshot();
        if (state.busy) return 'busy';
        if (state.paused || revision !== field('access_revision') || payload.value !== original) return 'stale';
        if (field('access_visibility') === 'members') return 'members';
        return '';
    }

    function loading(note) {
        find('.site-design-loading').hidden = !note;
        find('[data-history-message]').textContent = note;
        find('[data-history-preview]').setAttribute('aria-busy', String(!!note));
        retry.hidden = fresh.hidden = true;
        for (const button of compare) button.disabled = !!note || !saved?.length;
        for (const button of list.children) button.disabled = !!note;
        filter.disabled = !!note;
        several.disabled = differences.disabled = clearPicked.disabled = !!note || view !== 'saved';
        find('[data-history-text]').disabled = !!note;
        find('[data-history-preview]').inert = !!note;
        single.disabled = position.disabled = all.disabled = tryHere.disabled = true;
    }

    function clearVersion() {
        text.clear();
        saved = comparison = null;
        filter.checked = false;
        filter.parentElement.hidden = true;
        setSeveral(false);
        several.parentElement.hidden = true;
        single.textContent = 'Insert block';
        summary.textContent = '';
        find('[data-history-date]').textContent = '';
        find('.history-placement').hidden = true;
        find('[data-history-block-switch]').hidden = false;
        view = 'saved';
        list.replaceChildren();
        find('[data-history-none]').hidden = true;
        find('[data-history-help]').textContent = '';
        preview.clear();
        const source = find('[data-history-view=saved]');
        source.setAttribute('aria-label', 'Saved');
        source.dataset.short = source.querySelector('span').textContent = 'Saved';
        for (const button of compare) button.setAttribute('aria-pressed', String(button === source));
    }

    function fail(reason, again) {
        stop();
        cancel();
        // A failed recheck must not leave a path back to cached blocks
        // through the placement preview or its keyboard shortcuts.
        clearVersion();
        const messages = {
            busy: 'A draft save is in progress. Try again when it finishes.',
            stale: 'The draft changed or saving paused. Your work is still in the editor. Open the latest draft to compare.',
            members: 'Page history is unavailable for members-only pages.',
            access: 'Check your session and website access before opening history.',
            unavailable: 'This version is unavailable. Only unrestricted versions with supported blocks and images can be used.',
            preview: 'These blocks could not be previewed. Choose another version or try again.',
        };
        loading(messages[reason] || 'History could not be verified. Your work is still in the editor.');
        find('[data-history-preview]').setAttribute('aria-busy', 'false');
        fresh.hidden = reason !== 'stale';
        retry.hidden = ['stale', 'members', 'access'].includes(reason);
        if (retry.hidden) {
            picker.disabled = older.disabled = newer.disabled = true;
            picker.replaceChildren();
        }
        retry.onclick = again;
    }

    async function run(note, action, again) {
        stop();
        cancel();
        const problem = blocked();
        if (problem) return fail(problem, again);
        const controller = request = new AbortController();
        loading(note);
        timeout = setTimeout(() => fail('timeout', again), 15000);
        try {
            await action(controller.signal);
            if (!controller.signal.aborted) clearTimeout(timeout);
        } catch (error) {
            if (!controller.signal.aborted) fail(error.message, again);
        }
    }

    const date = new Intl.DateTimeFormat('en', {month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC'});
    function dateLabel(entry) {
        // The database time has no timezone offset. Preserve its wall clock.
        const [day, time] = entry.date.split(' ');
        const stamp = Date.parse(day);
        return time && Number.isFinite(stamp) ? date.format(stamp) + ' · ' + time.slice(0, 5) : entry.date;
    }
    function label(entry) {
        const badge = entry.published ? ' · Published' : entry.id === revision ? ' · Latest' : '';
        return 'V' + entry.number + badge + ' · ' + dateLabel(entry);
    }

    function loadVersion(next) {
        const again = () => loadVersion(next);
        const origin = document.activeElement;
        clearVersion();
        run('Loading saved blocks…', async active => {
            if (next >= versions.length) {
                const page = await reader.versions(active, versions.at(-1)?.id);
                if (active.aborted) return;
                for (const version of page.versions) {
                    versions.push(version);
                    picker.add(new Option(label(version), version.id));
                }
                more = page.more;
                if (index === -1 && versions.length > 1 && form.dataset.unsaved !== 'true') next = 1;
            }
            index = picker.selectedIndex = next;
            picker.disabled = false;
            older.disabled = !more && next === versions.length - 1;
            newer.disabled = next === 0;
            if ((origin === older || origin === newer) && origin.disabled) picker.focus();
            find('[data-history-date]').textContent = dateLabel(versions[index]);
            const blocks = await reader.blocks(active, versions[index].id);
            if (active.aborted) return;
            saved = blocks;
            comparison = compareBlocks(saved, editorBlocks);
            let different = 0;
            for (const [i, block] of saved.entries()) {
                const {match} = comparison[i];
                if (match < 0) different++;
                const button = document.createElement('button');
                button.type = 'button';
                const number = document.createElement('span');
                number.textContent = i + 1;
                const title = document.createElement('strong');
                title.textContent = block.heading || recovery.names[block.type];
                const note = document.createElement('small');
                const hidden = block.draft_only ? ' · Draft only' : block.enabled === false ? ' · Paused' : '';
                note.textContent = recovery.names[block.type] + hidden + (match < 0 ? ' · Different' : ' · Matches #' + (match + 1));
                button.toggleAttribute('data-different', match < 0);
                button.append(number, title, note);
                button.addEventListener('click', () => pick(i));
                list.append(button);
            }
            selected = 0;
            filter.parentElement.hidden = !different || different === saved.length;
            several.parentElement.hidden = saved.length < 2;
            differences.hidden = !different;
            summary.textContent = !saved.length ? '' : identical() ? 'These blocks match your editor.'
                : different ? different + ' of ' + saved.length + (different === 1 ? ' differs' : ' differ') + ' from the editor.'
                    : 'The order or number of blocks differs.';
            const source = find('[data-history-view=saved]');
            source.setAttribute('aria-label', 'Version ' + versions[index].number);
            source.dataset.short = 'V' + versions[index].number;
            source.querySelector('span').textContent = source.getAttribute('aria-label');
            find('[data-history-none]').hidden = saved.length !== 0;
            find('.history-blocks').scrollTop = 0;
            await display('saved', active, 0);
        }, again);
    }

    function identical() {
        return fingerprint(saved) === fingerprint(editorBlocks);
    }

    async function display(next, active, scroll) {
        view = next;
        find('.history-placement').hidden = view !== 'placement';
        find('[data-history-block-switch]').hidden = view === 'placement';
        for (const button of compare) button.setAttribute('aria-pressed', String(button.dataset.historyView === view));
        const blocks = view === 'placement' ? plan(false).candidate : view === 'editor' ? editorBlocks : saved;
        await preview.show(blocks, view, active, scroll);
        if (active.aborted) return;
        loading('');
        if (saved.length) choose(selected, false, false);
    }

    function switchView(next, reveal = false) {
        const offset = preview.offset();
        const focus = document.activeElement;
        const returning = view === 'placement';
        run('Preparing preview…', async active => {
            await display(next, active, offset);
            if (active.aborted) return;
            if (reveal) choose(selected);
            if (returning && next === 'saved' && focus === returnToVersion) tryHere.focus({preventScroll: true});
            else if (document.activeElement === document.body && panel.contains(focus)) focus.focus({preventScroll: true});
        }, () => loadVersion(index));
    }

    function filterList() {
        Array.from(list.children).forEach((button, i) => {
            button.hidden = filter.checked && comparison[i].match >= 0;
        });
    }

    // A press changes membership. Repainting the selected row after a
    // preview, filter or position change must never toggle it a second time.
    function pick(i, fromFrame = false) {
        if (!saved?.[i] || request?.signal.aborted || list.children[i].disabled) return;
        if (several.checked) {
            if (picked.has(i)) picked.delete(i);
            else picked.add(i);
        }
        choose(i, fromFrame);
    }

    function setSeveral(enabled) {
        several.checked = enabled;
        picked.clear();
        panel.toggleAttribute('data-picking', enabled);
        find('.history-pick-actions').hidden = selection.hidden = !enabled;
        find('[data-history-count]').textContent = 'Blocks';
        selection.textContent = '';
        all.hidden = enabled;
        find('label[for=history-position]').textContent = enabled ? 'Insert selected blocks' : 'Where to put the block';
        // Copies only. No group operation can overwrite an existing block.
        const replace = position.querySelector('[data-replace]');
        if (replace) replace.disabled = replace.hidden = enabled;
        if (enabled && (!manualPlacement || replacing())) {
            position.value = 'insert:' + (current.labels.length ? current.index + 1 : 0);
        }
        if (saved?.length) choose(selected, false, false);
    }

    function selectionStatus() {
        const count = picked.size;
        const hidden = Array.from(picked).filter(i => list.children[i].hidden).length;
        find('[data-history-count]').textContent = count + ' selected';
        clearPicked.disabled = !count || view !== 'saved';
        differences.disabled = view !== 'saved' || comparison.every(({match}, i) => match >= 0 || picked.has(i));
        selection.textContent = count
            ? 'Add ' + count + ' in saved order' + (hidden ? ' · ' + hidden + ' hidden by filter' : '')
                + ' · ' + (count + editorBlocks.length) + ' of 30 blocks'
            : 'Choose blocks in the list or preview.';
    }

    function choose(i, fromFrame = false, reveal = true) {
        if (!saved?.[i] || request?.signal.aborted) return;
        cancel();
        selected = i;
        if (filter.checked && comparison[i].match >= 0) {
            filter.checked = false;
            filterList();
        }
        const suggestion = comparison[i].insertion;
        if (!manualPlacement && !several.checked) {
            const after = current.labels.length ? current.index + 1 : 0;
            position.value = 'insert:' + (suggestion ?? after);
        }
        if (view !== 'saved' && reveal) return switchView('saved', true);
        const multi = several.checked;
        Array.from(list.children).forEach((button, at) => button.setAttribute('aria-pressed', String(multi ? picked.has(at) : i === at)));
        if (multi) selectionStatus();
        if (fromFrame && !panel.hasAttribute('data-expanded')) list.children[i].scrollIntoView({block: 'nearest'});
        const placement = view === 'placement';
        const proposal = plan(false);
        const marked = !multi || view === 'editor' ? []
            : placement ? proposal.indices.map((_, at) => proposal.focus + at) : proposal.indices;
        const firstVisible = preview.mark(marked);
        const target = placement ? firstVisible ?? proposal.focus : i;
        const shown = view !== 'editor' && preview.highlight(target, placement || (!fromFrame && reveal), null, !multi || marked.includes(target));
        if (view === 'saved' && !multi) text.offer(saved[selected], versions[index].number, selected);
        else find('[data-history-text]').hidden = true;
        position.disabled = view === 'editor';
        all.disabled = multi || view !== 'saved' || identical();
        const issue = reason(proposal);
        single.disabled = view === 'editor' || !!issue;
        tryHere.disabled = single.disabled || (multi ? firstVisible === null : !shown);
        tryHere.hidden = placement;
        single.textContent = multi ? (picked.size ? 'Insert ' + picked.size + (picked.size === 1 ? ' block' : ' blocks') : 'Insert selected')
            : replacing() ? 'Replace block…' : 'Insert block';
        const groupHelp = firstVisible === null ? 'These blocks have no visible preview. Their settings will be kept.'
            : placement ? 'Preview only. Insert to update the editor.' : 'Insert copies together. Undo removes the group in one step.';
        find('[data-history-help]').textContent = view === 'editor' ? 'Return to the saved version to recover blocks.'
            : issue || (multi ? groupHelp : !shown ? 'This block has no visible preview. Its settings will be kept.'
                : placement ? 'Preview only. Apply the change to edit this block on your page.'
                    : !manualPlacement && suggestion !== null ? 'Suggested from the saved block order. You can change the position or undo the edit.'
                        : 'Uses your current page settings. You can undo this edit before saving.');
        if (multi && view !== 'editor' && !issue && proposal.conflicts) {
            find('[data-history-help]').textContent += ' Existing section IDs stay on the page. Copies omit duplicate IDs.';
        }
    }

    function replacing() {
        return position.value.startsWith('replace');
    }

    function reason(proposal = plan(false)) {
        if (several.checked) {
            if (!picked.size) return 'No blocks selected.';
            if (replacing()) return 'Choose where to insert the copies.';
            if (proposal.candidate.length > 30) {
                const extra = proposal.candidate.length - 30;
                return 'This page can hold 30 blocks. Deselect ' + extra + ' to fit.';
            }
            if (proposal.candidate.filter(block => block.type === 'form').length > 1) {
                return 'This page already has a contact form. Deselect the saved form to continue.';
            }
            return recovery.problem(proposal.candidate);
        }
        const target = Number(position.value.split(':')[1]);
        const block = saved[selected];
        if (replacing() && fingerprint(block) === fingerprint(editorBlocks[target])) return 'These two blocks already match.';
        if (!replacing() && editorBlocks.length >= 30) return 'This page has 30 blocks. Choose a block to replace.';
        if (block.type === 'form' && editorBlocks.some((b, i) => b.type === 'form' && (!replacing() || i !== target))) {
            return 'This page already has a contact form. Replace that form or choose another block.';
        }
        return '';
    }

    function cancel() {
        pending = null;
        confirm.hidden = true;
        outcome.textContent = '';
        find('[data-history-options]').hidden = false;
    }

    function plan(whole) {
        if (whole) return {whole, candidate: saved, focus: selected};
        const focus = Number(position.value.split(':')[1]);
        const candidate = editorBlocks.slice();
        const indices = several.checked ? [...picked].sort((a, b) => a - b) : [selected];
        const remove = replacing() && !several.checked ? 1 : 0;
        const anchors = new Set(candidate.filter((_, i) => !remove || i !== focus).map(block => block.anchor));
        let conflicts = false;
        const copies = indices.map(i => {
            const copy = {...saved[i]};
            if (copy.anchor && anchors.has(copy.anchor)) {
                conflicts = true;
                delete copy.anchor;
            }
            if (copy.anchor) anchors.add(copy.anchor);
            return copy;
        });
        candidate.splice(focus, remove, ...copies);
        return {whole, candidate, focus, indices, conflicts};
    }

    function propose(whole) {
        if (!saved?.length || (whole ? all.disabled : single.disabled)) return;
        const proposal = plan(whole);
        if (!whole && reason(proposal)) return;
        if (!whole && !replacing()) return recover(proposal);
        pending = proposal;
        find('#history-question').textContent = whole ? 'Replace all ' + editorBlocks.length + ' blocks?' : 'Replace ' + current.labels[proposal.focus] + '?';
        find('#history-impact').textContent = 'This changes the editor only. Your page settings stay in place. Use Undo to go back.';
        find('[data-history-replace]').textContent = whole ? 'Replace all blocks' : 'Replace block';
        confirm.hidden = false;
        find('[data-history-options]').hidden = true;
        find('[data-history-cancel]').focus();
    }

    function recover({candidate, focus}) {
        const version = versions[index];
        run('Checking this version…', async active => {
            // Recheck access, current revision and media before changing the editor.
            const verified = await reader.blocks(active, version.id);
            if (active.aborted) return;
            const problem = blocked();
            if (problem || fingerprint(verified) !== fingerprint(saved)) throw new Error(problem || 'stale');
            const issue = recovery.problem(candidate);
            if (issue) {
                if (text.active()) return returnToBlocks(issue);
                loading('');
                choose(selected, false, false);
                outcome.textContent = issue;
                return;
            }
            close(false);
            apply(candidate, focus);
        }, () => loadVersion(index));
    }

    find('.history-page-title').textContent = field('title');
    fresh.href = form.action + '#design';
    position.add(new Option('At the beginning', 'insert:0'));
    for (const [action, group, prefix] of [['insert', 'Insert a copy', 'After '], ['replace', 'Replace a block', 'Replace ']]) {
        const choices = document.createElement('optgroup');
        choices.label = group;
        if (action === 'replace') choices.dataset.replace = '';
        current.labels.forEach((name, i) => choices.append(new Option(prefix + name, action + ':' + (action === 'insert' ? i + 1 : i))));
        if (choices.children.length) position.append(choices);
    }
    position.selectedIndex = current.labels.length ? current.index + 1 : 0;
    several.addEventListener('change', () => setSeveral(several.checked));
    differences.addEventListener('click', () => {
        const first = comparison.findIndex(({match}, i) => match < 0 && !picked.has(i));
        if (first < 0) return;
        comparison.forEach(({match}, i) => { if (match < 0) picked.add(i); });
        choose(first);
        if (differences.disabled) clearPicked.focus({preventScroll: true});
    });
    clearPicked.addEventListener('click', () => {
        picked.clear();
        choose(selected, false, false);
        several.focus();
    });
    filter.addEventListener('change', () => {
        filterList();
        if (list.children[selected].hidden) choose(comparison.findIndex(row => row.match < 0));
        else if (several.checked) selectionStatus();
        find('.history-blocks').scrollTop = 0;
    });
    position.addEventListener('change', () => {
        manualPlacement = true;
        if (view === 'placement') switchView(reason() ? 'saved' : 'placement');
        else choose(selected, false, false);
    });
    tryHere.addEventListener('click', () => switchView('placement'));
    returnToVersion.addEventListener('click', () => switchView('saved', true));
    expand.addEventListener('click', () => expandPreview(!panel.hasAttribute('data-expanded')));
    single.addEventListener('click', () => propose(false));
    all.addEventListener('click', () => propose(true));
    find('[data-history-replace]').addEventListener('click', () => recover(pending));
    find('[data-history-cancel]').addEventListener('click', back);
    find('[data-design-close]').addEventListener('click', back);
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); back(); });
    older.addEventListener('click', () => loadVersion(index + 1));
    newer.addEventListener('click', () => loadVersion(index - 1));
    picker.addEventListener('change', () => loadVersion(picker.selectedIndex));
    for (const button of compare) {
        button.addEventListener('click', () => switchView(button.dataset.historyView));
    }
    panel.showModal();
    loadVersion(0);
}

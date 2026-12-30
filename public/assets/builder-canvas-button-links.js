import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {buttonRows, buttonProposal, describeLinks, destinations, labelLimit, labelProblem} from './builder-canvas-button-targets.js?v=2';
import {buttonPreview} from './builder-canvas-button-preview.js?v=photo-stack-release-composed-20261230';

const count = (n, noun) => n + ' ' + noun + (n === 1 ? '' : 's');

export function connectButtonReview(tools, {sections, saved, showButton, publish}) {
    const {form, dialog, signal} = tools;
    const source = dialog.querySelector('[data-button-review]');
    const settings = dialog.querySelector('[data-links-open]');
    const review = dialog.querySelector('[data-release-links]');
    const publicPage = () => form.elements.namedItem('access_visibility')?.value !== 'members';

    function open(event) {
        const opener = event.currentTarget;
        if (!publicPage() || opener.hidden || dialog.querySelector('.button-review[open]')) return;
        const snapshot = sections.start();
        const rows = buttonRows(snapshot);
        if (!rows.length) return;
        const panel = source.content.firstElementChild.cloneNode(true);
        dialog.append(panel);
        openLinks(tools, {snapshot, rows, panel, saved, opener, showButton, publish, fromRelease: opener === review});
    }

    function availability() {
        settings.hidden = !publicPage() || !tools.read().blocks.length || !buttonRows(sections.start()).length;
    }
    dialog.addEventListener('builder:inspect-tools', availability, {signal});
    const drawer = new MutationObserver(availability);
    drawer.observe(settings.closest('[data-visual-page]'), {attributeFilter: ['hidden']});
    signal.addEventListener('abort', () => drawer.disconnect(), {once: true});
    for (const trigger of [settings, review]) trigger.addEventListener('click', open, {signal});
    form.elements.namedItem('access_visibility')?.addEventListener('change', availability, {signal});

    // Opening Before you publish never causes a new render or a save.
    return doc => {
        review.hidden = true;
        if (!publicPage() || !tools.read().blocks.length) return;
        const snapshot = sections.start();
        const rows = buttonRows(snapshot);
        if (!rows.length) return;
        review.hidden = false;
        let hint = count(rows.length, 'button') + ' on this page';
        if (doc) {
            describeLinks(rows, destinations(snapshot, saved, doc), snapshot.path);
            const checks = rows.filter(row => row.status.check).length;
            if (checks) hint = checks + ' of ' + rows.length + ' to check';
            review.toggleAttribute('data-check', Boolean(checks));
        } else review.removeAttribute('data-check');
        review.querySelector('small').textContent = hint;
    };
}

function openLinks({dialog, form, signal, saving, payload, render, recovery, apply}, options) {
    const {snapshot, rows, panel, saved, opener, fromRelease, showButton, publish} = options;
    const find = key => panel.querySelector('[data-links-' + key + ']');
    const blocked = orderGuard({form, payload, saving}, 'Button links');
    const watch = new MutationObserver(update);
    const search = find('search');
    const list = find('list');
    const filters = panel.querySelectorAll('[data-links-filter]');
    const destination = find('destination');
    const wording = find('text');
    const view = find('view');
    const save = find('apply');
    const undo = find('undo');
    const changes = new Map();
    const history = [];
    const targetFor = row => changes.get(row)?.target;
    const textFor = row => changes.get(row)?.label ?? row.label;
    const needsCheck = row => row.status?.check && !targetFor(row);
    const invalid = () => rows.find(row => labelProblem(row, changes.get(row)?.label));
    let typing;
    let current = rows[0];
    let scope = 'all';
    let matches = [];
    let targets, verified;
    let message = '';
    const preview = buttonPreview({panel, rows, render, changes, choose, shortcuts,
        ready(serialized, doc) {
            const issue = blocked();
            if (issue) return preview.fail(issue, saving.snapshot().busy);
            if (!targets) {
                targets = destinations(snapshot, saved, doc);
                search.disabled = false;
                describeLinks(rows, targets, snapshot.path);
                current = rows.find(row => row.status.check) || current;
                refresh();
            }
            verified = serialized;
            message = '';
            update();
        },
        failed(reason) {
            verified = null;
            message = reason;
            update();
        },
    });

    function close() {
        signal.removeEventListener('abort', close);
        watch.disconnect();
        preview.close();
        panel.close();
        panel.remove();
        if (!signal.aborted && opener.isConnected) opener.focus({preventScroll: true});
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.ctrlKey || event.metaKey) {
            const key = event.key.toLowerCase();
            if (key === 's' || (event.target !== search && event.target !== wording && ['z', 'y'].includes(key))) event.preventDefault();
        }
    }

    function showPreview(on) {
        panel.toggleAttribute('data-previewing', on);
        view.setAttribute('aria-expanded', String(on));
        view.textContent = on ? 'Links' : 'Preview';
        preview.fit();
    }

    function matching(target) {
        // An explicit edit on a different row always wins over a later
        // bulk change. Never turn a button into a link to its own block.
        return rows.filter(row => row !== current && row.url === current.url &&
            !targetFor(row) && row.index !== target?.index);
    }

    function editLabel() {
        const label = changes.get(current)?.label;
        const problem = labelProblem(current, label);
        find('wording').hidden = false;
        if (typing !== current) wording.value = textFor(current);
        wording.setAttribute('aria-invalid', String(Boolean(problem)));
        find('count').textContent = textFor(current).length + ' / ' + labelLimit(current);
        find('note').textContent = problem;
        find('note').hidden = !problem;
        find('selected').hidden = label === undefined;
        find('selected').textContent = current.label;
    }

    function edit() {
        find('edit').hidden = !current;
        if (!current) return;
        find('source').textContent = current.source;
        editLabel();
        const original = find('original');
        original.parentElement.hidden = !changes.has(current) && current.url.length < 24;
        original.textContent = current.url;
        original.scrollTop = 0;
        const target = targetFor(current);
        destination.replaceChildren(new Option('Keep ' + current.url, ''));
        const groups = new Map();
        for (const choice of targets.values()) {
            if (choice.url === current.url || choice.index === current.index) continue;
            if (!groups.has(choice.group)) {
                const group = document.createElement('optgroup');
                group.label = choice.group;
                destination.append(group);
                groups.set(choice.group, group);
            }
            groups.get(choice.group).append(new Option(choice.title, choice.url));
        }
        destination.value = target?.url || '';
        destination.disabled = destination.options.length < 2;
        const others = matching(target).length;
        const same = find('same');
        same.hidden = !target || !others;
        same.textContent = 'Also change ' + count(others, 'matching button');
        const description = find('description');
        if (target?.create) description.textContent = 'Adds the section address ' + target.url + ' when applied.';
        else if (target) description.textContent = 'New link · ' + target.url;
        else if (destination.disabled) description.textContent = 'Open Content to set a web, email or phone link.';
        else if (current.status.check) description.textContent = 'Choose a listed destination or check this address in website review.';
        else if (others) description.textContent = count(others, 'other button') + (others === 1 ? ' uses' : ' use') + ' this address.';
        else description.textContent = 'For a web, email or phone link, open Content.';
    }

    function select(row, scroll) {
        if (row !== current) typing = null;
        current = row;
        for (const [i, button] of Array.from(list.children).entries()) {
            if (!matches[i]) continue;
            button.setAttribute('aria-pressed', String(matches[i] === current));
            button.tabIndex = matches[i] === current ? 0 : -1;
        }
        if (current && scroll && list.clientWidth) {
            list.children[matches.indexOf(current)].scrollIntoView({block: 'nearest'});
        }
        edit();
        find('label').textContent = current ? textFor(current) : 'No matching buttons';
        find('url').textContent = current ? targetFor(current)?.url || current.url : '';
        find('prev').disabled = !current || matches[0] === current;
        find('next').disabled = !current || matches.at(-1) === current;
        update();
    }

    function choose(row) {
        if (!matches.includes(row)) {
            scope = 'all';
            search.value = '';
            current = row;
            refresh();
        } else select(row, true);
    }

    function refresh() {
        const checks = rows.filter(needsCheck);
        const groups = {all: rows, check: checks, changes: rows.filter(row => changes.has(row))};
        if (!groups[scope].length) scope = 'all';
        for (const filter of filters) {
            const key = filter.dataset.linksFilter;
            filter.setAttribute('aria-pressed', String(key === scope));
            filter.querySelector('span').textContent = groups[key].length;
            filter.disabled = !groups[key].length;
        }
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        matches = groups[scope].filter(row => {
            const text = [row.source, row.label, textFor(row), row.url, targetFor(row)?.url].join(' ').toLowerCase();
            return terms.every(term => text.includes(term));
        });
        list.replaceChildren(...matches.map(row => {
            const button = document.createElement('button');
            button.type = 'button';
            const title = document.createElement('strong');
            const url = document.createElement('bdi');
            const status = document.createElement('small');
            const context = document.createElement('span');
            title.dir = 'auto';
            title.textContent = textFor(row) || row.label;
            url.textContent = targetFor(row)?.url || row.url;
            context.textContent = row.source;
            const problem = labelProblem(row, changes.get(row)?.label);
            const check = problem || needsCheck(row);
            status.textContent = problem ? 'Fix text' : changes.has(row) && !check ? 'Changed' : row.status.label;
            button.toggleAttribute('data-changed', changes.has(row) && !check);
            button.toggleAttribute('data-check', Boolean(check));
            button.append(title, status, url, context);
            button.addEventListener('click', event => {
                select(row, false);
                const control = destination.disabled ? wording : destination;
                if (!event.detail) control.focus();
                else control.scrollIntoView({block: 'nearest'});
            });
            return button;
        }));
        if (!matches.length) {
            const clear = document.createElement('button');
            clear.type = 'button';
            clear.textContent = 'No results. Clear search';
            clear.addEventListener('click', () => { search.value = ''; refresh(); search.focus(); });
            list.append(clear);
        }
        if (typing && !matches.includes(typing)) {
            // Changing the very words we searched for must not switch fields mid-keystroke.
            search.value = '';
            scope = 'all';
            return refresh();
        }
        select(matches.includes(current) ? current : matches[0], !typing);
    }

    function update() {
        const issue = blocked();
        const changed = changes.size;
        const active = current && verified && !issue;
        wording.readOnly = Boolean(issue);
        save.disabled = !changed || !verified || Boolean(issue);
        save.textContent = changed ? 'Apply ' + changed : 'Apply';
        save.setAttribute('aria-label', 'Apply ' + count(changed, 'change'));
        undo.hidden = !history.length;
        find('fix').hidden = !invalid();
        find('content').hidden = Boolean(changed);
        find('content').disabled = Boolean(issue);
        find('retry').disabled = Boolean(issue);
        find('reload').hidden = !message || Boolean(issue) || find('retry').hidden;
        const left = rows.filter(needsCheck).length;
        const summary = count(changed, 'change') + ' ready' + (left ? ' · ' + left + ' to check' : '');
        find('notice').textContent = issue || message || (!verified ? 'Checking the preview…' : changed ? summary :
            'Check buttons in this draft. Website review checks saved pages and redirects.');
        find('locate').disabled = !active;
        const target = targetFor(current) || current?.status?.target;
        find('target').hidden = !active || target?.index === undefined;
        preview.highlight(current);
    }

    function proposal() {
        const issue = blocked();
        if (issue) return {issue};
        const problem = invalid();
        if (problem) return {issue: labelProblem(problem, changes.get(problem).label)};
        const blocks = buttonProposal(snapshot.json, changes);
        return {blocks, serialized: JSON.stringify(blocks), issue: changes.size && recovery.problem(blocks)};
    }

    function check(delay = 0) {
        verified = null;
        message = '';
        const {issue, serialized} = proposal();
        if (issue) return preview.fail(issue, !invalid() && saving.snapshot().busy);
        preview.show(serialized, delay);
        update();
    }

    function stage(items, patch) {
        if (!items.length) return;
        const issue = blocked();
        if (issue) {
            wording.value = textFor(current);
            return preview.fail(issue, saving.snapshot().busy);
        }
        const editingText = 'label' in patch;
        if (!editingText || typing !== current) {
            history.push({row: current, before: items.map(row => [row, changes.get(row)])});
        }
        typing = editingText ? current : null;
        for (const row of items) {
            const change = {...changes.get(row), ...patch};
            if (change.label === undefined && !change.target) changes.delete(row);
            else changes.set(row, change);
        }
        if ((scope === 'check' && !needsCheck(current)) || (scope === 'changes' && !changes.has(current))) scope = 'all';
        verified = null;
        refresh();
        check(editingText ? 300 : 0);
    }

    function step(offset) {
        const next = matches[matches.indexOf(current) + offset];
        if (!next) return;
        select(next, true);
        if (find(offset < 0 ? 'prev' : 'next').disabled) find(offset < 0 ? 'next' : 'prev').focus();
    }

    for (const filter of filters) filter.addEventListener('click', () => {
        scope = filter.dataset.linksFilter;
        search.value = '';
        refresh();
    });
    search.addEventListener('input', refresh);
    search.addEventListener('keydown', event => {
        if (!event.isComposing && ['ArrowDown', 'Enter'].includes(event.key)) {
            event.preventDefault();
            list.firstElementChild?.focus();
        }
    });
    list.addEventListener('keydown', event => {
        const index = Array.from(list.children).indexOf(event.target);
        if (index < 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const next = {ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: matches.length - 1}[event.key];
        if (typeof next !== 'number') return;
        event.preventDefault();
        list.children[next]?.focus();
    });
    wording.addEventListener('input', () => {
        if (!current) return;
        const value = wording.value.trim();
        stage([current], {label: value === current.label ? undefined : value});
    });
    wording.addEventListener('blur', () => { typing = null; });
    wording.addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing) return;
        event.preventDefault();
        if (wording.getAttribute('aria-invalid') !== 'true' && !destination.disabled) destination.focus();
    });
    find('fix').addEventListener('click', () => {
        const row = invalid();
        if (row) choose(row);
        showPreview(false);
        wording.focus();
    });
    destination.addEventListener('change', () => {
        const target = targets.get(destination.value);
        if (current && (!destination.value || target && target.index !== current.index)) stage([current], {target});
    });
    find('same').addEventListener('click', () => {
        const target = targetFor(current);
        if (target) stage(matching(target), {target});
        destination.focus();
    });
    undo.addEventListener('click', () => {
        const step = history.pop();
        for (const [row, change] of step.before) {
            if (change) changes.set(row, change);
            else changes.delete(row);
        }
        verified = null;
        scope = 'all';
        search.value = '';
        current = step.row;
        refresh();
        check();
        if (undo.hidden) (destination.disabled ? wording : destination).focus();
    });
    find('content').addEventListener('click', () => {
        if (!current || blocked() || changes.size) return;
        close();
        if (fromRelease) dialog.querySelector('[data-release-panel]').close();
        showButton(current.index, current.entry);
    });
    find('prev').addEventListener('click', () => step(-1));
    find('next').addEventListener('click', () => step(1));
    find('target').addEventListener('click', () => {
        preview.highlight(current, targetFor(current) || current.status.target);
    });
    view.addEventListener('click', () => showPreview(!panel.hasAttribute('data-previewing')));
    for (const retry of [find('retry'), find('reload')]) retry.addEventListener('click', () => {
        find('close').focus();
        check();
    });
    save.addEventListener('click', () => {
        const {issue, blocks, serialized} = proposal();
        if (issue || !verified || serialized !== verified || !changes.size) {
            return preview.fail(issue || 'The draft changed. Reopen Button links.', false);
        }
        const focus = changes.has(current) ? current : changes.keys().next().value;
        close();
        if (fromRelease) dialog.querySelector('[data-release-panel]').close();
        apply(blocks, focus.index);
        if (fromRelease) publish();
    });
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    find('close').addEventListener('click', close);
    signal.addEventListener('abort', close, {once: true});
    watch.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    find('title').textContent = form.elements.namedItem('title').value || 'Untitled page';
    find('edit').hidden = true;
    search.disabled = true;
    for (const filter of filters) filter.disabled = true;
    panel.showModal();
    check();
}

import {tryText} from './builder-canvas-try-text.js?v=2';
import {orderGuard} from './builder-canvas-order-tools.js?v=1';
import {fitPreview} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';
import {loadBlockFrame} from './builder-canvas-block-preview.js?v=photo-stack-release-composed-20261230';

// While comparing, keep at most two independent, inert previews. Changing
// the active side or device never needs another request.
function previewPane({panel, entry, plan, render, shortcuts, resize, update, words}) {
    const paper = panel.querySelector('[data-try-pane]').content.firstElementChild.cloneNode(true);
    const viewport = paper.querySelector('[data-try-frame]');
    const overlay = paper.querySelector('.try-overlay');
    const status = paper.querySelector('p');
    const retry = paper.querySelector('[data-try-retry]');
    const tab = document.createElement('button');
    tab.type = 'button';
    const letter = document.createElement('b');
    const title = document.createElement('span');
    title.textContent = entry.title;
    tab.append(letter, title);
    let controller, timer, section, verified, lastSize;

    function cancel(keepImage = false) {
        clearTimeout(timer);
        controller?.abort();
        section = verified = lastSize = null;
        // Keep the last picture behind a busy label while typing. It cannot
        // receive input or be selected, and carries no verification marker.
        const frame = keepImage && viewport.querySelector('iframe:not([hidden])');
        overlay.toggleAttribute('data-refresh', Boolean(frame));
        if (frame) {
            frame.inert = true;
            frame.contentDocument.querySelector('[data-try-block]')?.removeAttribute('data-try-block');
        } else viewport.replaceChildren();
        viewport.setAttribute('aria-busy', 'false');
    }

    function fail(issue, again = true) {
        cancel();
        status.textContent = issue;
        overlay.hidden = false;
        retry.hidden = !again;
        update();
    }

    // Drop the previous receipt immediately, even during the typing delay.
    function queue() {
        cancel(true);
        viewport.setAttribute('aria-busy', 'true');
        status.textContent = 'Updating preview…';
        overlay.hidden = false;
        retry.hidden = true;
        update();
        timer = setTimeout(() => show(true), 280);
    }

    async function show(refresh = false) {
        cancel(refresh === true);
        const {issue, blocks, offset, local} = plan(entry);
        if (issue) return fail(issue, !local);
        if (document.activeElement === retry) panel.querySelector('[data-try-close]').focus();
        const serialized = JSON.stringify(blocks);
        controller = new AbortController();
        const {signal} = controller;
        viewport.setAttribute('aria-busy', 'true');
        overlay.hidden = false;
        status.textContent = 'Preparing preview…';
        retry.hidden = true;
        update();
        timer = setTimeout(() => fail('This preview took too long. Your draft is unchanged.'), 15000);
        try {
            const result = await loadBlockFrame({render, viewport, signal, retain: refresh === true,
                blocks: serialized, title: 'Page with ' + entry.title});
            if (signal.aborted) return;
            if (result.issue) return fail(result.issue);
            const current = plan(entry);
            if (current.issue) return fail(current.issue);
            const {doc, frame} = result;
            const targets = doc.querySelectorAll('main [data-canvas-block="' + offset + '"]');
            if (current.offset !== offset || JSON.stringify(current.blocks) !== serialized ||
                targets.length !== 1 || targets[0].dataset.layout !== entry.content.style.layout ||
                !words.matches(entry, targets[0])) {
                return fail('This preview did not match the requested block.');
            }
            clearTimeout(timer);
            doc.addEventListener('keydown', shortcuts);
            section = targets[0];
            section.setAttribute('data-try-block', '');
            const style = doc.createElement('style');
            style.textContent = '[data-try-block]{outline:2px solid #bf1835;outline-offset:-2px}' +
                '[data-try-block][data-alternative]{outline-color:#73717b;outline-style:dashed;cursor:pointer}';
            doc.addEventListener('click', event => {
                if (paper.hasAttribute('data-active')) return;
                event.preventDefault();
                tab.click();
            });
            doc.head.append(style);
            frame.hidden = false;
            result.previous?.remove();
            overlay.hidden = true;
            viewport.setAttribute('aria-busy', 'false');
            verified = serialized;
            resize();
            update();
        } catch {
            if (!signal.aborted) fail('Preview unavailable. Check your connection and try again.');
        }
    }

    function fit(size, active, name) {
        letter.textContent = name;
        tab.setAttribute('aria-pressed', String(active));
        section?.toggleAttribute('data-alternative', !active);
        if (!viewport.clientWidth) return '';
        const width = fitPreview(viewport, size);
        const dimensions = [size, viewport.clientWidth, viewport.clientHeight].join('/');
        // Choosing the other side must not move a page the author scrolled.
        if (section && lastSize !== dimensions) {
            lastSize = dimensions;
            const view = section.ownerDocument.defaultView;
            const box = section.getBoundingClientRect();
            const margin = Math.max(0, (view.innerHeight - box.height) / 2);
            view.scrollTo({top: view.scrollY + box.top - margin, behavior: 'instant'});
        }
        return width;
    }

    retry.addEventListener('click', () => show());
    return {entry, paper, tab, fit, show, queue, fail, get verified() { return verified; },
        locate() { lastSize = null; resize(); },
        remove() { cancel(); paper.remove(); tab.remove(); }};
}

// Only replace a bundled example's contact buttons, and only on the
// proposed copy returned by library.plan. The two sides can differ.
function sampleLinks(panel, library, changed) {
    const select = panel.querySelector('[data-try-link]');
    const label = select.parentElement;
    const sample = '/contact/';
    const overrides = new Map();
    const buttons = block => [block, ...(block.items || []), ...(block.plans || [])]
        .map(item => item.button).filter(button => button?.url === sample);
    let entry, allowed;

    function populate() {
        select.append(library.destinations());
        // Both spellings reach the same published page. Keep the sample
        // URL intact when a matching saved destination already exists.
        const contact = select.querySelector('option[value="/contact"]');
        if (contact && !select.querySelector('option[value="/contact/"]')) contact.value = sample;
        allowed = new Set(Array.from(select.options, option => option.value));
        if (!allowed.has(sample)) select.prepend(new Option('/contact/ · sample', sample));
        select.disabled = select.options.length === 1;
    }

    select.addEventListener('change', () => {
        if (!entry || label.hidden) return;
        if (select.value === sample) overrides.delete(entry);
        else if (allowed.has(select.value)) overrides.set(entry, select.value);
        else return;
        changed();
    });

    return {
        sync(choice) {
            entry = choice;
            const count = buttons(entry.content).length;
            label.hidden = !count;
            if (!count) return '';
            if (!allowed) populate();
            label.querySelector('span').textContent = count === 1 ? 'Button link' : count + ' button links';
            select.value = overrides.get(entry) || sample;
            if (select.value !== sample || allowed.has(sample)) return '';
            return select.disabled ? 'Edit the sample link in Content before publishing.'
                : 'Check the sample link or choose a destination before publishing.';
        },
        apply(choice, block) {
            const url = overrides.get(choice);
            if (url) for (const button of buttons(block)) button.url = url;
        },
    };
}

export function tryBlock({dialog, form, library, read, render, payload, signal, saving, problem, entry, trigger, placement}) {
    const choices = library.examples(true);
    if (signal.aborted || !trigger.isConnected || !choices.includes(entry) || dialog.querySelector('.block-try[open]')) return;
    const panel = dialog.querySelector('[data-try-dialog]').content.firstElementChild.cloneNode(true);
    const find = key => panel.querySelector('[data-try-' + key + ']');
    const pages = panel.querySelector('.try-pages');
    const tabs = panel.querySelector('.try-tabs');
    const position = find('position');
    const browse = find('browse');
    const pin = find('pin');
    const add = find('add');
    const search = find('search');
    const list = find('list');
    const count = find('count');
    const {labels} = read();
    const anchor = library.insertionIndex();
    const blocked = orderGuard({form, payload, saving}, 'Try on page');
    const lifetime = new AbortController();
    const layout = new ResizeObserver(resize);
    const state = new MutationObserver(update);
    const all = library.examples(false);
    const pageSize = 8;
    let matches = choices;
    let scope = choices;
    let start = 0;
    let size = placement?.size ?? (dialog.clientWidth >= 960 ? '1200' : 'fit');
    let active, pinned, candidate;
    const links = sampleLinks(panel, library, () => active.show());

    const words = tryText({panel, find, changed(type) {
        for (const pane of [pinned, candidate]) {
            if (pane?.entry.content.type === type) pane.queue();
        }
    }});

    function plan(choice) {
        const issue = blocked();
        if (issue) return {issue};
        const offset = position.selectedIndex;
        if (anchor === null || library.insertionIndex() !== anchor || offset < 0 || offset > labels.length) {
            return {issue: 'The position changed. Return to Add block and try again.'};
        }
        const result = library.plan([choice], offset);
        if (result.issue) return result;
        const invalid = words.apply(choice, result.blocks[offset]);
        if (invalid) return {issue: invalid, local: true};
        links.apply(choice, result.blocks[offset]);
        return {offset, blocks: result.blocks, issue: problem(result.blocks)};
    }

    function close() {
        if (lifetime.signal.aborted) return;
        lifetime.abort();
        signal.removeEventListener('abort', close);
        layout.disconnect();
        state.disconnect();
        pinned?.remove();
        candidate?.remove();
        panel.close();
        panel.remove();
        if (!signal.aborted && trigger.isConnected) trigger.focus({preventScroll: true});
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (!words.close()) close();
        } else if (event.ctrlKey || event.metaKey) {
            const key = event.key.toLowerCase();
            if (key === 's' || (!event.target.matches('input,textarea') && ['z', 'y'].includes(key))) event.preventDefault();
        }
    }

    function view(browsing) {
        const previous = panel.hasAttribute('data-browsing');
        panel.toggleAttribute('data-browsing', browsing);
        browse.setAttribute('aria-expanded', String(browsing));
        browse.textContent = browsing ? 'Preview' : 'Browse';
        if (!browse.getClientRects().length || previous === browsing) return;
        if (browsing) search.focus();
        else browse.focus({preventScroll: true});
    }

    function resize() {
        // On narrow screens only the selected pane is visible. Hide its
        // peer first so we measure the entire available width in either direction.
        pinned?.paper.toggleAttribute('data-active', active === pinned);
        candidate?.paper.toggleAttribute('data-active', active === candidate);
        const width = pinned?.fit(size, active === pinned, 'A');
        find('width').textContent = candidate?.fit(size, active === candidate, 'B') || width || '';
    }

    function update() {
        const issue = blocked();
        const comparing = Boolean(pinned && candidate);
        const selected = matches.indexOf(active.entry);
        add.disabled = Boolean(issue) || !active.verified;
        pin.disabled = !pinned && (!active.verified || all.length < 2);
        find('locate').disabled = !active.verified;
        pin.setAttribute('aria-pressed', String(Boolean(pinned)));
        pin.querySelector('span').textContent = pinned ? 'End comparison' : 'Compare';
        pin.title = pinned ? 'End comparison' : 'Pin this design to compare another';
        words.sync(active.entry);
        const hint = links.sync(active.entry);
        find('hint').textContent = issue || (pinned && !candidate
            ? 'First block pinned. Choose another to compare.'
            : hint || (comparing ? 'Select A or B, then add your choice.' : 'Preview only. Links and forms are off.'));
        find('name').textContent = active.entry.title;
        find('caption').textContent = active.entry.caption;
        find('prev').disabled = !matches.length || selected === 0;
        find('next').disabled = !matches.length || selected === matches.length - 1;
        tabs.hidden = !comparing;
        panel.toggleAttribute('data-comparing', comparing);
        for (const item of list.querySelectorAll('[data-try-index]')) {
            const choice = matches[Number(item.dataset.tryIndex)];
            item.setAttribute('aria-pressed', String(choice === active.entry));
            const tag = item.querySelector('small');
            tag.textContent = pinned?.entry === choice ? 'A' : comparing && candidate.entry === choice ? 'B' : '';
            tag.hidden = !tag.textContent;
        }
    }

    function choose(choice) {
        if (pinned?.entry === choice) active = pinned;
        else if (candidate?.entry === choice) active = candidate;
        else {
            candidate?.remove();
            const pane = previewPane({panel, entry: choice, plan, render, shortcuts, resize, update, words});
            candidate = active = pane;
            pages.append(pane.paper);
            tabs.append(pane.tab);
            pane.tab.addEventListener('click', () => choose(choice));
            pane.show();
        }
        view(false);
        update();
        resize();
    }

    function showResults(offset) {
        start = offset;
        list.replaceChildren();
        for (const [i, choice] of matches.slice(offset, offset + pageSize).entries()) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'studio-preset';
            button.dataset.tryIndex = offset + i;
            const name = document.createElement('span');
            name.textContent = choice.title;
            const tag = document.createElement('small');
            tag.setAttribute('aria-hidden', 'true');
            button.append(library.thumbnail(choice), name, tag);
            button.addEventListener('click', () => choose(choice));
            list.append(button);
        }
        find('earlier').disabled = !start;
        find('later').disabled = start + pageSize >= matches.length;
        count.textContent = matches.length ? (start + 1) + '–' + (start + list.childElementCount) + ' of ' + matches.length : 'No matches';
        if (!matches.length) {
            const clear = document.createElement('button');
            clear.type = 'button';
            clear.className = 'studio-button';
            clear.textContent = 'Clear search';
            clear.addEventListener('click', () => { search.value = ''; filter(); search.focus(); });
            list.append(clear);
        }
        list.scrollTop = 0;
        update();
    }

    function filter() {
        const terms = search.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        matches = scope.filter(choice => terms.every(term => choice.search.includes(term)));
        library.preferExact(matches, terms);
        showResults(0);
    }

    function step(direction) {
        const current = matches.indexOf(active.entry);
        const index = current < 0 ? (direction > 0 ? 0 : matches.length - 1) : current + direction;
        if (!matches[index]) return;
        if (index < start || index >= start + pageSize) showResults(index - index % pageSize);
        choose(matches[index]);
        if (list.clientWidth) list.children[index - start].scrollIntoView({block: 'nearest'});
        const button = find(direction < 0 ? 'prev' : 'next');
        if (button.disabled) find(direction < 0 ? 'next' : 'prev').focus({preventScroll: true});
    }

    function turn(direction) {
        showResults(start + pageSize * direction);
        list.firstElementChild.focus();
    }

    find('page').textContent = form.elements.namedItem('title').value || 'Untitled page';
    position.add(new Option(labels.length ? 'At the beginning' : 'On this empty page'));
    for (const label of labels) position.add(new Option('After ' + label));
    position.selectedIndex = placement?.index ?? anchor;
    if (placement) {
        find('close').title = 'Back to placement';
        find('close').setAttribute('aria-label', 'Back to placement');
    }
    position.disabled = !labels.length;
    position.addEventListener('change', () => {
        pinned?.show();
        candidate?.show();
    });
    const devices = panel.querySelectorAll('[data-try-size]');
    for (const button of devices) button.setAttribute('aria-pressed', String(button.dataset.trySize === size));
    for (const button of devices) button.addEventListener('click', () => {
        size = button.dataset.trySize;
        for (const other of devices) other.setAttribute('aria-pressed', String(button === other));
        resize();
    });
    const scopes = panel.querySelectorAll('[data-try-scope]');
    scopes[0].parentElement.hidden = choices.length === all.length && choices.every((choice, i) => all[i] === choice);
    for (const button of scopes) button.addEventListener('click', () => {
        for (const other of scopes) other.setAttribute('aria-pressed', String(button === other));
        scope = button.dataset.tryScope === 'results' ? choices : all;
        filter();
    });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.isComposing || !['ArrowDown', 'Enter'].includes(event.key)) return;
        event.preventDefault();
        list.firstElementChild?.focus();
    });
    list.addEventListener('keydown', event => {
        if (event.isComposing || event.altKey || event.metaKey || event.ctrlKey || event.shiftKey) return;
        const item = event.target.closest('[data-try-index]');
        if (!item) return;
        const columns = getComputedStyle(list).gridTemplateColumns.split(' ').length;
        const i = Number(item.dataset.tryIndex);
        const step = {ArrowUp: -columns, ArrowDown: columns, ArrowLeft: -1, ArrowRight: 1,
            Home: -i, End: matches.length - i - 1, PageUp: -pageSize, PageDown: pageSize}[event.key];
        if (typeof step !== 'number') return;
        event.preventDefault();
        const index = Math.max(0, Math.min(matches.length - 1, i + step));
        if (index < start || index >= start + pageSize) showResults(index - index % pageSize);
        list.children[index - start].focus();
    });
    find('locate').addEventListener('click', () => active.locate());
    find('earlier').addEventListener('click', () => turn(-1));
    find('later').addEventListener('click', () => turn(1));
    find('prev').addEventListener('click', () => step(-1));
    find('next').addEventListener('click', () => step(1));
    pin.addEventListener('click', () => {
        if (!pinned) {
            pinned = active;
            candidate = null;
            // A search for an exact name may have a single result. Widen
            // only this dialog so there is a second design to choose.
            if (!matches.some(choice => choice !== pinned.entry)) {
                search.value = '';
                scopes[1].click();
            }
        } else {
            if (candidate) (active === candidate ? pinned : candidate).remove();
            candidate = active;
            pinned = null;
        }
        update();
        resize();
    });
    browse.addEventListener('click', () => view(!panel.hasAttribute('data-browsing')));
    add.addEventListener('click', () => {
        const {issue, offset, blocks} = plan(active.entry);
        if (issue || !active.verified || active.verified !== JSON.stringify(blocks)) {
            return active.fail(issue || 'Your page changed. Return to Add block to start again.', false);
        }
        close();
        library.insert([active.entry], blocks, offset);
    });
    find('close').addEventListener('click', close);
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); if (!words.close()) close(); });
    signal.addEventListener('abort', close, {once: true});
    library.palette.addEventListener('builder:palette-closed', close, {signal: lifetime.signal});
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    dialog.append(panel);
    panel.showModal();
    layout.observe(pages);
    choose(entry);
    const index = choices.indexOf(entry);
    showResults(index - index % pageSize);
    list.children[index - start].scrollIntoView({block: 'nearest'});
}

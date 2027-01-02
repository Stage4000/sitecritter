import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-contact-checked-20261231';

export function preservePage(form) {
    return form.dataset.unsaved === 'true' || form.dataset.draftPaused === 'true'
        || form.getAttribute('aria-busy') === 'true';
}

// Templates can describe a whole site. Show the owner which other pages
// a single selection links to before the read-only preview strips its URLs.
// The saved-site release review still decides whether those links resolve.
function linkedPages(doc) {
    const links = new Set();
    for (const anchor of doc.querySelectorAll('main a[href]')) {
        const path = anchor.getAttribute('href').split(/[?#]/, 1)[0];
        if (/^\/(?:[a-z0-9-]+\/)*[a-z0-9-]+\/?$/i.test(path)) links.add(path.replace(/\/$/, ''));
    }
    const paths = [...links];
    if (!paths.length) return '';
    if (paths.length > 2 || paths.join('').length > 55) return 'Check links to ' + paths.length + ' other pages before publishing.';
    return 'Check ' + paths.join(' and ') + ' before publishing. Only this page will be added.';
}

// Browsing never substitutes blocks into the current page. Each action goes
// through the existing new-page route and starts a separate, unsaved draft.
export function connectPageGallery({dialog, form, signal}) {
    const template = dialog.querySelector('template[data-starter-dialog]');
    for (const opener of dialog.querySelectorAll('[data-page-gallery]')) {
        opener.addEventListener('click', () => {
            const panel = template.content.querySelector('dialog').cloneNode(true);
            openGallery({dialog, form, signal, panel, opener});
        });
    }
}

function openGallery({dialog, form, signal, panel, opener}) {
    const find = selector => panel.querySelector(selector);
    const all = selector => Array.from(panel.querySelectorAll(selector));
    const title = find('h2');
    const related = find('[data-starter-related]');
    const position = find('[data-starter-position]');
    const paging = find('[data-starter-paging]');
    const initialTitle = title.textContent;
    const browse = find('.starter-browse');
    const inspect = find('.starter-inspect');
    const search = find('input');
    const clear = find('[data-starter-clear]');
    const count = find('[data-starter-count]');
    const filters = all('[data-filter]');
    const feature = find('[data-starter-feature]');
    const labels = new Map(Array.from(feature.options, option => [option.value, option.label]));
    const outline = connectOutline(panel, labels);
    const back = find('[data-starter-back]');
    const blank = find('[data-starter-blank]');
    const use = find('[data-starter-use]');
    const note = find('#starter-action-note');
    const viewport = find('[data-starter-preview]');
    const wait = find('.starter-wait');
    const retry = wait.querySelector('button');
    const steps = all('[data-starter-step]');
    const widths = all('[data-starter-width]');
    const entries = all('[data-starter-page]').map(button => {
        const card = button.closest('article');
        const group = card.querySelector('strong').textContent;
        const set = card.dataset.kind === 'set';
        const name = set ? button.textContent.trim() + ' · ' + group : group;
        const terms = set ? name + ' ' + card.querySelector('.starter-caption > span').textContent
            : card.textContent + ' ' + new URL(button.dataset.starterPage, location.origin).searchParams.get('design');
        const sections = button.dataset.starterSections?.split(' ') || [];
        const includes = sections.map(type => labels.get(type)).join(' ');
        return {button, name, card, group, kind: card.dataset.kind, sections, terms: (terms + ' ' + includes).toLowerCase()};
    });
    let matches = [];
    let filter = '';
    let selected;
    let returnTo;
    let siblings = [];
    let linkReminder = '';
    let size = 'fit';
    let timer;

    function refreshActions() {
        const preserve = preservePage(form);
        for (const a of [blank, use]) {
            if (preserve) {
                a.target = '_blank';
                a.setAttribute('aria-describedby', note.id);
            } else {
                a.removeAttribute('target');
                a.removeAttribute('aria-describedby');
            }
        }
        const action = preserve ? 'Opens in a new tab to keep your edits here.'
            : selected ? 'You can edit every block before saving.' : 'Preview a design to start one new page.';
        if (selected?.kind === 'set') {
            use.setAttribute('aria-describedby', note.id);
            if (!linkReminder) {
                note.textContent = 'Only this page will be added. ' + action;
                return;
            }
        }
        note.textContent = linkReminder ? linkReminder + (preserve ? ' ' + action : '') : action;
    }

    function filterPages() {
        feature.hidden = filter === 'set';
        const terms = search.value.trim().toLowerCase().split(/\s+/);
        matches = entries.filter(item => {
            item.button.hidden = (filter && item.kind !== filter)
                || (feature.value && !item.sections.includes(feature.value))
                || !terms.every(term => item.terms.includes(term));
            return !item.button.hidden;
        });
        for (const card of all('[data-kind]')) card.hidden = !card.querySelector('[data-starter-page]:not([hidden])');
        for (const button of filters) button.setAttribute('aria-pressed', String(button.dataset.filter === filter));
        count.textContent = matches.length
            ? matches.length + (matches.length === 1 ? ' page' : ' pages')
            : 'No pages found. Try another search.';
        clear.hidden = !filter && !search.value && !feature.value;
        find('.starter-results-pane').scrollTop = 0;
    }

    function fit() {
        fitPreview(viewport, size);
        outline.realign();
    }
    const resize = new ResizeObserver(fit);
    const observer = new MutationObserver(refreshActions);

    function discard() {
        clearTimeout(timer);
        linkReminder = '';
        outline.clear();
        viewport.replaceChildren();
        use.hidden = true;
        use.removeAttribute('href');
    }

    function close() {
        signal.removeEventListener('abort', close);
        resize.disconnect();
        observer.disconnect();
        discard();
        panel.close();
        panel.remove();
        if (!signal.aborted) opener.focus();
    }

    function showResults() {
        discard();
        title.textContent = initialTitle;
        title.removeAttribute('title');
        inspect.hidden = back.hidden = true;
        browse.hidden = blank.hidden = false;
        const button = returnTo || search;
        selected = null;
        siblings = [];
        related.hidden = true;
        related.replaceChildren();
        refreshActions();
        button.focus({preventScroll: true});
        button.scrollIntoView({block: 'nearest'});
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (selected) showResults();
            else close();
        } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    }

    // A filtered search can leave just one page and hide every other page
    // it refers to. Keep the result list intact and only offer the siblings
    // already offered in the same card. Never follow a link from the frame.
    function showPages(item) {
        const pages = item.kind === 'set' ? entries.filter(entry => entry.card === item.card) : [];
        if (pages[0] !== siblings[0]) {
            siblings = pages;
            related.replaceChildren(...pages.map((entry, index) => {
                const option = document.createElement('option');
                option.textContent = (index + 1) + '. ' + entry.button.textContent.trim() + ' · ' + entry.button.dataset.starterSlug;
                return option;
            }));
        }
        related.hidden = pages.length < 2;
        related.selectedIndex = pages.indexOf(item);
        title.textContent = related.hidden ? item.name : item.group;
        title.title = item.name;
        use.textContent = item.kind === 'set' ? 'Use this page' : 'Use this design';
    }

    function preview(item) {
        const first = !selected;
        selected = item;
        discard();
        const index = matches.indexOf(item);
        if (index >= 0) returnTo = item.button;
        showPages(item);
        paging.hidden = index < 0 || matches.length < 2;
        position.textContent = index < 0 ? '' : (index + 1) + ' / ' + matches.length;
        for (const step of steps) step.disabled = index < 0 || !matches[index + Number(step.dataset.starterStep)];
        browse.hidden = blank.hidden = true;
        inspect.hidden = back.hidden = false;
        refreshActions();
        if (first || document.activeElement === retry || !panel.contains(document.activeElement)) back.focus();
        wait.hidden = false;
        retry.hidden = true;
        wait.querySelector('span').textContent = 'Preparing preview…';
        viewport.setAttribute('aria-busy', 'true');
        fitPreview(viewport, size);

        const page = new URL(item.button.dataset.starterPage, location.origin);
        const source = new URL(page);
        source.searchParams.set('design_preview', '1');
        const frame = previewFrame('Preview of ' + item.name);
        frame.style.visibility = 'hidden';
        function fail() {
            if (!frame.isConnected) return;
            discard();
            viewport.setAttribute('aria-busy', 'false');
            wait.querySelector('span').textContent = 'This page is unavailable. Try again or choose another design.';
            retry.hidden = false;
        }
        frame.addEventListener('load', () => {
            if (!frame.isConnected) return;
            const doc = frame.contentDocument;
            if (doc?.URL !== source.href || !doc.querySelector('main [data-builder-block]') || doc.querySelector('form')) {
                fail();
                return;
            }
            clearTimeout(timer);
            linkReminder = linkedPages(doc);
            refreshActions();
            makeReadOnly(doc);
            doc.addEventListener('keydown', shortcuts);
            outline.show(doc, item.sections, feature.value);
            frame.style.visibility = '';
            wait.hidden = true;
            viewport.setAttribute('aria-busy', 'false');
            page.hash = 'design';
            use.href = page.href;
            use.hidden = false;
        }, {once: true});
        timer = setTimeout(fail, 15000);
        frame.src = source.href;
        viewport.append(frame);
    }

    for (const item of entries) {
        item.button.addEventListener('click', () => {
            if (!item.button.hidden) preview(item);
        });
        item.button.setAttribute('aria-keyshortcuts', 'ArrowDown ArrowUp Home End');
        item.button.addEventListener('keydown', event => {
            if (event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            const index = matches.indexOf(item);
            if (index < 0 || !['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            if (event.key === 'ArrowUp' && index === 0) {
                search.focus();
                return;
            }
            const next = {ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: matches.length - 1}[event.key];
            matches[Math.max(0, Math.min(matches.length - 1, next))].button.focus();
        });
    }
    for (const button of filters) {
        button.addEventListener('click', () => {
            filter = button.dataset.filter;
            if (filter !== 'design') feature.value = '';
            filterPages();
        });
    }
    feature.addEventListener('change', () => {
        if (feature.value && filters.length) filter = 'design';
        filterPages();
    });
    for (const step of steps) {
        step.addEventListener('click', () => {
            const item = matches[matches.indexOf(selected) + Number(step.dataset.starterStep)];
            if (item) preview(item);
            if (step.disabled) steps.find(other => !other.disabled)?.focus();
        });
    }
    for (const width of widths) {
        width.addEventListener('click', () => {
            size = width.dataset.starterWidth;
            for (const other of widths) other.setAttribute('aria-pressed', String(other === width));
            fit();
        });
    }
    search.addEventListener('input', filterPages);
    search.addEventListener('keydown', event => {
        if (event.isComposing || !matches.length) return;
        if (event.key === 'ArrowDown' || event.key === 'Enter') {
            event.preventDefault();
            if (event.key === 'ArrowDown') matches[0].button.focus();
            else preview(matches[0]);
        }
    });
    clear.addEventListener('click', () => {
        filter = search.value = feature.value = '';
        filterPages();
        search.focus();
    });
    related.addEventListener('change', () => {
        const item = siblings[related.selectedIndex];
        if (item && item !== selected) preview(item);
    });
    retry.addEventListener('click', () => preview(selected));
    back.addEventListener('click', showResults);
    find('[data-starter-close]').addEventListener('click', close);
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    panel.addEventListener('keydown', shortcuts);
    signal.addEventListener('abort', close, {once: true});
    observer.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused', 'data-unsaved']});
    dialog.append(panel);
    refreshActions();
    filterPages();
    panel.showModal();
    resize.observe(viewport);
    if (matchMedia('(pointer: fine)').matches) search.focus({preventScroll: true});
}

// Only index the successfully loaded, read-only preview. Installed page sets
// may omit empty blocks and have no public catalog of section types.
function connectOutline(panel, labels) {
    const nav = panel.querySelector('.starter-outline');
    const jump = panel.querySelector('[data-outline-jump]');
    const list = nav.querySelector('ol');
    const names = new Map([...labels, ['hero', 'Opening'], ['form', 'Contact'], ['content', 'Story']]);
    let blocks = [];
    let view;
    let anchored;
    let active = -1;

    function mark(index) {
        if (active === index) return;
        active = index;
        jump.selectedIndex = index;
        for (const [i, button] of list.querySelectorAll('button').entries()) {
            if (index === i) button.setAttribute('aria-current', 'location');
            else button.removeAttribute('aria-current');
        }
    }

    function position(index) {
        if (!index) return 0;
        const top = view.scrollY + blocks[index].getBoundingClientRect().top;
        return Math.min(top, Math.max(0, view.document.documentElement.scrollHeight - view.innerHeight));
    }

    function move(index) {
        if (!blocks[index]) return;
        anchored = index;
        view.scrollTo({top: position(index), behavior: 'instant'});
        mark(index);
    }

    function track() {
        if (anchored !== undefined && Math.abs(view.scrollY - position(anchored)) < 2) return;
        anchored = undefined;
        const bottom = view.scrollY + view.innerHeight >= view.document.documentElement.scrollHeight - 1;
        const current = blocks.findLastIndex(block => block.getBoundingClientRect().top <= view.innerHeight * .25);
        mark(view.scrollY < 1 ? 0 : bottom ? blocks.length - 1 : Math.max(0, current));
    }

    jump.addEventListener('change', () => move(jump.selectedIndex));

    function clear() {
        view?.removeEventListener('scroll', track);
        view = anchored = undefined;
        blocks = [];
        active = -1;
        nav.hidden = jump.hidden = true;
        jump.replaceChildren();
        list.replaceChildren();
    }

    function show(doc, sections, feature) {
        blocks = [...doc.querySelectorAll('main [data-builder-block]')];
        if (!blocks.length) return;
        view = doc.defaultView;
        const known = sections.length === blocks.length;
        nav.querySelector('h3 span').textContent = String(blocks.length);
        for (const [i, block] of blocks.entries()) {
            const title = block.querySelector('h1,h2,h3')?.textContent.trim().replace(/\s+/g, ' ');
            const role = known ? names.get(sections[i])
                : block.classList.contains('hero') ? 'Opening' : block.id === 'contact' ? 'Contact' : '';
            const caption = role || 'Block';
            const label = (i + 1) + '. ' + caption;
            jump.add(new Option(title ? label + ' · ' + title : label, String(i)));
            const row = document.createElement('li');
            const button = document.createElement('button');
            button.type = 'button';
            button.addEventListener('click', () => move(i));
            const number = document.createElement('span');
            number.textContent = String(i + 1).padStart(2, '0');
            const name = document.createElement('strong');
            name.textContent = caption;
            button.append(number, name);
            if (title) {
                const copy = document.createElement('span');
                copy.textContent = title;
                button.title = title;
                button.append(copy);
            }
            row.append(button);
            list.append(row);
        }
        nav.hidden = jump.hidden = false;
        view.addEventListener('scroll', track, {passive: true});
        move(known && feature ? Math.max(0, sections.indexOf(feature)) : 0);
    }

    return {show, clear, realign() {
        if (anchored !== undefined) move(anchored);
    }};
}

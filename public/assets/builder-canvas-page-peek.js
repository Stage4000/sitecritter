import {fit, loadFrame} from './saved-page-preview.js?v=protected-photos-20261231';
import {preservePage} from './builder-canvas-starters.js?v=photo-contact-checked-20261231';

// A saved page stays outside the editing form. The only navigation is a
// deliberate link to the local editor, pinned to a revision for block jumps.
export function peekPages({dialog, form, pages, opener, signal, closed}) {
    const panel = dialog.querySelector('[data-page-peek]').content.firstElementChild.cloneNode(true);
    const find = key => panel.querySelector('[data-peek-' + key + ']');
    const stage = panel.querySelector('.peek-stage');
    const paper = panel.querySelector('.peek-sheet');
    const message = panel.querySelector('[role=status]');
    const hint = panel.querySelector('#peek-hint');
    const select = find('block');
    const edit = find('edit');
    const retry = find('retry');
    const back = find('close');
    const sizes = panel.querySelectorAll('[data-peek-size]');
    const resize = new ResizeObserver(fitPage);
    const id = value => typeof value === 'string' && /^[1-9]\d{0,18}$/.test(value);
    let index = pages.indexOf(opener);
    let width = window.innerWidth < 650 ? 390 : 1200;
    let frame, stop, page, revision;
    let blocks = [];

    function fitPage() {
        for (const button of sizes) button.setAttribute('aria-pressed', String(Number(button.dataset.peekSize) === width));
        if (!frame || !stage.clientWidth) return;
        frame.width = width;
        frame.height = 760;
        frame.height = frame.contentDocument.documentElement.scrollHeight;
        const scale = fit(frame, width, stage.clientWidth);
        paper.style.width = Math.floor(width * scale) + 'px';
        paper.style.height = Math.ceil(Number(frame.height) * scale) + 'px';
        for (const {node, target} of blocks) {
            const rect = node.getBoundingClientRect();
            target.style.top = rect.top * scale + 'px';
            target.style.height = rect.height * scale + 'px';
        }
        reveal();
    }

    function reveal() {
        const selected = blocks[select.selectedIndex - 1];
        for (const block of blocks) block.target.setAttribute('aria-pressed', String(selected === block));
        if (selected) stage.scrollTop = selected.target.offsetTop - 8;
    }

    function sync() {
        const preserve = preservePage(form);
        hint.textContent = preserve ? 'Opens in a new tab to keep your edits here.' : 'Preview only. Links and forms are off.';
        if (preserve) edit.target = '_blank';
        else edit.removeAttribute('target');
        if (!frame) return;
        const position = select.value;
        edit.href = page + '#design' + (position ? '-' + position + '-review-' + revision : '');
        edit.textContent = position ? 'Edit block' : 'Edit page';
    }

    function choose() {
        sync();
        if (!select.value) stage.scrollTop = 0;
        reveal();
    }

    // Classic pages have no block indices. Even a structured block can
    // produce no HTML. Never guess a destination from text or nearby blocks.
    function markBlocks(positions) {
        const nodes = [...frame.contentDocument.querySelectorAll('body > main > section[data-builder-block]')];
        if (!nodes.length || nodes.length !== positions.length || positions.some((number, i) =>
            !/^([1-9]|[12]\d|30)$/.test(number) || (i && Number(number) <= Number(positions[i - 1])))) return;
        select.add(new Option('Whole page', ''));
        nodes.forEach((node, i) => {
            const heading = node.querySelector('h1,h2,h3')?.textContent.trim().replace(/\s+/g, ' ');
            const label = positions[i] + '. ' + (heading?.slice(0, 90) || 'Block');
            select.add(new Option(label, positions[i]));
            const target = document.createElement('button');
            target.type = 'button';
            target.tabIndex = -1; // The select exposes all choices without adding up to 30 Tab stops.
            target.setAttribute('aria-label', 'Select ' + label);
            target.addEventListener('click', () => {
                select.selectedIndex = i + 1;
                choose();
            });
            blocks.push({node, target});
            paper.append(target);
        });
        select.hidden = find('instructions').hidden = false;
    }

    function clear() {
        stop?.();
        resize.disconnect();
        frame = null;
        blocks = [];
        paper.replaceChildren();
        paper.removeAttribute('style');
        select.replaceChildren();
        select.hidden = edit.hidden = find('instructions').hidden = true;
        edit.removeAttribute('href');
    }

    function fail() {
        stage.setAttribute('aria-busy', 'false');
        message.textContent = 'Saved preview unavailable. If this page changed, return to Site pages and open the latest draft.';
        retry.hidden = false;
    }

    function show(at) {
        if (!pages[at]) return;
        index = at;
        if (document.activeElement === retry) back.focus();
        clear();
        const button = pages[index];
        const link = button.previousElementSibling;
        const title = link.querySelector('strong').textContent;
        panel.querySelector('h2').textContent = title;
        find('path').textContent = link.querySelector('small').textContent;
        find('count').textContent = (index + 1) + ' / ' + pages.length;
        find('prev').setAttribute('aria-disabled', String(index === 0));
        find('next').setAttribute('aria-disabled', String(index === pages.length - 1));
        stage.scrollTop = 0;
        stage.setAttribute('aria-busy', 'true');
        message.parentElement.hidden = false;
        message.textContent = 'Loading “' + title + '”…';
        retry.hidden = true;
        sync();
        const service = form.dataset.serviceId;
        const target = button.dataset.peekPage;
        revision = button.dataset.revision;
        page = '/services/' + service + '/builder/pages/' + target;
        if (![service, target, revision].every(id) || form.dataset.pageId === target ||
            link.getAttribute('href') !== page + '#design') return fail();
        const url = location.origin + page + '/preview?embedded=1&reviewed_revision=' + revision;
        stop = loadFrame(paper, url, loaded => {
            if (!loaded) return fail();
            frame = loaded;
            stage.setAttribute('aria-busy', 'false');
            markBlocks(button.dataset.positions.split(','));
            fitPage();
            resize.observe(stage);
            resize.observe(frame.contentDocument.body);
            message.parentElement.hidden = true;
            sync();
            edit.hidden = false;
        }, 'Saved draft · ' + title);
    }

    function close() {
        signal.removeEventListener('abort', close);
        clear();
        panel.close();
        panel.remove();
        closed();
        if (!signal.aborted) opener.focus({preventScroll: true});
    }
    signal.addEventListener('abort', close, {once: true});
    panel.addEventListener('cancel', event => {
        event.preventDefault();
        event.stopPropagation();
        close();
    });
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.isComposing) return;
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
        if (event.target === select || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            const step = event.key === 'ArrowLeft' ? -1 : 1;
            if (pages[index + step]) {
                find(step < 0 ? 'prev' : 'next').focus();
                show(index + step);
            }
        }
    });
    for (const event of ['change', 'input']) panel.addEventListener(event, e => e.stopPropagation());
    select.addEventListener('change', choose);
    find('prev').addEventListener('click', () => show(index - 1));
    find('next').addEventListener('click', () => show(index + 1));
    retry.addEventListener('click', () => show(index));
    back.addEventListener('click', close);
    for (const button of sizes) button.addEventListener('click', () => {
        width = Number(button.dataset.peekSize);
        fitPage();
    });
    dialog.append(panel);
    panel.showModal();
    fitPage();
    show(index);
    return {sync};
}

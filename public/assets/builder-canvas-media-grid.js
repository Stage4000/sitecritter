import {imageInspection} from './builder-canvas-inspect.js';

// Page only the results, never the pending selection. Each request belongs
// to one search and cursor so stale responses cannot replace newer choices.
export function mediaGrid(panel, source, {pick, selected, toggle, chooseSource}) {
    const find = selector => panel.querySelector(selector);
    const input = find('input[type="search"]');
    const pages = find('.media-turn');
    const previous = find('[data-media-prev]');
    const next = find('[data-media-next]');
    const count = find('[data-media-count]');
    const results = find('.media-results');
    const grid = find('.media-grid');
    const empty = find('.media-empty');
    const inspection = imageInspection(panel);
    const illustrations = Array.from(find('[data-illustrations]').content.querySelectorAll('option'), option => ({
        original_name: option.label, alt_text: option.textContent, public_path: option.value,
    }));
    let art, debounce, pending;
    let cursors = [null];
    let nextBefore = null;

    function cancel() {
        clearTimeout(debounce);
        pending?.abort();
        inspection.clear();
    }

    function paint() {
        const full = Boolean(pick.adding) && selected.size >= pick.limit;
        for (const tile of grid.querySelectorAll('[data-path]')) {
            const index = [...selected.keys()].indexOf(tile.dataset.path);
            const used = pick.paths.includes(tile.dataset.path);
            const unavailable = tile.hasAttribute('data-missing');
            tile.setAttribute('aria-pressed', String(index >= 0));
            tile.setAttribute('aria-disabled', String(unavailable || used || (full && index < 0)));
            const tag = tile.querySelector('small');
            tag.textContent = unavailable ? 'Unavailable' : used ? 'In use'
                : index < 0 ? '' : pick.adding ? String(index + 1) : 'Selected';
            tag.hidden = !tag.textContent;
            tile.setAttribute('aria-description', tag.textContent);
        }
    }

    function tileFor(item) {
        const tile = document.createElement('button');
        tile.type = 'button';
        tile.dataset.path = item.public_path;
        tile.title = item.original_name;
        tile.setAttribute('aria-label', item.original_name);
        const image = document.createElement('img');
        image.alt = '';
        image.loading = 'lazy';
        image.addEventListener('error', () => {
            tile.dataset.missing = '';
            image.hidden = true;
            paint();
        }, {once: true});
        image.src = item.public_path;
        const label = document.createElement('span');
        label.textContent = item.original_name;
        tile.append(image, label, document.createElement('small'));
        tile.addEventListener('click', () => {
            if (tile.getAttribute('aria-disabled') !== 'true') toggle(item);
        });
        return inspection.wrap(tile, item);
    }

    function offer(message, action, fn) {
        empty.querySelector('strong').textContent = message;
        const button = empty.querySelector('button');
        button.textContent = action;
        button.onclick = fn;
        empty.hidden = false;
    }

    function first() {
        return grid.querySelector('button[aria-disabled="false"]') || grid.querySelector('[data-path]') || empty.querySelector('button');
    }

    async function read(focus) {
        const query = input.value.trim();
        const request = new AbortController();
        pending = request;
        let result;
        try {
            if (art) {
                const terms = query.toLowerCase().split(/\s+/);
                result = {results: illustrations.filter(item => {
                    const text = (item.original_name + ' ' + item.alt_text).toLowerCase();
                    return terms.every(term => text.includes(term));
                }), nextBefore: null};
            } else {
                result = await source.search(query, cursors.at(-1), request.signal);
            }
        } catch (error) {
            if (request.signal.aborted) return;
            count.textContent = '';
            grid.setAttribute('aria-busy', 'false');
            offer(error.message, 'Try again', () => browse(true));
            if (focus) first().focus();
            return;
        }
        if (request.signal.aborted) return;
        const items = result.results;
        nextBefore = result.nextBefore;
        pages.hidden = !nextBefore && cursors.length === 1;
        previous.disabled = cursors.length === 1;
        next.disabled = !nextBefore;
        const prefix = pages.hidden ? '' : 'Page ' + cursors.length + ' · ';
        count.textContent = prefix + items.length + (items.length === 1 ? ' image' : ' images')
            + (result.missing ? ' · ' + result.missing + ' unavailable' : '');
        if (!items.length) {
            if (query) offer('No matching images', 'Clear search', clear);
            else if (result.missing || !pages.hidden) offer('No available photos here', 'View illustrations', () => chooseSource('art'));
            else offer('No site images yet', 'Upload an image', () => chooseSource('upload'));
        }
        grid.replaceChildren(...items.map(tileFor));
        paint();
        grid.setAttribute('aria-busy', 'false');
        if (focus) first().focus();
    }

    function browse(focus = false, delay = 0) {
        cancel();
        results.scrollTop = 0;
        grid.replaceChildren();
        pages.hidden = true;
        empty.hidden = true;
        if (!art && new TextEncoder().encode(input.value.trim()).length > 120) {
            grid.setAttribute('aria-busy', 'false');
            count.textContent = '';
            offer('Shorten the search to find site images.', 'Clear search', clear);
            return;
        }
        grid.setAttribute('aria-busy', 'true');
        count.textContent = 'Finding images…';
        debounce = setTimeout(() => read(focus), delay);
    }

    function clear(focus = true) {
        input.value = '';
        cursors = [null];
        browse();
        if (focus) input.focus();
    }

    input.addEventListener('input', () => {
        cursors = [null];
        browse(false, art ? 0 : 220);
    });
    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'Enter') {
            event.preventDefault();
            if (grid.getAttribute('aria-busy') === 'true') browse(true);
            else first().focus();
        } else if (event.key === 'Escape' && input.value) {
            event.preventDefault();
            clear();
        }
    });
    grid.addEventListener('keydown', event => {
        if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing) return;
        const columns = getComputedStyle(grid).gridTemplateColumns.split(' ').length;
        const delta = {ArrowRight: 1, ArrowLeft: -1, ArrowUp: -columns, ArrowDown: columns};
        const tiles = grid.querySelectorAll('[data-path]');
        const index = [...tiles].indexOf(event.target.closest('.media-item')?.querySelector('[data-path]') ?? event.target);
        if (index < 0) return;
        if (Object.hasOwn(delta, event.key)) {
            const target = tiles[index + delta[event.key]];
            if (target) {
                const peek = event.target.matches('.inspect-open') && target.parentElement.querySelector('.inspect-open');
                (peek || target).focus();
            }
        } else if (event.key.toLowerCase() === 'p') {
            tiles[index].parentElement.querySelector('.inspect-open')?.click();
        } else if (event.key === 'PageDown') next.click();
        else if (event.key === 'PageUp') previous.click();
        else return;
        event.preventDefault();
    });
    next.addEventListener('click', () => { cursors.push(nextBefore); browse(true); });
    previous.addEventListener('click', () => { cursors.pop(); browse(true); });
    return {cancel, paint, show(isArt, focus = true) {
        art = isArt;
        input.placeholder = art ? 'Find artwork' : 'Find images';
        input.setAttribute('aria-description', 'Search by name or description');
        clear(focus);
    }};
}

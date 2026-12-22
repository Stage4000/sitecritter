import {imagePlacements} from './builder-canvas-image-placements.js?v=2';

const indexes = new WeakMap();
const photos = [
    ['Any', () => true],
    ['No images', count => count === 0],
    ['With images', count => count > 0],
    ['One image', count => count === 1],
    ['Two or more', count => count >= 2],
];
const examples = ['Community', 'Retail', 'Education', 'Hospitality', 'Design', 'Food', 'Travel', 'Services'];

// Read the original industry labels on first use. Captions can be shortened,
// translated or shared by several presets. Only count designs the picker offers.
function designIndex(library) {
    const samples = library.samples();
    if (indexes.has(samples)) return indexes.get(samples);
    const source = document.querySelector('[data-builder-authored-catalog]');
    const designs = JSON.parse(source.textContent);
    const industries = new Map(designs.map(design => [design.id, design.industry.toLowerCase()]));
    const index = samples.flatMap(entry => {
        const {content} = entry;
        const id = content.style?.layout;
        if (!industries.has(id)) return [];
        return [{entry, id, industry: industries.get(id), images: imagePlacements([content], library.names).length}];
    });
    indexes.set(samples, index);
    return index;
}

// The palette owns reset, paging, exact matches, recents and insertion. Keep
// the two dimensions independent so clearing either restores the other.
export function createDesignFilters({library, controls, icon, element, button, search}) {
    const group = element('div', 'library-goal-tools library-refine');
    const open = button('library-refine-open', show);
    const label = element('span', '');
    open.append(icon('gallery'), label);
    open.setAttribute('aria-haspopup', 'dialog');
    const clear = button('library-goal-clear', event => apply(null, event));
    clear.setAttribute('aria-label', 'Clear industry and images');
    clear.title = 'Clear industry and images';
    clear.append(icon('close'));
    group.append(open, clear);
    controls.after(group);

    const dialog = element('dialog', 'library-goals library-refine-dialog');
    dialog.setAttribute('aria-label', 'Industry and images');
    dialog.addEventListener('keydown', event => {
        event.stopPropagation();
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
    });
    library.palette.append(dialog);

    const current = () => library.goal?.filters;
    const goal = () => current() ? library.goal.base : library.goal;
    function choose(base, filters = current()) {
        if (!filters) return library.chooseGoal(base);
        const layouts = base ? base.layouts.filter(id => filters.ids.has(id)) : [...filters.ids];
        library.chooseGoal({base, filters, layouts});
    }

    function sync() {
        const filters = current();
        label.textContent = filters?.name || 'Industry & images';
        open.title = filters ? filters.name + ', change industry and images' : 'Industry and images';
        open.setAttribute('aria-label', open.title);
        clear.hidden = !filters;
        const empty = library.palette.querySelector('[data-palette-empty]');
        if (filters && !empty.hidden) {
            empty.textContent = empty.textContent.replace('Clear the goal to search across all blocks.',
                'Reset starter filters to search across all blocks.');
        }
    }

    function apply(filters, event) {
        dialog.close();
        choose(goal(), filters);
        sync();
        if (event.detail === 0) search.focus();
        else open.focus({preventScroll: true});
    }

    function show(event) {
        const header = element('header', 'library-goals-header');
        const close = button('studio-button', () => dialog.close());
        close.setAttribute('aria-label', 'Close filters');
        close.append(icon('close'));
        header.append(element('h2', '', 'Industry & images'), close);
        const body = element('div', 'library-goals-body');
        dialog.replaceChildren(header, body);
        dialog.showModal();
        let designs;
        try {
            designs = designIndex(library);
        } catch {
            body.append(element('p', 'library-goals-note', 'Design details are unavailable. Close filters to search all blocks.'));
            return;
        }

        const matches = library.matchingLayouts();
        const shortlist = goal() && new Set(goal().layouts);
        const available = design => matches.has(design.id) && (!shortlist || shortlist.has(design.id));
        const intro = element('p', '', 'Filter designed blocks in your current results. Mix industries on any page.');
        const field = element('label', '', 'Industry keyword');
        const input = element('input', '');
        input.type = 'text';
        input.maxLength = 80;
        input.placeholder = 'Try travel, retail or design';
        input.value = current()?.industry || '';
        field.append(input);
        const chips = element('div', 'library-refine-examples');
        const options = element('div', 'library-refine-images');
        options.setAttribute('role', 'group');
        options.setAttribute('aria-label', 'Images in the sample');
        const samples = element('div', 'library-refine-samples');
        samples.setAttribute('aria-hidden', 'true');
        const status = element('div', 'library-refine-count');
        status.setAttribute('role', 'status');
        let image = current()?.image || 0;
        let pending;
        const reset = button('studio-button', () => {
            input.value = '';
            image = 0;
            update();
            input.focus();
        });
        reset.textContent = 'Clear both';
        const confirm = button('studio-button studio-primary', event => apply(pending, event));
        const actions = element('div', 'library-refine-actions');
        actions.append(reset, confirm);
        body.append(intro, field, chips, element('strong', '', 'Images in the sample'), options, samples, status, actions);

        const keywords = examples.map(term => {
            const item = button('', () => {
                input.value = item.getAttribute('aria-pressed') === 'true' ? '' : term;
                update();
            });
            item.setAttribute('aria-label', term);
            chips.append(item);
            return [term, item];
        });
        const choices = photos.map(([name], index) => {
            const item = button('', () => { image = index; update(); });
            item.setAttribute('aria-label', name);
            item.append(name, element('span', 'library-goal-count'));
            options.append(item);
            return item;
        });

        function update() {
            const industry = input.value.trim();
            const terms = industry.toLowerCase().split(/\s+/);
            const tagged = designs.filter(design => terms.every(word => design.industry.includes(word)));
            const visible = tagged.filter(available);
            const matching = photos[image][1];
            const suggestions = designs.filter(design => available(design) && matching(design.images));
            for (const [term, item] of keywords) {
                const count = suggestions.filter(design => design.industry.includes(term.toLowerCase())).length;
                const selected = industry.toLowerCase() === term.toLowerCase();
                item.setAttribute('aria-pressed', String(selected));
                item.hidden = !count && !selected;
                item.textContent = term + ' · ' + count;
                item.setAttribute('aria-description', count + ' matching designs');
            }
            choices.forEach((item, index) => {
                const count = visible.filter(design => photos[index][1](design.images)).length;
                item.setAttribute('aria-pressed', String(index === image));
                item.lastElementChild.textContent = count;
                item.setAttribute('aria-description', count + ' matching designs');
            });
            const name = [industry, image && photos[image][0]].filter(Boolean).join(' · ');
            // Store the full candidate IDs. Applying another category or goal
            // later must be able to reveal matches beyond this first result.
            pending = name ? {name, industry, image, ids: new Set(tagged.filter(d => matching(d.images)).map(d => d.id))} : null;
            const results = visible.filter(d => matching(d.images));
            const count = results.length;
            const preview = results.slice(0, 3);
            const key = preview.map(d => d.id).join(' ');
            if (samples.dataset.layouts !== key) {
                samples.dataset.layouts = key;
                samples.hidden = !count;
                samples.replaceChildren(...preview.map(design => library.thumbnail(design.entry)));
            }
            status.textContent = count ? count + (count === 1 ? ' matching design' : ' matching designs')
                : 'No matching designs. Try another keyword or clear filters.';
            reset.disabled = !pending;
            confirm.disabled = Boolean(pending) && count === 0;
            confirm.textContent = pending ? 'Show designs' : 'Done';
        }
        input.addEventListener('input', update);
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                confirm.click();
            }
        });
        update();
        if (event.detail === 0) input.focus();
    }

    return {choose, goal, sync, active: current, remove() {
        dialog.close();
        dialog.remove();
        group.remove();
    }};
}

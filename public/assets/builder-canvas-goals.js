import {createDesignFilters} from './builder-canvas-library-filters.js?v=1';

// Only complete phrases offer a shortcut. Ordinary search, including exact
// layout names and the first enabled keyboard result, always stays intact.
export const goalGroups = [
    {
        title: 'Present your work', cover: 'studio-hero', width: 1280,
        goals: [
            {
                key: 'portfolio', name: 'Show a portfolio', hint: 'Projects, galleries and details',
                terms: ['portfolios', 'project portfolio', 'our work', 'showcase', 'projects', 'project gallery', 'case studies'],
            },
            {
                key: 'story', name: 'Tell a story', hint: 'Letters, essays and photo spreads',
                terms: ['our story', 'our history', 'about us', 'about me', 'about', 'stories'],
            },
            {
                key: 'services', name: 'Explain a service', hint: 'Offers, steps and next actions',
                terms: ['service', 'our services', 'how it works', 'what we do', 'process', 'service list'],
            },
            {
                key: 'values', name: 'Share your values', hint: 'Principles, quotes and credits',
                terms: ['our values', 'our approach', 'mission', 'principles', 'company values'],
            },
        ],
    },
    {
        title: 'Help people choose', cover: 'table-detail', width: 1040,
        goals: [
            {
                key: 'plans', name: 'Compare plans', hint: 'Pricing, tiers and scope',
                terms: ['pricing', 'prices', 'price list', 'plan comparison', 'compare pricing', 'pricing table'],
            },
            {
                key: 'products', name: 'Feature a product', hint: 'Collections, options and care',
                terms: ['product', 'product showcase', 'product details', 'our products', 'product gallery'],
            },
            {
                key: 'dining', name: 'Invite diners', hint: 'Menus, tables and groups',
                terms: ['restaurant', 'menu', 'restaurant menu', 'menus', 'reserve a table', 'table booking'],
            },
            {
                key: 'faq', name: 'Answer questions', hint: 'Common concerns and policies',
                terms: ['faqs', 'questions', 'frequently asked questions', 'common questions'],
            },
        ],
    },
    {
        title: 'Plan a visit', cover: 'stay-hero', width: 1140,
        goals: [
            {
                key: 'accommodation', name: 'Welcome guests', hint: 'Rooms, stays and arrivals',
                terms: ['rooms', 'hotel', 'stay', 'guesthouse', 'places to stay', 'room rates'],
            },
            {
                key: 'events', name: 'Promote an event', hint: 'Programs, venues and tickets',
                terms: ['event', 'event schedule', 'upcoming events', 'tickets', 'promote events'],
            },
            {
                key: 'classes', name: 'Offer classes', hint: 'Lessons, fees and signups',
                terms: ['courses', 'course', 'workshops', 'lessons', 'class schedule', 'classes and workshops'],
            },
            {
                key: 'directions', name: 'Give directions', hint: 'Routes, access and transport',
                terms: ['location', 'get directions', 'getting here', 'how to find us', 'find us', 'parking'],
            },
        ],
    },
    {
        title: 'Invite action', cover: 'auto-detail', width: 1040,
        goals: [
            {
                key: 'contact', name: 'Get enquiries', hint: 'Introductions and contact forms',
                terms: ['enquiries', 'inquiries', 'contact us', 'contact form', 'get in touch', 'contact me'],
            },
            {
                key: 'quotes', name: 'Collect quote requests', hint: 'Project briefs and estimates',
                terms: ['quote', 'get a quote', 'request a quote', 'estimate', 'estimates', 'quote request', 'request an estimate'],
            },
            {
                key: 'bookings', name: 'Take booking requests', hint: 'Dates, visits and availability',
                terms: ['appointments', 'booking', 'book an appointment', 'appointment', 'book a session', 'reservations', 'book now', 'appointment booking'],
            },
            {
                key: 'membership', name: 'Grow a community', hint: 'Memberships and volunteering',
                terms: ['join', 'volunteer', 'volunteers', 'join us', 'members', 'volunteering', 'community'],
            },
        ],
    },
];

const shortcuts = new Map();
for (const {goals, cover} of goalGroups) {
    for (const goal of goals) {
        for (const term of [goal.key, goal.name.toLowerCase(), ...goal.terms]) {
            shortcuts.set(term, {goal, cover});
        }
    }
}

function element(tag, className, text = '') {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;
    return node;
}

function button(className, onClick) {
    const control = element('button', className);
    control.type = 'button';
    control.addEventListener('click', onClick);
    return control;
}

// The goal picker lives with the real palette, including when Select multiple
// moves it to another dialog. No draft or selection data lives in this view.
export function createGoalPicker({library, icon, search, reset}) {
    const controls = element('div', 'library-goal-tools');
    const label = element('span', 'library-goal-name');
    const browse = button('library-goal-browse', open);
    browse.setAttribute('aria-haspopup', 'dialog');
    browse.append(icon('compass'), label);
    const clear = button('library-goal-clear', event => choose(null, event));
    clear.setAttribute('aria-label', 'Clear goal');
    clear.title = 'Clear goal';
    clear.append(icon('close'));
    controls.append(browse, clear);
    library.palette.querySelector('.studio-palette-meta').prepend(controls);

    const filters = createDesignFilters({library, controls, icon, element, button, search});
    const empty = library.palette.querySelector('[data-palette-empty]');
    const hint = button('library-goal-suggestion', open);
    hint.setAttribute('aria-description', 'Use this goal instead of the current search.');
    const cover = element('img', '');
    cover.alt = '';
    const prompt = element('small', '');
    const suggestion = element('strong', '');
    hint.append(cover, prompt, suggestion, icon('arrow'));
    empty.before(hint);

    const dialog = element('dialog', 'library-goals');
    let opening = 0;
    dialog.setAttribute('aria-labelledby', 'block-goals-title');
    const header = element('header', 'library-goals-header');
    const title = element('h2', '', 'Browse by goal');
    title.id = 'block-goals-title';
    const close = button('studio-button', () => dialog.close());
    close.setAttribute('aria-label', 'Close goals');
    close.append(icon('close'));
    header.append(title, close);
    const body = element('div', 'library-goals-body');
    const note = element('div', 'library-goals-note');
    note.setAttribute('role', 'status');
    const grid = element('div', 'library-goals-grid');
    body.append(note, grid);
    dialog.append(header, body);
    library.palette.append(dialog);

    // Keep Escape and editor shortcuts inside the topmost dialog.
    dialog.addEventListener('keydown', event => {
        event.stopPropagation();
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
    });

    function otherFilters() {
        return library.palette.querySelector('[data-palette-category]').value
            || library.palette.querySelector('.studio-favorites-toolbar [aria-pressed=true]');
    }

    function shortcut() {
        if (library.goal || otherFilters()) return;
        return shortcuts.get(search.value.trim().toLowerCase().replace(/\s+/g, ' '));
    }

    function sync() {
        filters.sync();
        const current = filters.goal()?.name;
        label.textContent = current || 'Browse by goal';
        browse.setAttribute('aria-label', current ? current + ', change goal' : label.textContent);
        clear.hidden = !current;
        const match = shortcut();
        hint.hidden = !match;
        if (match) {
            cover.src = '/assets/builder-demos/' + match.cover + '-thumb.webp';
            prompt.textContent = empty.hidden ? 'Suggested goal' : 'Try this goal instead';
            suggestion.textContent = match.goal.name;
        }
    }

    function arrow(event) {
        if (event.key === 'ArrowDown' && !event.defaultPrevented && !event.isComposing && !hint.hidden && !empty.hidden) {
            event.preventDefault();
            hint.focus();
        }
    }
    search.addEventListener('keydown', arrow);

    function choose(goal, event) {
        dialog.close();
        filters.choose(goal);
        sync();
        // Leave a keyboard user one Down arrow from inserting. Avoid raising
        // a phone keyboard when the user just wants to browse by touch.
        if (event.detail === 0) search.focus();
        else browse.focus({preventScroll: true});
    }

    function show(layouts) {
        const matches = library.matchingLayouts();
        const active = filters.active();
        const filtered = active || search.value.trim() || otherFilters();
        grid.replaceChildren();
        for (const group of goalGroups) {
            const section = element('section', 'library-goals-group');
            const image = element('img', 'library-goals-cover');
            const url = '/assets/builder-demos/' + group.cover;
            image.alt = '';
            image.loading = 'lazy';
            image.sizes = '(max-width: 36rem) 3.5rem, (max-width: 67rem) 45vw, 17rem';
            image.srcset = url + '-thumb.webp 240w, ' + url + '.webp ' + group.width + 'w';
            image.src = url + '-thumb.webp';
            section.append(image, element('h3', '', group.title));
            for (const goal of group.goals) {
                const ids = layouts[goal.key];
                const count = ids.filter(id => matches.has(id) && (!active || active.ids.has(id))).length;
                const item = button('library-goal', event => choose({...goal, layouts: ids}, event));
                item.disabled = count === 0;
                item.setAttribute('aria-pressed', String(filters.goal()?.key === goal.key));
                item.setAttribute('aria-label', goal.name);
                item.setAttribute('aria-description', goal.hint + '. ' + count + (count === 1 ? ' block.' : ' blocks.'));
                const name = element('strong', '', goal.name);
                if (filters.goal()?.key === goal.key) name.prepend(icon('check'));
                item.append(name, element('small', '', goal.hint), element('span', 'library-goal-count', count));
                section.append(item);
            }
            grid.append(section);
        }
        note.textContent = 'Pick a goal to narrow the list. Mix blocks from any group.';
        if (filtered) {
            note.textContent = grid.querySelector('button:enabled')
                ? 'Counts reflect your current filters.' : 'No goals match your current filters.';
            const restore = button('studio-button', () => {
                reset.click();
                show(layouts);
                close.focus();
            });
            restore.textContent = 'Reset filters';
            note.append(restore);
        }
    }

    async function open(event) {
        // Fetch the shortlists only on request. A missing file must never
        // prevent the editor or the rest of the library from opening.
        const match = event.currentTarget === hint ? shortcut() : null;
        const request = ++opening;
        grid.replaceChildren();
        note.textContent = 'Loading goals…';
        dialog.showModal();
        body.scrollTop = 0;
        let layouts;
        try {
            const data = await import('./builder-canvas-goal-catalog.js?v=1');
            layouts = data.goalLayouts;
        } catch {
            note.textContent = 'Goals could not load. Close this window to return to the block library.';
            return;
        }
        // A dismissed suggestion must not replace the search if the user
        // opens the full chooser while that same module is still loading.
        if (!dialog.open || request !== opening) return;
        if (match) {
            search.value = '';
            choose({...match.goal, layouts: layouts[match.goal.key]}, event);
        } else show(layouts);
    }

    function remove() {
        search.removeEventListener('keydown', arrow);
        dialog.close();
        dialog.remove();
        hint.remove();
        filters.remove();
        controls.remove();
    }
    return {sync, remove};
}

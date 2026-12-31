// All links originate in the current website's gallery. A tab suggestion can
// choose an existing card, but never supply a destination or preview URL.
const gallery = document.querySelector('.page-designs');
const picker = gallery.querySelector('.design-picker');
const search = gallery.querySelector('.design-search');
const terms = search.querySelector('input');
const section = search.querySelector('select');
const clear = search.querySelector('button');
const empty = gallery.querySelector('.design-no-match');
const fit = gallery.querySelector('.design-fit');
const start = fit.querySelector('[data-fit-start]');
const extra = fit.querySelector('[data-fit-extra]');
const filters = picker.querySelectorAll('[data-show]');
const shortlist = picker.querySelector('[data-show=picks]');
const status = picker.querySelector('[role=status]');
const pair = gallery.querySelector('.design-pair');
const compare = pair.querySelector('button');
const suggestion = document.querySelector('[data-compare-kept]');
const dialog = document.querySelector('.gallery-comparison');
const normalize = value => value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase();

const designs = Array.from(gallery.querySelectorAll('[data-page-design]'), card => {
    const sections = card.dataset.sections.split(' ');
    const labels = Array.from(section.options).filter(option => sections.includes(option.value));
    return {
        card, sections, key: card.dataset.pageDesign,
        title: card.querySelector('h3').textContent,
        href: card.querySelector('.design-preview').href,
        edit: card.querySelector('[data-use-design]').href,
        keywords: normalize([card.dataset.terms, card.querySelector('.design-heading span').textContent,
            card.querySelector('h3').textContent, card.querySelector('p').textContent,
            ...labels.map(option => option.text)].join(' ')),
        pick: card.querySelector('[data-pick]'),
    };
});

// Keep a comparison in memory on this page, separate from the design the
// customer carried through signup. Filtering never clears those choices.
const picks = new Set();
let filter = 'all';
let openPair;

function choices(first) {
    const order = new Set(first ? [first] : []);
    for (const design of picks) order.add(design);
    for (const design of designs) if (!design.card.hidden) order.add(design);
    for (const design of designs) order.add(design);
    return [...order].slice(0, 2);
}

function updatePair(shown) {
    pair.hidden = !openPair || !shown;
    if (pair.hidden) return;
    const [left, right] = choices();
    const images = pair.querySelectorAll('.design-pair-art span');
    for (const [i, design] of [left, right].entries()) {
        const still = design.card.querySelector('.design-still');
        images[i].style.setProperty('--still', still.style.getPropertyValue('--still'));
    }
    pair.classList.toggle('has-picks', picks.size > 0);
    pair.querySelector('strong').textContent = picks.size >= 2 ? 'From your shortlist'
        : picks.size ? 'Compare your pick' : 'See them side by side';
    pair.querySelector('.design-pair-info span').textContent = left.title + ' and ' + right.title;
}

function matches(design, words) {
    const allowed = filter === 'picks' ? picks.has(design) : filter === 'all' || filter === design.card.dataset.art;
    return allowed && words.every(word => design.keywords.includes(word));
}

// If a single missing section rules out every match, offer to borrow it.
// The artwork filter and shortlist apply to the starting design. Only
// fixed catalog labels can identify a section in a search like "florist FAQ".
function showMix(query) {
    fit.hidden = true;
    fit.querySelector('[data-use-design]').removeAttribute('href');
    if (query === null || fit.querySelector('[data-mix-design]').hidden) return;
    const phrase = ' ' + query + ' ';
    const named = Array.from(section.options).filter(option =>
        option.value && phrase.includes(' ' + normalize(option.text) + ' '));
    const wanted = section.value ? section.selectedOptions[0] : named.length === 1 ? named[0] : null;
    if (!wanted) return;
    const words = phrase.replace(' ' + normalize(wanted.text) + ' ', ' ').trim().split(' ');
    const sources = designs.filter(design => design.sections.includes(wanted.value));
    const candidates = designs.filter(design => matches(design, words) && !sources.includes(design));
    if (!candidates.length || !sources.length) return;
    for (const [field, options] of [[start, candidates], [extra, sources]]) {
        const previous = field.value;
        field.replaceChildren(...options.map(({title, key}) => new Option(title, key, false, key === previous)));
    }
    fit.dataset.section = wanted.value;
    fit.querySelector('[data-fit-type]').textContent = wanted.text;
    fit.querySelector('[data-fit-source]').textContent = wanted.text + ' from';
    fit.hidden = false;
    updateMix();
}

function updateMix() {
    if (fit.hidden) return;
    const base = designs.find(design => design.key === start.value);
    const ids = base.sections.map(type => base.key + '.' + type);
    ids.splice(-1, 0, extra.value + '.' + fit.dataset.section);
    const url = new URL(base.edit);
    url.searchParams.set('design_sections', ids.join(','));
    fit.querySelector('[data-use-design]').href = url.href;
    const still = base.card.querySelector('.design-still');
    fit.querySelector('.design-fit-art').style.setProperty('--still', still.style.getPropertyValue('--still'));
}

function update() {
    if (filter === 'picks' && !picks.size) filter = 'all';
    const words = normalize(terms.value).trim().split(/\s+/);
    shortlist.disabled = !picks.size;
    shortlist.querySelector('span').textContent = String(picks.size);
    for (const button of filters) button.setAttribute('aria-pressed', String(button.dataset.show === filter));
    let shown = 0;
    for (const design of designs) {
        const {card, sections} = design;
        card.hidden = !matches(design, words) || (section.value && !sections.includes(section.value));
        if (!card.hidden) ++shown;
    }
    showMix(shown ? null : words.join(' '));
    empty.hidden = shown > 0 || !fit.hidden;
    clear.disabled = !terms.value && !section.value && filter === 'all';
    gallery.dataset.show = filter;
    gallery.toggleAttribute('data-searching', Boolean(terms.value || section.value));
    status.textContent = (fit.hidden ? shown + ' of ' + designs.length + ' designs' : 'No exact matches · Try a custom mix') +
        (picks.size ? ' · ' + picks.size + ' shortlisted on this page' : '');
    updatePair(shown);
}

function reset() {
    terms.value = '';
    section.value = '';
    filter = 'all';
    update();
    terms.focus();
}

function togglePick(design) {
    const {pick} = design;
    const removing = picks.delete(design);
    if (!removing) picks.add(design);
    pick.setAttribute('aria-pressed', String(!removing));
    pick.title = removing ? 'Shortlist this design' : 'Remove from shortlist';
    update();
    return removing;
}

// The preview can move far beyond its opener. Use the same verified link as
// "Use design", never the opener, selected label or a URL supplied by the frame.
const preview = document.querySelector('.builder-quick-preview');
if (preview?.showModal) {
    const edit = preview.querySelector('[data-edit-preview]');
    const pick = preview.querySelector('.quick-pick');
    const view = preview.querySelector('.quick-shortlist');
    const current = () => preview.open && !edit.hidden && edit.hasAttribute('href')
        ? designs.find(design => design.edit === edit.href) : null;

    function syncPreview() {
        const design = current();
        pick.hidden = !design;
        view.hidden = !design || !picks.size;
        if (!design) return;
        const selected = picks.has(design);
        pick.setAttribute('aria-pressed', String(selected));
        pick.setAttribute('aria-label', 'Shortlist ' + design.title);
        pick.title = design.pick.title;
        view.querySelector('[data-pick-count]').textContent = String(picks.size);
        view.setAttribute('aria-label', 'View shortlist on this page (' + picks.size + ')');
    }

    pick.addEventListener('click', () => {
        const design = current();
        if (!design) return;
        togglePick(design);
        syncPreview();
    });
    view.addEventListener('click', () => {
        if (!current() || !picks.size) return;
        terms.value = '';
        section.value = '';
        filter = 'picks';
        update();
        preview.close();
        shortlist.focus();
    });
    // Also support a gallery whose tools loaded after the first preview opened.
    new MutationObserver(syncPreview).observe(edit, {attributeFilter: ['href', 'hidden']});
    syncPreview();
}

for (const button of filters) button.addEventListener('click', () => {
    filter = button.dataset.show;
    update();
});
for (const [position, design] of designs.entries()) {
    const {pick, card} = design;
    pick.hidden = false;
    pick.addEventListener('click', () => {
        const removing = togglePick(design);
        if (card.hidden) {
            const remaining = designs.filter(item => !item.card.hidden);
            const next = remaining.find(item => designs.indexOf(item) > position) ?? remaining.at(-1);
            (next?.pick ?? terms).focus();
        } else if (removing && !picks.size) pick.focus();
    });
}
terms.addEventListener('input', update);
section.addEventListener('change', update);
clear.addEventListener('click', reset);
for (const button of gallery.querySelectorAll('[data-show-all-designs]')) button.addEventListener('click', reset);
for (const field of [start, extra]) field.addEventListener('change', updateMix);
search.hidden = picker.hidden = false;
update();

if (dialog?.showModal && window.ResizeObserver && designs.length >= 2) {
    const tools = await import('./design-comparison.js?v=section-alignment-20261230').catch(() => null);
    if (tools) {
        openPair = tools.comparison(dialog, designs);
        compare.addEventListener('click', () => openPair(...choices()));
        if (suggestion) {
            suggestion.hidden = false;
            suggestion.addEventListener('click', () => {
                const use = suggestion.parentElement.querySelector('[data-use-kept]');
                const first = designs.find(design => design.edit === use.href);
                if (first) openPair(...choices(first));
            });
        }
        update();
    }
}

import {findMatches, textFields} from './builder-canvas-find-text.js?v=4';

// Resolve the actual control each time the finder opens. A page may not
// allow site-wide edits, have saved history, or have any photos to review.
function editorTools({dialog, showPage, pick}, {blocks, index}) {
    const find = selector => dialog.querySelector(selector);
    const choices = [];
    const pages = () => find('[data-canvas-pages]').click();
    const layers = () => find('[data-canvas-layers]').click();
    const settings = () => showPage(true, false);
    const section = () => pick(index);
    function add(title, caption, keywords, icon, selector, reveal) {
        const control = typeof selector === 'string' ? find(selector) : selector;
        if (!control || control.hidden || control.disabled) return;
        choices.push({
            title, caption, keywords, icon,
            open() {
                reveal?.();
                if (control.hidden || control.disabled) return;
                const details = control.closest('details');
                if (details) details.open = true;
                control.focus({preventScroll: true});
                control.scrollIntoView({block: 'nearest'});
                // Never activate a checkbox, change a value or submit a form.
                if (control.matches('button[type="button"]')) control.click();
            },
        });
    }
    function setting(title, caption, keywords, icon, selector) {
        add(title, caption, keywords, icon, '[data-visual-page] ' + selector, settings);
    }

    add('Add block', 'Browse the block library', 'insert section starter layouts', 'add', '[data-canvas-add]');
    setting('Personalize text', 'Replace sample copy across the page', 'starter copy customise customize', 'text', '[data-sample-open="setup"]');
    setting('Review page images', 'Replace photos, adjust crops and review descriptions', 'photo photos pictures media focal point alt text', 'photo', '[data-images-open]');
    setting('Header & menu', 'Set up site navigation and your logo', 'navbar links brand', 'header', '[data-site-header]');
    setting('Site styles', 'Colors and typography across the site', 'brand fonts color colors colour colours theme', 'style', '[data-site-styles]');
    setting('Site icon', 'Create the icon visitors see in browser tabs', 'favicon bookmark browser monogram initials', 'style', '[data-site-icon]');
    add('Page layers', 'Find and reorder blocks', 'move drag order sections', 'layers', '[data-canvas-layers]');
    if (blocks.length) {
        add('Organize blocks', 'Work with several blocks together', 'move reorder group sections', 'layers', '[data-organize-open]', layers);
        add('Block design', 'Style the selected block', 'spacing padding layout background', 'style', '[data-panel=design]', section);
        add('Block content', 'Edit the selected block', 'settings inspector fields', 'text', '[data-panel=content]', section);
        setting('Find & replace', 'Change matching text across the page', 'copy words search', 'search', '[data-find-open]');
    }
    setting('Review button links', 'Check where each button goes', 'destinations urls cta calls action', 'link', '[data-links-open]');
    setting('Site footer', 'Edit the bottom of every page', 'copyright navigation social', 'footer', '[data-site-footer]');
    setting('Page title', 'Rename this page', 'settings setup name', 'text', '[data-page-field=title]');
    setting('Page address', 'Review the path for this page', 'url slug permalink settings', 'link', '[data-page-field=slug]');
    setting('Show in site menu', 'Review visibility in navigation', 'hide links', 'header', '[data-page-field=hide_from_navigation]');
    setting('Set as homepage', 'Review the homepage setting', 'home page front root landing', 'page', '[data-page-field=is_homepage]');
    setting('Page accent', 'Choose a color for this page', 'color colour hex palette', 'style', '[data-page-hex]');
    setting('Search listing', 'Edit the title shown in search results', 'seo google meta indexing', 'search', '[data-page-field=seo_title]');
    setting('Search description', 'Describe the page for search engines', 'seo google meta snippet', 'search', '[data-page-field=seo_description]');
    setting('Search visibility', 'Review search indexing preferences', 'seo noindex exclude skip', 'search', '[data-page-field=exclude_from_search]');
    setting('Share card', 'Design the preview for shared links', 'social media sharing og image', 'photo', '[data-share-open]');
    add('Site pages', 'Open another page or start a blank one', 'switch new create', 'page', '[data-canvas-pages]');
    add('New from design', 'Browse one-page designs', 'create templates starters', 'add', '#visual-pages [data-page-gallery]', pages);
    setting('Page history', 'Compare saved versions', 'restore revisions older changes', 'layers', '[data-history-open]');
    const preview = find('.visual-finish [data-canvas-review]').getClientRects().length ? '.visual-finish' : '.visual-tools';
    add('Preview page', 'Compare your draft on different screens', 'desktop tablet phone mobile', 'preview', preview + ' [data-canvas-review]');
    add('Review before publishing', 'Check this draft and your next steps', 'publish release launch', 'check', '[data-canvas-publish]');
    // Focus the real link. Opening another tab is a separate, deliberate
    // action. Never index a URL, inbox contents or data from another page.
    for (const link of dialog.querySelectorAll('[data-website-tools] a')) {
        add(link.querySelector('strong').textContent, 'Show link in Manage content',
            link.querySelector('small').textContent, 'link', link, settings);
    }
    return choices;
}

function normalize(value) {
    return value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase().trim().replace(/[-_\s]+/g, ' ');
}

function indexEntry(title, keywords, details) {
    return {...details, title, name: normalize(title), terms: normalize(title + ' ' + keywords)};
}

function score({name, terms, keywords}, query, words) {
    if (name === query) return 0;
    // A task like “SEO” should beat the same letters inside “closeout”.
    if (name.startsWith(query) || keywords?.split(' ').includes(query)) return 1;
    if (words.every(word => (' ' + name).includes(' ' + word))) return 2;
    if (!words.every(word => terms.includes(word))) return Infinity;
    if (words.every(word => (' ' + terms).includes(' ' + word))) return 3;
    if (words.every(word => name.includes(word))) return 4;
    if (words.every(word => word.length > 3)) return 5;
    return Infinity;
}

function pageResults({blocks, labels}, fields, term, query, words) {
    const matches = term ? findMatches(fields, term, {drafts: true, onePerField: true}) : [];
    const matching = new Set(matches.map(hit => hit.field.index));
    const items = [];
    for (const [index, block] of blocks.entries()) {
        if (matching.has(index)) continue;
        const title = block.title || block.type;
        const item = indexEntry(title, labels[index] + ' ' + block.type, {index, block});
        const rank = score(item, query, words);
        if (Number.isFinite(rank)) items.push({...item, rank});
    }
    for (const hit of matches) {
        const {field, start, end} = hit;
        const index = field.index;
        items.push({
            hit, index, block: blocks[index],
            rank: start > 0 ? 2 : end === field.value.length ? 0 : 1,
        });
    }
    return items.sort((a, b) => a.index - b.index);
}

// No index is persisted. In particular we never search the form as a whole,
// destination URLs, serialized metadata, or another page's private content.
export function finderIndex(options, state, stack) {
    const {library} = options;
    const tools = editorTools(options, state).map(tool =>
        indexEntry(tool.title, tool.caption + ' ' + tool.keywords, tool));
    const fields = textFields(stack);
    const entries = library.available()
        .map(entry => indexEntry(entry.title, entry.search, {entry}));

    return (term, scope) => {
        // Show the first few useful destinations from each group before
        // filtering. Only the tiles on the visible results page are built.
        if (!term && scope === 'all') {
            const blocks = pageResults(state, fields, '', '', []);
            return [...tools.slice(0, 3), ...blocks.slice(0, 2), ...entries.slice(0, 3),
                ...tools.slice(3), ...blocks.slice(2), ...entries.slice(3)];
        }
        const query = normalize(term);
        const words = query.split(' ');
        const rows = [];
        function collect(group) {
            for (const item of group) {
                const rank = score(item, query, words);
                if (Number.isFinite(rank)) rows.push({...item, rank});
            }
        }
        if (scope === 'tools' || scope === 'all') collect(tools);
        if (scope === 'page' || (scope === 'all' && term)) {
            rows.push(...pageResults(state, fields, term, query, words));
        }
        if (scope === 'add' || (scope === 'all' && term)) collect(entries);
        if (term) rows.sort((a, b) => a.rank - b.rank);
        return rows;
    };
}

import {layoutPreview} from './design-layout-preview.js?v=photo-stack-release-composed-20261230';
import {styleControls} from './design-layout-styles.js?v=1';

const labels = {
    hero: 'Opening', content: 'Story', form: 'Contact form', pricing: 'Pricing',
    facts: 'Key facts', features: 'Features', process: 'How it works', cards: 'Services', faq: 'FAQ',
};
const sectionTerms = {
    hero: 'hero introduction welcome banner', form: 'contact enquiry request',
    content: 'about text', facts: 'details numbers', faq: 'questions answers',
    process: 'steps', pricing: 'prices plans rates', cards: 'cards offers', features: 'benefits',
};
const role = id => id.split('.')[1];
const middle = id => !['hero', 'form'].includes(role(id));
const same = (a, b) => a.join(',') === b.join(',');
const keptValue = (key, ids, style) => key + (ids ? ':' + ids : '') + (style ? '~' + style : '');
const icons = {
    swap: 'M3 8h17l-4-4m5 12H4l4 4',
    up: 'M12 20V4m-7 7 7-7 7 7',
    down: 'M12 4v16m-7-7 7 7 7-7',
    remove: 'M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7m4-7v7',
};

function element(tag, text) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    return node;
}

function control(name, icon, action) {
    const button = element('button');
    button.type = 'button';
    button.title = name;
    button.setAttribute('aria-label', name);
    button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' + icons[icon] + '"/></svg>';
    button.addEventListener('click', action);
    return button;
}

// History contains only catalog IDs. Previewing a section or an entire
// design creates a candidate outside history until the owner accepts it.
export function openLayout({template, opener, link, url, key, titles, industries, searchTerms, choices, accents, limit}) {
    const dialog = template.content.querySelector('dialog').cloneNode(true);
    const find = selector => dialog.querySelector(selector);
    const sample = !link;
    const reviewing = opener.dataset.mixDesign === 'review';
    const share = find('[data-design-review-link]');
    const firstPick = opener.dataset.mixDesign === 'pick';
    const inPlace = firstPick || opener.dataset.mixDesign === 'resume';
    const catalog = Object.keys(choices);
    const original = design => catalog.filter(id => id.startsWith(design + '.'));
    const selection = url.searchParams.get('design_sections');
    const startingIds = selection?.split(',') ?? original(key);
    const startingStyle = url.searchParams.get('design_style');
    // A gallery mix adds a section from another design. Show that section
    // immediately so the customer can assess it in context before editing.
    const firstSection = opener.dataset.mixDesign === 'fit'
        ? startingIds.findIndex(id => !id.startsWith(key + '.')) : 0;
    const history = [{key, ids: startingIds, index: Math.max(0, firstSection), style: startingStyle}];
    let position = 0;
    const current = () => history[position];
    const unchanged = () => !firstPick && key === current().key
        && startingStyle === current().style && same(startingIds, current().ids);
    let comparing = false;
    let browsing = null;
    let drag = null;
    let ready = false;

    const memory = document.querySelector('[data-design-memory]');
    const inspector = find('.layout-inspector');
    const views = find('.layout-views');
    const sectionsButton = find('[data-show-sections]');
    const stylesButton = find('[data-show-styles]');
    const styles = find('.layout-styles');
    const compare = find('[data-compare-style]');
    const endComparison = find('[data-end-comparison]');
    const controls = styleControls({panel: styles, choose: chooseStyle});
    const list = inspector.querySelector('ol');
    const add = find('[data-add]');
    const undo = find('[data-undo]');
    const redo = find('[data-redo]');
    const reset = find('[data-reset]');
    const switcher = find('[data-switch]');
    const browser = find('.layout-browser');
    const filter = find('[data-kind-filter]');
    const place = find('[data-insert-after]');
    const options = find('.layout-options');
    const search = find('.layout-search input');
    const results = find('.layout-search [role=status]');
    const cycle = find('.layout-cycle');
    const designSearch = {placeholder: search.placeholder, label: search.getAttribute('aria-label')};
    const note = find('[data-note]');
    const feedback = find('.layout-feedback');
    const edit = find('[data-edit]');
    const keep = find('[data-keep]');
    const apply = find('[data-apply]');
    const host = opener.closest('dialog');
    const preview = layoutPreview({dialog, choices, sample, available, select, shortcuts});
    const targetChange = new MutationObserver(() => available(ready));

    function path(ids, design = current().key) {
        const target = new URL(url);
        if (inPlace || reviewing) target.pathname = '/designs/' + design + '/preview';
        if (same(ids, original(design))) target.searchParams.delete('design_sections');
        else target.searchParams.set('design_sections', ids.join(','));
        if (!comparing && current().style) target.searchParams.set('design_style', current().style);
        else target.searchParams.delete('design_style');
        return target;
    }

    // Construct a new public address. The authenticated preview URL can
    // contain a website ID or other state that must never leave the editor.
    function reviewPath() {
        const {key, ids, style} = current();
        const target = new URL('/designs/' + key + '/review', location.origin);
        if (!same(ids, original(key))) target.searchParams.set('design_sections', ids.join(','));
        if (style) target.searchParams.set('design_style', style);
        return target;
    }

    function available(value, siteAccent) {
        if (siteAccent !== undefined) controls.siteColor(siteAccent);
        ready = value;
        note.removeAttribute('data-error');
        const active = !browsing && !comparing && value;
        keep.disabled = !active;
        share.disabled = !active;
        const review = active ? reviewPath() : null;
        share.dataset.designReviewLink = review?.href ?? '';
        edit.setAttribute('aria-disabled', String(!active));
        if (reviewing && active) edit.href = review.href;
        else if (!sample && active) edit.href = path(current().ids).href;
        else edit.removeAttribute('href');
        apply.disabled = !browsing?.choice || browsing.filteredOut || !value;
        if (comparing) {
            note.textContent = 'Original style with your current sections. Your changes are still here.';
        } else if (browsing?.filteredOut) {
            note.textContent = browsing.designs ? 'Choose a matching design or clear the search.'
                : 'Choose a matching section or clear the search.';
        } else if (browsing?.initial) {
            note.textContent = 'Choose a starting point. You can customize every section.';
        } else if (browsing?.designs) {
            note.textContent = browsing.choice ? 'This replaces all sections. You can undo the switch.'
                : 'Preview a complete design before switching.';
        } else if (browsing) {
            note.textContent = browsing.choice ? choices[browsing.choice].heading
                : 'Select a section to preview it on this page.';
        } else if (reviewing) {
            edit.textContent = unchanged() ? 'Back to review' : 'Review changes';
            note.textContent = 'Review this sample before choosing it for your next page.';
        } else if (inPlace) {
            keep.textContent = firstPick ? 'Keep layout' : unchanged() ? 'Done' : 'Update layout';
            note.textContent = 'Kept in this tab for Builder. Your plan and order stay the same.';
        } else if (sample) {
            note.textContent = 'Keep this layout in this tab. Edit the text and photos after signup.';
        } else {
            // The canvas can finish a save or acquire new edits while this is open.
            const separate = link.target === '_blank';
            edit.textContent = separate ? 'Edit in new tab' : 'Start editing';
            if (separate) edit.target = '_blank';
            else edit.removeAttribute('target');
            note.textContent = separate ? 'Opens in a new tab to keep your edits here.'
                : 'Edit the text and photos before saving your new page.';
        }
    }

    function render(ids = current().ids, index = current().index, design = current().key) {
        const source = path(ids, design);
        source.hash = '';
        if (!sample) source.searchParams.set('design_preview', '1');
        find('h2').textContent = titles[design];
        preview.render(source, ids, index, titles[design]);
    }

    function showStyles(show) {
        sectionsButton.setAttribute('aria-pressed', String(!show));
        stylesButton.setAttribute('aria-pressed', String(show));
        styles.hidden = !show;
        inspector.hidden = show;
        preview.styling(show);
        if (!show && comparing) compareStyle(false);
        if (!show) list.children[current().index].scrollIntoView({block: 'nearest'});
    }

    function comparisonMode(value) {
        comparing = value;
        compare.setAttribute('aria-pressed', String(value));
        endComparison.hidden = !value;
        find('.layout-commit').hidden = value;
    }

    function compareStyle(value) {
        const restoreFocus = document.activeElement === endComparison;
        comparisonMode(value);
        render();
        if (restoreFocus) compare.focus();
        feedback.textContent = value ? 'Previewing original style.' : 'Previewing your style.';
    }

    function chooseStyle(style, name) {
        const state = current();
        if (state.style === style) {
            if (comparing) compareStyle(false);
            return;
        }
        change(state.ids, state.index, !style ? 'Original style restored.'
            : name ? name + ' style applied.' : 'Page style updated.', {style});
    }

    function tile(id, option) {
        const button = element('button');
        button.type = 'button';
        const swatch = element('span');
        swatch.dataset.swatch = id;
        swatch.setAttribute('aria-hidden', 'true');
        const name = element('span');
        const source = titles[id.split('.')[0]];
        name.append(element('small', labels[role(id)]), element('strong', choices[id].heading));
        if (option) name.append(element('span', source));
        button.append(swatch, name);
        return button;
    }

    function focusRow(action) {
        const row = list.querySelector('[aria-current=true]');
        const target = action && row.parentElement.querySelector('[data-action="' + action + '"]:enabled');
        (target || row).focus({preventScroll: true});
        row.parentElement.scrollIntoView({block: 'nearest'});
    }

    function select(index, fromList = false) {
        if (browsing || index < 0 || dialog.hasAttribute('data-expanded')) return;
        current().index = index;
        preview.highlight(index, fromList);
        for (const [i, row] of [...list.children].entries()) {
            row.firstElementChild.setAttribute('aria-current', String(i === index));
            const actions = row.querySelector('.layout-move');
            if (actions) actions.hidden = i !== index;
        }
        if (!inspector.hidden) list.children[index].scrollIntoView({block: 'nearest'});
    }

    function move(index, delta, action) {
        const ids = [...current().ids];
        const to = index + delta;
        if (to < 1 || to >= ids.length - 1) return;
        ids.splice(to, 0, ...ids.splice(index, 1));
        change(ids, to, 'Section moved to position ' + (to + 1) + '.', {action});
    }

    function finishDrag() {
        if (!drag) return;
        drag.source.removeAttribute('data-moving');
        drag.target?.removeAttribute('data-drop');
        drag = null;
    }

    function outline() {
        finishDrag();
        const {ids, index, key, style} = current();
        // Disabling a focused button can move focus to the document after this
        // handler returns. Keep subsequent Undo/Redo keystrokes in the dialog.
        const focused = document.activeElement;
        if (!styles.hidden && (focused === endComparison
            || (!style && (focused === compare || focused === find('[data-reset-style]')))
            || (focused === undo && position === 0)
            || (focused === redo && position === history.length - 1))) {
            stylesButton.focus();
        }
        comparisonMode(false);
        compare.disabled = !style;
        find('[data-style-dot]').hidden = !style;
        controls.update(style, accents[key]);
        undo.disabled = position === 0;
        redo.disabled = position === history.length - 1;
        reset.disabled = same(ids, original(current().key));
        add.disabled = ids.length >= limit;
        find('[data-help]').textContent = add.disabled ? 'This page has reached its limit of ' + limit + ' sections.'
            : 'The opening button links to the form at the end. You can swap either section.';
        find('[data-total]').textContent = String(ids.length);
        list.replaceChildren();
        ids.forEach((id, i) => {
            const row = element('li');
            const item = tile(id, false);
            item.title = choices[id].heading;
            item.setAttribute('aria-current', String(i === index));
            item.addEventListener('click', () => select(i, true));
            const swap = control('Replace ' + choices[id].heading, 'swap', () => browse(i, false));
            swap.dataset.action = 'swap';
            row.append(item, swap);
            if (middle(id)) {
                const actions = element('div');
                actions.className = 'layout-move';
                actions.hidden = i !== index;
                const up = control('Move up', 'up', () => move(i, -1, 'up'));
                const down = control('Move down', 'down', () => move(i, 1, 'down'));
                up.disabled = i === 1;
                down.disabled = i === ids.length - 2;
                up.dataset.action = 'up';
                down.dataset.action = 'down';
                const remove = control('Remove section', 'remove', () => {
                    const next = [...ids];
                    next.splice(i, 1);
                    change(next, i, choices[id].heading + ' removed.');
                });
                remove.append('Remove');
                actions.append(up, down, remove);
                row.append(actions);
                // The fixed opening and contact form are never drop targets.
                item.draggable = ids.length > 3;
                if (item.draggable) {
                    item.setAttribute('aria-keyshortcuts', 'Alt+ArrowUp Alt+ArrowDown');
                    item.title += ' · Alt + ↑ or ↓ to move';
                }
                item.addEventListener('dragstart', event => {
                    drag = {index: i, source: row};
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', labels[role(id)]);
                    row.setAttribute('data-moving', '');
                });
                item.addEventListener('dragend', finishDrag);
                row.addEventListener('dragover', event => {
                    if (!drag || i === drag.index) return;
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'move';
                    drag.target?.removeAttribute('data-drop');
                    drag.target = row;
                    row.dataset.drop = i < drag.index ? 'before' : 'after';
                });
                row.addEventListener('dragleave', event => {
                    if (!row.contains(event.relatedTarget)) row.removeAttribute('data-drop');
                });
                row.addEventListener('drop', event => {
                    if (!drag || i === drag.index) return;
                    event.preventDefault();
                    move(drag.index, i - drag.index);
                });
                item.addEventListener('keydown', event => {
                    if (event.altKey && ['ArrowUp', 'ArrowDown'].includes(event.key)) {
                        event.preventDefault();
                        move(i, event.key === 'ArrowUp' ? -1 : 1);
                    }
                });
            }
            list.append(row);
        });
    }

    function change(ids, index, text, {action, reviewed = false, design = current().key, style = current().style} = {}) {
        history.splice(position + 1);
        history.push({key: design, ids, index, style});
        if (history.length > 50) history.shift();
        position = history.length - 1;
        outline();
        if (reviewed) available(true);
        else render();
        if (styles.hidden) focusRow(action);
        feedback.textContent = text;
    }

    function travel(step) {
        if (!history[position + step] || browsing) return;
        position += step;
        outline();
        render();
        if (styles.hidden) focusRow();
        else if (document.activeElement?.disabled || document.activeElement === document.body) stylesButton.focus();
        feedback.textContent = step < 0 ? 'Change undone.' : 'Change restored.';
    }

    function trySection(id) {
        browsing.choice = id;
        const ids = [...current().ids];
        ids.splice(browsing.index, browsing.insert ? 0 : 1, id);
        browsing.proposal = ids;
        render(ids, browsing.index);
    }

    function designTile(id) {
        const button = element('button');
        button.type = 'button';
        button.dataset.designOption = id;
        const image = new Image(800, 500);
        image.alt = '';
        image.loading = 'lazy';
        image.src = '/assets/builder-demos/start-' + id + '.webp';
        const name = element('span');
        name.append(element('strong', titles[id]), element('small', industries[id] + ' · ' + original(id).length + ' sections'));
        button.append(image, name);
        return button;
    }

    // Filter the existing tiles locally. Typing never requests a preview.
    const fold = text => text.normalize('NFKD').replace(/\p{M}|['’]/gu, '').toLowerCase();
    const matches = () => [...options.querySelectorAll(':scope > button:not([hidden])')];

    function filterOptions() {
        if (!browsing) return;
        const words = fold(search.value).trim().split(/\s+/);
        const candidates = options.querySelectorAll(':scope > button');
        browsing.filteredOut = false;
        let count = 0;
        for (const item of candidates) {
            const id = item.dataset.designOption || item.dataset.sectionOption;
            const source = browsing.designs ? id : id.split('.')[0];
            const text = browsing.designs ? original(source).map(section => labels[role(section)])
                : [choices[id].heading, role(id), labels[role(id)], sectionTerms[role(id)]];
            const terms = fold([titles[source], industries[source], searchTerms[source], ...text].join(' '));
            item.hidden = !words.every(word => terms.includes(word));
            if (!item.hidden) count++;
            else if (id === browsing.choice) browsing.filteredOut = true;
        }
        results.textContent = count + ' of ' + candidates.length;
        cycle.hidden = browsing.designs || count < 2;
        options.querySelector('.layout-empty')?.remove();
        if (!count) {
            const empty = element('div', browsing.designs ? 'No matching designs.' : 'No matching sections.');
            empty.className = 'layout-empty';
            const clear = element('button', 'Clear search');
            clear.type = 'button';
            clear.addEventListener('click', clearSearch);
            empty.append(clear);
            options.append(empty);
        }
        options.scrollTop = 0;
        available(ready);
    }

    // Use the same preview and Apply gate as clicking a tile. Scrolling the
    // results here keeps focus on the stepper for repeated comparisons.
    for (const step of cycle.querySelectorAll('button')) {
        step.addEventListener('click', () => {
            if (!browsing || browsing.designs) return;
            const visible = matches();
            if (visible.length < 2) return;
            const selected = visible.findIndex(item => item.dataset.sectionOption === browsing.choice);
            const offset = Number(step.dataset.step);
            const index = selected < 0 ? (offset > 0 ? 0 : visible.length - 1)
                : (selected + offset + visible.length) % visible.length;
            const next = visible[index];
            next.click();
            const tile = next.getBoundingClientRect();
            const view = options.getBoundingClientRect();
            if (tile.bottom > view.bottom || tile.top < view.top) {
                options.scrollTop += tile.top - view.top - (view.height - tile.height) / 2;
            }
            feedback.textContent = 'Preview ' + (index + 1) + ' of ' + visible.length + '. ' + next.title;
        });
    }

    options.addEventListener('keydown', event => {
        if (!event.target.matches('[data-section-option]') || event.altKey || event.ctrlKey || event.metaKey) return;
        if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        const visible = matches();
        const focused = visible.indexOf(event.target);
        const index = event.key === 'Home' ? 0 : event.key === 'End' ? visible.length - 1
            : focused + (event.key === 'ArrowDown' ? 1 : -1);
        if (index < 0) search.focus();
        else visible[index]?.focus();
    });

    function clearSearch() {
        search.value = '';
        filterOptions();
        search.focus();
    }

    search.addEventListener('input', filterOptions);
    search.addEventListener('keydown', event => {
        if (event.isComposing) {
            event.stopPropagation();
            return;
        }
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
        if (event.key === 'Escape' && !search.value) return;
        event.stopPropagation();
        if (event.key === 'Escape') {
            event.preventDefault();
            clearSearch();
        } else if (event.key === 'Enter' || event.key === 'ArrowDown') {
            event.preventDefault();
            const first = matches()[0];
            first?.focus();
            if (event.key === 'Enter') first?.click();
        }
    });

    function showOptions() {
        options.replaceChildren();
        options.scrollTop = 0;
        for (const id of browsing.ids) {
            if (!browsing.designs && filter.value && role(id) !== filter.value) continue;
            const item = browsing.designs ? designTile(id) : tile(id, true);
            if (!browsing.designs) {
                item.title = choices[id].heading;
                item.dataset.sectionOption = id;
            }
            item.setAttribute('aria-pressed', String(browsing.choice === id));
            item.addEventListener('click', () => {
                for (const button of options.children) button.setAttribute('aria-pressed', String(button === item));
                browsing.filteredOut = false;
                if (browsing.designs) {
                    browsing.choice = id;
                    browsing.proposal = original(id);
                    render(browsing.proposal, 0, id);
                } else trySection(id);
            });
            options.append(item);
        }
        filterOptions();
    }

    function mode() {
        views.hidden = Boolean(browsing);
        browser.hidden = find('.layout-apply').hidden = !browsing;
        search.parentElement.hidden = !browsing;
        search.value = '';
        search.placeholder = browsing?.designs ? designSearch.placeholder : 'Heading or business';
        search.setAttribute('aria-label', browsing?.designs ? designSearch.label : 'Search sections by heading, type or business');
        apply.textContent = browsing?.initial ? 'Customize' : browsing?.designs ? 'Use design' : 'Use section';
        options.setAttribute('aria-label', browsing?.designs ? 'Page designs' : 'Section options');
        find('[data-cancel]').setAttribute('aria-label', browsing?.initial ? 'Back to order' : 'Back to page sections');
        inspector.hidden = find('.layout-commit').hidden = Boolean(browsing);
        undo.disabled = Boolean(browsing) || position === 0;
        redo.disabled = Boolean(browsing) || position === history.length - 1;
    }

    function browseDesigns(initial = false) {
        const ids = Object.keys(titles);
        browsing = initial
            ? {designs: true, initial, ids, choice: key, proposal: current().ids}
            : {designs: true, ids: ids.filter(id => id !== current().key)};
        mode();
        available(ready);
        browser.querySelector('h3').textContent = initial ? 'Choose a design' : 'Switch design';
        filter.hidden = place.hidden = true;
        showOptions();
        find('[data-cancel]').focus();
    }

    function browse(index, insert) {
        const {ids} = current();
        const fixed = !insert && !middle(ids[index]);
        const candidates = catalog.filter(id => !ids.includes(id)
            && (fixed ? role(id) === role(ids[index]) : middle(id)));
        browsing = {index, insert, ids: candidates};
        preview.highlight(insert ? index - 1 : index, true);
        mode();
        available(ready);
        browser.querySelector('h3').textContent = insert ? 'Add a section' : 'Replace ' + labels[role(ids[index])].toLowerCase();
        filter.replaceChildren(new Option('All sections', ''));
        for (const type of new Set(candidates.map(role))) filter.add(new Option(labels[type], type));
        filter.hidden = fixed;
        place.hidden = !insert;
        if (insert) {
            place.replaceChildren();
            ids.slice(0, -1).forEach((id, i) => {
                const name = labels[role(id)] + ' · ' + choices[id].heading;
                place.add(new Option('After ' + (i + 1) + '. ' + name, String(i + 1)));
            });
            place.value = String(index);
        }
        if (!fixed && !insert && candidates.some(id => role(id) === role(ids[index]))) filter.value = role(ids[index]);
        showOptions();
        find('[data-cancel]').focus();
    }

    function cancel() {
        if (browsing.initial) {
            close();
            return;
        }
        const {choice, insert, index, designs} = browsing;
        browsing = null;
        mode();
        if (choice) render();
        else {
            preview.highlight(current().index, true);
            available(ready);
        }
        if (designs) switcher.focus();
        else if (insert) add.focus();
        else list.children[index].querySelector('[data-action=swap]').focus();
    }

    function close() {
        targetChange.disconnect();
        preview.close();
        dialog.close();
        dialog.remove();
        // Re-read the tab on return, even if the owner cancelled. Storage
        // might have been cleared or changed while the dialog was open.
        if (inPlace) memory.dispatchEvent(new Event('change'));
        if (opener.getClientRects().length) opener.focus();
        else if (inPlace) {
            const target = memory.hidden ? document.querySelector('[data-mix-design="pick"]:not([hidden])')
                : memory.querySelector('[data-mix-design="resume"]');
            (target || document.querySelector('[data-current-plan], [data-signup-choice], #website-plans, .dashboard-order'))?.focus();
        }
    }

    function back() {
        if (drag) finishDrag();
        else if (dialog.hasAttribute('data-expanded')) preview.expanded(false);
        else if (comparing) compareStyle(false);
        else if (browsing) cancel();
        else close();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            back();
        }
        if (event.ctrlKey || event.metaKey) {
            const key = event.key.toLowerCase();
            if (['z', 'y', 's'].includes(key)) event.preventDefault();
            if (key === 'z' || key === 'y') travel(key === 'y' || event.shiftKey ? 1 : -1);
        }
    }

    function plans() {
        close();
        host.close();
        document.querySelector('[data-see-builder]').click();
    }
    keep.addEventListener('click', () => {
        if (!ready || browsing || comparing) return;
        if (inPlace && unchanged()) {
            close();
            return;
        }
        const storageKey = memory.dataset.designMemory;
        const sections = path(current().ids).searchParams.get('design_sections');
        const value = keptValue(current().key, sections, current().style);
        try {
            const expected = firstPick ? null : keptValue(key, selection, startingStyle);
            if (inPlace && sessionStorage.getItem(storageKey) !== expected) {
                note.setAttribute('data-error', '');
                note.textContent = feedback.textContent = 'Your pick has changed. Close to refresh.';
                return;
            }
            sessionStorage.setItem(storageKey, value);
        } catch {
            if (inPlace) {
                note.setAttribute('data-error', '');
                note.textContent = feedback.textContent = 'This tab couldn’t keep your changes. Try again.';
                return;
            }
            note.textContent = 'This browser can’t keep the layout. You can build it again after signup.';
            const skip = element('button', 'See plans without keeping');
            skip.type = 'button';
            skip.addEventListener('click', plans);
            note.append(skip);
            skip.focus();
            return;
        }
        if (inPlace) {
            close();
            if (!firstPick) memory.querySelector('[role=status]').textContent = 'Updated in this tab';
        } else {
            memory.dispatchEvent(new Event('change'));
            plans();
        }
    });
    place.addEventListener('change', () => {
        browsing.index = Number(place.value);
        if (browsing.choice) trySection(browsing.choice);
        else preview.highlight(browsing.index - 1, true);
    });
    filter.addEventListener('change', () => {
        if (browsing.choice) {
            browsing.choice = browsing.proposal = null;
            render(current().ids, browsing.insert ? browsing.index - 1 : browsing.index);
        }
        showOptions();
    });
    add.addEventListener('click', () => browse(Math.min(current().index + 1, current().ids.length - 1), true));
    sectionsButton.addEventListener('click', () => showStyles(false));
    stylesButton.addEventListener('click', () => showStyles(true));
    compare.addEventListener('click', () => compareStyle(!comparing));
    endComparison.addEventListener('click', () => compareStyle(false));
    undo.addEventListener('click', () => travel(-1));
    redo.addEventListener('click', () => travel(1));
    reset.addEventListener('click', () => change(original(current().key), 0, 'Original sections restored.'));
    find('[data-discard]').addEventListener('click', cancel);
    find('[data-cancel]').addEventListener('click', cancel);
    apply.addEventListener('click', () => {
        if (!ready || !browsing?.proposal || browsing.filteredOut) return;
        const {proposal, index, insert, designs, choice, initial} = browsing;
        browsing = null;
        mode();
        // This exact selection is already in the verified preview. Keep
        // the same frame, scroll position and downloaded images on Apply.
        if (initial) {
            // Start history at the owner's choice, never at an arbitrary first preview.
            history[0] = {key: choice, ids: proposal, index: 0, style: null};
            outline();
            available(true);
            focusRow();
        } else if (designs) {
            change(proposal, 0, titles[choice] + ' selected.', {reviewed: true, design: choice});
        } else {
            change(proposal, index, insert ? 'Section added.' : 'Section replaced.', {reviewed: true});
        }
    });
    find('[data-close]').addEventListener('click', back);
    dialog.addEventListener('keydown', shortcuts);
    dialog.addEventListener('cancel', event => { event.preventDefault(); back(); });
    if (inPlace || reviewing) {
        find('[data-section-label]').textContent = 'Sections';
        switcher.hidden = false;
        switcher.addEventListener('click', () => browseDesigns());
    }
    if (reviewing) edit.addEventListener('click', event => {
        if (unchanged() && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            if (ready && !browsing && !comparing) close();
        }
    });
    edit.hidden = sample && !reviewing;
    keep.hidden = !sample || reviewing;
    if (link) targetChange.observe(link, {attributes: true, attributeFilter: ['target']});
    document.body.append(dialog);
    dialog.showModal();
    if (firstPick) browseDesigns(true);
    else outline();
    render();
}

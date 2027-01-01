(() => {
    'use strict';
    const studio = document.getElementById('block-studio');
    const form = document.getElementById('builder-editor-form');
    if (!studio || !form) return;
    const canvasButton = studio.querySelector('[data-canvas-open]');
    const canvasTemplate = studio.querySelector('[data-canvas-dialog]');
    const canPreview = canvasButton && canvasTemplate && typeof HTMLDialogElement !== 'undefined'
        && HTMLDialogElement.prototype.showModal && typeof ResizeObserver !== 'undefined'
        && window.CSS?.supports?.('container-type: size');
    const mode = studio.querySelector('[data-stack-mode]');
    const payload = studio.querySelector('[data-stack-input]');
    const blockLimit = Number(payload.dataset.blockLimit) || 30;
    const pageLimit = Number(payload.dataset.pageLimit) || 262144;
    const list = studio.querySelector('[data-stack-list]');
    const outline = studio.querySelector('[data-stack-outline]');
    const outlineLabel = studio.querySelector('[data-stack-outline-label]');
    const outlineList = studio.querySelector('[data-stack-outline-list]');
    const status = studio.querySelector('[data-stack-status]');
    const palette = studio.querySelector('[data-palette]');
    const paletteTriggers = studio.querySelectorAll('[data-open-palette]');
    const paletteHeading = studio.querySelector('[data-palette-heading]');
    const paletteOptions = studio.querySelector('[data-palette-options]');
    const paletteSearch = studio.querySelector('[data-palette-search]');
    const paletteEmpty = studio.querySelector('[data-palette-empty]');
    const paletteCategory = studio.querySelector('[data-palette-category]');
    const paletteResultStatus = studio.querySelector('[data-palette-result-status]');
    const palettePagination = studio.querySelector('[data-palette-pagination]');
    const palettePrevious = studio.querySelector('[data-palette-previous]');
    const paletteNext = studio.querySelector('[data-palette-next]');
    const palettePageSize = 24;
    // The palette is rebuilt on each search. Only request artwork near the viewport.
    const pendingTiles = new Map();
    const tileObserver = typeof IntersectionObserver === 'function' ? new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            tileObserver.unobserve(entry.target);
            pendingTiles.get(entry.target)?.();
            pendingTiles.delete(entry.target);
        }
    }, {rootMargin: '180px'}) : null;
    let palettePage = 0;
    let paletteGoal = null;
    const paletteFitToggle = studio.querySelector('[data-palette-fit]');
    const pageVisibility = form.querySelector('[name="access_visibility"]');
    let paletteFitOnly = false;
    const favoritesToggle = studio.querySelector('[data-palette-favorites]');
    const favoritesStatus = studio.querySelector('[data-palette-favorite-status]');
    const favoritesLimit = 60;
    const favoriteScope = studio.dataset.mediaService;
    const favoritesStorageKey = /^[1-9][0-9]*$/.test(favoriteScope || '') ? 'sitecritter:block-favorites:v1:' + favoriteScope : null;
    let favoritesOnly = false;
    const favorites = new Set();
    const recentToggle = studio.querySelector('[data-palette-recent]');
    const clearRecentButton = studio.querySelector('[data-clear-palette-recent]');
    const recentStorageKey = favoritesStorageKey === null ? null : 'sitecritter:block-recent:v1:' + favoriteScope;
    const recentLimit = 12;
    let recentOnly = false;
    let recentBlocks = [];
    const undoButton = studio.querySelector('[data-undo-remove]');
    const historyUndo = studio.querySelector('[data-history-undo]');
    const historyRedo = studio.querySelector('[data-history-redo]');
    const allowed = ['hero', 'content', 'features', 'gallery', 'cta', 'faq', 'facts', 'form', 'cards', 'process', 'testimonials', 'pricing'];
    const names = {hero: 'Hero', content: 'Text', features: 'Highlights', gallery: 'Gallery', cta: 'Call to action', faq: 'FAQ', facts: 'Quick facts', form: 'Contact form', cards: 'Service cards', process: 'Process steps', testimonials: 'Testimonials', pricing: 'Pricing cards'};
    const defaults = {tone: 'light', spacing: 'normal', layout: 'stacked'};
    const parse = (text, fallback) => { try { return JSON.parse(text); } catch { return fallback; } };
    const spacingSteps = parse(studio.querySelector('[data-block-spacing]')?.textContent, {});
    const edgeOptions = [['', 'Use preset'], ...Object.entries(spacingSteps).map(([key, size]) => [key, size + ' px'])];
    const lineList = value => value.split(/\r?\n/).map(line => line.trim()).filter(Boolean);
    const assets = parse(studio.querySelector('[data-studio-media]').textContent, []);
    const examples = new Set(parse(studio.querySelector('[data-studio-examples]')?.textContent, []));
    const imageService = form.dataset.serviceId || studio.dataset.mediaService;
    const mediaBindings = new WeakMap();
    const paragraphs = new WeakMap();
    let bodyText;
    async function loadBodyText() {
        bodyText ??= await import('/assets/builder-body-text.js?v=1');
    }
    let stack = parse(payload.value, []);
    if (!Array.isArray(stack)) return;
    stack = stack.filter(item => item && allowed.includes(item.type));
    const removedBlocks = [];
    const removalLimit = 30;
    const withRemovals = added => removedBlocks.concat(added).slice(-removalLimit);
    let reorderTarget = null;
    let dragFrom = null;
    let paletteButton = null;
    let palettePlacement = null;
    let selection = null;
    const presetByButton = new WeakMap();
    let activeBlock = stack[0] || null;
    // This tab's block content only. Form metadata, authority and save receipts
    // deliberately remain outside the history, including after a draft save.
    const history = [];
    const historyLimit = 50;
    const historyByteLimit = 4 * 1024 * 1024;
    const composing = new WeakSet();
    let historyIndex = -1;
    let historyBytes = 0;
    let typingGroup = null;
    let currentState = null;
    let renderedOrder = [];

    function blockState() { return JSON.stringify({stack, removedBlocks}); }
    function updateHistoryButtons() {
        if (historyUndo) historyUndo.disabled = historyIndex <= 0;
        if (historyRedo) historyRedo.disabled = historyIndex < 0 || historyIndex >= history.length - 1;
    }
    function remember(typing = null) {
        const value = blockState();
        if (value === currentState) return;
        currentState = value;
        const bytes = value.length * 2; // Conservative UTF-16 string storage.
        if (bytes > historyByteLimit) {
            history.length = 0; historyIndex = -1; historyBytes = 0; typingGroup = null;
            updateHistoryButtons();
            setStatus('This draft is too large for block history. Your current edits are kept.');
            return;
        }
        const now = performance.now();
        const join = typing && typingGroup?.control === typing && typingGroup.index === historyIndex
            && historyIndex > 0 && (composing.has(typing) || now - typingGroup.time < 750);
        for (const entry of history.splice(historyIndex + 1)) historyBytes -= entry.bytes;
        const entry = {value, bytes, focus: Math.max(0, stack.indexOf(activeBlock))};
        // A field or layout edit belongs to the same block in both snapshots.
        // After a stack operation the same index could refer to a different block.
        if (renderedOrder.length === stack.length && stack.every((block, i) => block === renderedOrder[i])) {
            entry.undoFocus = entry.focus;
        }
        if (join) {
            historyBytes -= history[historyIndex].bytes;
            history[historyIndex] = entry;
        } else {
            history.push(entry); historyIndex++;
        }
        historyBytes += bytes;
        while (history.length > historyLimit + 1 || historyBytes > historyByteLimit) {
            historyBytes -= history.shift().bytes; historyIndex--;
        }
        typingGroup = typing ? {control: typing, time: now, index: historyIndex} : null;
        updateHistoryButtons();
    }
    function restoreHistory(direction) {
        const target = historyIndex + direction;
        if (target < 0 || target >= history.length) return false;
        const entry = history[target];
        const state = JSON.parse(entry.value);
        // Clones and a fresh render invalidate both block ownership references
        // and detached media inputs. Generation also rejects late library GETs.
        sectionGeneration++;
        stack = state.stack;
        removedBlocks.splice(0, removedBlocks.length, ...state.removedBlocks);
        const focus = Math.min(direction < 0 ? history[historyIndex].undoFocus ?? entry.focus : entry.focus, stack.length - 1);
        activeBlock = stack[focus] || null;
        typingGroup = null; dragFrom = null;
        reorderTarget?.classList.remove('studio-drop'); reorderTarget = null;
        historyIndex = target;
        sync(false);
        mode.value = 'blocks';
        draw();
        currentState = blockState();
        updateHistoryButtons();
        form.dispatchEvent(new Event('builder:block-change'));
        if (stack.length) focusCard(focus);
        else paletteTriggers[0].focus();
        setStatus((direction < 0 ? 'Block change undone.' : 'Block change redone.') + ' Review the draft, then save when ready.');
        return true;
    }

    const node = (tag, className = '', text = '') => {
        const element = document.createElement(tag);
        element.className = className;
        if (text) element.textContent = text;
        return element;
    };
    function button(label, fn, className = 'studio-button') {
        const el = node('button', className, label);
        el.type = 'button';
        el.addEventListener('click', fn);
        return el;
    }
    function setStatus(message) { status.textContent = message; }
    function sync(changed = true, typing = null, entriesChanged = false) {
        payload.value = JSON.stringify(stack);
        if (canPreview) canvasButton.hidden = false;
        if (changed) {
            mode.value = 'blocks';
            remember(typing);
            form.dispatchEvent(new CustomEvent('builder:block-change', {detail: {entriesChanged}}));
        }
        undoButton.hidden = removedBlocks.length === 0;
        undoButton.disabled = stack.length >= blockLimit;
        if (palette.hidden) return;
        if (paletteFitOnly && !paletteFitToggle?.closest('[data-starter-control]')?.hidden) filterPalette();
        else paletteOptions.querySelectorAll('[data-insert]').forEach(updateChoice);
    }
    function move(index, target) {
        if (index === target || !stack[index] || target < 0 || target >= stack.length) return;
        const [block] = stack.splice(index, 1);
        stack.splice(target, 0, block);
        sync();
        draw();
        focusCard(target);
        setStatus(names[block.type] + ' moved to position ' + (target + 1) + '.');
    }
    function focusCard(index) { const card = list.children[index]; if (card instanceof HTMLDetailsElement) { card.open = true; activeBlock = stack[index]; } card?.querySelector('[data-card-focus]')?.focus(); }
    // Keep navigation and a proposed move outside the authoring form and undo history.
    // Only a confirmed destination changes the stack, via the same move as drag and drop.
    const positionPicker = studio.querySelector('[data-position-picker]');
    function choosePosition(index) {
        const dialog = positionPicker.content.querySelector('dialog').cloneNode(true);
        const destinations = dialog.querySelector('.studio-position-list');
        const search = dialog.querySelector('#studio-position-search');
        const apply = dialog.querySelector('[data-position-apply]');
        const result = dialog.querySelector('[data-position-result]');
        const original = stack.slice();
        const normalize = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
        dialog.querySelector('#studio-position-source').textContent = outlineText(stack[index], index);
        const rows = [];
        stack.forEach((block, target) => {
            if (index === target) return;
            // Below the source the neighbour shifts up when the source is removed.
            const side = target < index ? 'Before' : 'After';
            const title = blockHeading(block);
            const context = side + ' · ' + names[block.type];
            const label = node('label');
            const radio = node('input');
            radio.type = 'radio';
            radio.name = 'position';
            radio.value = String(target);
            const description = node('span', 'studio-position-description');
            if (title) description.append(node('small', '', context), node('strong', '', title));
            else description.append(node('strong', '', side + ' ' + names[block.type]));
            label.append(radio, node('span', 'studio-position-number', String(target + 1)), description);
            destinations.append(label);
            rows.push({label, radio, title: normalize(context + ' ' + title)});
        });
        function refresh() {
            const query = normalize(search.value).trim();
            const position = /^\d+$/.test(query) ? Number(query) : null;
            const terms = query.split(/\s+/);
            let matches = 0;
            for (const {label, radio, title} of rows) {
                label.hidden = position !== null
                    ? position !== Number(radio.value) + 1
                    : !terms.every(term => /^\d+$/.test(term)
                        ? title.split(/\D+/).includes(term) : title.includes(term));
                radio.disabled = label.hidden;
                if (label.hidden) radio.checked = false;
                else matches++;
            }
            result.textContent = matches ? (matches === 1 ? '1 position' : matches + ' positions') +
                ' · Currently ' + (index + 1) + ' of ' + stack.length : 'No other position matches. Try a heading or block type.';
            const selected = destinations.querySelector(':checked');
            apply.disabled = !selected;
            apply.textContent = selected ? 'Move to position ' + (Number(selected.value) + 1) : 'Move block';
        }
        search.addEventListener('input', refresh);
        destinations.addEventListener('change', refresh);
        search.addEventListener('keydown', event => {
            if (event.isComposing || !['Enter', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            const first = destinations.querySelector('input:not(:disabled)');
            first?.click();
            first?.focus();
        });
        dialog.querySelector('[data-position-cancel]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => dialog.remove(), {once:true});
        apply.addEventListener('click', () => {
            const selected = destinations.querySelector('input:checked:not(:disabled)');
            if (!selected) return;
            dialog.close();
            if (original.length !== stack.length || original.some((block, i) => block !== stack[i])) {
                setStatus('The page order changed. Choose the position again.');
                return;
            }
            move(index, Number(selected.value));
        });
        refresh();
        document.body.append(dialog);
        dialog.showModal();
    }
    function pickerCategory(type) {
        return Array.from(paletteCategory?.options || []).find(option => option.dataset.blockTypes?.split(',').includes(type));
    }
    function searchTerms() {
        return paletteSearch.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    }
    // Count the same candidates when changing goals, before narrowing to the
    // current shortlist or taking a page. Recent items keep their time order.
    function matchingStarters(terms) {
        const category = paletteCategory?.value || '';
        const source = recentOnly ? recentBlocks.map(key => catalogByKey.get(key)).filter(Boolean)
            : terms.length || category || favoritesOnly ? catalog : browseCatalog;
        return source.filter(entry => (!favoritesOnly || favorites.has(entry.favoriteKey))
            && (!category || entry.category === category) && terms.every(term => entry.search.includes(term))
            && (!paletteFitOnly || !choiceProblem(entry)));
    }
    function starterResults(terms) {
        let matches = matchingStarters(terms);
        if (paletteGoal) {
            const rank = new Map(paletteGoal.layouts.map((id, index) => [id, index]));
            matches = matches.filter(entry => rank.has(entry.content.style?.layout));
            if (!recentOnly) matches.sort((a, b) => rank.get(a.content.style.layout) - rank.get(b.content.style.layout));
        }
        preferExact(matches, terms);
        return matches;
    }
    function preferExact(matches, terms) {
        // Arrow Down picks the first result. Prefer a complete block name
        // over descriptions or tags that happen to contain the same words.
        if (terms.length) {
            const title = terms.join(' ');
            const exact = matches.findIndex(entry => entry.title.toLowerCase() === title);
            if (exact > 0) matches.unshift(...matches.splice(exact, 1));
        }
    }
    function filterPalette(announce = false) {
        const matches = starterResults(searchTerms());
        const count = matches.length;
        const pages = Math.max(1, Math.ceil(count / palettePageSize));
        palettePage = Math.max(0, Math.min(palettePage, pages - 1));
        const start = palettePage * palettePageSize;
        tileObserver?.disconnect();
        pendingTiles.clear();
        paletteOptions.replaceChildren(...matches.slice(start, start + palettePageSize).map(makePreset));
        paletteEmpty.hidden = count > 0;
        paletteEmpty.textContent = favoritesOnly
            ? (favorites.size === 0 ? 'No favorites yet. Turn off Favorites and star a block to keep it here.' : 'No favorites match. Try a different search or category.')
            : recentOnly
                ? (recentBlocks.length === 0 ? 'No recently used blocks yet. Insert a starter block to see it here.' : 'No recently used blocks match. Try a different search or category.')
                : 'No blocks match. Try a different search.';
        if (paletteFitOnly && count === 0) {
            paletteEmpty.textContent = stack.length >= blockLimit
                ? 'This draft already has ' + blockLimit + ' blocks. Remove a block before inserting another.'
                : 'No matching starter blocks fit this draft. Turn off Only blocks that fit, or try a different search or category.';
        }
        if (paletteGoal && count === 0 && stack.length < blockLimit) {
            paletteEmpty.textContent += ' Clear the goal to search across all blocks.';
        }
        if (clearRecentButton) clearRecentButton.hidden = !recentOnly || recentBlocks.length === 0;
        const matchCount = count === 1 ? '1 matching block.' : count + ' matching blocks.';
        if (paletteResultStatus) paletteResultStatus.textContent = count < 2
            ? matchCount : String(start + 1) + '–' + Math.min(start + palettePageSize, count) + ' of ' + count + ' blocks.';
        if (palettePagination) palettePagination.hidden = pages <= 1;
        if (palettePrevious) palettePrevious.disabled = palettePage === 0;
        if (paletteNext) paletteNext.disabled = palettePage >= pages - 1;
        if (announce && !paletteResultStatus) setStatus(matchCount);
    }
    function changePalettePage(offset) {
        palettePage += offset;
        filterPalette(true);
        paletteResultStatus?.focus();
    }
    const stalePlacement = 'The insertion position changed. Choose Add block again. Your draft is kept.';
    function paletteInsertionIndex() {
        if (palettePlacement === null) return stack.length;
        const anchor = stack.indexOf(palettePlacement.block);
        return anchor < 0 ? null : anchor + (palettePlacement.side === 'after' ? 1 : 0);
    }
    function focusInsertedBlock(index) {
        activeBlock = stack[index];
        setPalette(false);
        sync();
        draw();
        focusCard(index);
        if (!document.querySelector('.visual-editor[open]')) list.children[index]?.scrollIntoView({block: 'start'});
    }
    function setPalette(open, initiator = null, placement = null) {
        palette.hidden = !open;
        paletteGoal = null;
        if (!open) sectionGeneration++;
        paletteTriggers.forEach(trigger => trigger.setAttribute('aria-expanded', String(open)));
        list.querySelectorAll('[data-insert-before], [data-insert-after]').forEach(trigger => trigger.setAttribute('aria-expanded', String(open && trigger === initiator)));
        palettePlacement = open ? placement : null;
        if (open) {
            paletteButton = initiator;
            paletteHeading.textContent = placement === null ? 'Choose a block'
                : 'Choose a block to add ' + placement.side + ' block ' + (stack.indexOf(placement.block) + 1);
            palettePage = 0;
            paletteSearch.value = '';
            favoritesOnly = false;
            recentOnly = false;
            paletteFitOnly = false;
            paletteFitToggle?.setAttribute('aria-pressed', 'false');
            favoritesToggle?.setAttribute('aria-pressed', 'false');
            recentToggle?.setAttribute('aria-pressed', 'false');
            if (favoritesStatus) favoritesStatus.textContent = '';
            if (paletteCategory) paletteCategory.value = '';
            if (sectionPanel) setSectionSource(false);
            else filterPalette();
            paletteHeading.focus({preventScroll: true});
            palette.scrollIntoView({block: 'start'});
        } else {
            tileObserver?.disconnect();
            pendingTiles.clear();
            (initiator || paletteButton)?.focus();
            paletteButton = null;
            palette.dispatchEvent(new Event('builder:palette-closed'));
        }
    }
    function field(title, value, change, { area = false, max = 160, className = '', placeholder = '', lines = 0, property = '', entries = false } = {}) {
        const label = node('label', 'studio-field ' + className);
        label.append(node('span', 'studio-label', title));
        const input = node(area ? 'textarea' : 'input');
        if (area) input.rows = lines || 3;
        else input.type = 'text';
        if (property) input.dataset.entryProperty = property;
        input.maxLength = max;
        input.value = value || '';
        if (placeholder) input.placeholder = placeholder;
        input.addEventListener('compositionstart', () => { typingGroup = null; composing.add(input); });
        input.addEventListener('compositionend', () => {
            change(input.value); sync(true, input, entries);
            composing.delete(input); typingGroup = null;
        });
        input.addEventListener('input', event => {
            change(input.value);
            // Explicit replacements such as Apply link are separate Undo steps even in quick succession.
            const discrete = ['historyUndo', 'historyRedo', 'insertReplacementText'].includes(event.inputType);
            sync(true, discrete ? null : input, entries);
        });
        input.addEventListener('blur', () => { typingGroup = null; });
        label.append(input);
        return label;
    }
    function bodyField(block) {
        let typing;
        const label = field('Body text', block.body, value => {
            if (block.body_marks) typing?.(value);
            else block.body = value;
        }, {className:'studio-body-field', area:true, max:5000, placeholder:'Add your own text'});
        const input = label.querySelector('textarea');
        function trackTyping() {
            typing ??= bodyText.bodyTyping(input, block);
        }
        paragraphs.set(input, {block, picker: destinationPicker, sync, trackTyping});
        // A plain draft doesn't need the visual editor modules. For a marked
        // field keep the saved words intact if its editing helper is offline.
        if (bodyText) trackTyping();
        else if (block.body_marks) {
            input.readOnly = true;
            loadBodyText().then(() => {
                trackTyping();
                input.readOnly = false;
            }).catch(() => {
                label.append(node('small', '', 'Formatting tools are offline. Reload to edit this text.'));
            });
        }
        return label;
    }
    function destinationPicker(entry) {
        const picker = node('select', 'studio-choose-link');
        if (entry !== undefined) picker.dataset.linkEntry = entry;
        picker.add(new Option('Choose a destination…', ''));
        // Only materialize the saved site list for a link the author is using.
        function populate() {
            const contact = stack.some(block => block.type === 'form' && block.enabled);
            if (picker.dataset.contact === String(contact)) return;
            picker.dataset.contact = String(contact);
            picker.options.length = 1;
            if (contact) {
                picker.add(new Option('Contact form on this page', '#contact'));
            }
            const pages = canvasTemplate.content.querySelector('[data-page-destinations]');
            picker.append(pages.content.cloneNode(true));
            if (picker.options.length === 1) {
                const empty = new Option('No other pages available', '');
                empty.disabled = true;
                picker.add(empty);
            }
        }
        picker.addEventListener('builder:link-options', populate);
        picker.addEventListener('focus', populate);
        picker.addEventListener('pointerdown', populate);
        return picker;
    }
    function linkField(title, value, change, entry) {
        const label = field(title, value, change, {max: 1000, placeholder: '/contact or https://…'});
        if (!canPreview) return label;
        const group = node('div', 'studio-destination');
        const picker = destinationPicker(entry);
        picker.setAttribute('aria-label', 'Choose a destination for ' + title.toLowerCase());
        const input = label.querySelector('input');
        picker.addEventListener('change', () => {
            if (!picker.value) return;
            input.value = picker.value;
            picker.value = '';
            input.dispatchEvent(new Event('input', {bubbles: true}));
            input.focus();
        });
        group.append(label, picker);
        return group;
    }
    function select(title, value, options, change) {
        const label = node('label', 'studio-field');
        label.append(node('span', 'studio-label', title));
        const control = node('select');
        options.forEach(([key, caption]) => {
            const option = node('option', '', caption);
            option.value = key;
            control.append(option);
        });
        control.value = options.some(([key]) => key === value) ? value : options[0][0];
        control.addEventListener('change', () => { if (change(control.value, control) !== false) sync(); });
        label.append(control);
        return label;
    }
    function check(title, checked, change) {
        const label = node('label', 'studio-check');
        const input = node('input');
        input.type = 'checkbox';
        input.checked = checked;
        input.addEventListener('change', () => { change(input.checked); sync(); });
        label.append(input, document.createTextNode(title));
        return label;
    }
    function sameOriginImage(value) {
        try {
            const url = new URL(value, window.location.href);
            if (url.origin !== location.origin || url.username || url.password || url.search || url.hash) return '';
            const path = url.pathname;
            if (examples.has(path)) return path;
            // The author can paste a path before validation. Keep thumbnail
            // requests within this site, including its private project copies.
            const upload = /^\/uploads\/service-([1-9]\d*)\/[a-z0-9_-]+\.(?:png|jpe?g|gif|webp)$/i.exec(path);
            const project = /^\/services\/([1-9]\d*)\/builder\/project-media\/[a-f0-9]{32}$/.exec(path);
            const scoped = upload || project;
            if (scoped) return scoped[1] === imageService ? path : '';
            return /^\/uploads\/[a-z0-9_-]+\.(?:png|jpe?g|gif|webp)$/i.test(path)
                && assets.some(asset => asset.path === path) ? path : '';
        } catch { return ''; }
    }
    // Keep per-use settings in the same order as the original URL list. A
    // manual edit can repeat a URL, so match occurrences in their input order.
    function galleryItems(block, paths) {
        const previous = block.items ?? [];
        if (block.photo_settings) {
            const byPath = new Map();
            for (let i = previous.length - 1; i >= 0; i--) {
                if (!byPath.has(previous[i])) byPath.set(previous[i], []);
                byPath.get(previous[i]).push(block.photo_settings[i]);
            }
            const photos = paths.map(path => byPath.get(path)?.pop() ?? null);
            if (photos.some(Boolean)) block.photo_settings = photos;
            else delete block.photo_settings;
        }
        block.items = paths;
    }

    function rememberUpload(asset) {
        if (assets.some(item => item.path === asset.public_path)) return;
        assets.unshift({path: asset.public_path, label: asset.original_name});
        if (assets.length > 75) assets.pop();
        // Includes fields currently lent to the inspector. A new upload should
        // be available immediately in the next block, even on an empty site.
        for (const label of document.querySelectorAll('[data-studio-uploads]')) {
            const picker = label.querySelector('select');
            picker.add(new Option(asset.original_name, asset.public_path), 1);
            if (picker.length > 76) picker.remove(picker.length - 1);
            label.hidden = false;
        }
    }

    function mediaEditor(block, owner = block) {
        const target = node('div', 'studio-media');
        const thumbnails = node('div', 'studio-images');
        const controls = node('details', 'studio-media-controls');
        const multi = block.type === 'gallery';
        let refreshComparison;
        if (multi && (!block.items || block.items.some(value => !value))) galleryItems(block, (block.items || []).filter(Boolean));
        let replacing = null;
        controls.append(node('summary', '', multi ? 'Add images or edit their URLs' : 'Edit image'));
        const render = () => {
            refreshComparison?.();
            thumbnails.replaceChildren();
            const photos = multi ? (block.items || []) : [block.image_url];
            photos.filter(Boolean).forEach((path, index) => {
                const safe = sameOriginImage(path);
                const tile = node('div', 'studio-photo');
                if (safe) {
                    const photo = node('img');
                    photo.src = safe;
                    photo.alt = '';
                    photo.loading = 'lazy';
                    tile.append(photo);
                } else if (multi) {
                    tile.append(node('div', 'studio-visual-placeholder', 'Linked image'));
                }
                if (multi) {
                    const actions = node('div', 'studio-photo-actions');
                    const label = node('span', '', 'Image ' + (index + 1));
                    label.tabIndex = -1;
                    label.dataset.photoFocus = '';
                    const up = button('←', () => moveImage(index, index - 1));
                    const down = button('→', () => moveImage(index, index + 1));
                    const remove = button('Remove', () => moveImage(index, null));
                    up.disabled = index === 0;
                    down.disabled = index === photos.length - 1;
                    up.setAttribute('aria-label', 'Move image ' + (index + 1) + ' earlier');
                    down.setAttribute('aria-label', 'Move image ' + (index + 1) + ' later');
                    remove.setAttribute('aria-label', 'Remove image ' + (index + 1));
                    actions.append(label, up, down, remove);
                    tile.append(actions);
                }
                if (tile.childNodes.length) thumbnails.append(tile);
            });
            if (!thumbnails.childNodes.length) thumbnails.append(node('div', 'studio-visual-placeholder', multi ? 'Add photos below' : 'Image area'));
        };
        const setImages = value => {
            if (multi) galleryItems(block, lineList(value));
            else {
                if (block.image_url !== value) delete block.image_focus;
                block.image_url = value;
            }
            render();
        };
        const inputLabel = field(multi ? 'Image URLs, one per line (up to 12)' : 'Image URL', multi ? (block.items || []).join('\n') : block.image_url, setImages,
            {area: multi, entries: multi, max: multi ? 12000 : 1000, placeholder: '/uploads/… or https://…'});
        const input = inputLabel.querySelector('input,textarea');
        let descriptionInput = null;
        function replaceAt(index) {
            replacing = index === null ? null : {index, path: block.items[index]};
            inputLabel.hidden = Boolean(replacing);
            if (replacing) controls.dataset.replacePhoto = String(index);
            else delete controls.dataset.replacePhoto;
            controls.querySelector('summary').textContent = replacing ? 'Replace image ' + (index + 1) : 'Add images or edit their URLs';
            controls.open = Boolean(replacing);
            controls.dispatchEvent(new Event('builder:photo-mode', {bubbles: true}));
        }
        controls.addEventListener('toggle', () => {
            if (!controls.open && replacing) replaceAt(null);
        });
        function updateGallery(position, message) {
            input.value = block.items.join('\n');
            if (replacing) replaceAt(null);
            render();
            sync(true, null, true);
            const label = thumbnails.querySelectorAll('[data-photo-focus]')[position];
            if (!thumbnails.hidden) (label || controls.querySelector('summary')).focus();
            setStatus(message);
        }
        function moveImage(index, position) {
            if (index < 0 || index >= block.items.length) return;
            if (position !== null && (position < 0 || position >= block.items.length || position === index)) return;
            for (const key of ['items', 'photo_settings']) {
                if (!block[key]) continue;
                const list = block[key].slice();
                const [item] = list.splice(index, 1);
                if (position !== null) list.splice(position, 0, item);
                if (key === 'photo_settings' && !list.some(Boolean)) delete block[key];
                else block[key] = list;
            }
            if (position === null) updateGallery(Math.min(index, block.items.length - 1), 'Image removed.');
            else updateGallery(position, 'Image moved to position ' + (position + 1) + '.');
        }
        function replaceImage(path) {
            if (!replacing || block.items[replacing.index] !== replacing.path || block.items.includes(path)) return false;
            const {index} = replacing;
            const paths = block.items.slice();
            paths[index] = path;
            block.items = paths;
            if (block.photo_settings) {
                block.photo_settings[index] = null;
                if (!block.photo_settings.some(Boolean)) delete block.photo_settings;
            }
            updateGallery(index, 'Image replaced. Check its description before saving.');
            controls.dispatchEvent(new CustomEvent('builder:photo-replaced', {detail: index, bubbles: true}));
            return true;
        }
        controls.append(inputLabel);
        const uploads = select('Choose from your media library', '', [['', 'Choose an uploaded image'], ...assets.map(asset => [asset.path, asset.label])], (path, picker) => {
            if (!path) return false;
            if (!multi) {
                // A recent thumbnail only has a filename. Never carry the
                // previous photo's description over to an unrelated image.
                const keep = !block.image_url || block.image_url === path;
                setPhoto(path, keep ? block.image_alt || '' : '');
                return false;
            }
            // In a gallery this picker adds a photo; it does not represent a saved selection.
            picker.value = '';
            const paths = lineList(input.value);
            if (paths.includes(path)) { setStatus('This image is already in the gallery.'); return false; }
            if (replacing) {
                replaceImage(path);
                return false; // updateGallery has already recorded the change.
            }
            if (paths.length >= 12) { setStatus('A gallery can hold up to 12 images.'); return false; }
            input.value = [...paths, path].join('\n');
            setImages(input.value);
            setStatus('Image added to the gallery.');
        });
        uploads.dataset.studioUploads = '';
        uploads.hidden = !assets.length;
        controls.append(uploads);

        function setPhoto(path, description) {
            input.value = path;
            descriptionInput.value = description;
            block.image_alt = description;
            setImages(path);
            sync(true, null, true);
        }
        function removeImage() {
            if (multi || !block.image_url || !stack.includes(owner) || !input.isConnected) return false;
            setPhoto('', '');
            return true;
        }
        // The dialog holds only a selection. Recheck the original target on
        // Apply, including a replace operation cancelled and restarted in place.
        function beginPick() {
            const original = replacing;
            const before = JSON.stringify(block);
            const paths = multi ? block.items.slice() : [block.image_url].filter(Boolean);
            const adding = multi && !original;
            const limit = adding ? Math.max(0, 12 - paths.length) : 1;
            return {
                paths, limit, adding, gallery: multi, hasUploads: assets.length > 0, rememberUpload,
                apply(sources, description) {
                    if (!stack.includes(owner) || !input.isConnected || original !== replacing
                        || JSON.stringify(block) !== before || !sources.length || sources.length > limit
                        || new Set(sources).size !== sources.length
                        || sources.some(path => !path || sameOriginImage(path) !== path || paths.includes(path))) return false;
                    if (original) return replaceImage(sources[0]);
                    if (adding) {
                        galleryItems(block, [...paths, ...sources]);
                        updateGallery(paths.length, sources.length === 1 ? 'Image added.' : 'Images added.');
                        controls.dispatchEvent(new CustomEvent('builder:photos-added', {detail: paths.length, bubbles: true}));
                    } else {
                        setPhoto(sources[0], description);
                    }
                    return true;
                },
            };
        }
        const service = Number(studio.dataset.mediaService || 0);
        if (Number.isSafeInteger(service) && service > 0) {
            const browse = node('a', 'studio-button', 'Choose or upload an image (new tab)');
            browse.href = '/services/' + service + '/media'; browse.target = '_blank'; browse.rel = 'noopener';
            browse.addEventListener('click', event => {
                if (!window.SiteCritterMediaPicker) return;
                const original = replacing;
                const opened = window.SiteCritterMediaPicker.open(service, asset => {
                    if (!stack.includes(owner) || !input.isConnected || original !== replacing) return false;
                    const paths = multi ? lineList(input.value) : [];
                    if (multi && paths.includes(asset.public_path)) return 'gallery-duplicate';
                    if (multi && !replacing && paths.length >= 12) return 'gallery-full';
                    rememberUpload(asset);
                    if (replacing) return replaceImage(asset.public_path);
                    let longDescription = false;
                    if (multi) {
                        input.value = [...paths, asset.public_path].join('\n');
                        setImages(input.value);
                        sync();
                    } else {
                        const keep = !block.image_url || block.image_url === asset.public_path;
                        let description = keep ? block.image_alt || '' : '';
                        if (!description.trim() && asset.alt_text) {
                            longDescription = new TextEncoder().encode(asset.alt_text).length > 255
                                || /[\x00-\x1F\x7F]/.test(asset.alt_text);
                            if (!longDescription) description = asset.alt_text;
                        }
                        setPhoto(asset.public_path, description);
                    }
                    input.focus();
                    setStatus(longDescription ? 'Image selected. Write a shorter image description here, then save the draft.' : 'Image selected. Save the draft to keep this change.');
                    return true;
                });
                if (opened) event.preventDefault();
            });
            controls.append(browse);
        }
        if (!multi) {
            const description = field('Image description (alt text)', block.image_alt, value => { block.image_alt = value; }, {max: 255, placeholder: 'Describe useful details for people who cannot see the image'});
            descriptionInput = description.querySelector('input,textarea');
            controls.append(description);
        }
        render();
        target.append(thumbnails, controls);
        if (multi) {
            const options = node('fieldset', 'studio-gallery-view');
            options.append(node('legend', '', 'Visitor view'));
            const preference = (key, title) => check(title, block.style?.[key] === true, on => {
                if (on) block.style = {...block.style, [key]: true};
                else delete block.style[key];
            });
            const fit = preference('fit_photos', 'Fit whole photos in tiles');
            const crop = node('small', '', 'Your focus points are saved. Turn off Fit to use them again.');
            const showFit = () => { crop.hidden = !fit.querySelector('input').checked; };
            fit.addEventListener('change', showFit);
            showFit();
            const enlarge = preference('expand_photos', 'Let visitors enlarge photos');
            enlarge.querySelector('input').setAttribute('aria-description', 'Opens the original, including areas outside the crop.');
            options.append(fit, crop, enlarge, node('small', '', 'Enlarged photos include areas outside the crop.'));
            const compare = preference('compare_photos', 'Let visitors compare photos');
            const enabled = compare.querySelector('input');
            const help = node('small');
            help.setAttribute('role', 'status');
            const trial = button('Try comparison', async () => {
                if (trial.hasAttribute('aria-busy')) return;
                trial.setAttribute('aria-busy', 'true');
                try {
                    const {openPhotoComparison} = await import('/assets/builder-gallery-comparison.js?v=comparison-focus-20270101');
                    if (!trial.isConnected || !enabled.checked || !trial.getClientRects().length) return;
                    // Use only alternatives already rendered for this exact block
                    // and URL. A decorative override remains deliberately empty.
                    const doc = trial.closest('dialog')?.querySelector('[data-canvas-preview][aria-busy=false] iframe')?.contentDocument;
                    const grid = doc?.querySelector('[data-canvas-block="' + stack.indexOf(block) + '"] .gallery-grid');
                    const photos = localPhotos(grid?.querySelectorAll('.gallery-card'));
                    openPhotoComparison(trial, photos, block.heading);
                } catch {
                    help.textContent = 'Comparison unavailable. Try again. Your gallery is unchanged.';
                } finally {
                    trial.removeAttribute('aria-busy');
                }
            });
            trial.setAttribute('aria-haspopup', 'dialog');
            function localPhotos(cards) {
                const photos = [];
                block.items?.forEach((path, index) => {
                    const src = sameOriginImage(path);
                    if (!src || photos.some(photo => photo.src === src)) return;
                    const settings = block.photo_settings?.[index];
                    const image = cards?.[index]?.querySelector('img');
                    const alt = settings?.alt ?? (image && sameOriginImage(image.src) === src ? image.alt : '');
                    photos.push({src, number: index + 1, caption: settings?.caption || '', alt});
                });
                return photos;
            }
            refreshComparison = () => {
                help.hidden = !enabled.checked;
                trial.hidden = !enabled.checked || localPhotos().length < 2;
                help.textContent = trial.hidden
                    ? 'Use two different uploaded or sample photos to show Compare photos. Linked images stay in the gallery.'
                    : 'Compare full originals, including areas outside the crop. Linked images stay in the gallery.';
            };
            enabled.addEventListener('change', refreshComparison);
            refreshComparison();
            options.append(compare, help, trial);
            target.append(options);
        }
        mediaBindings.set(target, {block, moveImage, replaceAt, replaceImage, removeImage, beginPick, descriptionInput,
            sameOriginImage, field, itemCommand, sync});
        return target;
    }
    function itemCommand(label, path, action, disabled = false) {
        const control = button('', action);
        control.title = label;
        control.setAttribute('aria-label', label);
        control.disabled = disabled;
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('aria-hidden', 'true');
        const shape = document.createElementNS(icon.namespaceURI, 'path');
        shape.setAttribute('d', path);
        icon.append(shape);
        control.append(icon);
        return control;
    }

    // All repeated sections share one mutation path. Rebuild the affected rows
    // before notifying the canvas so its field and image references are current.
    function itemEditor(block, key, {singular, blank, limit = 6, className = 'studio-structured', guidance}, row) {
        if (!Array.isArray(block[key])) block[key] = [];
        const items = block[key];
        const noun = singular.toLowerCase();
        const editor = node('div', className);
        const rows = node('div', 'studio-item-list');
        rows.dataset.itemName = singular;
        rows.dataset.itemKey = key;
        const footer = node('div', 'studio-item-footer');
        const count = node('span');
        const feedback = node('span', 'visually-hidden');
        feedback.setAttribute('role', 'status');
        const add = button('Add ' + noun, () => {
            if (items.length >= limit) return;
            items.push(blank());
            changed(items.length - 1, singular + ' ' + items.length + ' added.');
        });
        footer.append(add, count, feedback);
        if (guidance) editor.append(node('p', 'studio-item-guidance', guidance));
        editor.append(rows, footer);

        function changed(index, message) {
            render(index);
            sync(true, null, true);
            const next = rows.children[index]?.querySelector('[data-entry-property]') || add;
            next.focus();
            (next.closest('label') || next).scrollIntoView({block: 'nearest'});
            feedback.textContent = message;
        }

        function actions(index) {
            const group = node('div', 'studio-item-actions');
            const name = noun + ' ' + (index + 1);
            const move = target => {
                const [item] = items.splice(index, 1);
                items.splice(target, 0, item);
                changed(target, singular + ' moved to position ' + (target + 1) + '.');
            };
            const duplicate = itemCommand('Duplicate ' + name, 'M9 9h12v12H9zM15 6V3H3v12h3', () => {
                if (items.length >= limit) return;
                // Copy nested buttons, typography and feature lists with the item.
                const copy = JSON.parse(JSON.stringify(items[index]));
                items.splice(index + 1, 0, copy);
                changed(index + 1, singular + ' copied to position ' + (index + 2) + '.');
            }, items.length >= limit);
            duplicate.append(node('span', '', 'Duplicate'));
            const remove = itemCommand('Remove ' + name, 'M3 6h18M6 6l1 15h10l1-15M10 10v7m4-7v7M9 6V3h6v3', () => {
                items.splice(index, 1);
                changed(Math.min(index, items.length - 1), singular + ' ' + (index + 1) + ' removed.');
            });
            group.append(
                itemCommand('Move ' + name + ' up', 'M12 20V4m-7 7 7-7 7 7', () => move(index - 1), index === 0),
                itemCommand('Move ' + name + ' down', 'M12 4v16m-7-7 7 7 7-7', () => move(index + 1), index === items.length - 1),
                duplicate, remove
            );
            return group;
        }

        function render(focus) {
            rows.replaceChildren();
            rows.dataset.itemIndex = String(Math.max(0, focus));
            items.forEach((item, index) => {
                const group = row(item, index + 1, actions(index));
                group.dataset.editorEntry = String(index);
                if (group.tagName === 'DETAILS') group.open = focus === index;
                rows.append(group);
            });
            add.disabled = items.length >= limit;
            count.textContent = items.length + ' of ' + limit + ' ' + noun + 's';
        }

        render(0);
        return editor;
    }

    function faqEditor(block) {
        return itemEditor(block, 'entries', {
            singular: 'Question', blank: () => ({question: '', answer: ''}), limit: 8, className: 'studio-faq',
        }, (entry, n, actions) => {
            const group = node('fieldset', 'studio-faq-row');
            group.append(node('legend', 'visually-hidden', 'Question ' + n),
                field('Question ' + n, entry.question, value => { entry.question = value; }, {property:'question',max:160, placeholder:'What would someone ask?'}),
                field('Answer ' + n, entry.answer, value => { entry.answer = value; }, {property:'answer',area:true,max:1800,placeholder:'Answer in plain language.'}),
                actions
            );
            return group;
        });
    }

    function factsEditor(block) {
        return itemEditor(block, 'facts', {
            singular: 'Fact', blank: () => ({value: '', label: ''}), className: 'studio-facts',
            guidance: 'Enter facts you can verify. A fact appears on the page only when both fields are filled in.',
        }, (fact, n, actions) => {
            const group = node('fieldset', 'studio-fact-row');
            group.append(node('legend', '', 'Fact ' + n),
                field('Value ' + n, fact.value, value => { fact.value = value; }, {property:'value',max:30, placeholder:'e.g. 24 hours'}),
                field('Label ' + n, fact.label, value => { fact.label = value; }, {property:'label',max:60, placeholder:'e.g. Typical turnaround'}),
                actions
            );
            return group;
        });
    }

    function structuredEditor(block) {
        const type = block.type;
        const key = type === 'cards' ? 'items' : type === 'process' ? 'steps' : 'quotes';
        const singular = type === 'cards' ? 'Card' : type === 'process' ? 'Step' : 'Quote';
        const blank = () => type === 'cards' ? {heading:'',body:'',image_url:'',image_alt:'',button:{label:'',url:''}}
            : type === 'process' ? {heading:'',body:''} : {quote:'',name:'',role:'',image_url:'',image_alt:''};
        const guidance = type === 'testimonials' ? 'Use real quotations you have permission to publish. A quote needs its text and attribution.'
            : 'Complete each heading and description. Incomplete entries stay in your draft and do not appear publicly.';
        return itemEditor(block, key, {singular, blank, guidance}, (item, n, actions) => {
            const group = node('details', 'studio-entry');
            const summary = node('summary', '', singular + ' ' + n + (item.heading || item.name ? ': ' + (item.heading || item.name) : ' · Add details'));
            group.append(summary);
            const fields = node('div', 'studio-entry-fields');
            if (type === 'testimonials') {
                fields.append(field('Quote ' + n + ' text', item.quote, value => { item.quote = value; }, {property:'quote',area:true,max:1000}),
                    field('Quote ' + n + ' attribution', item.name, value => { item.name = value; summary.textContent = singular + ' ' + n + (value ? ': ' + value : ' · Add details'); }, {property:'name',max:80}),
                    field('Quote ' + n + ' role or organization (optional)', item.role, value => { item.role = value; }, {property:'role',max:120}));
            } else {
                fields.append(field(singular + ' ' + n + ' heading', item.heading, value => { item.heading = value; summary.textContent = singular + ' ' + n + (value ? ': ' + value : ' · Add details'); }, {property:'heading',max:120}),
                    field(singular + ' ' + n + ' description', item.body, value => { item.body = value; }, {property:'body',area:true,max:1000}));
            }
            if (type === 'cards') {
                const action = node('details', 'studio-entry-action'); action.append(node('summary', '', 'Optional card link'));
                action.append(field('Card ' + n + ' button text', item.button?.label, value => { item.button = {...item.button,label:value}; }, {property:'button',max:60}),
                    linkField('Card ' + n + ' button link', item.button?.url, value => { item.button = {...item.button,url:value}; }, n - 1));
                fields.append(action);
            }
            if (type !== 'process') fields.append(mediaEditor(item, block));
            fields.append(actions);
            group.append(fields);
            return group;
        });
    }
    const fontChoices = [['','Inherit page typography'], ['display','Display'], ['heading','Heading'], ['subheading','Subheading'], ['body','Body'], ['small','Small']];
    function fontStyle(owner, label, key) {
        const field = select(label, owner.text_styles?.[key] || '', fontChoices, value => {
            const fonts = {...owner.text_styles};
            if (value) fonts[key] = value;
            else delete fonts[key];
            if (Object.keys(fonts).length) owner.text_styles = fonts;
            else delete owner.text_styles;
        });
        field.querySelector('select').setAttribute('aria-label', label);
        return field;
    }
    function pricingEditor(block) {
        return itemEditor(block, 'plans', {
            singular: 'Package', className: 'studio-structured studio-pricing',
            blank: () => ({heading:'',price:'',unit:'',body:'',features:[],featured:false,badge:'',button:{label:'',url:''}}),
            guidance: 'Describe your own packages and prices. A package appears publicly after its name and price are filled in. Buttons link to an existing page or contact form.',
        }, (plan, n, actions) => {
            const group = node('details', 'studio-entry');
            const summary = node('summary', '', 'Package ' + n + (plan.heading ? ': ' + plan.heading : ' · Add details'));
            const fields = node('div', 'studio-entry-fields');
            fields.append(field('Package ' + n + ' name', plan.heading, value => { plan.heading = value; summary.textContent = 'Package ' + n + (value ? ': ' + value : ' · Add details'); }, {property:'heading',max:120}),
                field('Package ' + n + ' price', plan.price, value => { plan.price = value; }, {property:'price',max:60,placeholder:'e.g. $99 or Contact for a quote'}),
                field('Package ' + n + ' price note (optional)', plan.unit, value => { plan.unit = value; }, {property:'unit',max:60,placeholder:'e.g. per session or one-time'}),
                field('Package ' + n + ' description (optional)', plan.body, value => { plan.body = value; }, {property:'body',area:true,max:1000}),
                field('Package ' + n + ' features (one per line, up to 12)', Array.isArray(plan.features) ? plan.features.join('\n') : '', value => { plan.features = value.split('\n').filter(line => line.trim() !== ''); }, {property:'features',area:true,max:4000}),
                check('Highlight package ' + n, plan.featured === true, value => { plan.featured = value; }),
                field('Package ' + n + ' badge (optional)', plan.badge, value => { plan.badge = value; }, {property:'badge',max:60,placeholder:'e.g. For growing teams'}));
            const action = node('details', 'studio-entry-action');action.append(node('summary', '', 'Optional package link'));
            action.append(field('Package ' + n + ' button text', plan.button?.label, value => { plan.button = {...plan.button,label:value}; }, {property:'button',max:60}),
                linkField('Package ' + n + ' button link', plan.button?.url, value => { plan.button = {...plan.button,url:value}; }, n - 1));
            fields.append(action);
            const typography = node('details', 'studio-plan-typography');
            typography.append(node('summary', '', 'Package ' + n + ' text styles'));
            for (const [label, key] of [['Name','heading'],['Price','price'],['Price note','unit'],['Description','body'],['Features','features'],['Badge','badge'],['Button text','button']]) {
                typography.append(fontStyle(plan, 'Package ' + n + ' ' + label.toLowerCase() + ' style', key));
            }
            fields.append(typography);
            fields.append(actions);
            group.append(summary, fields);
            return group;
        });
    }
    function choiceQuestion(block) {
        const group = node('details', 'studio-question');
        const summary = node('summary');
        const title = node('strong');
        const count = node('span');
        const body = node('div', 'contact-controls');
        const notice = node('p', 'studio-answer-note');
        notice.setAttribute('role', 'status');
        notice.id = 'studio-question-issue';
        summary.append(title, count);
        group.append(summary, body);
        const presets = [
            ['What can we help with?', ['A new project', 'An existing project', 'Something else']],
            ['When would you like to start?', ['As soon as possible', 'In the next month', 'I’m flexible']],
            ['Which visit would you prefer?', ['A weekday', 'A weekend', 'Either works']],
        ];
        function focus(control) {
            control.focus({preventScroll: true});
            control.scrollIntoView({block: 'nearest'});
        }
        function drawQuestion() {
            body.replaceChildren();
            notice.textContent = '';
            title.textContent = block.choice ? 'Choice question' : 'Add a question';
            count.textContent = '';
            group.classList.toggle('has-question', !!block.choice);
            if (!block.choice) {
                body.append(node('p', '', 'Let visitors pick one answer. Choose a starting point, then edit the wording.'));
                for (const [label, options] of presets) {
                    const add = button('', () => {
                        block.choice = {label, options: [...options], required: false};
                        drawQuestion();
                        sync();
                        focus(body.querySelector('[data-choice-label]'));
                    }, 'studio-button studio-question-preset');
                    add.append(node('strong', '', label), node('span', '', options.join(' · ')));
                    body.append(add);
                }
                return;
            }
            const choice = block.choice;
            const question = field('Question', choice.label, value => { choice.label = value; validate(); }, {max: 100});
            const questionInput = question.querySelector('input');
            questionInput.dataset.choiceLabel = '';
            const answers = node('div', 'studio-answers');
            const add = button('+ Add answer', () => {
                if (choice.options.length >= 6) return;
                choice.options.push('');
                drawAnswers();
                sync();
                focus(answers.lastElementChild.querySelector('input'));
            });
            const required = check('Require an answer', choice.required, value => { choice.required = value; });
            const cancel = button('Keep question', () => {
                confirm.hidden = true;
                remove.hidden = false;
                focus(remove);
            });
            const remove = button('Remove question', () => {
                remove.hidden = true;
                confirm.hidden = false;
                focus(cancel);
            }, 'studio-button studio-remove-question');
            const confirm = node('div', 'studio-remove-confirm');
            confirm.hidden = true;
            confirm.append(node('p', '', 'Remove the question and its answers from this draft? Saved messages will stay in your inbox.'),
                cancel, button('Yes, remove', () => {
                    delete block.choice;
                    group.open = false;
                    drawQuestion();
                    sync();
                    focus(summary);
                }));
            body.append(question, answers, notice, add, required, node('p', '', 'Answers go to this website’s inbox. Avoid asking for sensitive information.'), remove, confirm);

            function validate() {
                const seen = new Set(['skip this question']);
                const hasText = value => /[^\s\p{Cf}]/u.test(value);
                const problem = hasText(questionInput.value) ? '' : 'Enter a question.';
                let issue = problem;
                questionInput.setAttribute('aria-invalid', String(!!problem));
                questionInput.setAttribute('aria-describedby', notice.id);
                answers.querySelectorAll('input').forEach((input, index) => {
                    const key = input.value.trim().replace(/\s+/g, ' ').toLowerCase();
                    const invalid = !hasText(key) || seen.has(key);
                    if (!issue && invalid) issue = seen.has(key)
                        ? 'Give answer ' + (index + 1) + ' a different name. Each choice needs its own label.'
                        : 'Enter answer ' + (index + 1) + '.';
                    input.setAttribute('aria-describedby', notice.id);
                    input.setAttribute('aria-invalid', String(invalid));
                    seen.add(key);
                });
                notice.textContent = issue || (choice.options.length < 2 ? 'Add at least two answers.' : '');
            }
            function drawAnswers() {
                answers.replaceChildren();
                count.textContent = choice.options.length + ' answers';
                add.disabled = choice.options.length >= 6;
                choice.options.forEach((text, index) => {
                    const row = node('div', 'studio-answer');
                    const label = field('Answer ' + (index + 1), text, value => {
                        choice.options[index] = value;
                        validate();
                    }, {max: 60});
                    label.querySelector('input').dataset.choiceOption = String(index);
                    function action(symbol, name, disabled, move) {
                        const control = button(symbol, () => {
                            const next = move ? index - 1 : Math.min(index, choice.options.length - 2);
                            const [value] = choice.options.splice(index, 1);
                            if (move) choice.options.splice(next, 0, value);
                            drawAnswers();
                            sync();
                            focus(answers.children[next].querySelector('input'));
                        });
                        control.title = name;
                        control.setAttribute('aria-label', name);
                        control.disabled = disabled;
                        return control;
                    }
                    row.append(label, action('↑', 'Move answer ' + (index + 1) + ' up', !index, true),
                        action('×', 'Remove answer ' + (index + 1), choice.options.length <= 2, false));
                    answers.append(row);
                });
                validate();
            }
            drawAnswers();
        }
        drawQuestion();
        return group;
    }
    function settings(block, canvas) {
        const panel = node('details', 'studio-settings');
        panel.append(node('summary', '', 'Block settings'));
        const grid = node('div', 'studio-settings-grid');
        const initialLayout = block.style?.layout;
        const illustration = block.type === 'hero' && ['hero-editorial-masthead', 'hero-document-cover', 'hero-consultation-title-rail'].includes(initialLayout)
            ? check('Show illustration when there is no photo', block.style.illustrated === true, enabled => update('illustrated', enabled))
            : null;
        const update = (key, value) => {
            block.style = {...defaults, ...block.style, [key]: value};
            if (block.type === 'form' && key === 'layout') block.layout = value;
            if (illustration && key === 'layout') illustration.hidden = value !== initialLayout;
            canvas.dataset[key] = value;
        };
        const composition = compositionOptions.get(block.style?.layout);
        const contactLayouts = block.type === 'form' ? [
            ['section-form-contact-studio','Studio'], ['section-form-contact-ticket','Ticket'], ['section-form-contact-letter','Letter'],
        ] : [];
        const currentComposition = composition?.type === block.type && !contactLayouts.some(([id]) => id === block.style.layout) ? [[block.style.layout, composition.title]] : [];
        const tone = select('Background', block.style?.tone || defaults.tone, [['light','White'],['tint','Soft tint'],['dark','Dark']], value => update('tone', value));
        const spacing = select('Spacing', block.style?.spacing || defaults.spacing, [['normal','Standard'],['compact','Compact'],['roomy','Roomy']], value => {
            update('spacing', value);
            for (const edge of edges.querySelectorAll('select')) edge.value = '';
            applyEdges();
        });
        const edges = node('details', 'studio-entry');
        const edgeSummary = node('summary');
        edges.dataset.spaceEdges = '';
        edges.append(edgeSummary);
        function describeEdges() {
            const custom = Boolean(block.style?.space_top || block.style?.space_bottom);
            spacing.toggleAttribute('data-custom', custom);
            edgeSummary.textContent = custom ? 'Custom spacing' : 'Adjust top and bottom';
        }
        function applyEdges() {
            // Read both controls together so a linked adjustment is one history entry.
            block.style = {...defaults, ...block.style};
            for (const edge of edges.querySelectorAll('select')) {
                if (edge.value) block.style[edge.dataset.edge] = edge.value;
                else delete block.style[edge.dataset.edge];
            }
            describeEdges();
        }
        for (const [key, name] of [['space_top', 'Top'], ['space_bottom', 'Bottom']]) {
            const edge = select(name + ' spacing', block.style?.[key] || '', edgeOptions, applyEdges);
            edge.querySelector('select').dataset.edge = key;
            edges.append(edge);
        }
        edges.append(node('p', 'studio-item-guidance', 'Desktop values scale down on small screens. Choosing a new preset resets both edges.'));
        describeEdges();
        tone.dataset.designChoices = 'tone';
        spacing.dataset.designChoices = 'spacing';
        const layout = select('Layout', block.style?.layout || (block.type === 'form' ? block.layout : defaults.layout), [...(block.type === 'gallery' ? [['stacked','Photo grid'],['split','Project showcase'],['archive-storyboard','Archive storyboard']] : [['stacked','Stacked'],['split','Split'], ...({facts:[['ledger','Label and detail ledger'],['property-stripe','Property specification stripe'],['outcome-ledger','Outcome ledger']],process:[['timeline','Vertical timeline'],['training-circuit','Training circuit'],['fulfillment-runbook','Fulfillment runbook'],['briefing-ribbon','Briefing ribbon']],cards:[['featured-deck','Featured card deck'],['service-matrix','Service matrix'],['portfolio-mosaic','Portfolio mosaic'],['partner-spotlight','Partner spotlight']],faq:[['policy-sidebar','Policy sidebar']],content:[['editorial-columns','Editorial columns'],['margin-notes','Margin notes']],cta:[['action-ticket','Action ticket'],['repair-callout','Repair callout']],features:[['menu-index','Menu index'],['workshop-board','Workshop board']],testimonials:[['quote-casebook','Quote casebook']],form:[['inquiry-sheet','Inquiry sheet'], ...contactLayouts]}[block.type] || [])]), ...currentComposition], value => update('layout', value));
        layout.dataset.layoutOptions = '';
        if (layout.querySelector('select').options.length <= 3) layout.dataset.designChoices = 'layout';
        grid.append(tone, spacing, edges, layout);
        grid.append(select('Page-load animation', block.style?.animation || 'none', [['none','None'],['soft-fade','Soft fade'],['rise','Gentle rise']], value => update('animation', value)));
        if (illustration) grid.append(illustration);
        const addContent = (...controls) => {
            for (const control of controls) control.dataset.contentSetting = '';
            grid.append(...controls);
        };
        if (block.type === 'hero') {
            addContent(field('Button text', block.button?.label, value => { block.button = {...block.button, label: value}; }, {className:'studio-link-field', max: 26}),
                linkField('Button link', block.button?.url, value => { block.button = {...block.button, url: value}; }));
        }
        if (block.type === 'form') {
            const setting = (name, control) => {
                control.dataset.contactSetting = name;
                addContent(control);
            };
            const prompt = (key, name, max, placeholder) => setting(key,
                field(name, block[key], value => {
                    if (value) block[key] = value;
                    else delete block[key];
                }, {max, placeholder}));
            setting('enabled', check('Show this contact form', block.enabled !== false, value => { block.enabled = value; }));
            setting('phone', check('Include an optional phone field', block.collect_phone !== false, value => { block.collect_phone = value; }));
            setting('choice', choiceQuestion(block));
            prompt('message_label', 'Message label', 80, 'Message');
            prompt('message_hint', 'Help text (optional)', 180, 'For example, include your preferred dates');
            setting('submit', field('Submit button text', block.submit_label, value => { block.submit_label = value; }, {max: 60, placeholder: 'Send message'}));
            setting('receipt', field('After-submit message', block.success_message, value => { block.success_message = value; }, {area: true, max: 500}));
        }
        panel.append(grid);
        return panel;
    }
    function createCard(block, index) {
        const card = node('details', 'studio-card');
        card.name = 'builder-active-block';
        card.open = block === activeBlock;
        card.addEventListener('toggle', () => { if (card.isConnected && card.open) activeBlock = block; });
        card.addEventListener('dragover', event => {
            if (dragFrom === null || dragFrom === index) return;
            event.preventDefault();
            reorderTarget?.classList.remove('studio-drop');
            reorderTarget = card;
            card.classList.add('studio-drop');
        });
        card.addEventListener('drop', event => {
            if (dragFrom === null) return;
            event.preventDefault();
            move(dragFrom, index);
        });
        const bar = node('div', 'studio-toolbar');
        const summary = node('summary', 'studio-block-summary');
        summary.dataset.cardFocus = '';
        const header = node('h3', '', (index + 1) + '. ' + names[block.type]);
        const caption = node('span', 'studio-block-caption', block.heading || 'Open to edit content');
        summary.append(header, caption);
        if (block.draft_only === true) summary.append(node('span', 'studio-block-caption', 'Draft only · not published'));
        card.append(summary);
        const controls = node('div', 'studio-actions');
        const drag = node('span', 'studio-grip', '⠿');
        drag.draggable = true;
        drag.title = 'Drag to reorder, or use the move buttons.';
        drag.setAttribute('aria-hidden', 'true');
        drag.addEventListener('dragstart', event => { dragFrom = index; event.dataTransfer.setData('text/plain', 'SiteCritter block'); event.dataTransfer.effectAllowed = 'move'; });
        drag.addEventListener('dragend', () => { dragFrom = null; reorderTarget?.classList.remove('studio-drop'); reorderTarget = null; });
        const up = button('↑ Up', () => move(index, index - 1));
        const down = button('↓ Down', () => move(index, index + 1));
        up.disabled = index === 0;
        down.disabled = index + 1 >= stack.length;
        up.setAttribute('aria-label', 'Move block ' + (index + 1) + ' up');
        down.setAttribute('aria-label', 'Move block ' + (index + 1) + ' down');
        const copy = button('Duplicate', () => {
            const cloned = JSON.parse(JSON.stringify(block));
            // The original block keeps any links and bookmarks that point to it.
            delete cloned.anchor;
            stack.splice(index + 1, 0, cloned);
            activeBlock = cloned;
            sync(); draw(); focusCard(index + 1); setStatus('Block duplicated.');
        });
        copy.dataset.blockAction = 'duplicate';
        copy.disabled = block.type === 'form' || stack.length >= blockLimit;
        const remove = button('Remove', () => {
            removedBlocks.push({block: stack.splice(index, 1)[0], index});
            if (removedBlocks.length > removalLimit) removedBlocks.shift();
            activeBlock = stack[Math.min(index, stack.length - 1)] || null;
            sync(); draw();
            if (stack.length) focusCard(Math.min(index, stack.length - 1));
            else studio.querySelector('[data-open-palette]').focus();
            setStatus(names[block.type] + ' removed. Use Undo remove to restore a recent block before saving.');
        });
        const insertionControl = side => {
            const insert = button('Add ' + side, () => setPalette(palette.hidden || paletteButton !== insert, insert, {block, side}));
            insert.disabled = stack.length >= blockLimit;
            insert.setAttribute('data-insert-' + side, '');
            insert.setAttribute('aria-label', 'Add ' + side + ' block ' + (index + 1));
            insert.setAttribute('aria-controls', palette.id);
            insert.setAttribute('aria-expanded', 'false');
            return insert;
        };
        if (index > 1) {
            const first = button('Move to top', () => move(index, 0));
            first.setAttribute('aria-label', 'Move block ' + (index + 1) + ' to top');
            controls.append(first);
        }
        controls.append(up, down);
        if (stack.length > 3 && positionPicker && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal) {
            const choose = button('Move to…', () => choosePosition(index));
            choose.setAttribute('aria-label', 'Move to position for block ' + (index + 1));
            choose.setAttribute('aria-haspopup', 'dialog');
            choose.setAttribute('aria-keyshortcuts', 'Alt+Shift+M');
            choose.title = 'Choose a position (Alt+Shift+M)';
            controls.append(choose);
            card.addEventListener('keydown', event => {
                if (!(event.target instanceof Element) || event.target.closest('input,textarea,select,[contenteditable]:not([contenteditable="false"]),[role="textbox"]')) return;
                if (!event.defaultPrevented && !event.isComposing && !event.repeat && event.altKey && event.shiftKey &&
                    !event.ctrlKey && !event.metaKey && event.code === 'KeyM') {
                    event.preventDefault();
                    choosePosition(index);
                }
            });
        }
        if (index < stack.length - 2) {
            const last = button('Move to bottom', () => move(index, stack.length - 1));
            last.setAttribute('aria-label', 'Move block ' + (index + 1) + ' to bottom');
            controls.append(last);
        }
        controls.append(insertionControl('before'), insertionControl('after'), copy);
        if (block.type !== 'form') {
            const hidden = block.draft_only === true;
            const visibility = button(hidden ? 'Include in next publish' : 'Keep in draft only', () => {
                if (hidden) delete block.draft_only;
                else block.draft_only = true;
                sync(); draw(); focusCard(index);
                setStatus(hidden ? 'Block included in the next publication after you save and publish.' :
                    'Block kept in the draft only. Your current published site is unchanged until you save and publish.');
            });
            visibility.setAttribute('aria-label', (hidden ? 'Include in next publish: block ' : 'Keep in draft only: block ') + (index + 1));
            visibility.dataset.blockAction = 'visibility';
            controls.append(visibility);
        }
        remove.dataset.blockAction = 'remove';
        controls.append(remove);
        bar.append(drag, controls);
        const canvas = node('div', 'studio-canvas studio-' + block.type);
        Object.entries({...defaults, ...block.style}).forEach(([key, value]) => canvas.dataset[key] = value);
        const copyFields = node('div', 'studio-copy');
        copyFields.append(field('Heading', block.heading, value => {
            block.heading = value;
            caption.textContent = value || 'Open to edit content';
            const jump = outlineList.children[index]?.querySelector('button');
            if (jump) jump.textContent = outlineText(block, index);
        }, {className:'studio-heading-field', max:96, placeholder:'Add a heading'}));
        if (block.type === 'hero') copyFields.append(field('Subheading', block.subheading, value => { block.subheading = value; }, {className:'studio-subheading-field', max:220, placeholder:'A short introduction'}));
        if (block.type === 'hero' || block.type === 'content' || block.type === 'cta') copyFields.append(bodyField(block));
        const typography = node('details', 'studio-entry');
        typography.dataset.designType = '';
        typography.append(node('summary', '', 'Text styles'));
        typography.append(fontStyle(block, 'Heading style', 'heading'));
        if (block.type === 'hero') typography.append(fontStyle(block, 'Subheading style', 'subheading'));
        if (['hero','content','cta'].includes(block.type)) typography.append(fontStyle(block, 'Body style', 'body'));
        if (block.type === 'pricing') typography.append(fontStyle(block, 'Introduction style', 'body'));
        if (block.type === 'form') typography.append(fontStyle(block, 'Introduction style', 'intro'));
        copyFields.append(typography);
        if (block.type === 'cta') copyFields.append(
            field('Button text', block.button?.label, value => { block.button = {...block.button, label:value}; }, {className:'studio-link-field',max:26,placeholder:'Tell visitors what to do next'}),
            linkField('Button link', block.button?.url, value => { block.button = {...block.button, url:value}; })
        );
        if (block.type === 'faq') copyFields.append(faqEditor(block));
        if (block.type === 'facts') copyFields.append(factsEditor(block));
        if (block.type === 'pricing') {
            copyFields.append(field('Introduction (optional)', block.body, value => { block.body = value; }, {area:true,max:1000}), pricingEditor(block));
        }
        if (['cards','process','testimonials'].includes(block.type)) copyFields.append(structuredEditor(block));
        if (block.type === 'features') copyFields.append(field('Bullet points, one per line (up to 12)', (block.items || []).join('\n'), value => { block.items = lineList(value); }, {area:true,max:2000,lines:4,placeholder:'Add a key point on each line'}));
        if (block.type === 'form') copyFields.append(field('Introduction', block.intro, value => { block.intro = value; }, {area:true,max:1000,className:'studio-contact-intro'}), node('p', 'studio-form-example', 'Name · Email · Message'));
        canvas.append(copyFields);
        if (block.type === 'hero' || block.type === 'content' || block.type === 'gallery') canvas.append(mediaEditor(block));
        card.append(bar, canvas, settings(block, canvas));
        return card;
    }
    function blockHeading(block) {
        const title = typeof block.heading === 'string' ? block.heading.trim() : '';
        return title.toLowerCase() !== names[block.type].toLowerCase() ? title : '';
    }
    function outlineText(block, index) {
        const title = blockHeading(block);
        return (index + 1) + '. ' + names[block.type] + (title ? ': ' + title : '');
    }
    function drawOutline() {
        outline.hidden = stack.length === 0;
        outlineLabel.textContent = 'Page outline (' + stack.length + (stack.length === 1 ? ' block)' : ' blocks)');
        outlineList.replaceChildren();
        stack.forEach((block, index) => {
            const item = node('li');
            const jump = button(outlineText(block, index), () => {
                focusCard(index);
                setStatus('Moved to block ' + (index + 1) + '.');
            }, 'studio-button text-break text-start');
            item.append(jump);
            outlineList.append(item);
        });
    }
    function draw() {
        renderedOrder = stack.slice();
        if (!palette.hidden) setPalette(false);
        drawOutline();
        list.replaceChildren();
        if (stack.length === 0) {
            const empty = node('div', 'studio-empty');
            empty.append(node('strong', '', 'Your page is empty'), node('p', '', 'Start with a hero, a photo gallery, or a simple text block.'));
            list.append(empty);
        } else stack.forEach((block, index) => list.append(createCard(block, index)));
        currentState = blockState();
    }
    // Library requests only read saved sections. Page saves still use the existing form.
    const sectionPanel = studio.querySelector('[data-section-library-panel]');
    const sectionResults = studio.querySelector('[data-section-results]');
    const sectionMessage = studio.querySelector('[data-section-message]');
    const sectionSearch = studio.querySelector('[data-section-search]');
    const sectionOlder = studio.querySelector('[data-section-older]');
    const sectionBase = studio.dataset.sectionLibrary;
    const previewTemplate = studio.querySelector('[data-layout-preview]');
    let sectionGeneration = 0;
    let sectionCursor = null;
    function setSectionSource(library) {
        if (!sectionPanel) return;
        sectionPanel.hidden = !library;
        palette.querySelector('[data-section-library-open]').setAttribute('aria-pressed', String(library));
        palette.querySelector('[data-section-builtins]').setAttribute('aria-pressed', String(!library));
        palette.querySelectorAll('[data-starter-control]').forEach(control => { control.hidden = library; });
        paletteOptions.hidden = library;
        if (library) { paletteEmpty.hidden = true; if (paletteResultStatus) paletteResultStatus.hidden = true; }
        else if (paletteResultStatus) paletteResultStatus.hidden = false;
        if (!library) filterPalette();
    }
    async function sectionJson(path) {
        const response = await fetch(path, {credentials: 'same-origin', headers: {'Accept': 'application/json'}, cache: 'no-store'});
        let value;
        try { value = await response.json(); } catch { throw new Error('The library response could not be checked. Keep your draft and try opening the library again.'); }
        if (!response.ok || value?.ok !== true) throw new Error('The saved section could not be checked. Keep your draft and reopen the library to compare its saved state.');
        return value;
    }
    function sectionPublicOnly(block) {
        if (block.body_marks?.some(mark => mark.href)) return true;
        if (block.image_url || block.button?.url || (block.type === 'gallery' && block.items?.length) || (block.type === 'form' && block.enabled)) return true;
        const entries = block.type === 'pricing' ? block.plans : block.type === 'cards' ? block.items : block.type === 'testimonials' ? block.quotes : [];
        return (entries || []).some(entry => entry.image_url || entry.button?.url);
    }
    async function chooseSection(summary) {
        const generation = ++sectionGeneration;
        sectionMessage.textContent = 'Checking this saved section…';
        try {
            const result = await sectionJson(sectionBase + '/' + summary.id + '?format=json&revision=' + encodeURIComponent(summary.revision));
            if (generation !== sectionGeneration || palette.hidden || sectionPanel.hidden) return;
            const block = result.section?.block;
            if (!block || !allowed.includes(block.type)) throw new Error('This saved section is unavailable. Your draft has not changed.');
            const panel = node('section', 'studio-library-choice');
            panel.append(node('h4', '', summary.name), node('p', '', 'Review this saved copy. Insert adds it to your current unsaved draft.'));
            const preview = node('iframe', 'studio-library-preview');
            preview.title = 'Preview ' + summary.name;
            preview.src = sectionBase + '/' + summary.id + '/preview?revision=' + encodeURIComponent(summary.revision);
            preview.setAttribute('sandbox', 'allow-same-origin');
            panel.append(preview);
            panel.append(button('Insert section into draft', () => {
                if (generation !== sectionGeneration) return;
                if (stack.length >= blockLimit) { sectionMessage.textContent = 'This page already has ' + blockLimit + ' blocks. Remove one before inserting. Your selected section and draft are kept.'; return; }
                if (block.type === 'form' && stack.some(current => current.type === 'form')) { sectionMessage.textContent = 'This page already has a contact form. Remove it before inserting another. Your selected section and draft are kept.'; return; }
                if (form.querySelector('[name="access_visibility"]')?.value === 'members' && sectionPublicOnly(block)) { sectionMessage.textContent = 'This section has public-only images, links or a contact form. It cannot be inserted into a members-only page. Your draft is kept.'; return; }
                const index = paletteInsertionIndex();
                if (index === null) { sectionMessage.textContent = stalePlacement; return; }
                const copy = JSON.parse(JSON.stringify(block));
                if (copy.anchor && stack.some(current => current.anchor === copy.anchor)) delete copy.anchor;
                stack.splice(index, 0, copy);
                focusInsertedBlock(index);
                setStatus(summary.name + ' inserted as an independent unsaved copy. Save the page when ready.');
            }, 'studio-button studio-primary'));
            sectionResults.replaceChildren(panel);
            sectionOlder.hidden = true;
            sectionMessage.textContent = 'Saved section checked. Review the preview before inserting.';
        } catch (error) { if (generation === sectionGeneration) sectionMessage.textContent = 'This saved section is unavailable or changed. Your draft is kept. Reopen My sections to compare its current saved copy.'; }
    }
    async function findSections(before = null) {
        if (!sectionBase || !sectionPanel) return;
        const generation = ++sectionGeneration;
        const query = new URLSearchParams({format: 'json', q: sectionSearch.value});
        if (before !== null) query.set('before', before);
        sectionMessage.textContent = 'Loading saved sections…';
        sectionOlder.hidden = true;
        try {
            const result = await sectionJson(sectionBase + '?' + query);
            if (generation !== sectionGeneration || palette.hidden || sectionPanel.hidden) return;
            if (!Array.isArray(result.sections)) throw new Error('The library response could not be read. Keep your draft.');
            sectionResults.replaceChildren();
            result.sections.forEach(summary => {
                const entry = button('', () => chooseSection(summary), 'studio-preset');
                entry.append(node('strong', '', summary.name), node('small', '', names[summary.type] || 'Saved section'), node('small', '', summary.heading || 'No section heading'));
                sectionResults.append(entry);
            });
            sectionCursor = result.nextBefore ?? null;
            sectionOlder.hidden = sectionCursor === null;
            sectionMessage.textContent = result.sections.length ? 'Choose a section to preview before inserting.' : 'No saved sections match. Save a section from a saved public page in My sections first.';
        } catch (error) { if (generation === sectionGeneration) sectionMessage.textContent = 'The library could not be checked. Your draft is kept. Try opening My sections again.'; }
    }
    studio.querySelector('[data-section-library-open]')?.addEventListener('click', () => { setSectionSource(true); findSections(); });
    studio.querySelector('[data-section-builtins]')?.addEventListener('click', () => { sectionGeneration++; setSectionSource(false); });
    studio.querySelector('[data-section-search-button]')?.addEventListener('click', () => findSections());
    sectionSearch?.addEventListener('keydown', event => { if (event.key === 'Enter' && !event.isComposing) { event.preventDefault(); findSections(); } });
    sectionOlder?.addEventListener('click', () => findSections(sectionCursor));
    const presets = [
        ['hero', 'Photo hero', 'A side-by-side introduction', 'hero-split', {heading:'', subheading:'', image_url:'', button:{label:'',url:''}, style:{tone:'tint',spacing:'roomy',layout:'split'}}],
        ['hero', 'Centered hero', 'A bold, text-first opening', 'hero-dark', {heading:'', body:'', style:{tone:'dark',spacing:'roomy',layout:'stacked'}}],
        ['content', 'Text section', 'An introduction or story', 'text', {heading:'',body:''}],
        ['content', 'Photo and text', 'Pair an image with a short introduction or project story', 'photo-text', {heading:'',body:'',image_url:'',image_alt:'',style:{tone:'tint',spacing:'normal',layout:'split'}}],
        ['features', 'Highlights', 'A short list of key points', 'features', {heading:'',items:[],style:{tone:'tint',spacing:'normal',layout:'split'}}],
        ['gallery', 'Photo grid', 'Even tiles for a set of photos', 'gallery', {heading:'', items:[]}],
        ['gallery', 'Project showcase', 'Lead with one image, then the supporting photos', 'showcase', {heading:'', items:[],style:{tone:'light',spacing:'roomy',layout:'split'}}],
        ['cta', 'Call to action', 'An invitation with one clear button', 'cta', {heading:'',body:'',button:{label:'',url:''},style:{tone:'dark',spacing:'roomy',layout:'stacked'}}],
        ['faq', 'Frequently asked questions', 'A list visitors can open one answer at a time', 'faq', {heading:'',entries:[{question:'',answer:''}],style:{tone:'tint',spacing:'normal',layout:'stacked'}}],
        ['facts', 'Quick facts', 'Give key numbers or short facts their own cards', 'facts', {heading:'Quick facts',facts:[{value:'',label:''}],style:{tone:'tint',spacing:'compact',layout:'split'}}],
        ['cards', 'Service or project cards', 'Explain your services with photos, descriptions and optional links', 'cards', {heading:'',items:[{heading:'',body:'',image_url:'',image_alt:'',button:{label:'',url:''}}],style:{tone:'light',spacing:'normal',layout:'split'}}],
        ['pricing', 'Pricing cards', 'Present your packages, features and links side by side', 'pricing', {heading:'Packages and pricing',body:'',plans:[{heading:'',price:'',unit:'',body:'',features:[],featured:false,badge:'',button:{label:'',url:''}}],style:{tone:'light',spacing:'normal',layout:'split'}}],
        ['process', 'How it works', 'Help visitors understand the steps before getting in touch', 'process', {heading:'',steps:[{heading:'',body:''}],style:{tone:'tint',spacing:'normal',layout:'stacked'}}],
        ['testimonials', 'Testimonials', 'Real quotations with clear attribution and optional portraits', 'testimonials', {heading:'',quotes:[{quote:'',name:'',role:'',image_url:'',image_alt:''}],style:{tone:'light',spacing:'normal',layout:'split'}}],
        ['form', 'Contact form', 'A message form for your visitors', 'form', {heading:'Get in touch',intro:'Tell us what you need and how we can help.',enabled:true,collect_phone:false,submit_label:'Send message',success_message:'Thanks for your message.',layout:'split',style:{tone:'light',spacing:'normal',layout:'split'}}],
        // Content starters model distinct visitor tasks; they are not theme variants.
        ['facts', 'Insurance and payment at a clinic', 'Healthcare · Show insurance, self-pay and billing details before an appointment', 'facts', {heading:'Insurance and payment',style:{layout:'ledger'},facts:[{value:'Insurance plans',label:'List the plans your clinic accepts.'},{value:'Self-pay',label:'Explain how to request an estimate.'},{value:'Billing questions',label:'Tell patients who to contact.'}]}],
        ['process', 'School enrollment steps', 'Education · Explain how families move from application through registration', 'process', {heading:'How to enroll',style:{layout:'timeline'},steps:[{heading:'Check eligibility',body:'Explain age, location and enrollment requirements.'},{heading:'Submit an application',body:'List the documents and deadlines families should prepare for.'},{heading:'Confirm registration',body:'Describe how families receive their decision and next steps.'}]}],
        ['cards', 'Construction project scope', 'Construction · Separate included work, optional upgrades, and owner responsibilities', 'cards', {heading:'What your project includes',style:{layout:'featured-deck'},items:[{heading:'Included work',body:'Describe the work and materials covered by your estimate.'},{heading:'Optional upgrades',body:'List choices to discuss before work begins.'},{heading:'What to prepare',body:'Explain what the property owner needs to arrange.'}]}],
        ['faq', 'Wedding venue booking policies', 'Events · Answer booking, vendor, and weather questions before a tour', 'faq', {heading:'Planning your wedding here',style:{layout:'policy-sidebar'},entries:[{question:'When is the date reserved?',answer:'Explain the agreement and deposit required to hold a date.'},{question:'Can we bring our own vendors?',answer:'Describe requirements and any restrictions.'},{question:'What happens if it rains?',answer:'Describe the backup location and decision deadline.'}]}],
        ['content', 'Museum accessibility planning', 'Culture · Explain accessible arrival, sensory conditions, and requesting accommodations', 'text', {heading:'Plan an accessible visit',style:{layout:'editorial-columns'},body:'Describe step-free entrances, accessible facilities, and places to take a quiet break. Explain how visitors can request specific accommodations before arriving.'}],
        ['features', 'Farmers market vendor requirements', 'Agriculture · Outline seller eligibility, booth setup and what to bring', 'features', {heading:'Become a market vendor',items:['Eligibility: Explain which producers and products the market admits.','Booth setup: Describe space, timing and equipment rules.','Documents: List certificates or permits to prepare.']}],
        ['cta', 'Library card enrollment', 'Public services · Guide residents to apply for borrowing access', 'cta', {heading:'Get a library card',style:{layout:'action-ticket'},body:'Explain who can apply and what proof of identity or address they need. Link to your application or branch information.',button:{label:'How to apply',url:''}}],
        ['gallery', 'Interior renovation before and after', 'Design · Arrange project photos as a transformation rather than a generic portfolio', 'showcase', {heading:'Before and after the renovation',items:[],style:{tone:'light',spacing:'roomy',layout:'split'}}],
        ['process', 'Repair intake and estimate approval', 'Automotive · Explain inspection, estimate, authorization and pickup', 'process', {heading:'From drop-off to pickup',steps:[{heading:'Describe the problem',body:'Tell us when it happens and what changed.'},{heading:'Review the estimate',body:'Explain how inspection results and options are shared.'},{heading:'Authorize the work',body:'Describe what approval is needed before repairs start.'},{heading:'Pick up your vehicle',body:'Explain payment and collection arrangements.'}]}],
        ['facts', 'Trail and campsite conditions', 'Outdoor recreation · Explain route length, grade and practical conditions', 'facts', {heading:'Know before you go',facts:[{value:'Distance',label:'Add the route length and whether it is one-way or round trip.'},{value:'Terrain',label:'Describe surfaces, grade and obstacles.'},{value:'Facilities',label:'List drinking water, restrooms and overnight options.'}]}],
        ['content', 'Food allergy and cross-contact notice', 'Hospitality · Explain how diners should communicate allergies and ask about preparation', 'text', {heading:'Food allergies and dietary needs',body:'Tell guests who to speak to before ordering. Describe how ingredient information is available and whether shared equipment can cause cross-contact.'}],
        ['cards', 'Volunteer roles and commitments', 'Nonprofit · Help prospective volunteers compare kinds of work and time commitments', 'cards', {heading:'Find a volunteer role',items:[{heading:'One-time events',body:'List short opportunities and any physical requirements.'},{heading:'Regular shifts',body:'Explain scheduling and the training needed.'},{heading:'Remote support',body:'Describe tasks people can contribute from home.'}]}],
        ['features', 'Restaurant menu index', 'Restaurant · Point diners to the parts of your menu', 'features', {heading:'Explore the menu',items:['Small plates and starters','Mains and sides','Desserts and drinks'],style:{layout:'menu-index'}}],
        ['cards', 'Professional service matrix', 'Professional services · Compare services by the work they cover', 'cards', {heading:'Find the right service',items:[{heading:'Initial assessment',body:'Describe what a client gets from an initial consultation.'},{heading:'Project delivery',body:'Explain how the work is scoped and delivered.'},{heading:'Ongoing support',body:'Outline support options after the project ends.'}],style:{layout:'service-matrix'}}],
        ['facts', 'Property specification stripe', 'Real estate · Present key listing specifications in a compact strip', 'facts', {heading:'Property at a glance',facts:[{value:'Bedrooms',label:'Enter the number of bedrooms.'},{value:'Bathrooms',label:'Enter the number of bathrooms.'},{value:'Floor area',label:'Enter the area and unit.'}],style:{layout:'property-stripe'}}],
        ['process', 'Fitness training circuit', 'Fitness · Present a workout as a sequence of stations', 'process', {heading:'Training circuit',steps:[{heading:'Warm up',body:'Describe a gentle movement to prepare for the session.'},{heading:'Training station',body:'List the movement, duration and suggested difficulty.'},{heading:'Recover',body:'Explain when to rest or end the session.'}],style:{layout:'training-circuit'}}],
        ['cta', 'Home repair assessment callout', 'Home repair · Explain what to gather before requesting an assessment', 'cta', {heading:'Request a repair assessment',body:'Describe the issue, when it started, and whether you have photos. Tell us how to reach you.',button:{label:'Request an assessment',url:''},style:{layout:'repair-callout'}}],
        ['form', 'Hospitality inquiry sheet', 'Hospitality · Set expectations above a wide booking inquiry form', 'form', {heading:'Plan your stay',intro:'Tell us your dates, group size, and any accessibility needs. We’ll reply with options and availability.',enabled:true,collect_phone:false,submit_label:'Ask about availability',style:{layout:'inquiry-sheet'}}],
        ['cards', 'Local partner spotlight', 'Economic development · Lead with one anchor partner and stack supporting organizations beside it', 'cards', {heading:'Partners in the community',items:[{heading:'Lead organization',body:'Introduce the partnership and who it serves.'},{heading:'Community partner',body:'Share what this partner contributes.'},{heading:'Business resource',body:'Point visitors to the next practical step.'}],style:{layout:'partner-spotlight'}}],
        ['gallery', 'Archive storyboard', 'Museums and archives · Set a lead object beside supporting detail views', 'gallery', {heading:'Look closer at the collection',items:[],style:{layout:'archive-storyboard'}}],
        ['process', 'Emergency-preparedness briefing ribbon', 'Community organizations · Put four concise preparedness steps on a single reading line', 'process', {heading:'Get ready together',steps:[{heading:'Know your risks',body:'List the conditions your local plan covers.'},{heading:'Make a plan',body:'Choose a meeting place and contact person.'},{heading:'Prepare essentials',body:'Share where to find your recommended list.'},{heading:'Practice the plan',body:'Set a date to walk through the steps together.'}],style:{layout:'briefing-ribbon'}}],
        ['content', 'Architecture margin notes', 'Architecture · Anchor an editor’s note beside a longer project narrative', 'content', {heading:'Notes from the studio',body:'Explain the intent behind a design choice. Give enough context to make the plan understandable without technical jargon.',style:{layout:'margin-notes'}}],
        ['testimonials', 'Consulting quote casebook', 'Consulting · Lead with an attributed case note and add two corroborating quotes', 'testimonials', {heading:'What clients say',quotes:[{quote:'Replace with a real client quote you have permission to use.',name:'Client name',role:'Client role'},{quote:'Add a second approved quote.',name:'Client name'},{quote:'Add a third approved quote.',name:'Client name'}],style:{layout:'quote-casebook'}}],
        ['features', 'Continuing education workshop board', 'Continuing education · Lead with an outcome, then show two parallel learning tracks', 'features', {heading:'What you’ll leave with',items:['Describe the main skill this workshop teaches.','Track A: explain the first practical outcome.','Track B: outline the second practice exercise.'],style:{layout:'workshop-board'}}],
        ['cards', 'Studio portfolio mosaic', 'Creative studio · Alternate two featured projects with compact companion projects', 'cards', {heading:'Selected work',items:[{heading:'Flagship project',body:'Describe the brief, constraints, and result.'},{heading:'Detail study',body:'Show one design problem and how it was resolved.'},{heading:'Independent experiment',body:'Share a technique you explored.'},{heading:'Second featured project',body:'Explain how your work changed the outcome.'}],style:{layout:'portfolio-mosaic'}}],
        ['facts', 'Nonprofit outcome ledger', 'Nonprofit · Put outcome figures next to a full-width measurement note', 'facts', {heading:'What changed',facts:[{value:'People reached',label:'Enter a verified count and period.'},{value:'Services delivered',label:'Enter the verified count and unit.'},{value:'How we measure',label:'Explain your data source and what is not included.'}],style:{layout:'outcome-ledger'}}],
        ['process', 'Retail fulfillment runbook', 'Retail · Separate fulfillment steps from a full-width exception handoff', 'process', {heading:'After you order',steps:[{heading:'Order confirmation',body:'Tell buyers when confirmation arrives.'},{heading:'Pack and dispatch',body:'Describe handling time and tracking.'},{heading:'Delivery',body:'Explain the delivery window and pickup options.'},{heading:'Need to change something?',body:'Give buyers a route for changes, delays or returns.'}],style:{layout:'fulfillment-runbook'}}],
    ];
    const compositionOptions = new Map();
    const compositions = [];
    let catalogData;
    try { catalogData = JSON.parse(studio.querySelector('[data-builder-composition-catalog]')?.textContent || 'null'); }
    catch { catalogData = null; }
    if (catalogData?.version === 1) {
        for (const design of catalogData.designs) {
            const [industry, name, heading, type, items] = catalogData.kits[design.kit];
            const rows = design.rows;
            const entries = items.slice(0, rows.flat().length);
            const content = {heading, style:{layout:design.id}};
            if (type === 'cards' || type === 'process') content[type === 'cards' ? 'items' : 'steps'] = entries.map(([heading,body])=>({heading,body}));
            if (type === 'facts') content.facts = entries.map(([value,label])=>({value,label}));
            if (type === 'faq') content.entries = entries.map(([question,answer])=>({question,answer}));
            if (type === 'features') content.items = entries.map(([label,body])=>label + ': ' + body);
            const title = name + ' · ' + design.rhythm;
            compositions.push({type,title,description:industry + ' · ' + heading,preview:'composition',content,rows});
            compositionOptions.set(design.id, {type, title: 'Composition: ' + design.rhythm});
        }
    }
    // All authored sections use the same existing typed blocks and picker.
    const authoredTasks = new Map();
    const authoredLayouts = new Set();
    const authoredTiles = new Map();
    let authoredDesigns;
    try { authoredDesigns = JSON.parse(studio.querySelector('[data-builder-authored-catalog]')?.textContent || '[]'); }
    catch { authoredDesigns = []; }
    if (Array.isArray(authoredDesigns)) for (const design of authoredDesigns) {
        const type = design?.content?.type;
        if (!allowed.includes(type) || design.content.style?.layout !== design.id) continue;
        authoredLayouts.add(design.id);
        if (Array.isArray(design.preview_tile)) authoredTiles.set(design.id, design.preview_tile);
        if (typeof design.task === 'string' && design.task.trim()) authoredTasks.set(design.id, design.task);
        const description = design.industry + ' · ' + design.description;
        const existing = compositions.find(entry => entry.type === type && entry.content?.style?.layout === design.id);
        if (existing) {
            Object.assign(existing, {title:design.name, description, content:design.content, rows:design.preview_rows});
            compositionOptions.set(design.id, {type, title:design.name});
            continue;
        }
        const preset = presets.find(entry => entry[0] === type && entry[4]?.style?.layout === design.id);
        if (preset) {
            preset[1] = design.name; preset[2] = description; preset[4] = design.content;
            continue;
        }
        if (compositionOptions.has(design.id)) continue;
        compositions.push({type, title:design.name, description, preview:'composition', content:design.content, rows:design.preview_rows});
        if (!design.replaces_existing) compositionOptions.set(design.id, {type, title:design.name});
    }
    const catalog = presets.map(([type,title,description,preview,content])=>({type,title,description,preview,content}))
        .concat(compositions).map(({type,title,description,preview,content,rows}, index)=>({
        index,
        rows,
        type, title, preview, content, kind: names[type],
        caption: description.includes(' · ') ? names[type] + ' · ' + description.split(' · ')[0] : description,
        category: pickerCategory(type)?.value || '',
        favoriteKey: rows && typeof content?.style?.layout === 'string'
            ? 'layout:' + content.style.layout : 'preset:' + type + ':' + title,
        search: [type, names[type], title, description, authoredTasks.get(content?.style?.layout), pickerCategory(type)?.textContent, pickerCategory(type)?.dataset.searchAliases].join(' ').toLowerCase(),
    }));
    // Lead with a selection of finished examples. Keep the blank staples on page one
    // and the original search order for people looking for a specific block.
    const highlights = [
        'hero-invitation-running-start', 'section-gallery-chapter-break-essay', 'hero-product-stage',
        'section-cards-dining-counter-dispatch', 'hero-retreat-picture-poster', 'section-gallery-filmstrip',
    ];
    const highlightRank = entry => {
        const rank = highlights.indexOf(entry.content.style?.layout);
        return rank < 0 ? highlights.length : rank;
    };
    const browseCatalog = [...catalog].sort((a, b) => highlightRank(a) - highlightRank(b));
    const catalogByKey = new Map(catalog.map(entry => [entry.favoriteKey, entry]));
    const catalogKeys = new Set(catalogByKey.keys());
    if (recentStorageKey) {
        try {
            const raw = window.sessionStorage.getItem(recentStorageKey);
            if (raw && raw.length <= 10000) {
                const ids = JSON.parse(raw);
                if (Array.isArray(ids)) recentBlocks = [...new Set(ids.slice(0, recentLimit)
                    .filter(key => typeof key === 'string' && catalogKeys.has(key)))];
            }
        } catch { /* Keep recent choices in memory if this tab cannot use storage. */ }
    }

    function rememberBlocks(entries) {
        const keys = entries.map(entry => entry.favoriteKey).reverse();
        recentBlocks = [...new Set([...keys, ...recentBlocks])].slice(0, recentLimit);
        if (!recentStorageKey) return;
        try { window.sessionStorage.setItem(recentStorageKey, JSON.stringify(recentBlocks)); }
        catch { /* The current editor still has its in-memory recent list. */ }
    }
    try {
        const stored = favoritesStorageKey ? window.localStorage.getItem(favoritesStorageKey) : null;
        if (stored && stored.length <= 24000) {
            const keys = JSON.parse(stored);
            if (Array.isArray(keys)) for (const key of keys.slice(0, favoritesLimit)) {
                if (typeof key === 'string' && catalogKeys.has(key)) favorites.add(key);
            }
        }
    } catch { /* The picker works with tab-only favorites when storage is unavailable. */ }

    function favoriteButtonText(control, liked) {
        control.setAttribute('aria-pressed', String(liked));
        control.textContent = liked ? '★' : '☆';
        control.title = liked ? 'Remove from favorites' : 'Add to favorites';
    }

    function toggleFavorite(key, title, control) {
        const removing = favorites.has(key);
        if (!removing && favorites.size >= favoritesLimit) {
            favoritesStatus.textContent = 'Your favorites list is full. Remove a favorite before adding another.';
            return;
        }
        if (removing) favorites.delete(key); else favorites.add(key);
        let persisted = false;
        try {
            if (favoritesStorageKey) {
                window.localStorage.setItem(favoritesStorageKey, JSON.stringify([...favorites]));
                persisted = true;
            }
        } catch { /* Keep the working selection for this tab. */ }
        favoriteButtonText(control, !removing);
        favoritesStatus.textContent = title + (removing ? ' removed from favorites.' : ' added to favorites.')
            + (persisted ? '' : ' Favorites are only available until you reload this tab.');
        if (favoritesOnly) {
            filterPalette();
            favoritesToggle.focus();
        }
    }

    function displayTile(graphic, tile, lazy) {
        if (!tile) return;
        const [sheet, slot, version] = tile;
        if (!Number.isSafeInteger(sheet) || sheet < 1 || !Number.isInteger(slot) || slot < 0 || slot >= 48
            || typeof version !== 'string' || !/^[a-f0-9]{12}$/.test(version)) return;
        const load = () => {
            const image = new Image();
            image.alt = '';
            image.decoding = 'async';
            image.className = 'studio-layout-sheet';
            image.style.left = -(slot % 6) * 100 + '%';
            image.style.top = -Math.floor(slot / 6) * 100 + '%';
            // Keep the diagram in place if images are unavailable.
            image.onload = () => {
                if (graphic.isConnected && image.naturalWidth === 2304 && image.naturalHeight === 1920) graphic.append(image);
            };
            image.src = '/assets/builder-demos/block-layouts-' + sheet + '.webp?v=' + version;
        };
        if (!lazy || !tileObserver) return load();
        pendingTiles.set(graphic, load);
        tileObserver.observe(graphic);
    }
    // Each navigation owns its frame, deadline and observer. A late response
    // for the previous design must never enable the current insertion.
    function loadSample(dialog, layout, {restricted, selected}) {
        const stage = dialog.querySelector('.studio-layout-stage');
        const message = stage.querySelector('[data-layout-status]');
        const retry = stage.querySelector('[data-layout-retry]');
        const frame = previewTemplate.content.querySelector('iframe').cloneNode(false);
        const add = dialog.querySelector('[data-layout-add]');
        const phone = dialog.querySelector('[data-layout-phone]');
        const trial = dialog.querySelector('[data-layout-try]');
        let observer;
        function clear() {
            clearTimeout(timeout);
            observer?.disconnect();
            frame.remove();
        }
        function unavailable() {
            if (!frame.isConnected) return;
            clear();
            stage.setAttribute('aria-busy', 'false');
            message.textContent = 'Preview unavailable. Your draft is unchanged.';
            retry.hidden = false;
        }
        const timeout = setTimeout(unavailable, 15000);
        stage.setAttribute('aria-busy', 'true');
        stage.scrollTop = 0;
        message.hidden = false;
        message.textContent = 'Loading preview…';
        retry.hidden = true;
        // Deselecting removes an existing choice. It does not consume
        // sample content and must still work if the preview is offline.
        add.disabled = !selected;
        trial.disabled = phone.disabled = true;
        frame.addEventListener('load', () => {
            if (!frame.isConnected) return;
            clearTimeout(timeout);
            const doc = frame.contentDocument;
            const block = doc?.querySelector('[data-builder-block]');
            if (block?.dataset.layout !== layout) return unavailable();
            doc.querySelectorAll('body > :not(main)').forEach(element => element.hidden = true);
            doc.querySelectorAll('a, button, input, textarea, select, summary').forEach(element => element.inert = true);
            message.hidden = true;
            frame.hidden = false;
            const resize = () => { frame.style.height = Math.ceil(doc.body.getBoundingClientRect().height) + 'px'; };
            resize();
            observer = new ResizeObserver(resize);
            observer.observe(doc.body);
            stage.setAttribute('aria-busy', 'false');
            phone.disabled = false;
            add.disabled = trial.disabled = restricted;
        }, {once: true});
        frame.src = sectionBase + '/examples/' + encodeURIComponent(layout);
        stage.append(frame);
        return clear;
    }

    function openLayoutPreview(initial) {
        const designs = () => starterResults(searchTerms()).filter(entry => authoredLayouts.has(entry.content.style?.layout));
        let matches = designs();
        let index = matches.indexOf(initial);
        if (index === -1) return;
        const dialog = previewTemplate.content.firstElementChild.cloneNode(true);
        const stage = dialog.querySelector('.studio-layout-stage');
        stage.querySelector('iframe').remove();
        const phone = dialog.querySelector('[data-layout-phone]');
        const add = dialog.querySelector('[data-layout-add]');
        const trial = dialog.querySelector('[data-layout-try]');
        const favorite = dialog.querySelector('[data-layout-favorite]');
        const info = dialog.querySelector('[data-layout-info]');
        const note = dialog.querySelector('[data-layout-note]');
        const hint = note.textContent;
        const feedback = dialog.querySelector('[data-layout-feedback]');
        const previous = dialog.querySelector('[data-layout-previous]');
        const next = dialog.querySelector('[data-layout-next]');
        let dispose;

        function show() {
            dispose?.();
            const entry = matches[index];
            const layout = entry.content.style.layout;
            const problem = choiceProblem(entry);
            dialog.querySelector('#studio-layout-title').textContent = entry.title;
            dialog.querySelector('#studio-layout-description').textContent = authoredTasks.get(layout) || entry.caption;
            dialog.querySelector('[data-layout-position]').textContent = matches.length > 1
                ? 'Preview ' + (index + 1) + ' of ' + matches.length : 'Block preview';
            previous.hidden = next.hidden = matches.length < 2;
            previous.setAttribute('aria-disabled', String(index === 0));
            next.setAttribute('aria-disabled', String(index === matches.length - 1));
            favoriteButtonText(favorite, favorites.has(entry.favoriteKey));
            const selected = !!selection?.entries.includes(entry);
            if (selection) add.textContent = selected ? 'Deselect block' : 'Select block';
            trial.hidden = !!selection || !palette.closest('.visual-library') || !canTry(entry);
            note.textContent = problem || hint;
            note.dataset.restricted = String(!!problem);
            feedback.textContent = '';
            dispose = loadSample(dialog, layout, {restricted: !!problem, selected});
        }
        function step(delta) {
            if (!matches[index + delta]) return;
            // The current preview's actions are disabled or hidden during load.
            if ([add, phone, trial, dialog.querySelector('[data-layout-retry]')].includes(document.activeElement)) {
                (delta > 0 ? next : previous).focus();
            }
            index += delta;
            show();
        }

        // Only materialize the destination page when leaving the preview.
        // Re-read the filters and use the actual picker button for all writes.
        function finish(action) {
            if (!dialog.isConnected) return;
            dispose?.();
            dialog.close();
            dialog.remove();
            if (palette.hidden || paletteOptions.hidden) return;
            const entry = matches[index];
            const position = starterResults(searchTerms()).indexOf(entry);
            if (position < 0) {
                paletteSearch.focus();
                return;
            }
            const page = Math.floor(position / palettePageSize);
            if (page !== palettePage) {
                palettePage = page;
                filterPalette();
            }
            const item = Array.from(paletteOptions.querySelectorAll('[data-insert]')).find(button => presetByButton.get(button) === entry);
            const preview = item?.closest('.studio-preset-card')?.querySelector('.studio-layout-view');
            if (!preview) {
                paletteSearch.focus();
                return;
            }
            preview.focus({preventScroll: true});
            if (action === 'insert' && !choiceProblem(entry)) item.click();
            // The dock updates thumbnails and resets its scroll on a page change.
            queueMicrotask(() => {
                if (document.activeElement !== preview) return;
                preview.scrollIntoView({block: 'nearest'});
                if (action === 'try' && !selection && canTry(entry)) {
                    // The real visual editor owns this action. Reuse its preview,
                    // placement, undo and validation once the dock is refreshed.
                    preview.parentElement.querySelector('.studio-try')?.click();
                }
            });
        }
        dialog.querySelector('[data-layout-close]').addEventListener('click', () => finish());
        // Escape must follow the same restoration path as the Close control.
        // Native cancellation closes the dialog before its asynchronous close
        // event, temporarily exposing the wrong catalog page.
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            finish();
        });
        dialog.addEventListener('close', () => finish(), {once: true});
        previous.addEventListener('click', () => step(-1));
        next.addEventListener('click', () => step(1));
        dialog.addEventListener('keydown', event => {
            event.stopPropagation();
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.isComposing) return;
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                if (!event.repeat) step(event.key === 'ArrowLeft' ? -1 : 1);
            }
        });
        info.addEventListener('click', () => {
            info.setAttribute('aria-expanded', String(info.getAttribute('aria-expanded') !== 'true'));
        });
        favorite.addEventListener('click', () => {
            const entry = matches[index];
            toggleFavorite(entry.favoriteKey, entry.title, favorite);
            if (favoritesOnly) {
                matches = designs();
                if (!matches.length) return finish();
                index = Math.min(index, matches.length - 1);
                show();
            } else {
                for (const item of paletteOptions.querySelectorAll('[data-insert]')) {
                    if (presetByButton.get(item) === entry) {
                        favoriteButtonText(item.closest('.studio-preset-card').querySelector('.studio-favorite-button'), favorites.has(entry.favoriteKey));
                    }
                }
            }
            feedback.textContent = favoritesStatus.textContent;
        });
        dialog.querySelector('[data-layout-retry]').addEventListener('click', () => {
            stage.focus();
            show();
        });
        add.addEventListener('click', () => finish('insert'));
        trial.addEventListener('click', () => finish('try'));
        phone.addEventListener('click', () => {
            const narrow = stage.classList.toggle('is-phone');
            phone.setAttribute('aria-pressed', String(narrow));
            stage.scrollTop = 0;
        });
        studio.append(dialog);
        show();
        dialog.showModal();
    }
    function presetGraphic(layout, rows, preview, lazy) {
        const graphic = node('span', rows ? 'studio-composition-graphic' : 'studio-preset-graphic studio-tile-' + preview);
        graphic.setAttribute('aria-hidden', 'true');
        if (rows) {
            for (const row of rows) {
                const diagram = node('span', 'studio-composition-row');
                diagram.style.gridTemplateColumns = row.map(width=>width + 'fr').join(' ');
                for (const _width of row) diagram.append(node('i'));
                graphic.append(diagram);
            }
        } else {
            for (let i = 0; i < 3; i++) graphic.append(node('i'));
        }
        displayTile(graphic, authoredTiles.get(layout), lazy);
        return graphic;
    }

    // Layout browsing can reuse the picker's artwork and labels, never its sample copy.
    // Materialize the list for the selected type only when the author asks for it.
    function layoutChoices(type) {
        const choices = new Map();
        for (const entry of browseCatalog) {
            const id = entry.content.style?.layout;
            if (entry.type !== type || choices.has(id) || !authoredLayouts.has(id) && compositionOptions.get(id)?.type !== type) continue;
            choices.set(id, {
                id, title: entry.title, search: entry.search, favorite: favorites.has(entry.favoriteKey),
                graphic: () => presetGraphic(id, entry.rows, entry.preview, false),
            });
        }
        return [...choices.values()].sort((a, b) => Number(b.favorite) - Number(a.favorite));
    }

    // Copies are short-lived choices, separate from the persistent catalog.
    const pageCopies = new WeakSet();
    function starterProblem({type, content}, current, checkVisibility = true) {
        if (current.length >= blockLimit) return 'This page has ' + blockLimit + ' blocks. Remove one before adding another.';
        if (type === 'form' && current.some(block => block.type === 'form')) return 'This page already has a contact form.';
        if (checkVisibility && pageVisibility?.value === 'members' && sectionPublicOnly({type, ...content})) {
            return 'This block has public-only images, links or a contact form. It cannot be inserted into a members-only page. Your draft is kept.';
        }
        return '';
    }

    function canTry(entry) {
        return entry && authoredLayouts.has(entry.content.style?.layout) && !choiceProblem(entry);
    }

    function choiceProblem(entry) {
        if (!selection) return starterProblem(entry, stack);
        if (selection.entries.includes(entry)) return '';
        if (stack.length + selection.entries.length >= blockLimit) return 'All ' + blockLimit + ' spaces are used. Deselect a block to make room.';
        if (entry.type === 'form' && selection.entries.some(choice => choice.type === 'form')) return 'One contact form is already selected.';
        return starterProblem(entry, stack);
    }

    function updateChoice(item) {
        const entry = presetByButton.get(item);
        const index = selection?.entries.indexOf(entry) ?? -1;
        // A single insert explains member restrictions on activation. In a
        // group, show exclusions before the author starts choosing blocks.
        const problem = selection ? choiceProblem(entry) : starterProblem(entry, stack, false);
        item.disabled = !!problem;
        const caption = item.querySelector('small');
        caption.removeAttribute('role');
        caption.textContent = problem || entry.caption;
        if (selection) item.setAttribute('aria-pressed', String(index >= 0));
        else item.removeAttribute('aria-pressed');
        const name = item.querySelector('strong');
        if (index >= 0) name.dataset.order = index + 1;
        else delete name.dataset.order;
    }

    function selectStarters(next) {
        selection = next;
        if (!paletteFitOnly) {
            paletteOptions.querySelectorAll('[data-insert]').forEach(updateChoice);
            return;
        }
        // A form or the last available space can change the filtered page.
        // Keep keyboard focus and the scroll position in the same results.
        const active = document.activeElement;
        const chosen = presetByButton.get(active);
        const results = paletteOptions.closest('.visual-library-results');
        const offset = results?.scrollTop;
        filterPalette();
        queueMicrotask(() => {
            if (!results?.isConnected || selection !== next) return;
            results.scrollTop = offset;
            if (chosen && !active.isConnected) {
                const target = Array.from(paletteOptions.querySelectorAll('[data-insert]')).find(el => presetByButton.get(el) === chosen);
                (target || paletteSearch).focus();
            }
        });
    }

    function makePreset(entry) {
        const {type, title, caption, preview, content, rows, favoriteKey, index: catalogIndex} = entry;
        const item = button('', () => {
            if (selection) return selection.toggle(entry);
            const reason = choiceProblem(entry);
            if (reason) {
                captionText.setAttribute('role', 'status');
                captionText.textContent = reason;
                return;
            }
            const index = paletteInsertionIndex();
            if (index === null) { setStatus(stalePlacement); return; }
            stack.splice(index, 0, {type, ...JSON.parse(JSON.stringify(content))});
            rememberBlocks([entry]);
            focusInsertedBlock(index);
            setStatus(title + ' added at position ' + (index + 1) + '.');
        }, 'studio-preset');
        item.dataset.insert = type;
        presetByButton.set(item, entry);
        const layout = content.style?.layout;
        const graphic = presetGraphic(layout, rows, preview, true);
        const task = authoredTasks.get(layout);
        if (task) item.setAttribute('aria-description', task);
        const captionText = node('small');
        item.append(graphic, node('strong', '', title), captionText);
        updateChoice(item);
        if (!favoritesToggle || !favoritesStatus) return item;
        const control = button('', () => toggleFavorite(favoriteKey, title, control), 'studio-button studio-favorite-button');
        control.setAttribute('aria-label', 'Favorite block');
        // Keep the insertion button's name distinct while explaining which layout this toggle affects.
        const descriptionId = 'block-favorite-title-' + catalogIndex;
        item.querySelector('strong').id = descriptionId;
        control.setAttribute('aria-describedby', descriptionId);
        favoriteButtonText(control, favorites.has(favoriteKey));
        const card = node('div', 'studio-preset-card');
        card.append(item);
        if (sectionBase && previewTemplate && authoredLayouts.has(layout)
            && typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal
            && typeof ResizeObserver === 'function') {
            const preview = button('Preview', () => openLayoutPreview(entry), 'studio-button studio-layout-view');
            preview.setAttribute('aria-describedby', descriptionId);
            preview.setAttribute('aria-haspopup', 'dialog');
            card.append(preview);
        }
        card.append(control);
        return card;
    }
    paletteTriggers.forEach(control => control.addEventListener('click', () => setPalette(palette.hidden || palettePlacement !== null, control)));
    studio.querySelector('[data-close-palette]').addEventListener('click', () => setPalette(false));
    // The shared reset button dispatches the search event after clearing fields.
    palette.querySelector('[data-palette-reset]')?.addEventListener('click', () => { paletteGoal = null; }, {capture: true});
    paletteSearch.addEventListener('input', () => { palettePage = 0; filterPalette(true); });
    paletteCategory?.addEventListener('change', () => { palettePage = 0; filterPalette(true); });
    paletteFitToggle?.addEventListener('click', () => {
        paletteFitOnly = !paletteFitOnly;
        paletteFitToggle.setAttribute('aria-pressed', String(paletteFitOnly));
        palettePage = 0;
        filterPalette(true);
    });
    pageVisibility?.addEventListener('change', () => {
        if (!palette.hidden && !paletteOptions.hidden) {
            if (paletteFitOnly) palettePage = 0;
            filterPalette(true);
        }
    });
    favoritesToggle?.addEventListener('click', () => {
        favoritesOnly = !favoritesOnly;
        recentOnly = false;
        favoritesToggle.setAttribute('aria-pressed', String(favoritesOnly));
        recentToggle?.setAttribute('aria-pressed', 'false');
        palettePage = 0;
        filterPalette();
    });
    recentToggle?.addEventListener('click', () => {
        recentOnly = !recentOnly;
        favoritesOnly = false;
        recentToggle.setAttribute('aria-pressed', String(recentOnly));
        favoritesToggle?.setAttribute('aria-pressed', 'false');
        palettePage = 0;
        filterPalette();
    });
    clearRecentButton?.addEventListener('click', () => {
        recentBlocks = [];
        if (recentStorageKey) {
            try { window.sessionStorage.removeItem(recentStorageKey); } catch { /* Clear the current editor anyway. */ }
        }
        filterPalette();
        recentToggle?.focus();
    });
    palettePrevious?.addEventListener('click', () => changePalettePage(-1));
    paletteNext?.addEventListener('click', () => changePalettePage(1));
    // The picker lives inside the draft form. Searching must never submit it.
    paletteSearch.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) event.preventDefault();
        if (event.key === 'ArrowDown' && !event.isComposing) {
            const first = paletteOptions.querySelector('[data-insert]:not(:disabled)');
            if (first) { event.preventDefault(); first.focus(); }
        }
    });
    palette.addEventListener('keydown', event => { if (!selection && event.key === 'Escape') { event.preventDefault(); setPalette(false); } });
    historyUndo?.addEventListener('click', () => restoreHistory(-1));
    historyRedo?.addEventListener('click', () => restoreHistory(1));
    studio.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.isComposing || event.altKey || !(event.ctrlKey || event.metaKey)) return;
        if (!(event.target instanceof Element) || event.target.closest('input,textarea,select,[contenteditable]:not([contenteditable="false"]),[role="textbox"]')) return;
        const key = event.key.toLowerCase();
        const direction = key === 'z' ? (event.shiftKey ? 1 : -1) : key === 'y' && event.ctrlKey && !event.shiftKey ? 1 : 0;
        if (direction && restoreHistory(direction)) event.preventDefault();
    });
    form.addEventListener('submit', () => { typingGroup = null; });
    undoButton.addEventListener('click', () => {
        if (removedBlocks.length === 0 || stack.length >= blockLimit) return;
        const {block, index} = removedBlocks[removedBlocks.length - 1];
        if (block.type === 'form' && stack.some(current => current.type === 'form')) { setStatus('Remove the current contact form before restoring the previous one.'); return; }
        if (block.anchor && stack.some(current => current.anchor === block.anchor)) {
            setStatus('Another block uses #' + block.anchor + '. Rename that section link before restoring this block.');
            return;
        }
        removedBlocks.pop();
        const target = Math.min(index, stack.length);
        stack.splice(target, 0, block);
        sync(); draw(); focusCard(target);
        setStatus(names[block.type] + ' restored at position ' + (target + 1) + '.' +
            (removedBlocks.length > 0 ? ' Undo remove is still available for earlier removals.' : ''));
    });
    const recovery = {
        names,
        problem(next, removed = []) {
            const previous = history[historyIndex];
            const bytes = JSON.stringify({stack: next, removedBlocks: withRemovals(removed)}).length * 2;
            if (!previous || previous.value !== blockState() || previous.bytes + bytes > historyByteLimit) {
                return 'This change is too large to undo safely. Try a smaller change.';
            }
            // BuilderPageSubmission counts UTF-8 values across
            // the page, including metadata outside the stack.
            const fields = Object.fromEntries(new FormData(form));
            fields.content_mode = 'blocks';
            fields.block_stack_json = JSON.stringify(next);
            delete fields._csrf;
            delete fields.draft_request_id;
            const encoder = new TextEncoder();
            const total = Object.values(fields).reduce((n, field) => n + encoder.encode(field).length, 0);
            if (total > pageLimit) {
                return 'This would make the page too large to save. Shorten the page or add fewer blocks.';
            }
            return '';
        },
        apply(next, focus, removed = []) {
            sectionGeneration++;
            if (removed.length) removedBlocks.splice(0, removedBlocks.length, ...withRemovals(removed));
            stack = next;
            activeBlock = stack[focus];
            sync();
            draw();
        },
    };
    const contentLink = document.querySelector('[data-builder-content-link]');
    const designTarget = /^#design(?:-([1-9]|[12][0-9]|30)(?:-(link|review|samples)-([1-9]\d{0,18})(?:-photo-([1-9]\d?)|-words-([1-9]\d?))?)?)?$/;
    if (canPreview) {
        // Inert template links keep the classic and no-JS forms independent of
        // the editor bundle. Wait for the whole workspace before moving fields.
        const styles = Array.from(canvasTemplate.content.querySelectorAll('link[rel="stylesheet"]'),
            source => source.cloneNode());
        const loadStyle = link => new Promise((resolve, reject) => {
            if (link.sheet) { resolve(); return; }
            link.onload = resolve;
            link.onerror = () => {
                link.remove();
                reject(new Error('Visual editor stylesheet unavailable'));
            };
            // Place overrides after the shared block-studio.css on this form.
            if (!link.isConnected) studio.before(link);
        });
        const historyButton = form.querySelector('[data-compare-page-history]');
        const openDesign = async event => {
            if (canvasButton.disabled) return;
            const compareHistory = Boolean(historyButton && event?.currentTarget === historyButton);
            canvasButton.disabled = true;
            const unavailable = studio.querySelector('[data-canvas-error]');
            unavailable.hidden = true;
            try {
                const [{openCanvas}] = await Promise.all([
                    import('/assets/builder-canvas.js?v=comparison-focus-20270101'), loadBodyText(), ...styles.map(loadStyle),
                ]);
                if (!studio.isConnected) return;
                if (!palette.hidden) setPalette(false);
                openCanvas({
                    form, list, payload, template: canvasTemplate, sameOriginImage, mediaBindings, paragraphs, spacingSteps,
                    rememberUpload, hasUploads: () => assets.length > 0, compareHistory,
                    reviewPhoto: launch && requested[4] && location.hash === requested[0]
                        ? {block: Number(requested[1]) - 1, number: Number(requested[4])} : null,
                    reviewTarget: launch && location.hash === requested[0] ? requested[2] : null,
                    reviewTextLink: launch && location.hash === requested[0] && requested[5] ? Number(requested[5]) : null,
                    textTarget: launch && textTarget && location.hash === requested[0] ? textTarget : null,
                    siteTarget: launch && siteTarget && location.hash === requested[0] ? siteTarget : null,
                    reuse: launch && reuse && !compareHistory && location.hash === reuse[0]
                        ? {section: reuse[1], revision: reuse[2], destination: reuse[3]} : null,
                    read: () => ({
                        index: Math.max(0, stack.indexOf(activeBlock)),
                        labels: stack.map(outlineText),
                        blocks: stack.map(block => ({
                            kind: block.type,
                            type: names[block.type],
                            title: blockHeading(block),
                            draft: block.draft_only === true,
                            anchor: block.anchor,
                            style: block.style,
                        })),
                        undo: !historyUndo.disabled, redo: !historyRedo.disabled,
                    }),
                    select(index) { activeBlock = stack[index] || null; },
                    move, restoreHistory,
                    recovery,
                    applyStyle(style) {
                        if (!activeBlock) return;
                        activeBlock.style = style;
                        sync();
                        draw();
                    },
                    layouts: {
                        choices: layoutChoices,
                        replace(block) {
                            const index = stack.indexOf(activeBlock);
                            if (index < 0 || activeBlock.type !== block.type) return;
                            activeBlock.style = block.style;
                            if (activeBlock.type === 'form') activeBlock.layout = block.layout;
                            sync();
                            draw();
                        },
                    },
                    library: {
                        palette,
                        // Starter text remains recognizable even when another block of
                        // this type cannot be inserted (full page or a contact form).
                        samples: () => catalog,
                        available: () => browseCatalog.filter(entry => !choiceProblem(entry)),
                        hasAuthoredBlocks: authoredLayouts.size > 0,
                        get goal() { return paletteGoal; },
                        // The finder hands the choice back to this picker. Its placement,
                        // validation, previews and explicit insertion step still apply.
                        reveal(entry) {
                            if (palette.hidden || !catalog.includes(entry)) return;
                            paletteSearch.value = entry.title;
                            paletteSearch.dispatchEvent(new Event('input', {bubbles: true}));
                            const item = Array.from(paletteOptions.querySelectorAll('[data-insert]'))
                                .find(button => presetByButton.get(button) === entry);
                            if (item && !item.disabled) item.focus();
                        },
                        matchingLayouts() {
                            return new Set(matchingStarters(searchTerms()).map(entry => entry.content.style?.layout));
                        },
                        chooseGoal(goal) {
                            paletteGoal = goal;
                            palettePage = 0;
                            filterPalette(true);
                        },
                        selectStarters, blockLimit, preferExact,
                        destinations() {
                            const pages = canvasTemplate.content.querySelector('[data-page-destinations]').content.cloneNode(true);
                            if (stack.some(block => block.type === 'form' && block.enabled && !block.draft_only)) {
                                pages.prepend(new Option('Contact form on this page', '#contact'));
                            }
                            return pages;
                        },
                        example(button) {
                            const entry = presetByButton.get(button);
                            return canTry(entry) ? entry : null;
                        },
                        placeable(button) {
                            const entry = presetByButton.get(button);
                            return entry && !selection && palettePlacement && !choiceProblem(entry) ? entry : null;
                        },
                        examples(onlyResults) {
                            const source = onlyResults ? starterResults(searchTerms()) : browseCatalog;
                            return source.filter(canTry);
                        },
                        insertionIndex: paletteInsertionIndex,
                        thumbnail(entry) {
                            return presetGraphic(entry.content.style?.layout, entry.rows, entry.preview, false);
                        },
                        names, choiceProblem,
                        pageCopy(block, pageTitle) {
                            const {type, ...content} = block;
                            const entry = {type, content, title: blockHeading(block) || names[type],
                                kind: names[type] + ' · ' + pageTitle};
                            pageCopies.add(entry);
                            return entry;
                        },
                        // Recheck both sources against the live page in order,
                        // including forms earlier in this group.
                        plan(entries, at) {
                            if (!entries.length || !Number.isInteger(at) || at < 0 || at > stack.length
                                || entries.some(entry => !pageCopies.has(entry) && catalog[entry.index] !== entry)) return {issue: stalePlacement};
                            const blocks = stack.slice();
                            let index = at;
                            for (const entry of entries) {
                                const issue = starterProblem(entry, blocks);
                                if (issue) return {issue};
                                blocks.splice(index++, 0, {type: entry.type, ...JSON.parse(JSON.stringify(entry.content))});
                            }
                            return {blocks};
                        },
                        insert(entries, blocks, index) {
                            stack = blocks;
                            const presets = entries.filter(entry => !pageCopies.has(entry));
                            if (presets.length) rememberBlocks(presets);
                            focusInsertedBlock(index);
                            setStatus(entries.length === 1 ? 'Block added.' : entries.length + ' blocks added. Undo removes them together.');
                        },
                        open(index, trigger) {
                            const block = stack[index];
                            setPalette(true, trigger, block ? {block, side: 'after'} : null);
                        },
                        place(side, reference) {
                            if (selection || !palettePlacement) return;
                            if (reference !== undefined) {
                                if (!Number.isInteger(reference) || !stack[reference]) return;
                                palettePlacement.block = stack[reference];
                            }
                            palettePlacement.side = side;
                            paletteHeading.textContent = 'Choose a block to add ' + side
                                + ' block ' + (stack.indexOf(palettePlacement.block) + 1);
                        },
                        close() { setPalette(false); },
                    },
                    finish(index) {
                        if (designTarget.test(location.hash) || location.hash === requested?.[0]) {
                            window.history.replaceState(window.history.state, '', location.pathname + location.search);
                        }
                        if (compareHistory) historyButton.focus();
                        else if (stack.length) focusCard(index);
                        else paletteTriggers[0].focus();
                        setStatus('Back in the page editor. Save your draft to keep any changes.');
                    }
                });
            } catch {
                unavailable.textContent = 'Visual editor unavailable. Continue editing the blocks below.';
                unavailable.hidden = false;
                studio.scrollIntoView({block: 'start'});
            } finally {
                textTarget = null;
                siteTarget = null;
                reuse = null;
                canvasButton.disabled = false;
            }
        };
        canvasButton.addEventListener('click', openDesign);
        if (historyButton) {
            historyButton.hidden = false;
            historyButton.addEventListener('click', openDesign);
        }
        contentLink?.setAttribute('aria-haspopup', 'dialog');
        contentLink?.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            openDesign();
        });
    }

    // An editor bookmark carries an allowlisted field path and DOM offsets,
    // never the search phrase. Only consume it during this initial launch.
    const match = /^#design-([1-9]|[12][0-9]|30)-find-([1-9]\d{0,18})-([a-z][a-z0-9_.]{0,63})-(\d{1,5})-(\d{1,5})(?:-page-([01]{2}))?$/.exec(location.hash);
    const site = studio.dataset.sectionLibrary && pageVisibility?.value !== 'members'
        && /^#design-site-(header|footer|styles|icon)$/.exec(location.hash);
    let siteTarget = site?.[1];
    // Only identifiers cross from My sections. The editor reads the authorized
    // snapshot and reviews a proposal before the owner explicitly adds it.
    let reuse = /^#design-use-([1-9]\d{0,18})-([1-9]\d{0,18})-(0|[1-9]\d{0,18})$/.exec(location.hash);
    const requested = reuse ? [reuse[0]] : match ? [match[0], match[1], 'find', match[2]]
        : site ? [site[0]] : designTarget.exec(location.hash);
    let textTarget = match && {path: match[3], start: Number(match[4]), end: Number(match[5]), options: match[6]};
    // A link repair or website preview can refer to another block after a reorder.
    const fromPreview = requested?.[2] === 'review';
    const fromRelease = requested?.[2] === 'samples';
    const requestedBlock = requested?.[1] && stack[Number(requested[1]) - 1];
    const staleTarget = reuse ? (!studio.dataset.sectionLibrary || pageVisibility?.value === 'members'
        || !canvasTemplate?.content.querySelector('[data-block-selection]')?.content.querySelector('[data-select-saved]')
        || stack.length >= blockLimit || (reuse[3] === '0'
            ? form.dataset.pageId !== '0' || stack.length !== 0
            : form.dataset.pageId === '0' || reuse[3] !== form.elements.namedItem('access_revision')?.value))
        : requested?.[2] && (requested[3] !== form.elements.namedItem('access_revision')?.value
        || !requestedBlock || (fromPreview && requestedBlock.draft_only)
        || ((match || requested[5]) && (requestedBlock.draft_only || !studio.dataset.sectionLibrary || pageVisibility?.value === 'members')));
    const launch = canPreview && requested && (!requested[4] || fromPreview)
        && (!requested[5] || requested[2] === 'link') && !staleTarget && !form.querySelector('[aria-invalid="true"]')
        && form.dataset.draftPaused !== 'true' && form.dataset.unsaved !== 'true';
    // The first native details toggle also sets the active block. Draw the
    // requested one open so it cannot race the lazy visual editor import.
    if (launch && requestedBlock) activeBlock = requestedBlock;
    sync(false);
    remember();
    draw();
    // Keep the server-rendered fallback until the editor is fully constructed.
    if (form.action.endsWith('/builder/pages')) mode.value = 'blocks';
    form.classList.add('is-using-stack');
    studio.hidden = false;
    contentLink?.setAttribute('href', canPreview ? '#design' : '#block-studio');
    if (/^#rescue-[0-9a-f]{32}$/.test(location.hash)) {
        const key = location.hash.slice(8);
        window.history.replaceState(window.history.state, '', location.pathname + location.search);
        // Both deferred scripts must have installed their ordinary save guards.
        document.addEventListener('DOMContentLoaded', async () => {
            try {
                const {receiveWriting} = await import('./builder-writing-rescue.js?v=1');
                await receiveWriting({form, key, recovery, read: () => stack,
                    focus: index => {
                        focusCard(index);
                        setStatus('Writing added to this tab. Review the changes or undo before saving.');
                    }});
            } catch {
                const notice = node('p', 'alert alert-warning',
                    'Could not compare tabs. Keep the original tab open and use Review changes there to copy your writing.');
                notice.tabIndex = -1;
                studio.before(notice);
                notice.focus();
            }
        }, {once:true});
    }
    if (launch) canvasButton.click();
    if (canPreview && staleTarget) {
        const message = studio.querySelector('[data-canvas-error]');
        message.textContent = reuse ? 'This page changed or can’t accept the saved section. Your draft is unchanged. '
            : match ? 'This search result is out of date. Search the latest saved text again. '
            : fromRelease ? 'The page changed after this release review. '
            : fromPreview ? 'The page changed after this preview. ' : 'The page changed after the link check. ';
        const review = form.querySelector('[data-preview-review]');
        if (reuse && studio.dataset.sectionLibrary) {
            const back = document.createElement('a');
            back.href = studio.dataset.sectionLibrary + '/' + reuse[1];
            back.textContent = 'Choose another page';
            message.append(back);
        } else if (match && studio.dataset.sectionLibrary) {
            const search = document.createElement('a');
            search.href = studio.dataset.sectionLibrary.replace(/\/sections$/, '') + '#builder-word-query';
            search.textContent = 'Back to search';
            message.append(search);
        } else if (!reuse && !match && review && !review.hidden) {
            const back = document.createElement('a');
            back.href = review.href + (fromPreview || fromRelease ? '' : '#saved-link-checks');
            back.textContent = fromPreview || fromRelease ? 'Review the latest saved website' : 'Review the latest saved links';
            message.append(back);
        }
        message.hidden = false;
        message.tabIndex = -1;
        message.focus();
    }
    document.querySelector('[data-builder-stack-fallback]')?.setAttribute('hidden', '');
})();

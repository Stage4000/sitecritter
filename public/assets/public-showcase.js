(() => {
    'use strict';

    function pricing() {
        const tools = document.querySelector('[data-price-tools]');
        if (!tools) return;
        const types = tools.querySelector('.home-plan-intent');
        const storage = tools.querySelector('[data-min-storage]');
        const empty = document.querySelector('[data-plan-empty]');
        const mail = tools.querySelector('[data-mail-offer]');
        const count = tools.querySelector('[data-inbox-count]');
        const field = tools.querySelector('[data-inbox-field]');
        const status = tools.querySelector('[role=status]');
        const cards = Array.from(document.querySelectorAll('[data-host-cents]'));
        const usd = new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD'});
        const money = cents => usd.format(cents / 100);

        function compare() {
            const offer = mail?.selectedOptions[0];
            const rate = Number(offer?.dataset.cents || 0);
            const limit = Number(offer?.dataset.limit || 0);
            let quantity = 1;
            let valid = true;
            if (count) {
                field.hidden = !limit;
                count.disabled = !limit;
                count.max = String(limit);
                if (limit) {
                    quantity = Number(count.value);
                    valid = /^[1-9][0-9]*$/.test(count.value) && count.validity.valid;
                }
                count.setAttribute('aria-invalid', String(!valid));
            }
            const extra = valid ? quantity * rate : 0;
            const intent = types?.querySelector(':checked')?.value ?? 'all';
            const minimum = Number(storage?.value ?? 0);
            let visible = 0;
            for (const card of cards) {
                const type = card.dataset.builder === '1' ? 'builder' : 'custom';
                card.hidden = (intent !== 'all' && intent !== type) || Number(card.dataset.capacity) < minimum;
                if (!card.hidden) visible++;
                const total = card.querySelector('.home-plan-total');
                total.hidden = !extra;
                total.textContent = extra
                    ? 'With email · ' + money(Number(card.dataset.hostCents) + extra) + ' / month'
                    : '';
            }
            const summary = [];
            empty.hidden = visible !== 0;
            if (types || storage) summary.push(visible
                ? 'Showing ' + visible + ' of ' + cards.length + ' website plans.'
                : 'No matching plans. Change the website type or storage.');
            if (!valid) summary.push('Enter a whole number from 1 to ' + limit + ' to see the estimate.');
            else if (extra) {
                const calculation = limit ? quantity + ' × ' + money(rate) + ' = ' : '';
                summary.push(calculation + money(extra) + ' a month for email. Order it separately after hosting is active.');
            }
            else if (mail && !summary.length) summary.push('Add email to estimate the combined cost.');
            const note = summary.join(' ');
            if (status.textContent !== note) status.textContent = note;
        }
        tools.addEventListener('change', compare);
        empty.querySelector('[data-clear-fit]').addEventListener('click', () => {
            const all = types?.querySelector('[value="all"]');
            if (all) all.checked = true;
            if (storage) storage.value = '0';
            compare();
            (all || storage)?.focus();
        });
        count?.addEventListener('input', compare);
        window.addEventListener('pageshow', compare);
        document.querySelector('[data-see-builder]')?.addEventListener('click', () => {
            const builder = types?.querySelector('[value="builder"]');
            if (builder) builder.checked = true;
            if (storage) storage.value = '0';
            compare();
        });
        compare();
        tools.hidden = false;
    }

    function sample() {
        const studio = document.querySelector('#builder-sample');
        if (!studio) return;
        const screen = studio.querySelector('.sample-screen');
        const heading = studio.querySelector('[data-sample-heading]');
        const brand = studio.querySelector('[data-sample-brand]');
        const caption = studio.querySelector('[data-sample-caption]');
        const place = studio.querySelector('[data-sample-place]');
        const photo = screen.querySelector('img');
        const siteName = studio.querySelector('#sample-name');
        const title = studio.querySelector('#sample-title');
        const facts = studio.querySelector('[data-show-facts]');
        const status = studio.querySelector('[data-sample-status]');
        const scenes = {
            stay: {brand: brand.textContent, caption: caption.textContent, heading: heading.textContent, place: place.textContent, layout: 'cover'},
            table: {brand: 'Fig & Olive', caption: 'Dinner & drinks', heading: 'A table for friends.', place: 'Portland, OR', layout: 'split'},
            studio: {brand: 'Form Studio', caption: 'Interior design', heading: 'Room to think.', place: 'Brooklyn, NY', layout: 'split'},
        };
        const drafts = new Map();
        function currentScene() {
            const value = studio.querySelector('[name=example]:checked')?.value;
            return value === 'table' || value === 'studio' ? value : 'stay';
        }
        function preview(key, draft) {
            brand.textContent = draft.brand.trim() || scenes[key].brand;
            heading.textContent = draft.heading.trim() || scenes[key].heading;
            screen.dataset.layout = draft.layout;
            for (const row of screen.querySelectorAll('[data-facts]')) {
                row.hidden = !draft.facts || row.dataset.facts !== key;
            }
        }
        function draw() {
            const key = currentScene();
            const scene = scenes[key];
            const draft = drafts.get(key) || {...scene, facts: true};
            caption.textContent = scene.caption;
            place.textContent = scene.place;
            if (screen.dataset.scene !== key) {
                photo.src = '/assets/builder-demos/' + key + '-hero.webp';
                screen.dataset.scene = key;
            }
            siteName.placeholder = scene.brand;
            title.placeholder = scene.heading;
            siteName.value = draft.brand;
            title.value = draft.heading;
            facts.checked = draft.facts;
            for (const option of studio.querySelectorAll('[name=example-layout]')) {
                option.checked = option.value === draft.layout;
            }
            preview(key, draft);
        }
        function edit() {
            const key = currentScene();
            const draft = {
                brand: siteName.value,
                heading: title.value,
                layout: studio.querySelector('[name=example-layout]:checked').value,
                facts: facts.checked,
            };
            drafts.set(key, draft);
            preview(key, draft);
        }
        for (const radio of studio.querySelectorAll('[name=example]')) radio.addEventListener('change', () => {
            draw();
            status.textContent = brand.textContent + ' preview. ' + heading.textContent;
        });
        for (const radio of studio.querySelectorAll('[name=example-layout]')) radio.addEventListener('change', edit);
        facts.addEventListener('change', edit);
        siteName.addEventListener('input', edit);
        title.addEventListener('input', edit);
        studio.querySelector('[data-reset-sample]').addEventListener('click', () => {
            drafts.delete(currentScene());
            draw();
            status.textContent = brand.textContent + ' restored to its original design.';
        });
        draw();
        const devices = studio.querySelector('.sample-devices');
        const previewLink = studio.querySelector('a[href="#sample-preview"]');
        devices.hidden = false;
        studio.querySelector('.sample-tools').hidden = false;

        // Different container queries can remove either preview control from
        // the keyboard order. Recover only focus lost because the control is
        // actually hidden, not deliberate navigation or an ordinary blur.
        studio.addEventListener('focusout', event => {
            const previous = event.target;
            const fromDevice = devices.contains(previous);
            if ((!fromDevice && previous !== previewLink) || event.relatedTarget || previous.getClientRects().length) return;
            let newerFocus = false;
            const noteFocus = () => { newerFocus = true; };
            document.addEventListener('focusin', noteFocus);
            requestAnimationFrame(() => {
                document.removeEventListener('focusin', noteFocus);
                if (newerFocus || !document.hasFocus() || document.activeElement !== document.body || previous.getClientRects().length) return;
                const target = fromDevice ? screen : devices.querySelector(':checked');
                (target?.getClientRects().length ? target : screen).focus();
            });
        });
    }

    const titleOf = card => card.querySelector('strong').textContent;
    const typesOf = card => card.dataset.sections.split(' ');

    // The public shortlist and the starter chosen for signup are independent.
    // Restore only known catalog entries. Links, titles and artwork come from the page.
    function designShortlist(cards) {
        const key = 'sitecritter.design-shortlist';
        const catalog = new Map(cards.map(card => [card.dataset.startDesign, card]));
        const picks = new Set();
        let pageOnly = false;
        try {
            const stored = sessionStorage.getItem(key) || '';
            for (const id of stored.split(' ', cards.length)) {
                if (catalog.has(id)) picks.add(catalog.get(id));
            }
        } catch {
            pageOnly = true;
        }
        function toggle(card) {
            if (!picks.delete(card)) picks.add(card);
            if (pageOnly) return;
            try {
                // A full store must not bring back an older list after a removal.
                sessionStorage.removeItem(key);
                if (picks.size) sessionStorage.setItem(key, [...picks].map(item => item.dataset.startDesign).join(' '));
            } catch {
                pageOnly = true;
            }
        }
        return {picks, toggle, scope: () => pageOnly ? 'On this page' : 'In this tab'};
    }

    async function gallery() {
        const shelf = document.querySelector('#page-designs');
        const viewer = shelf?.querySelector('.gallery-viewer');
        if (!viewer?.showModal) return;
        const tools = await import('./design-comparison.js?v=section-alignment-20261230').catch(() => null);
        if (!tools) return;
        const {previewPane, comparison} = tools;
        const cards = [...shelf.querySelectorAll('[data-start-design]')];
        const toggle = shelf.querySelector('[data-gallery-toggle]');
        const filter = shelf.querySelector('.gallery-filter');
        const art = filter.querySelector('#design-artwork');
        const section = filter.querySelector('#design-section');
        const search = filter.querySelector('input');
        const clear = filter.querySelector('[data-gallery-clear]');
        const empty = shelf.querySelector('.gallery-empty');
        const results = shelf.querySelector('#design-results');
        const phone = viewer.querySelector('[data-gallery-phone]');
        const keep = viewer.querySelector('[data-gallery-keep]');
        const note = viewer.querySelector('[data-gallery-note]');
        const memory = document.querySelector('[data-design-memory]');
        const compare = shelf.querySelector('.gallery-comparison');
        const narrow = matchMedia('(max-width: 39.99rem)');
        const tablet = matchMedia('(max-width: 61.99rem)');
        const shortlist = designShortlist(cards);
        const {picks} = shortlist;
        const bar = shelf.querySelector('.gallery-shortlist');
        const review = bar.querySelector('[data-show-picks]');
        const resume = memory?.querySelector('a[href="#page-designs"]');
        const images = bar.querySelector('[data-pick-images]');
        const pair = bar.querySelector('[data-compare-picks]');
        const bookmark = viewer.querySelector('[data-gallery-pick]');
        const menus = [...compare.querySelectorAll('.compare-picker select')].map(select => ({
            select, options: [...select.options],
        }));
        const buttons = new Map(cards.map(card => [card, card.closest('article').querySelector('[data-gallery-pick]')]));
        let reviewing = false;
        let expanded = false;
        let previewCards;
        let selected;
        let opener;

        const normalize = value => value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase();
        const terms = cards.map(card => normalize([
            card.querySelector('.gallery-caption').textContent,
            card.querySelector('.gallery-description').textContent,
            card.dataset.terms,
            card.closest('article').querySelector('footer span').textContent,
        ].join(' ')));
        function matches() {
            const words = normalize(search.value).trim().split(/\s+/);
            return cards.filter((card, i) => (art.value === 'all' || card.dataset.art === art.value)
                && (!section.value || typesOf(card).includes(section.value))
                && words.every(word => terms[i].includes(word)));
        }

        function arrange(fromResize = false) {
            // Finish stepping through the original set even if a preview is unmarked.
            if (reviewing && viewer.open) return;
            const emptied = reviewing && !picks.size;
            if (emptied) reviewing = false;
            toggle.hidden = reviewing;
            filter.hidden = reviewing || !expanded;
            review.textContent = reviewing ? 'Back to list' : 'View shortlist';
            const featured = narrow.matches ? 1 : tablet.matches ? 2 : 3;
            const focused = document.activeElement.closest('.gallery-card')?.querySelector('[data-start-design]');
            // Keep an exact modal opener or the currently focused featured
            // design visible when the responsive shelf shrinks. Do not turn
            // a preview/compare action into another design's shortlist action.
            const retained = viewer.open || compare.open ? opener : fromResize === true ? focused : null;
            if (!reviewing && !expanded && cards.indexOf(retained) >= featured) {
                expand(true);
                return;
            }
            const visible = reviewing ? cards.filter(card => picks.has(card)) : expanded ? matches() : cards.slice(0, featured);
            cards.forEach(card => { card.closest('article').hidden = !visible.includes(card); });
            filter.querySelector('[role=status]').textContent = visible.length + ' of ' + cards.length + ' designs';
            results.dataset.count = String(visible.length);
            empty.hidden = visible.length > 0;
            clear.disabled = !search.value && !section.value && art.value === 'all';
            // The same card can be many screens away in the unfiltered grid.
            if (focused && emptied) {
                (expanded ? search : toggle).focus();
            } else if (focused && !visible.includes(focused)) {
                const next = visible.find(card => cards.indexOf(card) > cards.indexOf(focused)) || visible.at(-1);
                (buttons.get(next) || search).focus();
            }
        }
        function reset() {
            search.value = section.value = '';
            art.value = 'all';
            arrange();
        }
        function expand(all) {
            expanded = all;
            reviewing = false;
            toggle.setAttribute('aria-expanded', String(all));
            toggle.firstElementChild.hidden = all;
            toggle.children[1].hidden = !all;
            reset();
        }
        toggle.addEventListener('click', () => expand(!expanded));
        review.addEventListener('click', () => {
            reviewing = !reviewing;
            arrange();
            shelf.scrollIntoView({block: 'start'});
            review.scrollIntoView({block: 'nearest'});
        });
        document.querySelectorAll('a[href="#page-designs"]').forEach(link => {
            link.addEventListener('click', () => {
                if (link === resume && picks.size) {
                    reviewing = true;
                    arrange();
                } else expand(true);
            });
        });
        clear.addEventListener('click', () => {
            reset();
            search.focus();
        });
        search.addEventListener('input', arrange);
        section.addEventListener('change', arrange);
        art.addEventListener('change', arrange);
        narrow.addEventListener('change', () => arrange(true));
        tablet.addEventListener('change', () => arrange(true));

        function mark(button, card) {
            button.setAttribute('aria-pressed', String(picks.has(card)));
            button.title = picks.has(card) ? 'Remove from shortlist' : 'Add to shortlist';
        }

        function groupChoices() {
            const keys = new Set([...picks].map(card => card.dataset.startDesign));
            for (const {select, options} of menus) {
                if (!keys.size) {
                    select.replaceChildren(...options);
                    continue;
                }
                const saved = document.createElement('optgroup');
                const others = document.createElement('optgroup');
                saved.label = 'Your shortlist';
                others.label = 'Other designs';
                for (const option of options) (keys.has(option.value) ? saved : others).append(option);
                select.replaceChildren(saved);
                if (others.children.length) select.append(others);
            }
        }

        function updateShortlist() {
            bar.hidden = !picks.size;
            if (resume) {
                resume.toggleAttribute('data-resume-picks', picks.size > 0);
                resume.textContent = picks.size ? 'View shortlist' : 'Change design';
            }
            for (const [card, button] of buttons) mark(button, card);
            const firstTwo = [...picks].slice(0, 2);
            // Keep an unchanged thumbnail in place when the visitor adds another pick.
            while (images.children.length > firstTwo.length) images.lastElementChild.remove();
            firstTwo.forEach((card, index) => {
                const image = card.querySelector('img');
                const old = images.children[index];
                if (!old) images.append(image.cloneNode());
                else if (old.src !== image.src) old.src = image.src;
            });
            bar.querySelector('[data-pick-count]').textContent = picks.size + ' shortlisted';
            bar.querySelector('[data-pick-storage]').textContent = shortlist.scope();
            bar.querySelector('[data-pick-pair]').textContent = picks.size > 1
                ? firstTwo.map(titleOf).join(' + ') : 'Shortlist another design to compare.';
            pair.hidden = picks.size < 2;
            pair.setAttribute('aria-label', 'Compare picks · ' + firstTwo.map(titleOf).join(' and '));
        }

        function pick(card) {
            shortlist.toggle(card);
            updateShortlist();
            if (viewer.open) mark(bookmark, card);
            else arrange();
            shelf.querySelector('[data-pick-status]').textContent = titleOf(card)
                + (picks.has(card) ? ' added to shortlist. ' : ' removed from shortlist. ')
                + picks.size + ' shortlisted. ' + shortlist.scope() + '.';
        }
        for (const [card, button] of buttons) {
            button.hidden = false;
            button.addEventListener('click', () => pick(card));
        }
        bookmark.hidden = false;
        bookmark.addEventListener('click', () => pick(selected));
        updateShortlist();
        arrange();

        function seePlans() {
            if (compare.open) compare.close();
            if (viewer.open) viewer.close();
            document.querySelector('[data-see-builder]').click();
        }

        function choose(card, status) {
            try {
                sessionStorage.setItem(memory.dataset.designMemory, card.dataset.startDesign);
            } catch {
                status.textContent = 'Storage is off. Choose “' + titleOf(card) + '” in Builder after setup. ';
                const fallback = document.createElement('button');
                fallback.type = 'button';
                fallback.textContent = 'See plans';
                fallback.addEventListener('click', seePlans);
                status.append(fallback);
                fallback.focus();
                return;
            }
            memory.dispatchEvent(new Event('change'));
            seePlans();
        }

        const share = viewer.querySelector('[data-design-review-link]');
        share.hidden = false;
        const preview = previewPane(viewer, keep, () => {
            share.dataset.designReviewLink = new URL('/designs/' + selected.dataset.startDesign + '/review', location.origin).href;
            share.disabled = false;
            note.textContent = 'Keep this design in this tab for your first page.';
        });
        const records = new Map(cards.map(card => [card, {
            key: card.dataset.startDesign, href: card.href, title: titleOf(card), sections: typesOf(card), card,
        }]));
        const openPair = comparison(compare, [...records.values()], (design, status) => choose(design.card, status));
        pair.addEventListener('click', () => {
            opener = null;
            const [first] = picks;
            compareWith(first);
        });
        function compareWith(card) {
            groupChoices();
            const matching = matches();
            const pool = matching.includes(card) && matching.length > 1 ? matching : cards;
            const other = [...picks].find(item => item !== card) || pool[(pool.indexOf(card) + 1) % pool.length];
            openPair(records.get(card), records.get(other));
        }

        function show(card) {
            selected = card;
            mark(bookmark, card);
            bookmark.setAttribute('aria-label', 'Shortlist ' + titleOf(card));
            const designs = previewCards;
            viewer.querySelector('[data-gallery-label]').textContent = card.querySelector('small').textContent + ' · ';
            viewer.querySelector('[data-gallery-position]').textContent = (designs.indexOf(card) + 1) + ' of ' + designs.length;
            viewer.querySelector('h3').textContent = titleOf(card);
            viewer.querySelectorAll('[data-gallery-step]').forEach(button => { button.disabled = designs.length < 2; });
            note.textContent = '';
            share.disabled = true;
            share.dataset.designReviewLink = '';
            preview.load(records.get(card));
        }

        for (const card of cards) {
            const button = card.closest('article').querySelector('[data-gallery-compare]');
            button.hidden = cards.length < 2;
            button.addEventListener('click', () => {
                opener = card;
                compareWith(card);
            });
            card.setAttribute('aria-haspopup', 'dialog');
            card.querySelector('[data-gallery-action]').textContent = 'Preview';
            card.addEventListener('click', event => {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button) return;
                event.preventDefault();
                opener = card;
                previewCards = reviewing ? cards.filter(item => picks.has(item)) : matches();
                viewer.showModal();
                viewer.scrollTop = 0;
                show(card);
            });
        }
        const compareButton = viewer.querySelector('[data-compare-open]');
        compareButton.hidden = cards.length < 2;
        compareButton.addEventListener('click', () => compareWith(selected));
        viewer.querySelectorAll('[data-gallery-step]').forEach(button => {
            button.addEventListener('click', () => {
                const designs = previewCards;
                const next = designs.indexOf(selected) + Number(button.dataset.galleryStep);
                show(designs[(next + designs.length) % designs.length]);
            });
        });
        phone.addEventListener('click', () => {
            phone.setAttribute('aria-pressed', String(phone.getAttribute('aria-pressed') !== 'true'));
        });
        viewer.querySelector('[data-gallery-close]').addEventListener('click', () => viewer.close());
        viewer.addEventListener('close', () => {
            if (viewer.open) return;
            preview.clear();
            if (reviewing) arrange();
        });
        keep.addEventListener('click', () => choose(selected, note));
    }

    pricing();
    sample();
    gallery();
})();

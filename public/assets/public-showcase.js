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
        studio.querySelector('.sample-devices').hidden = false;
        studio.querySelector('.sample-tools').hidden = false;
    }

    // The single preview and both comparison panes use exactly the same
    // read-only document checks. Each pane owns its request and timeout.
    function previewPane(host, action, onReady) {
        const slot = host.querySelector('[data-gallery-frame]');
        const notice = host.querySelector('.gallery-notice');
        const status = notice.querySelector('[role=status]');
        const dialog = host.closest('dialog');
        let timeout;
        let card;

        function clear() {
            clearTimeout(timeout);
            slot.replaceChildren();
            action.disabled = true;
        }

        function load(next) {
            clear();
            card = next;
            const title = titleOf(card);
            const frame = document.createElement('iframe');
            frame.setAttribute('sandbox', 'allow-same-origin');
            frame.referrerPolicy = 'no-referrer';
            frame.title = title + ' · Sample page';
            frame.hidden = true;
            notice.hidden = false;
            status.textContent = 'Loading preview…';
            const retry = notice.querySelector('button');
            retry.hidden = true;
            function unavailable() {
                if (!slot.contains(frame)) return;
                clear();
                retry.hidden = false;
                status.textContent = 'Preview unavailable. Try again or choose another design.';
            }
            frame.addEventListener('load', () => {
                if (!slot.contains(frame)) return;
                const doc = frame.contentDocument;
                if (!doc || doc.URL !== next.href || doc.querySelector('.brand')?.textContent !== title ||
                    doc.querySelectorAll('main [data-builder-block]').length !== typesOf(next).length ||
                    doc.querySelector('script, form, iframe, object, embed') ||
                    [...doc.images].some(image => image.complete && !image.naturalWidth)) {
                    unavailable();
                    return;
                }
                clearTimeout(timeout);
                doc.querySelector('.preview-banner')?.remove();
                doc.querySelectorAll('a:not([href^="#"])').forEach(link => link.removeAttribute('href'));
                doc.querySelectorAll('input, textarea, select, button').forEach(control => { control.disabled = true; });
                doc.addEventListener('keydown', event => {
                    if (event.key === 'Escape' && dialog.open) {
                        event.preventDefault();
                        dialog.close();
                    }
                });
                notice.hidden = true;
                frame.hidden = false;
                action.disabled = false;
                onReady(next);
            });
            timeout = setTimeout(unavailable, 15000);
            frame.src = card.href;
            slot.append(frame);
        }

        notice.querySelector('button').addEventListener('click', () => {
            (host.querySelector('select') || dialog.querySelector('[data-gallery-close]')).focus();
            load(card);
        });
        return {load, clear, current: () => card};
    }

    const titleOf = card => card.querySelector('strong').textContent;
    const typesOf = card => card.dataset.sections.split(' ');

    function comparison(dialog, cards, choose) {
        const close = dialog.querySelector('[data-compare-close]');
        const sizes = dialog.querySelectorAll('[data-compare-size]');
        const note = dialog.querySelector('[data-compare-note]');
        const jump = dialog.querySelector('[data-compare-jump]');
        const switches = dialog.querySelectorAll('[data-compare-switch]');
        const narrow = matchMedia('(max-width: 47.99rem)');
        const entries = new Map(cards.map(card => [card.dataset.startDesign, card]));
        let size = 'fit';
        let active = 0;

        const panes = Array.from(dialog.querySelectorAll('[data-compare-side]'), (host, index) => {
            const select = host.querySelector('select');
            const keep = host.querySelector('[data-compare-keep]');
            const slot = host.querySelector('[data-gallery-frame]');
            const preview = previewPane(host, keep, refresh);
            const card = preview.current;
            select.addEventListener('change', () => {
                const next = entries.get(select.value);
                if (!next || next === panes[1 - index].card()) {
                    select.value = card().dataset.startDesign;
                    return;
                }
                preview.load(next);
                refresh();
            });
            keep.addEventListener('click', () => {
                if (!keep.disabled && entries.get(select.value) === card()) choose(card(), note);
            });
            switches[index].addEventListener('click', () => {
                active = index;
                arrange();
            });
            return {host, select, keep, slot, card, preview};
        });

        function refresh() {
            note.textContent = 'Keep a design in this tab to use it in Builder after signup.';
            for (const [index, pane] of panes.entries()) {
                const name = titleOf(pane.card());
                switches[index].querySelector('span').textContent = name;
                pane.keep.setAttribute('aria-label', 'Keep & see plans · ' + name);
                for (const option of pane.select.options) {
                    option.disabled = option.value === panes[1 - index].select.value;
                }
            }
            jump.disabled = panes.some(pane => pane.keep.disabled);
            for (const option of jump.options) {
                const shared = !option.value || panes.every(pane => typesOf(pane.card()).includes(option.value));
                option.hidden = option.disabled = !shared;
            }
            jump.value = '';
        }

        function arrange() {
            if (!dialog.open) return;
            for (const [index, {slot, host}] of panes.entries()) {
                // Keep both pages at the same measurable width so a jump also
                // reaches the right section in the inactive mobile preview.
                host.inert = narrow.matches && index !== active;
                switches[index].setAttribute('aria-pressed', String(index === active));
                const available = slot.clientWidth;
                if (!available) continue;
                // The page reflows at the requested device width. Only the
                // resulting view is scaled, so the two sides use the same scale.
                const width = narrow.matches || size === 'fit' ? Math.max(320, available) : Number(size);
                const scale = Math.min(available / width, 1);
                slot.style.setProperty('--compare-width', width + 'px');
                slot.style.setProperty('--compare-height', Math.floor(slot.clientHeight / scale) + 'px');
                slot.style.setProperty('--compare-scale', String(scale));
            }
        }

        const observer = new ResizeObserver(arrange);
        narrow.addEventListener('change', () => {
            const focused = panes.findIndex(({host}) => host.contains(document.activeElement));
            if (focused >= 0) active = focused;
            arrange();
        });

        function align(section) {
            const view = section.ownerDocument.defaultView;
            view.scrollTo({top: section.getBoundingClientRect().top + view.scrollY, behavior: 'instant'});
        }

        sizes.forEach(button => button.addEventListener('click', () => {
            // Keep a section aligned across device changes, without resetting
            // either pane if the visitor has scrolled away from that section.
            const anchored = panes.map(({slot}) => {
                const doc = slot.querySelector('iframe')?.contentDocument;
                return [...(doc?.querySelectorAll('main [data-builder-block]') ?? [])]
                    .find(section => Math.abs(section.getBoundingClientRect().top) < 1);
            });
            size = button.dataset.compareSize;
            sizes.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            arrange();
            anchored.filter(Boolean).forEach(align);
        }));

        jump.addEventListener('change', () => {
            const type = jump.value;
            jump.value = '';
            if (!type || jump.disabled) return;
            for (const pane of panes) {
                const index = typesOf(pane.card()).indexOf(type);
                const doc = pane.slot.querySelector('iframe')?.contentDocument;
                const section = doc?.querySelectorAll('main [data-builder-block]')[index];
                if (!section) continue;
                if (index) align(section);
                else doc.defaultView.scrollTo({top: 0, behavior: 'instant'});
            }
        });

        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            if (dialog.open) return;
            observer.disconnect();
            panes.forEach(pane => pane.preview.clear());
        });

        return (first, second) => {
            active = 0;
            dialog.showModal();
            dialog.scrollTop = 0;
            for (const [index, pane] of panes.entries()) {
                const card = index ? second : first;
                pane.select.value = card.dataset.startDesign;
                pane.preview.load(card);
                observer.observe(pane.slot);
            }
            refresh();
            arrange();
        };
    }

    function gallery() {
        const shelf = document.querySelector('#page-designs');
        const viewer = shelf?.querySelector('.gallery-viewer');
        if (!viewer?.showModal) return;
        const cards = [...shelf.querySelectorAll('[data-start-design]')];
        const toggle = shelf.querySelector('[data-gallery-toggle]');
        const filter = shelf.querySelector('.gallery-filter');
        const art = filter.querySelector('#design-artwork');
        const section = filter.querySelector('#design-section');
        const search = filter.querySelector('input');
        const clear = filter.querySelector('[data-gallery-clear]');
        const empty = shelf.querySelector('.gallery-empty');
        const phone = viewer.querySelector('[data-gallery-phone]');
        const keep = viewer.querySelector('[data-gallery-keep]');
        const note = viewer.querySelector('[data-gallery-note]');
        const memory = document.querySelector('[data-design-memory]');
        const compare = shelf.querySelector('.gallery-comparison');
        const narrow = matchMedia('(max-width: 39.99rem)');
        const tablet = matchMedia('(max-width: 61.99rem)');
        let selected;
        let opener;

        const normalize = value => value.normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase();
        const terms = cards.map(card => normalize([
            card.querySelector('.gallery-caption').textContent,
            card.querySelector('.gallery-description').textContent,
            card.closest('article').querySelector('footer span').textContent,
        ].join(' ')));
        function matches() {
            const words = normalize(search.value).trim().split(/\s+/);
            return cards.filter((card, i) => (art.value === 'all' || card.dataset.art === art.value)
                && (!section.value || typesOf(card).includes(section.value))
                && words.every(word => terms[i].includes(word)));
        }

        function arrange() {
            const featured = narrow.matches ? 1 : tablet.matches ? 2 : 3;
            // A resize must not hide the button or link receiving focus on close.
            if (filter.hidden && (viewer.open || compare.open) && cards.indexOf(opener) >= featured) {
                expand(true);
                return;
            }
            const visible = filter.hidden ? cards.slice(0, featured) : matches();
            cards.forEach(card => { card.closest('article').hidden = !visible.includes(card); });
            filter.querySelector('[role=status]').textContent = visible.length + ' of ' + cards.length + ' designs';
            empty.hidden = visible.length > 0;
            clear.disabled = !search.value && !section.value && art.value === 'all';
        }
        function reset() {
            search.value = section.value = '';
            art.value = 'all';
            arrange();
        }
        function expand(all) {
            filter.hidden = !all;
            toggle.setAttribute('aria-expanded', String(all));
            toggle.firstElementChild.hidden = all;
            toggle.children[1].hidden = !all;
            reset();
        }
        toggle.addEventListener('click', () => expand(filter.hidden));
        document.querySelectorAll('a[href="#page-designs"]').forEach(link => {
            link.addEventListener('click', () => expand(true));
        });
        clear.addEventListener('click', () => {
            reset();
            search.focus();
        });
        search.addEventListener('input', arrange);
        section.addEventListener('change', arrange);
        art.addEventListener('change', arrange);
        narrow.addEventListener('change', arrange);
        tablet.addEventListener('change', arrange);
        toggle.hidden = false;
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

        const preview = previewPane(viewer, keep, () => {
            note.textContent = 'Keep this design in this tab for your first page.';
        });
        const openPair = comparison(compare, cards, choose);
        function compareWith(card) {
            const results = matches();
            const pool = results.length > 1 ? results : cards;
            openPair(card, pool[(pool.indexOf(card) + 1) % pool.length]);
        }

        function show(card) {
            selected = card;
            const designs = matches();
            viewer.querySelector('[data-gallery-label]').textContent = card.querySelector('small').textContent + ' · ';
            viewer.querySelector('[data-gallery-position]').textContent = (designs.indexOf(card) + 1) + ' of ' + designs.length;
            viewer.querySelector('h3').textContent = titleOf(card);
            viewer.querySelectorAll('[data-gallery-step]').forEach(button => { button.disabled = designs.length < 2; });
            note.textContent = '';
            preview.load(card);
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
                const designs = matches();
                const next = designs.indexOf(selected) + Number(button.dataset.galleryStep);
                show(designs[(next + designs.length) % designs.length]);
            });
        });
        phone.addEventListener('click', () => {
            phone.setAttribute('aria-pressed', String(phone.getAttribute('aria-pressed') !== 'true'));
        });
        viewer.querySelector('[data-gallery-close]').addEventListener('click', () => viewer.close());
        viewer.addEventListener('close', () => {
            if (!viewer.open) preview.clear();
        });
        keep.addEventListener('click', () => choose(selected, note));
    }

    pricing();
    sample();
    gallery();
})();

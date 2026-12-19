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

    function gallery() {
        const shelf = document.querySelector('#page-designs');
        const viewer = shelf?.querySelector('dialog');
        if (!viewer?.showModal) return;
        const cards = [...shelf.querySelectorAll('[data-start-design]')];
        const toggle = shelf.querySelector('[data-gallery-toggle]');
        const filter = shelf.querySelector('.gallery-filter');
        const art = filter.querySelector('select');
        const slot = viewer.querySelector('[data-gallery-frame]');
        const notice = viewer.querySelector('.gallery-notice');
        const phone = viewer.querySelector('[data-gallery-phone]');
        const keep = viewer.querySelector('[data-gallery-keep]');
        const note = viewer.querySelector('[data-gallery-note]');
        const memory = document.querySelector('[data-design-memory]');
        const narrow = matchMedia('(max-width: 39.99rem)');
        const tablet = matchMedia('(max-width: 61.99rem)');
        let selected;
        let timeout;
        let withoutStorage = false;

        const matches = () => cards.filter(card => art.value === 'all' || card.dataset.art === art.value);
        function arrange() {
            const featured = narrow.matches ? 1 : tablet.matches ? 2 : 3;
            const visible = filter.hidden ? cards.slice(0, featured) : matches();
            cards.forEach(card => { card.hidden = !visible.includes(card); });
            filter.querySelector('[role=status]').textContent = visible.length + ' of ' + cards.length + ' designs';
        }
        function expand(all) {
            filter.hidden = !all;
            toggle.setAttribute('aria-expanded', String(all));
            toggle.firstElementChild.hidden = all;
            toggle.children[1].hidden = !all;
            art.value = 'all';
            arrange();
        }
        toggle.addEventListener('click', () => expand(filter.hidden));
        document.querySelectorAll('a[href="#page-designs"]').forEach(link => {
            link.addEventListener('click', () => expand(true));
        });
        art.addEventListener('change', arrange);
        narrow.addEventListener('change', arrange);
        tablet.addEventListener('change', arrange);
        toggle.hidden = false;
        arrange();

        function removeFrame() {
            clearTimeout(timeout);
            slot.replaceChildren();
        }

        function show(card) {
            removeFrame();
            selected = card;
            const title = card.querySelector('strong').textContent;
            const designs = matches();
            viewer.querySelector('[data-gallery-label]').textContent = card.querySelector('small').textContent + ' · ';
            viewer.querySelector('[data-gallery-position]').textContent = (designs.indexOf(card) + 1) + ' of ' + designs.length;
            viewer.querySelector('h3').textContent = title;
            keep.disabled = true;
            notice.hidden = true;
            note.textContent = 'Loading preview…';
            const frame = document.createElement('iframe');
            frame.setAttribute('sandbox', 'allow-same-origin');
            frame.referrerPolicy = 'no-referrer';
            frame.title = title + ' · Sample page';
            frame.hidden = true;

            function unavailable() {
                if (!slot.contains(frame)) return;
                removeFrame();
                keep.disabled = true;
                note.textContent = '';
                notice.hidden = false;
                notice.querySelector('[role=status]').textContent = 'Preview unavailable. Try again or choose another design.';
            }
            frame.addEventListener('load', () => {
                if (!slot.contains(frame)) return;
                const doc = frame.contentDocument;
                if (!doc || doc.URL !== card.href || doc.querySelector('.brand')?.textContent !== title ||
                    !doc.querySelector('main [data-builder-block]') || doc.querySelector('script, form') ||
                    [...doc.images].some(image => image.complete && !image.naturalWidth)) {
                    unavailable();
                    return;
                }
                clearTimeout(timeout);
                // The dialog already labels the sample. Keep the banner in the standalone preview.
                doc.querySelector('.preview-banner')?.remove();
                doc.querySelectorAll('a:not([href^="#"])').forEach(link => link.removeAttribute('href'));
                doc.querySelectorAll('input, textarea, select, button').forEach(control => { control.disabled = true; });
                doc.addEventListener('keydown', event => {
                    if (event.key === 'Escape' && viewer.open) viewer.close();
                });
                frame.hidden = false;
                keep.disabled = false;
                note.textContent = withoutStorage
                    ? 'Storage is off. Choose “' + title + '” in Builder after setup.'
                    : 'Keep this design in this tab for your first page.';
            });
            timeout = setTimeout(unavailable, 15000);
            frame.src = card.href;
            slot.append(frame);
        }

        for (const card of cards) {
            card.setAttribute('aria-haspopup', 'dialog');
            card.querySelector('[data-gallery-action]').textContent = 'Preview';
            card.addEventListener('click', event => {
                if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button) return;
                event.preventDefault();
                viewer.showModal();
                viewer.scrollTop = 0;
                show(card);
            });
        }
        viewer.querySelectorAll('[data-gallery-step]').forEach(button => {
            button.addEventListener('click', () => {
                const designs = matches();
                const next = designs.indexOf(selected) + Number(button.dataset.galleryStep);
                show(designs[(next + designs.length) % designs.length]);
            });
        });
        viewer.querySelector('[data-gallery-retry]').addEventListener('click', () => {
            viewer.querySelector('[data-gallery-close]').focus();
            show(selected);
        });
        phone.addEventListener('click', () => {
            phone.setAttribute('aria-pressed', String(phone.getAttribute('aria-pressed') !== 'true'));
        });
        viewer.querySelector('[data-gallery-close]').addEventListener('click', () => viewer.close());
        viewer.addEventListener('close', () => {
            // A queued close event may arrive after the visitor has opened another design.
            if (!viewer.open) removeFrame();
        });
        keep.addEventListener('click', () => {
            if (!withoutStorage) {
                try {
                    sessionStorage.setItem(memory.dataset.designMemory, selected.dataset.startDesign);
                } catch {
                    withoutStorage = true;
                    keep.textContent = 'See plans';
                    note.textContent = 'Storage is off. Choose “' + selected.querySelector('strong').textContent + '” in Builder after setup.';
                    return;
                }
                memory.dispatchEvent(new Event('change'));
            }
            viewer.close();
            document.querySelector('[data-see-builder]').click();
        });
    }

    pricing();
    sample();
    gallery();
})();

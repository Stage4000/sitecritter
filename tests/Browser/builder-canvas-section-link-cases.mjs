import assert from 'node:assert/strict';

export function registerSectionLinkCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const hero = {
        type: 'hero', heading: 'A weekend at Pine Lodge', subheading: 'The lake district',
        body: 'Two nights among the pines, with a table by the water.',
        image_url: '/assets/builder-demos/stay-hero.webp', image_alt: 'Wooden lakeside cabin in the forest',
        button: {label: 'Explore the lodge', url: '/contact'},
        style: {layout: 'hero-retreat-picture-poster', tone: 'light', spacing: 'normal'},
    };
    const gallery = {
        type: 'gallery', heading: 'Life at the lodge', style: {layout: 'section-gallery-chapter-break-essay'},
        items: ['stay-hero', 'table-hero', 'stay-detail', 'table-detail'].map(name => '/assets/builder-demos/' + name + '.webp'),
    };
    const prices = {type: 'pricing', heading: 'Rooms & rates', plans: [
        {heading: 'Forest suite', price: '$150', button: {label: 'Check dates', url: '#contact'}},
        {heading: 'Cedar cottage', price: '$230', button: {label: 'View photos', url: '/contact'}},
    ]};
    const cards = {type: 'cards', heading: 'Around the lake', items: [
        {heading: 'Mountain trail', body: 'A full day on foot.', button: {label: 'Details', url: '/contact'}},
        {heading: 'Rowing boats', body: 'On the east shore.', button: {label: 'Look inside', url: '/contact'}},
    ]};
    const form = {type: 'form', heading: 'Ask about your stay', enabled: true, submit_label: 'Send',
        success_message: 'Your note is on its way.'};
    const text = {type: 'content', heading: 'Plan your stay', body: 'Our boat departs at noon.'};
    const action = {type: 'cta', heading: 'Join us for dinner', button: {label: 'See the menu', url: '#contact'}};
    const pageBlocks = [hero, gallery, cards, prices, text, action, form];

    async function setup(t, {width = 1440, blocks = pageBlocks, serve, second, writes = []} = {}) {
        const call = fixture(t);
        const before = await call({path});
        for (const [id, content] of [[1, blocks], [2, second]]) {
            if (!content) continue;
            const page = before.pages.find(p => Number(p.id) === id);
            const result = await call({path: base + '/pages/' + id, method: 'POST', form: {
                _csrf: 'authoring-release-token', title: id === 1 ? 'Pine Lodge' : 'Contact',
                slug: id === 1 ? '/' : '/contact', is_homepage: id === 1 ? '1' : '0',
                access_revision: String(page.current_revision_id), content_mode: 'blocks',
                block_stack_json: JSON.stringify(content),
            }});
            assert.equal(result.status, 302, result.body.slice(0, 180));
        }
        const {context, requests, unexpected} = await mount(t, serve ? serve(call) : call,
            {width, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const select = i => editor.locator('#visual-section').selectOption(String(i));
        const open = () => editor.locator('[data-edit-link]:visible').press('Enter');
        const panel = page.getByRole('dialog', {name: 'Button destination'});
        const press = name => panel.getByRole('button', {name, exact: true}).press('Enter');
        const loaded = () => panel.locator('[data-section-viewport][aria-busy=false] iframe').waitFor({state: 'attached'});
        const section = async () => {
            await open();
            if (!await panel.locator('[data-link-kind=section][aria-pressed=true]').count()) await press('Section');
            await loaded();
        };
        const rows = panel.locator('[data-section-results] label');
        const frame = panel.frameLocator('[data-section-viewport] iframe');
        const search = panel.getByRole('searchbox', {name: 'Find a section'});
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const manager = page.getByRole('dialog', {name: 'Section link'});
        const manage = () => editor.locator('[data-address-open]').press('Enter');
        const apply = async () => {
            await press('Apply link');
            await panel.waitFor({state: 'detached'});
            await ready();
        };
        const undo = async () => { await editor.locator('[data-canvas-undo]').press('Enter'); await ready(); };
        await page.goto(origin + path + '#design');
        await ready();
        return {page, call, editor, panel, open, press, loaded, section, rows, frame, search,
            stack, apply, ready, select, manager, manage, undo};
    }
    test('Section links use actual visible blocks and keyboard selection with a single Undo', async t => {
        const {page, editor, panel, section, search, frame, rows, press, apply, undo, stack} = await setup(t, {
            blocks: [hero, {...text, draft_only: true}, {type: 'content'}, gallery, {...form, enabled: false}],
        });
        const initial = await stack();
        await section();
        assert.equal(await rows.count(), 1);
        assert.equal(await frame.locator('form,script,a[href]').count(), 0);
        assert.equal(await frame.locator('[data-link-option]').count(), 1);
        await search.fill('lodge');
        await search.press('ArrowDown');
        await page.keyboard.press('Space');
        assert.equal(await frame.locator('[data-link-target]').getAttribute('data-canvas-block'), '3');
        await page.keyboard.press('Control+s');
        await press('Web');
        await press('Section');
        assert.equal(await rows.locator(':checked').inputValue(), '#section-life-at-the-lodge');
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), initial);
        await section();
        await rows.first().click();
        await apply();
        const proposed = await stack();
        assert.equal(proposed[0].button.url, '#section-life-at-the-lodge');
        assert.equal(proposed[3].anchor, 'section-life-at-the-lodge');
        assert.match(await editor.locator('[data-link-summary]').textContent(), /Life at the lodge/);
        await undo();
        assert.deepEqual(await stack(), initial);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), proposed);
    });

    test('Section links use the selected card and package and follow a rename without altering other destinations', async t => {
        const {editor, section, rows, apply, stack, select, manager, manage, ready, undo} = await setup(t);
        for (const [i, type] of [[2, 'card'], [3, 'package']]) {
            await select(i);
            await editor.getByRole('button', {name: 'Next ' + type, exact: true}).click();
            await editor.getByText('Optional ' + type + ' link', {exact: true}).filter({visible: true}).click();
            await section();
            await rows.filter({hasText: 'Life at the lodge'}).click();
            await apply();
            assert.ok(await editor.locator('[data-edit-link]:visible').evaluate(el => el === document.activeElement));
        }
        const previous = await stack();
        await select(1);
        await manage();
        assert.ok(await manager.locator('[data-address-remove]').isHidden());
        assert.match(await manager.getByRole('status').innerText(), /2 buttons/);
        const name = manager.locator('[data-address-name]');
        await name.fill('lake-photos');
        await name.press('Enter');
        await ready();
        const blocks = await stack();
        assert.equal(blocks[1].anchor, 'section-lake-photos');
        assert.deepEqual(blocks[2].items.map(row => row.button.url), ['/contact', '#section-lake-photos']);
        assert.deepEqual(blocks[3].plans.map(row => row.button.url), ['#contact', '#section-lake-photos']);
        await undo();
        assert.deepEqual(await stack(), previous);
    });

    test('Section links reveal the exact source button and keep same-page paths in a single rename', async t => {
        const source = (entry, url) => ({...entry, button: {...entry.button, url}});
        const address = '#section-tour';
        const {page, editor, select, ready, stack, manager, manage, undo} = await setup(t, {blocks: [
            source(hero, '/' + address), {...gallery, anchor: 'section-tour'},
            {...cards, items: [source(cards.items[0], '/other/' + address), source(cards.items[1], address)]},
            {...prices, plans: [source(prices.plans[0], 'https://example.org/' + address), source(prices.plans[1], address)]},
            source(action, '/?from=menu' + address),
        ]});
        const initial = await stack();
        const sources = manager.locator('[data-address-sources]');
        for (const [width, caption, index, entry] of [
            [390, 'Look inside', '2', '1'], [768, 'View photos', '3', '1'], [1440, 'Explore the lodge', '0', '0'],
        ]) {
            await page.setViewportSize({width, height: 850});
            await select(1);
            await manage();
            await sources.locator('summary').press('Enter');
            assert.equal(await sources.getByRole('button').count(), 3);
            assert.equal(await sources.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true);
            await sources.getByRole('button', {name: new RegExp(caption)}).press('Enter');
            await manager.waitFor({state: 'detached'});
            assert.equal(await editor.locator('#visual-section').inputValue(), index);
            const focused = editor.locator('[data-edit-link]:focus');
            await focused.waitFor();
            assert.equal(await focused.evaluate(el => el.closest('.studio-destination').querySelector('select').dataset.linkEntry ?? '0'), entry);
            if (entry === '1') {
                const preview = editor.frameLocator('[data-canvas-preview] iframe:visible');
                const button = preview.locator('[data-canvas-item]').getByText(caption, {exact: true});
                assert.ok(await button.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    return box.top >= 0 && box.bottom <= innerHeight;
                }), caption + ' should be visible in the canvas');
            }
            assert.deepEqual(await stack(), initial);
            assert.equal(await editor.locator('[data-canvas-undo]').isDisabled(), true);
        }
        await select(1);
        await manage();
        const name = manager.locator('[data-address-name]');
        await name.fill('lake-walk');
        assert.ok(await sources.isHidden());
        await name.press('Enter');
        await ready();
        const changed = await stack();
        assert.equal(changed[0].button.url, '/#section-lake-walk');
        assert.deepEqual(changed[2].items.map(item => item.button.url), ['/other/#section-tour', '#section-lake-walk']);
        assert.deepEqual(changed[3].plans.map(plan => plan.button.url), ['https://example.org/#section-tour', '#section-lake-walk']);
        assert.equal(changed[4].button.url, '/?from=menu#section-tour');
        await undo();
        assert.deepEqual(await stack(), initial);
    });

    test('Section links retain the original destination across edits, duplication and reordering', async t => {
        const {editor, select, ready, stack, section, rows, apply, manager, manage} = await setup(t, {
            blocks: [hero, text, text, {...text, heading: 'Hours', anchor: 'section-hours'}],
        });
        await section();
        await rows.nth(1).click();
        await apply();
        assert.equal((await stack())[0].button.url, '#section-plan-your-stay-2');
        await select(2);
        await editor.locator('.studio-heading-field input').fill('Quiet hours');
        await editor.locator('[data-canvas-duplicate]').click();
        await ready();
        await editor.locator('[data-canvas-up]').click();
        await ready();
        const blocks = await stack();
        assert.equal(blocks[2].anchor, undefined);
        assert.equal(blocks[3].anchor, 'section-plan-your-stay-2');
        assert.equal(blocks[3].heading, 'Quiet hours');
        await manage();
        const name = manager.locator('[data-address-name]');
        for (const bad of ['hours', 'plan-your-stay-2', 'two--words', '#contact', '']) {
            await name.fill(bad);
            assert.ok(await manager.locator('[data-address-save]').isDisabled());
        }
        await name.fill('breakfast');
        await name.press('Enter');
        await ready();
        assert.equal((await stack())[2].anchor, 'section-breakfast');
        await manage();
        await manager.locator('[data-address-remove]').click();
        assert.ok(await manager.locator('[data-address-save]').isVisible());
        assert.deepEqual((await stack())[2].anchor, 'section-breakfast');
        await manager.locator('[data-address-save]').click();
        await ready();
        assert.deepEqual(await stack(), blocks);
    });

    async function checkedButton({page, call, editor, ready}, address, title) {
        const destination = new URL(address, publicOrigin);
        const focus = destination.hash + ':focus';
        await editor.locator('[data-canvas-save]').click();
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-website]').press('Enter');
        const preview = page.locator('dialog.website-preview[open]').frameLocator('.wpv-viewport iframe');
        await preview.getByRole('link', {name: 'Explore the lodge'}).press('Enter');
        await preview.locator(focus).waitFor();
        assert.equal(await preview.locator(focus).locator('h2').first().innerText(), title);
        assert.equal((await call({path: base})).selectedId, null);
        await page.goto(origin + base + '/releases');
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        await approval.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const button = page.getByRole('link', {name: 'Explore the lodge'});
        assert.equal(await button.getAttribute('href'), address);
        return async () => {
            await button.press('Enter');
            await page.waitForURL(destination.href);
            const target = page.locator(focus);
            assert.equal(await target.locator('h2').first().innerText(), title);
            assert.equal(await page.locator('[data-canvas-block], [data-link-option], [data-link-target]').count(), 0);
            return target;
        };
    }

    test('Section links reach their target in saved website preview and checked visitor output', async t => {
        const draft = await setup(t, {writes: [[path, 200], [base + '/releases', 200]]});
        await draft.section();
        await draft.frame.getByRole('heading', {name: 'Rooms & rates'}).click();
        await draft.apply();
        const follow = await checkedButton(draft, '#section-rooms-rates', 'Rooms & rates');
        await follow();
    });

    test('Section links to another saved page omit draft-only and empty blocks and reach the checked release', async t => {
        const draft = await setup(t, {
            width: 390,
            second: [
                gallery, {...text, anchor: 'section-arrival'}, prices, form,
                {...text, heading: 'Staff parking', anchor: 'section-staff', draft_only: true},
                {type: 'content', anchor: 'section-unfinished'},
                {type: 'faq', heading: 'Getting here', anchor: 'section-questions', entries: []},
            ],
            writes: [[path, 200], [base + '/releases', 200]],
        });
        const {open, panel, press, stack, undo} = draft;
        await open();
        const results = panel.locator('[data-link-results]');
        assert.equal(await results.getByText(/Staff parking/).count(), 0);
        assert.equal(await panel.locator('[value*="section-staff"]').count(), 0);
        assert.equal(await panel.locator('[value*="section-unfinished"], [value*="section-questions"]').count(), 0);
        await panel.getByRole('searchbox', {name: 'Find pages, sections or forms'}).fill('arrival');
        assert.equal(await results.getByRole('radio').count(), 1);
        await results.getByRole('radio').check();
        await press('Apply link');
        assert.equal((await stack())[0].button.url, '/contact/#section-arrival');
        assert.equal(await draft.editor.locator('[data-link-summary]').textContent(), 'On this site · Contact / Plan your stay');
        await undo();
        assert.equal((await stack())[0].button.url, '/contact');
        await draft.editor.locator('[data-canvas-redo]').press('Enter');
        await draft.ready();
        const follow = await checkedButton(draft, '/contact/#section-arrival', 'Plan your stay');
        // Narrow screens stack the gallery above the target. Hold its photos
        // until navigation finishes to catch jumps that keyboard focus alone misses.
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        await draft.page.route(publicOrigin + '/media/**', async route => {
            await hold;
            await route.fallback();
        });
        let target;
        const photos = draft.page.locator('.gallery-card img');
        try {
            target = await follow();
            assert.equal(await photos.count(), 4);
            assert.ok(await photos.evaluateAll(images => images.every(img => !img.complete)));
        } finally {
            release();
        }
        await photos.evaluateAll(images => Promise.all(images.map(img => img.decode())));
        const top = await target.evaluate(el => el.getBoundingClientRect().top);
        assert.ok(top >= 0 && top <= 24, 'The section moved to ' + top + 'px after the gallery loaded');
        assert.equal(await draft.page.locator('[id="section-staff"], [id="section-unfinished"], [id="section-questions"]').count(), 0);
    });

    test('Section links keep mobile browse, preview and address settings usable at enlarged text sizes', async t => {
        const {page, panel, editor, section, rows, frame, press, manage, manager, select, stack} = await setup(t, {width: 320});
        const original = await stack();
        await section();
        await rows.first().click();
        async function fits(dialog) {
            assert.deepEqual(await dialog.evaluate(el => [el, ...el.querySelectorAll(
                '.visual-link-body, footer, .visual-link-types, [data-section-results], [data-address-path]'
            )].filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1).map(n => n.className)), []);
            assert.ok(await dialog.locator('footer').evaluate(el => {
                const box = el.getBoundingClientRect();
                return box.top >= 0 && box.bottom <= innerHeight + 1;
            }));
        }
        for (const [width, height, size] of [[320, 568, 100], [320, 568, 200], [700, 320, 100],
            [768, 960, 200], [1200, 800, 100], [1440, 950, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => { document.documentElement.style.fontSize = z + '%'; }, size);
            await fits(panel);
            const toggle = panel.locator('[data-section-switch]');
            if (await toggle.isVisible()) await toggle.click();
            assert.ok(await frame.locator('[data-link-target]').isVisible());
            await fits(panel);
            if (await toggle.isVisible()) await toggle.click();
        }
        await press('Cancel');
        await select(1);
        await manage();
        for (const [width, height] of [[320, 568], [768, 960], [1200, 820]]) {
            await page.setViewportSize({width, height});
            await manager.locator('[data-address-name]').fill('b'.repeat(48));
            await fits(manager);
        }
        await manager.locator('[data-address-cancel]').press('Enter');
        assert.ok(await editor.isVisible());
        assert.deepEqual(await stack(), original);
    });

    test('Section links ignore a late preview and reject a stale page without overwriting the draft', async t => {
        let release;
        const held = new Promise(resolve => { release = resolve; });
        let attempts = 0;
        const {page, panel, open, press, stack, loaded, rows} = await setup(t, {
            serve: call => async input => {
                const response = await call(input);
                if (input.path === base + '/canvas' && input.form?.view === 'editor') {
                    const attempt = ++attempts;
                    if (attempt === 1) await held;
                    if (attempt === 2) return {...response, status: 503};
                }
                return response;
            },
        });
        const initial = await stack();
        try {
            await open();
            const pending = page.waitForRequest(r => r.url() === origin + base + '/canvas' && r.postData()?.includes('view=editor'));
            await press('Section');
            await pending;
            await press('Email');
            await press('Section');
            await panel.locator('[data-section-retry]').click();
            await loaded();
        } finally {
            release();
        }
        await rows.first().click();
        await page.locator('[name=access_revision]').evaluate(el => { el.value = '999'; });
        await press('Apply link');
        assert.match(await panel.locator('#visual-link-help').innerText(), /page changed/);
        assert.ok(await panel.locator('[data-link-apply]').isDisabled());
        await press('Cancel');
        assert.deepEqual(await stack(), initial);
    });

}

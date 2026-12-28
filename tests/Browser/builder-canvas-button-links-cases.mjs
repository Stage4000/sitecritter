import assert from 'node:assert/strict';

export function registerButtonReviewCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const heading = 'The quiet end of the lake';
    const sample = '/contact/';
    const hero = {
        type: 'hero', heading, subheading: 'Stay at Pine Lodge',
        body: 'Walk to the water from your own cottage. Stay for a weekend or the whole summer.',
        image_url: '/assets/builder-demos/stay-hero.webp', image_alt: 'A cabin in the woods',
        style: {layout: 'hero-retreat-picture-poster', tone: 'light', spacing: 'normal'},
        button: {label: 'Check dates', url: sample},
    };
    const text = {type: 'content', heading: 'Around the lake', body: 'The first boat leaves at noon.'};
    const cards = {type: 'cards', heading: 'Choose your adventure', items: [
        {heading: 'Mountain trail', body: 'A day on foot.', button: {label: 'Find out more', url: sample}},
        {heading: 'Rowing boats', body: 'Visit the east shore.', button: {label: 'Find out more', url: sample}},
    ]};
    const pricing = {type: 'pricing', heading: 'Rooms & rates', plans: [
        {heading: 'Cedar cottage', price: '$230', button: {label: 'Check dates', url: sample}},
        {heading: 'Garden room', price: '$145', button: {label: 'Check dates', url: '/visit/#section-arrival'}},
    ]};
    const form = {type: 'form', heading: 'Ask about your stay', enabled: true, submit_label: 'Send',
        success_message: 'Your note is on its way.'};
    const draft = {type: 'cta', heading: 'Next season', draft_only: true, button: {label: 'Join the list', url: sample}};
    const web = {type: 'cta', heading: 'Local attractions', button: {label: 'Explore', url: 'https://example.org/day-out'}};
    const arrival = {type: 'content', heading: 'Getting here', anchor: 'section-arrival', body: 'Take the north road.'};
    const all = [hero, draft, cards, text, pricing, web, form];
    const focused = locator => locator.evaluate(el => el === document.activeElement);

    async function start(t, {width = 1440, blocks = all, second = [arrival], touch = false, writes = []} = {}) {
        const call = fixture(t);
        const before = await call({path});
        for (const [id, content] of [[1, blocks], [2, second]]) {
            if (!content) continue;
            const result = await call({path: base + '/pages/' + id, method: 'POST', form: {
                _csrf: 'authoring-release-token', title: id === 1 ? 'Pine Lodge' : 'Plan your visit',
                slug: id === 1 ? '/' : '/visit', is_homepage: id === 1 ? '1' : '0',
                access_revision: String(before.pages.find(p => Number(p.id) === id).current_revision_id),
                content_mode: 'blocks', block_stack_json: JSON.stringify(content),
            }});
            assert.equal(result.status, 302, result.body.slice(0, 180));
        }
        const {context, requests, unexpected} = await mount(t, call,
            {width, js: true, touch, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(8500);
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await page.goto(origin + path + '#design');
        await ready();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const release = editor.locator('[data-release-panel]');
        const publish = () => editor.locator('[data-canvas-publish]').press('Enter');
        const trigger = release.locator('[data-release-links]');
        const panel = editor.locator('dialog.button-review[open]');
        const find = key => panel.locator('[data-links-' + key + ']');
        const items = find('list').locator('button');
        const frame = panel.frameLocator('[data-links-frame] iframe');
        const loaded = () => panel.locator('[data-links-frame][aria-busy=false] iframe').waitFor({state: 'attached'});
        const open = async () => { await publish(); await trigger.press('Enter'); await loaded(); };
        const choose = async value => { await find('destination').selectOption(value); await loaded(); };
        const canvases = () => requests.filter(r => r.path === base + '/canvas');
        return {page, call, editor, ready, stack, release, publish, trigger, panel, find, items, frame, loaded, open, choose, canvases};
    }


    test('Button review preserves independent card edits, applies one undoable batch and publishes only the checked links', async t => {
        const {page, call, editor, ready, stack, release, publish, trigger, panel, find, items, frame, loaded, choose} =
            await start(t, {writes: [[path, 200], [base + '/releases', 200]]});
        const title = 'Your lakeside retreat';
        await editor.locator('.studio-heading-field input').fill(title);
        await ready();
        const before = await stack();
        assert.equal(before[0].heading, title);
        await publish();
        assert.match(await trigger.textContent(), /4 of 6 to check/);
        await trigger.press('Enter');
        await loaded();
        assert.equal(await items.count(), 6);
        assert.equal(await frame.locator('script,form,a[href],iframe').count(), 0);
        assert.equal(await frame.locator('[data-link-option]').count(), 6);
        assert.equal(await find('list').getByText('Page not listed').count(), 4);
        assert.match(await items.nth(4).textContent(), /Saved section/);
        assert.match(await items.last().textContent(), /Web address/);
        assert.ok(await find('apply').isDisabled());
        await find('filter="check"').press('Enter');
        assert.equal(await items.count(), 4);
        await items.nth(1).press('Enter');
        assert.ok(await focused(find('destination')));
        assert.match(await find('source').textContent(), /Card 1 · Mountain trail/);
        const trail = 'Trails & maps';
        await find('text').fill(trail);
        await loaded();
        assert.equal(await items.count(), 4, 'editing the label does not resolve a missing page');
        assert.equal(await frame.locator('[data-link-current]').textContent(), trail);
        const address = '#section-around-the-lake';
        await choose(address);
        assert.equal(await frame.locator(address).count(), 1);
        assert.match(await find('description').textContent(), /Adds the section address/);
        assert.equal(await items.count(), 6);
        await items.nth(2).press('Enter');
        await find('text').fill('Reserve a boat');
        await loaded();
        await items.first().press('Enter');
        await find('text').fill('Plan your stay');
        await loaded();
        await choose('#contact');
        assert.equal(await find('same').textContent(), 'Also change 2 matching buttons');
        await find('same').press('Enter');
        await loaded();
        assert.equal(await find('apply').textContent(), 'Apply 4');
        await find('undo').press('Enter');
        await loaded();
        assert.equal(await find('apply').textContent(), 'Apply 3');
        assert.equal(await items.nth(2).locator('strong').textContent(), 'Reserve a boat');
        assert.equal(await items.nth(2).locator('bdi').textContent(), sample);
        await find('same').press('Enter');
        await loaded();
        await find('filter="changes"').press('Enter');
        assert.equal(await items.count(), 4);
        await find('target').press('Enter');
        assert.equal(await frame.locator('[data-link-current=section]').getAttribute('id'), 'contact');
        await find('locate').press('Enter');
        assert.equal(await frame.locator('[data-link-current=button]').textContent(), 'Plan your stay');
        assert.deepEqual(await stack(), before);

        const expected = structuredClone(before);
        expected[0].button.url = expected[2].items[1].button.url = expected[4].plans[0].button.url = '#contact';
        expected[0].button.label = 'Plan your stay';
        expected[2].items[0].button.label = trail;
        expected[2].items[1].button.label = 'Reserve a boat';
        expected[2].items[0].button.url = address;
        expected[3].anchor = address.slice(1);
        await find('apply').press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        await release.waitFor();
        assert.deepEqual(await stack(), expected);
        assert.ok(!await release.locator('[data-release-review]').isVisible());
        assert.match(await trigger.textContent(), /6 buttons on this page/);
        await release.locator('[data-release-close]').press('Enter');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), expected);

        await publish();
        await release.locator('[data-release-action]').press('Enter');
        await release.locator('[data-release-state][data-confirmed]').waitFor();
        await release.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const consent = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await consent.isChecked());
        await consent.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('main h1').textContent(), title);
        assert.equal(await page.locator('[data-link-current],[data-link-option],.button-review,[data-canvas-block]').count(), 0);
        assert.equal(await page.getByText('Next season').count(), 0);
        const links = page.locator('main a:is(.button,.builder-price-action)');
        assert.deepEqual(await links.allTextContents(), ['Plan your stay', trail, 'Reserve a boat', 'Check dates', 'Check dates', 'Explore']);
        assert.deepEqual(await links.evaluateAll(list => list.map(a => a.getAttribute('href'))),
            ['#contact', address, '#contact', '#contact', '/visit/#section-arrival', web.button.url]);
        await links.first().click();
        assert.equal(page.url(), publicOrigin + '/#contact');
        assert.ok(await page.locator('#contact').isVisible());
        await links.nth(1).click();
        assert.equal(page.url(), publicOrigin + '/' + address);
        assert.ok(await page.locator(address).isVisible());
        await links.nth(4).click();
        await page.waitForURL(publicOrigin + '/visit/#section-arrival');
        assert.ok(await page.locator('#section-arrival').isVisible());
    });

    test('Button review searches by source, follows the preview, cancels cleanly and opens the exact nested field', async t => {
        const {page, editor, stack, trigger, publish, panel, find, items, frame, loaded, choose, canvases} = await start(t);
        const original = await stack();
        const setup = editor.locator('[data-links-open]');
        await editor.locator('[data-canvas-setup]').press('Enter');
        await setup.press('Enter');
        await loaded();
        const initial = canvases().length;
        const search = find('search');
        await search.fill('missing');
        assert.ok(await find('edit').isHidden());
        await search.press('Enter');
        await page.keyboard.press('Enter');
        assert.ok(await focused(search));
        await search.fill('more /CONTACT/');
        assert.equal(await items.count(), 2);
        await search.press('ArrowDown');
        await page.keyboard.press('ArrowDown');
        assert.ok(await focused(items.nth(1)));
        await page.keyboard.press('Enter');
        assert.match(await find('source').textContent(), /Card 2 · Rowing boats/);
        assert.ok(await focused(find('destination')));
        await frame.getByText('Explore', {exact: true}).click();
        assert.equal(await items.count(), 6);
        assert.equal(await find('selected').textContent(), 'Explore');
        assert.equal(await find('original').textContent(), web.button.url);
        await find('prev').press('Enter');
        assert.match(await find('source').textContent(), /Plan 2 · Garden room/);
        assert.equal(canvases().length, initial);
        await choose('/visit');
        assert.ok(await find('content').isHidden());
        await page.keyboard.press('Control+s');
        await page.keyboard.press('Control+z');
        assert.equal(await find('destination').inputValue(), '/visit');
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.ok(await focused(setup));
        assert.deepEqual(await stack(), original);

        await publish();
        await trigger.press('Enter');
        await loaded();
        await search.fill('garden check');
        assert.equal(await items.count(), 1);
        await find('content').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.equal(await editor.locator('#visual-section').inputValue(), '4');
        const field = editor.locator('[data-edit-link]:focus');
        await field.waitFor();
        assert.equal(await field.evaluate(el =>
            el.closest('.studio-destination').querySelector('select').dataset.linkEntry), '1');
        assert.deepEqual(await stack(), original);
    });

    test('Button review keeps typed edits on the same plan and verifies the exact new label before Apply', async t => {
        const {open, page, find, stack, items, canvases, loaded, ready, frame} = await start(t);
        const before = await stack();
        await open();
        const initial = JSON.parse(canvases().at(-1).result.body);
        const input = find('text');
        await find('search').fill('cedar');
        assert.equal(await items.count(), 1);
        assert.equal(await input.inputValue(), 'Check dates');
        await page.route('**/builder/canvas', route => route.fulfill({json: initial}), {times: 1});
        await input.fill('Reserve Cedar');
        await find('retry').waitFor();
        assert.match(await find('notice').textContent(), /didn’t match/);
        assert.ok(await find('apply').isDisabled());
        await find('retry').press('Enter');
        await loaded();
        assert.equal(await frame.locator('[data-link-current]').textContent(), 'Reserve Cedar');
        await find('search').fill('reserve');
        assert.equal(await items.count(), 1);
        await input.selectText();
        await input.pressSequentially('Book <Cedar> & save');
        await loaded();
        assert.equal(await find('search').inputValue(), '');
        assert.equal(await frame.locator('[data-link-current]').textContent(), 'Book <Cedar> & save');
        assert.equal(await frame.locator('cedar').count(), 0);
        await input.press('Enter');
        assert.ok(await focused(find('destination')));
        await find('undo').press('Enter');
        await loaded();
        assert.equal(await input.inputValue(), 'Reserve Cedar');
        await find('search').fill('check dates');
        assert.equal(await items.count(), 3, 'the previous words remain searchable');
        await find('filter="changes"').click();
        assert.equal(await items.count(), 1);
        await find('apply').press('Enter');
        await ready();
        const expected = structuredClone(before);
        expected[4].plans[0].button.label = 'Reserve Cedar';
        assert.deepEqual(await stack(), expected);
    });

    test('Button review blocks invalid text on other rows and discards pending phone edits on cancel', async t => {
        const {open, page, find, stack, items, canvases, loaded, panel} = await start(t, {width: 390, touch: true});
        const before = await stack();
        await open();
        const count = canvases().length;
        const input = find('text');
        await input.fill('  ');
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('note').textContent(), /Enter button text/);
        await input.fill('a'.repeat(27));
        assert.match(await find('note').textContent(), /26 characters/);
        await items.nth(1).tap();
        await input.fill('湖'.repeat(41));
        assert.match(await find('note').textContent(), /Shorten/);
        assert.equal(await input.getAttribute('aria-invalid'), 'true');
        assert.equal(canvases().length, count);
        await find('search').fill('rowing');
        await find('fix').tap();
        assert.ok(await focused(input));
        assert.equal(await input.inputValue(), 'a'.repeat(27));
        await input.fill('Book a stay');
        assert.ok(await find('apply').isDisabled());
        await find('fix').tap();
        assert.equal(await input.inputValue(), '湖'.repeat(41));
        await input.fill('湖'.repeat(40));
        await loaded();
        assert.ok(await find('apply').isEnabled());
        assert.ok(await find('fix').isHidden());
        await input.fill('Another hike');
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual(await stack(), before);
    });

    test('Button review matches exact addresses, excludes the target block and keeps untouched links intact', async t => {
        const variant = url => ({...web, button: {label: 'Explore', url}});
        const blocks = [hero, draft, cards, variant(sample + '?offer=boat'), variant(sample + '#section-tour'),
            variant('mailto:hello@example.org'), variant('tel:+15555550112'), variant('#contact')];
        const {stack, find, frame, items, open, choose, ready, loaded} = await start(t, {blocks});
        const before = await stack();
        await open();
        assert.match(await items.nth(5).textContent(), /Email/);
        assert.match(await items.nth(6).textContent(), /Phone/);
        assert.match(await items.nth(7).textContent(), /No contact form/);
        const options = find('destination').locator('option');
        assert.ok(!await options.filter({hasText: 'Next season'}).count());
        const values = await options.evaluateAll(list => list.map(el => el.value));
        assert.ok(!values.includes('#contact'));
        assert.ok(!values.includes('#section-the-quiet-end-of-the-lake'));
        const target = '#section-choose-your-adventure';
        await choose(target);
        assert.ok(await find('same').isHidden());
        await choose('');
        assert.ok(await find('apply').isDisabled());
        assert.equal(await frame.locator(target).count(), 0);
        await choose('/visit/#section-arrival');
        assert.equal(await find('same').textContent(), 'Also change 2 matching buttons');
        await find('same').press('Enter');
        await loaded();
        await find('apply').press('Enter');
        await ready();
        const expected = structuredClone(before);
        expected[0].button.url = expected[2].items[0].button.url = expected[2].items[1].button.url = '/visit/#section-arrival';
        assert.deepEqual(await stack(), expected);
    });

    test('Button review rejects failed, out-of-order and mismatched previews, then rechecks the draft on Apply', async t => {
        const {page, stack, panel, find, frame, loaded, trigger, publish, choose, canvases} = await start(t);
        const before = await stack();
        const canvas = '**/builder/canvas';
        const once = handler => page.route(canvas, handler, {times: 1});
        await publish();
        await once(route => route.fulfill({status: 503, body: '{}'}));
        await trigger.press('Enter');
        await find('reload').waitFor();
        assert.ok(await find('apply').isDisabled());
        assert.ok(await find('search').isDisabled());
        await find('reload').press('Enter');
        await loaded();

        const old = JSON.parse(canvases().at(-1).result.body);
        assert.ok(old.html.includes('/contact/'));
        await once(route => route.fulfill({json: old}));
        await find('destination').selectOption('#contact');
        await find('retry').waitFor();
        assert.match(await find('notice').textContent(), /didn’t match/);
        assert.equal(await panel.locator('iframe').count(), 0);
        assert.ok(await find('apply').isDisabled());
        assert.deepEqual(await stack(), before);
        await find('retry').press('Enter');
        await loaded();
        assert.ok(await find('apply').isEnabled());

        const deferred = Promise.withResolvers();
        const waiting = Promise.withResolvers();
        await once(async route => {
            waiting.resolve();
            await deferred.promise;
            await route.fulfill({json: old});
        });
        try {
            await find('destination').selectOption('/visit');
            await waiting.promise;
            assert.ok(await find('apply').isDisabled());
            await choose('#section-around-the-lake');
        } finally {
            deferred.resolve();
        }
        await find('target').press('Enter');
        assert.equal(await frame.locator('[data-link-current]').getAttribute('id'), 'section-around-the-lake');
        assert.equal(await find('destination').inputValue(), '#section-around-the-lake');
        await page.locator('[name=access_revision]').evaluate(el => { el.value = '999'; });
        await find('apply').press('Enter');
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('notice').textContent(), /page changed/);
        assert.deepEqual(await stack(), before);
        await panel.press('Escape');
        assert.ok(await focused(trigger));
    });

    test('Button review respects pending saves, paused drafts and the byte limit without touching the stack', async t => {
        const {page, stack, publish, trigger, panel, find, loaded, choose, canvases} = await start(t);
        const before = await stack();
        const form = page.locator('#builder-editor-form');
        await publish();
        await form.evaluate(el => el.setAttribute('aria-busy', 'true'));
        await trigger.press('Enter');
        assert.match(await find('notice').textContent(), /finish saving/);
        assert.ok(await find('apply').isDisabled());
        await form.evaluate(el => el.removeAttribute('aria-busy'));
        await find('reload').press('Enter');
        await loaded();
        await choose('#contact');
        assert.ok(await find('apply').isEnabled());
        await form.evaluate(el => { el.dataset.draftPaused = 'true'; });
        assert.ok(await find('apply').isDisabled());
        assert.match(await find('notice').textContent(), /page changed/);
        assert.ok(await find('text').evaluate(input => input.readOnly));
        await panel.press('Escape');
        await form.evaluate(el => { delete el.dataset.draftPaused; });
        await trigger.press('Enter');
        await loaded();
        const count = canvases().length;
        const limit = Number(await page.locator('[data-stack-input]').getAttribute('data-page-limit'));
        assert.ok(limit > 0);
        await page.locator('[name=seo_description]').evaluate((el, bytes) => {
            el.value = 'é'.repeat(bytes / 2 - 100);
        }, limit);
        await find('destination').selectOption('#contact');
        assert.match(await find('notice').textContent(), /too large to save/);
        assert.ok(await find('apply').isDisabled());
        assert.equal(canvases().length, count);
        await panel.press('Escape');
        assert.deepEqual(await stack(), before);
    });

    test('Button review stays out of members-only pages and pages without visible buttons', async t => {
        for (const blocks of [[hero], [text, draft]]) {
            await t.test(blocks.length === 1 ? 'members' : 'draft only', async t => {
                const {page, editor, ready, trigger, publish, stack} = await start(t, {blocks});
                const original = await stack();
                if (blocks.length === 1) {
                    await editor.locator('[data-canvas-done]').click();
                    await page.locator('[name=access_visibility]').selectOption('members');
                    await page.locator('[data-builder-content-link]').click();
                    await ready();
                }
                await editor.locator('[data-canvas-setup]').press('Enter');
                assert.ok(await editor.locator('[data-links-open]').isHidden());
                await publish();
                assert.ok(await trigger.isHidden());
                assert.deepEqual(await stack(), original);
            });
        }
    });

    test('Button review keeps keyboard and touch targets reachable in compact, wide and enlarged views', async t => {
        const {page, editor, ready, stack, open, panel, frame, find, items, choose} =
            await start(t, {width: 390, touch: true});
        const original = await stack();
        const fits = async () => {
            const overflow = await panel.evaluate(root => {
                const boxes = root.querySelectorAll('header,footer,section,.links-paper,.links-tools,.links-navigation,' +
                    '.links-search,.links-choices,[data-links-edit],button,.studio-field');
                return [root, ...boxes].filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1)
                    .map(el => el.className || el.tagName);
            });
            assert.deepEqual(overflow, []);
        };
        const reachable = locator => locator.evaluate(el => {
            const rect = el.getBoundingClientRect();
            const middle = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2);
            return rect.height >= 43 && el.contains(middle);
        });
        await open();
        await choose('#contact');
        for (const [width, height, zoom = 1] of [
            [320, 568], [390, 844], [568, 320], [768, 950], [844, 390], [1200, 810], [1440, 970],
            [320, 680, 2], [768, 900, 2], [1440, 950, 2], [844, 440],
        ]) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, zoom);
            await page.emulateMedia({colorScheme: width < 520 ? 'dark' : 'light', forcedColors: height === 440 ? 'active' : 'none'});
            await fits();
            if (width === 320 && zoom === 1) {
                assert.ok(await reachable(find('destination')));
                assert.ok(await reachable(find('same')));
            }
            await find('search').press('ArrowDown');
            assert.ok(await focused(items.first()));
            await page.keyboard.press('End');
            assert.ok(await focused(items.last()));
            await page.keyboard.press('Home');
            await page.keyboard.press('Enter');
            assert.ok(await focused(find('destination')));
            assert.ok(await reachable(find('destination')), 'destination at ' + [width, height, zoom]);
            const toggle = await find('view').isVisible();
            if (toggle) await find('view').tap();
            await fits();
            assert.ok(await find('frame').isVisible());
            if (width <= 390 && zoom === 1) {
                const start = await find('size="fit"').boundingBox();
                const end = await find('target').boundingBox();
                assert.ok(Math.abs(start.y - end.y) < 5, 'one row of preview controls');
            }
            await find('target').tap();
            assert.equal(await find('target').getAttribute('aria-pressed'), 'true');
            assert.equal(await frame.locator('[data-link-current=section]').getAttribute('id'), 'contact');
            await find('locate').tap();
            assert.equal(await find('locate').getAttribute('aria-pressed'), 'true');
            assert.equal(await frame.locator('[data-link-current=button]').textContent(), 'Check dates');
            if (toggle) await find('view').tap();
            assert.ok(await find('list').isVisible());
        }
        assert.deepEqual(await stack(), original);
        await find('apply').tap();
        await ready();
        const expected = structuredClone(original);
        expected[0].button.url = '#contact';
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-release-close]').press('Enter');
    });

    test('Button review keeps incomplete entries and broken anchors separate from the proposed target', async t => {
        const missing = '#section-around-the-lake';
        const card = {...cards.items[1], button: {label: 'Get directions', url: missing}};
        const hidden = {...cards.items[0], body: ''};
        const blocks = [hero, {...cards, items: [hidden, card]}, text,
            {...pricing, plans: [{...pricing.plans[0], price: ''}, pricing.plans[1]]},
            {...web, button: {label: '', url: sample}}, {...form, enabled: false}];
        const {stack, find, frame, open, items, ready, choose} = await start(t, {blocks});
        const before = await stack();
        await open();
        assert.equal(await items.count(), 3);
        assert.match(await items.nth(1).textContent(), /Section not listed/);
        assert.match(await items.nth(1).textContent(), /Card 2/);
        assert.match(await items.nth(2).textContent(), /Plan 2/);
        const values = await find('destination').locator('option').evaluateAll(list => list.map(el => el.value));
        assert.ok(!values.includes('#contact') && !values.includes(missing));
        await choose(missing + '-2');
        assert.ok(await find('same').isHidden());
        assert.equal(await frame.locator(missing).count(), 0);
        await find('apply').press('Enter');
        await ready();
        const expected = structuredClone(before);
        expected[0].button.url = missing + '-2';
        expected[2].anchor = 'section-around-the-lake-2';
        assert.deepEqual(await stack(), expected);
    });

    test('Button review retains the entire address and usable controls for long names on a phone', async t => {
        const url = 'https://example.org/' + 'a'.repeat(1640);
        const button = {url, label: 'B'.repeat(120)};
        const {open, stack, panel, find, items, frame, page, choose} = await start(t, {
            width: 320, blocks: [{...web, heading: 'A'.repeat(120), button}, text, form],
        });
        const before = await stack();
        await open();
        assert.equal(await find('original').textContent(), url);
        assert.equal(await items.first().locator('bdi').textContent(), url);
        assert.ok(await find('original').evaluate(el => el.scrollHeight > el.clientHeight && el.clientHeight < 80));
        assert.ok(await panel.evaluate(el => el.clientWidth >= el.scrollWidth - 1));
        await find('search').press('ArrowDown');
        await page.keyboard.press('Enter');
        assert.ok(await focused(find('destination')));
        await choose('#contact');
        await find('view').click();
        assert.equal(await frame.locator('[data-link-current]').textContent(), button.label);
        assert.ok(await panel.evaluate(el => el.clientWidth >= el.scrollWidth - 1));
        await find('close').click();
        assert.deepEqual(await stack(), before);
    });

    // Exercise the real picker data through PHP, the visual editor and its sandbox.
    // Do not fix the catalog size or use generated placeholder rows for this walk.
    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') {
        test('Button review inventories and retargets the authored catalog', {timeout: 900000}, async t => {
            const {page, call, ready, stack, open, frame, items, find, choose, loaded} = await start(t);
            const buttons = block => (block.items || block.plans || [block]).map(row => row.button)
                .filter(button => button?.label && button.url);
            const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(el => JSON.parse(el.textContent));
            const designs = catalog.filter(entry => buttons(entry.content).length);
            assert.ok(designs.length > 0);
            assert.equal(new Set(designs.map(entry => entry.id)).size, designs.length);
            for (const width of [320, 768, 1200]) {
                await page.setViewportSize({width, height: 860});
                let count = 0;
                for (let offset = 0; offset < designs.length; offset += 15) {
                    const batch = designs.slice(offset, offset + 15);
                    const content = [...batch.map(entry => entry.content), form];
                    const sources = content.flatMap(buttons);
                    await page.goto('about:blank');
                    const current = (await call({path})).pages.find(p => Number(p.id) === 1);
                    const saved = await call({path, method: 'POST', form: {
                        _csrf: 'authoring-release-token', title: 'Button review', slug: '/', is_homepage: '1',
                        access_revision: String(current.current_revision_id), content_mode: 'blocks',
                        block_stack_json: JSON.stringify(content),
                    }});
                    assert.equal(saved.status, 302, batch[0].id);
                    await page.goto(origin + path + '#design');
                    await ready();
                    const before = await stack();
                    await open();
                    assert.equal(await items.count(), sources.length);
                    assert.equal(await frame.locator('[data-link-option]').count(), sources.length);
                    assert.deepEqual(await items.locator('bdi').allTextContents(), sources.map(button => button.url));
                    const expected = structuredClone(before);
                    const changes = expected.flatMap(buttons).filter(button => button.url === sample);
                    if (changes.length) {
                        await items.nth(sources.findIndex(button => button.url === sample)).press('Enter');
                        await choose('#contact');
                        if (changes.length > 1) {
                            await find('same').press('Enter');
                            await loaded();
                        }
                        for (const button of changes) button.url = '#contact';
                        assert.deepEqual(await stack(), before);
                        assert.equal(await find('apply').textContent(), 'Apply ' + changes.length);
                        await find('apply').press('Enter');
                        await ready();
                        assert.deepEqual(await stack(), expected);
                    }
                    count += sources.length;
                }
                t.diagnostic(width + 'px · ' + designs.length + ' designs · ' + count + ' buttons');
            }
        });
    }
}

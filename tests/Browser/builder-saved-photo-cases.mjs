import assert from 'node:assert/strict';

export function registerSavedPhotoCases({test, start, newTab, seed, ready, stack, origin, publicOrigin, route, home, base}) {
    const cabin = '/assets/builder-demos/stay-hero.webp';
    const lake = '/assets/builder-demos/stay-detail.webp';
    const blocks = [
        {type: 'hero', heading: 'The lakeside lodge', body: 'Join us on the water.', image_url: cabin, image_alt: 'Main porch'},
        {type: 'content', heading: 'Private idea', image_url: lake, draft_only: true},
        {type: 'gallery', heading: 'Walk to the lake', items: [lake, cabin, cabin],
            photo_settings: [null, {alt: 'Lodge entrance', caption: 'At the trailhead'}, {alt: '', caption: 'After the walk'}]},
        {type: 'cards', heading: 'Things to do', items: [
            {heading: 'Walk', body: 'Follow the trail.'},
            {heading: 'Stay', body: 'Come back for dinner.', image_url: cabin, image_alt: 'Lodge at dusk'},
        ]},
        {type: 'testimonials', heading: 'Visitor notes', quotes: [
            {name: 'Sample guest', quote: 'A quiet morning.', image_url: '/uploads/service-10/sample.png', image_alt: ''},
        ]},
        {type: 'content', heading: 'By the fire', body: 'See you there.', image_url: lake, image_alt: 'View over the water'},
    ];
    const rows = page => page.locator('.photo-review article li a');
    const button = (page, name) => page.getByRole('button', {name, exact: true});
    const fits = async page => assert.ok(await page.evaluate(() =>
        document.documentElement.scrollWidth <= innerWidth + 1 &&
        [...document.querySelectorAll('.photo-review button, .photo-review article a, .photo-review-entry button')]
            .every(el => el.scrollWidth <= el.clientWidth + 1 && el.getBoundingClientRect().height >= 44)));
    async function review(page, name = 'Review photo descriptions') {
        const [response] = await Promise.all([
            page.waitForResponse(r => r.url() === origin + route && r.request().method() === 'POST'),
            page.waitForEvent('domcontentloaded'),
            button(page, name).press('Enter'),
        ]);
        assert.equal(response.status(), 200);
        await page.locator('#photo-review-results').waitFor();
        assert.match(response.headers()['cache-control'], /private, no-store/);
        assert.equal(response.headers()['referrer-policy'], 'no-referrer');
        assert.equal(new URL(page.url()).search, '');
        await fits(page);
    }

    test('Saved photos reviews a repeated use, undoes, saves, rechecks and publishes only its description', async t => {
        const {page, call, saved, searches} = await start(t, {blocks});
        await review(page);
        assert.deepEqual(await rows(page).locator('.photo-description').allTextContents(),
            ['Custom text', 'Uses default', 'Custom text', 'Blank here', 'Custom text', 'Blank here', 'Custom text']);
        assert.doesNotMatch(await page.locator('.photo-review').innerHTML(),
            /Private idea|Lodge entrance|At the trailhead|stay-hero|sample\.png/);
        await review(page, 'Blank here');
        assert.equal(await button(page, 'Blank here').getAttribute('aria-pressed'), 'true');
        assert.equal(await rows(page).count(), 2);
        const link = rows(page).first();
        assert.match(await link.innerText(), /Block 3 · Gallery · Photo 3/);
        assert.match(await link.getAttribute('href'), /#design-3-review-\d+-photo-3$/);
        assert.deepEqual(searches.map(x => x.photos), ['all', 'blank']);
        const tab = await newTab(page, link);
        const editor = tab.locator('dialog.visual-editor[open]');
        const panel = editor.locator('dialog.image-review[open]');
        const text = panel.locator('[data-images-text]');
        await text.waitFor();
        assert.equal(await text.inputValue(), '');
        const before = await stack(tab);
        const expected = structuredClone(before);
        const description = 'Return path to the lodge & porch';
        expected[2].photo_settings[2].alt = description;
        await text.fill(description);
        await panel.locator('[data-images-apply]:enabled').press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready(tab);
        assert.deepEqual(await stack(tab), expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready(tab);
        assert.deepEqual(await stack(tab), before);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready(tab);
        assert.deepEqual(await stack(tab), expected);
        const alternatives = root => root.locator('.gallery-card img').evaluateAll(images => images.map(i => i.alt));
        const preview = await alternatives(editor.frameLocator('[data-canvas-preview] iframe:visible'));
        assert.equal(preview.length, 3);
        assert.deepEqual(preview.slice(1), ['Lodge entrance', description]);
        assert.deepEqual((await call({path: home})).pages, saved.pages);
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state="saved"]').waitFor({state: 'attached'});
        await review(page, 'Recheck saved photos');
        assert.equal(await button(page, 'Blank here').getAttribute('aria-pressed'), 'true');
        assert.equal(await rows(page).count(), 1);
        assert.match(await rows(page).innerText(), /Testimonial 1/);
        assert.equal((await call({path: home})).selectedId, null);
        await editor.locator('[data-canvas-publish]').press('Enter');
        const release = editor.locator('[data-release-panel]');
        await release.locator('[data-release-state][data-confirmed]').waitFor();
        assert.ok(await release.locator('[data-release-action]').isHidden(), 'already saved');
        await release.locator('[data-release-review]').waitFor();
        await release.locator('[data-release-review]').press('Enter');
        await tab.waitForURL(origin + base + '/releases');
        const consent = tab.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await consent.isChecked());
        await consent.check();
        await button(tab, 'Publish checked release').click();
        await tab.getByRole('status').waitFor();
        await tab.goto(publicOrigin + '/');
        assert.deepEqual(await alternatives(tab), preview);
        assert.deepEqual(await tab.locator('.gallery-caption').allTextContents(), ['At the trailhead', 'After the walk']);
        assert.doesNotMatch(await tab.content(), /Private idea|photo-review-results|authoring-release-token/);
    });

    test('Saved photos keeps filters and pagination without JavaScript at 320px and rejects a stale continuation', async t => {
        const many = Array.from({length: 26}, (_, i) => ({
            type: 'content', heading: '<em>Workshop ' + i + '</em> ' + 'K'.repeat(135),
            body: 'Morning session', image_url: lake, image_alt: '',
        }));
        const {page, call, requests} = await start(t, {blocks: many, width: 320, js: false});
        await fits(page);
        await review(page);
        await review(page, 'Uses default');
        assert.equal(await rows(page).count(), 0);
        await review(page, 'Show all photos');
        assert.equal(await rows(page).count(), 24);
        assert.equal(await rows(page).locator('em').count(), 0);
        assert.match(await rows(page).first().textContent(), /<em>Workshop 0/);
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await fits(page);
        await review(page, 'Continue review');
        assert.equal(await rows(page).count(), 2);
        const tab = await newTab(page, rows(page).last());
        assert.match(tab.url(), /#design-26-review-\d+-photo-1$/);
        assert.ok(await tab.locator('[data-builder-stack-fallback]').isVisible());
        await review(page, 'Start again');
        await seed(call, blocks);
        const [response] = await Promise.all([
            page.waitForResponse(r => r.url() === origin + route && r.request().method() === 'POST'),
            button(page, 'Continue review').press('Enter'),
        ]);
        assert.equal(response.status(), 409);
        await page.getByText(/A saved page changed/).waitFor();
        assert.equal(await rows(page).count(), 0);
        await review(page, 'All photos');
        assert.equal(await rows(page).count(), 7);
        assert.ok(requests.filter(r => r.method === 'POST').every(r => r.path === route));
    });

    test('Saved photos groups local uses on demand, keeps external sources private and opens the chosen item', async t => {
        const elsewhere = 'https://outside.invalid/hidden-draft.jpg';
        const extended = [...blocks, {type: 'content', heading: 'A walk north', body: 'Take the path.', image_url: elsewhere}];
        const {page, call, saved, searches} = await start(t, {blocks: extended, width: 768});
        const media = '/services/10/media/1/image';
        const images = [];
        await page.route(origin + media, async route => {
            assert.equal(route.request().method(), 'GET');
            const result = await call({path: media, method: 'GET'});
            images.push(result.status);
            await route.fulfill({status: result.status, headers: result.headers, body: result.bytes});
        });
        await review(page);
        assert.equal(await page.locator('.photo-review img').count(), 0);
        assert.deepEqual(images, []);
        await review(page, 'Group by photo');
        assert.equal(searches.at(-1).group, 'photo');
        const groups = page.locator('.photo-sources article');
        assert.equal(await groups.count(), 4);
        const shared = groups.first();
        assert.equal(await shared.locator('li').count(), 4);
        assert.deepEqual(await shared.locator('h4').allTextContents(), ['Print workshop']);
        assert.equal(await shared.locator('.photo-page bdi').textContent(), '/');
        assert.deepEqual(await shared.locator('.photo-description').allTextContents(),
            ['Custom text', 'Custom text', 'Blank here', 'Custom text']);
        assert.equal(await shared.locator('img').getAttribute('src'), cabin);
        assert.equal(await groups.nth(1).locator('li').count(), 2);
        assert.equal(await groups.nth(2).locator('img').getAttribute('src'), media);
        assert.equal(await groups.last().locator('img').count(), 0);
        assert.match(await groups.last().textContent(), /Preview in editor/);
        assert.doesNotMatch(await page.locator('.photo-sources').innerHTML(), /outside\.invalid|hidden-draft|uploads\/|Private idea/);
        for (const image of await groups.locator('img').all()) {
            await image.scrollIntoViewIfNeeded();
            await image.evaluate(el => el.decode());
        }
        assert.deepEqual(images, [200]);
        await review(page, 'Blank here');
        assert.equal(await groups.count(), 2);
        const tab = await newTab(page, groups.first().getByRole('link', {name: /Gallery · Photo 3/}));
        const panel = tab.locator('.image-review[open]');
        await panel.waitFor();
        assert.equal(await panel.locator('[data-images-text]').inputValue(), '');
        await tab.close();
        await review(page, 'Group by page');
        assert.equal(await rows(page).count(), 2);
        assert.equal(await groups.count(), 0);
        assert.deepEqual((await call({path: home})).pages, saved.pages);
    });

    test('Saved photos on small screens respects slot gaps, old tabs, lost permission and expired sessions', async t => {
        const {page, call, searches} = await start(t, {blocks, width: 390});
        await review(page);
        await review(page, 'Custom text');
        const card = rows(page).filter({hasText: 'Card 2'});
        assert.match(await card.getAttribute('href'), /#design-4-review-\d+-photo-1$/);
        const tab = await newTab(page, card);
        const field = tab.locator('.image-review[open] [data-images-text]');
        await field.waitFor();
        assert.equal(await field.inputValue(), 'Lodge at dusk');
        await tab.close();
        await seed(call, [blocks[2], blocks[0]]);
        const stale = await newTab(page, card);
        await stale.locator('[data-canvas-error]').waitFor();
        assert.equal(await stale.locator('.visual-editor[open]').count(), 0);
        const form = searches[0];
        for (const [override, status] of [[{identity: '1:1:10:21'}, 404], [{_csrf: 'expired'}, 403],
            [{photos: 'hidden'}, 422], [{cursor: 'custom:1:2:1'}, 422]]) {
            const answer = await call({path: route, method: 'POST', form: {...form, ...override}});
            assert.equal(answer.status, status);
            assert.doesNotMatch(answer.body, /Walk to the lake|lakeside lodge|#design-/);
        }
        const request = {method: 'POST', path: route, form: {...form, group: 'photo'}};
        for (const [mode, status] of [[{actor: 3}, 403], [{actor: 2}, 404], [{actor: 1, control: 'hold'}, 404]]) {
            const denied = await call({...request, ...mode});
            assert.equal(denied.status, status);
            assert.match(denied.headers['Cache-Control'], /no-store/);
            assert.doesNotMatch(denied.body, /Walk to the lake|lakeside lodge|#design-|stay-hero|photo-sources/);
        }
        const restored = await call({...request, actor: 1, control: 'unhold'});
        assert.equal(restored.status, 200);
        assert.match(restored.body, /Walk to the lake/);
        for (const mode of [{control: 'revoke_role'}, {actor: null}]) {
            const answer = await call({...mode, path: route, method: 'POST', form});
            assert.equal(answer.status, 403);
            assert.match(answer.body, /<h1>Photo descriptions<\/h1>/);
            assert.match(answer.body, /href="\/login"/);
            assert.doesNotMatch(answer.body, /class="photo-filters"|name="identity"/);
            assert.match(answer.headers['Cache-Control'], /no-store/);
            assert.doesNotMatch(answer.body, /Walk to the lake|lakeside lodge|#design-/);
        }
    });
}

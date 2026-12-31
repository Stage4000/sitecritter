import assert from 'node:assert/strict';

export function registerDesignFit({test, open, origin, base, editAndPublish}) {
    const layoutIds = blocks => blocks.evaluateAll(nodes => nodes.map(el => el.dataset.layout));

    test('Builder design search respects artwork, shortlist and section choices for everyday business names', async t => {
        const {gallery, search, shown, pick, unchanged, requests} = await open(t, 390);
        await gallery.getByRole('button', {name: 'Photography'}).press('Enter');
        await search.fill('MECHANIC');
        assert.deepEqual(await shown(), []);
        await gallery.getByRole('button', {name: 'All designs', exact: true}).press('Enter');
        assert.deepEqual(await shown(), ['workshop']);
        await search.fill('hotel rates');
        assert.deepEqual(await shown(), ['rooms']);
        await search.fill('writer chapter');
        assert.deepEqual(await shown(), ['office-hours']);
        await pick('office-hours').press('Space');
        await gallery.locator('[data-show="picks"]').press('Enter');
        await search.fill('Éditor pricing');
        assert.deepEqual(await shown(), []);
        const fit = gallery.locator('.design-fit');
        assert.equal(await fit.getByLabel('Start with').inputValue(), 'office-hours');
        assert.ok(await fit.getByLabel('Pricing from').isVisible());
        await search.fill('mechanic');
        assert.deepEqual(await shown(), []);
        assert.ok(await fit.isHidden());
        assert.equal(requests.filter(r => r.path.endsWith('/create')).length, 0);
        await unchanged();
    });

    for (const width of [320, 768, 1200]) {
        test('Builder design mix keeps the search and shortlist through a keyboard preview at ' + width, async t => {
            const {page, gallery, search, shown, pick, requests, unchanged} = await open(t, width);
            const type = gallery.getByRole('combobox', {name: 'Includes section'});
            const fit = gallery.locator('.design-fit');
            const first = fit.getByLabel('Start with');
            const source = fit.getByLabel('Pricing from');
            const preview = fit.getByRole('button', {name: 'Preview mix'});
            const original = await pick('flowers').getAttribute('aria-pressed');
            assert.equal(original, 'false');
            for (const key of ['flowers', 'vinyl']) await pick(key).press('Space');
            await gallery.locator('[data-show="picks"]').press('Enter');
            await type.selectOption('pricing');
            assert.deepEqual(await shown(), []);
            assert.deepEqual(await first.locator('option').allTextContents(), ['Flowers in season', 'The listening room']);
            await first.selectOption('vinyl');
            await source.selectOption('rooms');
            assert.equal(requests.filter(r => r.path.endsWith('/create')).length, 0);
            for (const scale of [100, 200]) {
                await page.evaluate(scale => document.documentElement.style.fontSize = scale + '%', scale);
                assert.ok(await fit.evaluate(box => [box, ...box.querySelectorAll('label, button, .design-fit-art')]
                    .every(el => el.scrollWidth <= el.clientWidth + 1)));
            }
            await page.evaluate(() => document.documentElement.style.fontSize = '');
            await source.press('Tab');
            assert.ok(await preview.evaluate(el => el.matches(':focus')));
            await preview.press('Enter');
            const dialog = page.locator('.design-layout[open]');
            await dialog.locator('[data-screen][aria-busy=false] iframe:visible').waitFor();
            const target = new URL(await dialog.locator('[data-edit]').getAttribute('href'));
            assert.equal(target.origin + target.pathname, origin + base + '/pages/create');
            assert.equal(target.searchParams.get('design'), 'vinyl');
            assert.equal(target.searchParams.get('design_sections'),
                'vinyl.hero,vinyl.facts,vinyl.content,vinyl.features,rooms.pricing,vinyl.form');
            await page.keyboard.press('Escape');
            assert.ok(await preview.evaluate(el => el.matches(':focus')));
            await search.fill('florist');
            assert.equal(await first.inputValue(), 'flowers');
            assert.equal(await source.inputValue(), 'rooms');
            await search.fill('nonmatching <wedding>');
            assert.ok(await fit.isHidden());
            assert.equal(await fit.locator('[data-use-design]').getAttribute('href'), null);
            await search.clear();
            await fit.getByRole('button', {name: 'Show all designs'}).press('Enter');
            assert.ok(await search.evaluate(el => el.matches(':focus')));
            assert.ok(await fit.isHidden());
            assert.equal(await type.inputValue(), '');
            assert.equal(await pick('flowers').getAttribute('aria-pressed'), 'true');
            assert.equal(await pick('vinyl').getAttribute('aria-pressed'), 'true');
            await unchanged();
        });
    }

    test('Builder design mix recognizes complete section names without sending search terms or guessing at ambiguous queries', async t => {
        const {gallery, search, requests, unchanged} = await open(t, 390);
        const fit = gallery.locator('.design-fit');
        for (const [query, type] of [['florist  pricing', 'Pricing'], ['Key facts florist', 'Key facts'],
            ['service CARDS florist', 'Service cards'], ['HOW IT WORKS restaurant', 'How it works']]) {
            await search.fill(query);
            assert.ok(await fit.getByLabel(type + ' from').isVisible(), query);
        }
        for (const query of ['pricing', 'florist faq', 'florist pricing key facts', 'florist price', 'florist pricingunknown']) {
            await search.fill(query);
            assert.ok(await fit.isHidden(), query);
            assert.equal(await fit.locator('[data-use-design]').getAttribute('href'), null);
        }
        assert.equal(requests.filter(r => r.path.endsWith('/create')).length, 0);
        await unchanged();
    });

    test('Builder design mix adds a missing section to a florist page through checked publication', async t => {
        const session = await open(t, 1200);
        const {page, gallery, search, requests, unchanged} = session;
        const fit = gallery.locator('.design-fit');
        const type = gallery.getByLabel('Includes section');
        await search.fill('  FLÓRIST  ');
        await type.selectOption('faq');
        assert.ok(await fit.isHidden());
        await type.selectOption('pricing');
        await gallery.locator('[data-show="illustration"]').press('Enter');
        assert.ok(await fit.isHidden());
        await gallery.locator('[data-show="photo"]').press('Enter');
        await fit.getByLabel('Pricing from').selectOption('bakery');
        await fit.getByRole('button', {name: 'Preview mix'}).press('Enter');
        const dialog = page.locator('.design-layout[open]');
        const frame = dialog.locator('[data-screen][aria-busy=false] iframe:visible').contentFrame();
        await frame.locator('main .builder-pricing[data-current-layout]').waitFor();
        const layouts = await layoutIds(frame.locator('main > [data-builder-block]'));
        assert.equal(layouts.length, 6);
        assert.equal(await frame.locator('a[href],form,script,iframe').count(), 0);
        assert.ok(requests.every(r => !decodeURIComponent(r.path).includes('FLÓRIST')));
        const edit = dialog.locator('[data-edit]');
        const destination = new URL(await edit.getAttribute('href'));
        assert.deepEqual([...destination.searchParams.keys()], ['design', 'design_sections']);
        assert.equal(destination.searchParams.get('design_sections'),
            'flowers.hero,flowers.content,flowers.process,flowers.faq,bakery.pricing,flowers.form');
        await unchanged();
        await edit.press('Enter');
        await page.waitForURL(destination.href);
        const stack = JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.deepEqual(stack.map(b => b.style.layout), layouts);
        await editAndPublish(session, 'Flowers for your wedding', '#923635', 'flowers');
        assert.deepEqual(await layoutIds(page.locator('main > [data-builder-block]')), layouts);
    });
}
